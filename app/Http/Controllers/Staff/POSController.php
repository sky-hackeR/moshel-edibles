<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// Models
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Admin;

// Mailables
use App\Mail\POS\SaleRecorded;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\IdempotencyPayloadMismatchException;
use App\Exceptions\UserFacingException;
use App\Services\Idempotency\IdempotencyService;
use App\Services\POS\PosSaleService;
use App\Support\UserFacingError;

class POSController extends Controller
{
    public function pos() {
        $products = Product::with(['storeProduct.primaryImage'])
            ->where('is_active', true)
            ->where('stock_on_hand', '>', 0)
            ->orderBy('name', 'asc')
            ->get();
            
        return view('staff.sales.pos', ['products' => $products]);
    }

    public function processSale(Request $request, PosSaleService $posSales, IdempotencyService $idempotency) {
        if (!$request->header('Idempotency-Key') && !$request->filled('idempotency_key')) {
            $request->merge(['idempotency_key' => (string) Str::uuid()]);
        }
        $validator = Validator::make($request->all(), [
            'payment_method' => 'required|string',
            'cart_items'     => 'required|array|min:1',
            'cart_items.*.product_id' => 'required|integer|distinct',
            'cart_items.*.quantity' => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $user = null;

        try {
            $user = Auth::guard('staff')->user();
            [$sale, $replayed] = $posSales->process($request, $user, 'staff', $idempotency);
            if (!$replayed) {
                $this->notifySale($sale, $user);
            }

            return response()->json([
                'success' => true, 
                'message' => 'Sale Completed Successfully!', 
                'reference_no' => $sale->reference_no,
                'sale' => [
                    'reference_no'    => $sale->reference_no,
                    'created_at'      => $sale->created_at->format('d M, Y H:i'),
                    'seller_name'     => $user->name ?? 'Staff',
                    'total_amount'    => (float) $sale->total_amount,
                    'discount_amount' => (float) $sale->discount_amount,
                    'payable_amount'  => (float) $sale->payable_amount,
                    'payment_method'  => $sale->payment_method,
                    'notes'           => $sale->notes,
                ]
            ]);

        } catch (IdempotencyConflictException $e) {
            UserFacingError::log($e, 'Staff POS sale is already processing', ['staff_id' => $user?->id]);
            return response()->json(['success' => false, 'message' => 'This sale is already being processed. Please wait a moment.'], 409);
        } catch (IdempotencyPayloadMismatchException | \Illuminate\Validation\ValidationException $e) {
            UserFacingError::log($e, 'Staff POS sale idempotency check failed', ['staff_id' => $user?->id]);
            return response()->json(['success' => false, 'message' => 'We could not safely confirm this sale. Refresh the POS and try again.'], 422);
        } catch (UserFacingException $e) {
            UserFacingError::log($e, 'Staff POS sale could not be completed', ['staff_id' => $user?->id]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            UserFacingError::log($e, 'Staff POS sale failed unexpectedly', ['staff_id' => $user?->id]);
            return response()->json(['success' => false, 'message' => 'We could not confirm whether this sale was completed. Check Sales History before trying again.'], 500);
        }
    }

    public function salesHistory() {
        $staff = Auth::guard('staff')->user();
        $sales = Sale::with(['items.product']);

        if ($staff->hasPermission('sales.view.all')) {
            // Operations and finance roles with this grant can reconcile every channel.
        } elseif ($staff->hasPermission('sales.view.team')) {
            $sales->where('user_type', 'staff');
        } else {
            $sales->where('user_id', $staff->id)->where('user_type', 'staff');
        }

        return view('staff.sales.history', [
            'sales' => $sales->latest('created_at')->latest('id')->get(),
            'canRequestVoid' => $staff->hasPermission('sales.void.request'),
            'canOpenPos' => $staff->hasPermission('pos.access'),
        ]);
    }

    public function getSaleDetails(string $reference) {
        try {
            $staff = Auth::guard('staff')->user();
            $sale = Sale::with(['items.product', 'staff', 'admin'])
                ->where('reference_no', $reference)
                ->first();
        
            if (!$sale) return response()->json(['success' => false, 'message' => 'Not found'], 404);

            $canViewSale = $staff->hasPermission('sales.receipt.all')
                || ($staff->hasPermission('sales.receipt.own')
                    && $sale->user_type === 'staff'
                    && (int) $sale->user_id === (int) $staff->id);

            if (!$canViewSale) {
                return response()->json(['success' => false, 'message' => 'You are not allowed to view this receipt.'], 403);
            }

            return response()->json([
                'success' => true,
                'sale' => [
                    'reference_no'    => $sale->reference_no,
                    'total_amount'    => (float) $sale->total_amount,
                    'discount_amount' => (float) ($sale->discount_amount ?? 0),
                    'shipping_fee'    => (float) ($sale->shipping_fee ?? 0),
                    'payable_amount'  => (float) $sale->payable_amount,
                    'payment_method'  => $sale->payment_method,
                    'payment_status'  => $sale->payment_status,
                    'order_status'    => $sale->order_status,
                    'notes'           => $sale->notes,
                    'staff_name'      => $sale->user_type === 'customer' ? 'Online Merchant' : $sale->seller_name,
                    'merchant_name'   => $sale->user_type === 'customer' ? 'Online Merchant' : $sale->seller_name,
                    'created_at'      => $sale->created_at->format('d M, Y H:i'),
                    'items'           => $sale->items->map(fn($item) => [
                        'product_name' => $item->product->name ?? 'Unknown',
                        'quantity'     => $item->quantity,
                        'unit_price'   => (float) $item->unit_price,
                        'subtotal'     => (float) ($item->subtotal ?? ($item->quantity * $item->unit_price))
                    ])
                ]
            ]);
        } catch (\Exception $e) {
            UserFacingError::log($e, 'Staff POS receipt details could not be loaded', ['reference_no' => $reference]);
            return response()->json(['success' => false, 'message' => 'We could not load this receipt. Please try again.'], 500);
        }
    }

    private function notifySale($sale, $user) {
        try {
            $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (empty($adminEmails)) return;

            $mailable = new SaleRecorded($sale, $user);
            $primary = array_shift($adminEmails);

            $mail = Mail::to($primary);
            if (!empty($adminEmails)) {
                $mail->bcc($adminEmails);
            }
            $mail->send($mailable);
        } catch (\Throwable $e) { Log::error("Staff Sale mail failed: " . $e->getMessage()); }
    }
}
