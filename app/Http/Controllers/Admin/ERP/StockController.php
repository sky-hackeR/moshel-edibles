<?php

namespace App\Http\Controllers\Admin\ERP;


use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

// Mailables
use App\Mail\Stock\StockInRecorded;
use App\Mail\Stock\LowStockAlert;

// Models
use App\Models\Admin;
use App\Models\Unit;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Support\UserFacingError;

class StockController extends Controller
{
    /**
     * Display current inventory levels
     */
    public function inventory() {
        $inventories = Inventory::with(['ingredient.baseUnit'])
            ->orderBy('updated_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        return view('admin.erp.inventory.index', [
            'inventories' => $inventories,
        ]);
    }

    /**
     * Display Stock In history and stats
     */
    public function stockIn() {
        $staff = request()->user('staff');
        $isAdmin = request()->user('admin') !== null;
        $stockIns = StockIn::with([
                'items',
                'items.ingredient',
                'items.unit',
                'admin',
                'staff',
            ])
            ->latest('created_at')
            ->latest('id')
            ->get();

        $stats = [
            'today' => StockIn::whereDate('purchase_date', today())->count(),
            'month' => StockInItem::whereHas('stockIn', fn ($query) => $query->whereMonth('purchase_date', now()->month)
                        ->whereYear('purchase_date', now()->year))
                        ->sum('total_price'),
            'items' => StockInItem::whereHas('stockIn', fn ($query) => $query->whereDate('purchase_date', today()))->count(),
            'last'  => StockIn::latest('purchase_date')->latest('id')->value('purchase_date'),
        ];

        return view('admin.erp.inventory.stock-in', [
            'ingredients' => Ingredient::where('is_active', true)->get(),
            'units'       => Unit::where('use_for_purchase', true)->where('is_active', true)->get(),
            'stockIns'    => $stockIns,
            'stats'       => $stats,
            'canCreateStockIn' => $isAdmin || ($staff && $staff->hasPermission('stock-in.create')),
            'canViewOpeningStock' => $isAdmin || ($staff && $staff->hasPermission('opening-stock.view')),
            'canBulkStockInDownload' => $isAdmin || ($staff && $staff->hasPermission('bulk.stock-in.download')),
            'canBulkStockInUpload' => $isAdmin || ($staff && $staff->hasPermission('bulk.stock-in.upload') && $staff->hasPermission('bulk.stock-in.preview')),
        ]);
    }

    /**
     * Record a new stock purchase and update inventory
     */
    public function newStockIn(Request $request) {
        $validator = Validator::make($request->all(), [
            'purchase_date'          => 'required|date',
            'items'                  => 'required|array|min:1',
            'items.*.ingredient_id'  => 'required|exists:ingredients,id',
            'items.*.unit_id'        => 'required|exists:units,id',
            'items.*.quantity'       => 'required|numeric|min:0.001',
            'items.*.total_price'    => 'required|numeric|min:0',
        ]);

        $validator->after(function ($validator) use ($request) {
            foreach ((array) $request->input('items', []) as $index => $item) {
                if (!is_array($item)) continue;
                $ingredient = Ingredient::with('baseUnit')->where('is_active', true)->find($item['ingredient_id'] ?? null);
                $unit = Unit::active()->forPurchase()->find($item['unit_id'] ?? null);
                if (!$ingredient || !$ingredient->baseUnit || !$unit || $unit->base_multiplier <= 0 || $unit->unit_type !== $ingredient->baseUnit->unit_type) {
                    $validator->errors()->add("items.{$index}.unit_id", 'Choose an active ingredient and a compatible purchase unit for each line.');
                }
            }
        });

        if ($validator->fails()) {
            alert()->error('Validation Error', $validator->messages()->first());
            return back()->withInput();
        }

        DB::beginTransaction();

        try {
            $totalSpent = 0;

            $stockIn = StockIn::create([
                'reference'     => 'STK-' . strtoupper(Str::random(8)),
                'purchase_date' => $request->purchase_date,
                'supplier'      => $request->supplier,
                'note'          => $request->note,
                'created_by'    => (string) ($request->user('admin')?->id ?? $request->user('staff')?->id),
                'staff_id'      => $request->user('staff')?->id,
            ]);

            foreach (collect($request->items)->sortBy('ingredient_id') as $item) {
                $ingredient = Ingredient::findOrFail($item['ingredient_id']);
                $unit       = Unit::findOrFail($item['unit_id']);

                // Normalize to Base Truth
                $baseQty = $unit->toBase($item['quantity']);
                $unitPrice = $item['total_price'] / $item['quantity'];

                StockInItem::create([
                    'stock_in_id'   => $stockIn->id,
                    'ingredient_id' => $ingredient->id,
                    'unit_id'       => $unit->id,
                    'quantity'      => $item['quantity'],
                    'unit_price'    => $unitPrice,
                    'total_price'   => $item['total_price'],
                    'base_quantity' => $baseQty,
                ]);

                $totalSpent += $item['total_price'];

                $inventory = Inventory::lockForUpdate()->firstOrCreate(
                    ['ingredient_id' => $ingredient->id],
                    ['quantity' => 0, 'average_cost' => 0]
                );

                // Weighted Average Cost Calculation
                $newUnitCost = $item['total_price'] / $baseQty;
                $existingQty  = $inventory->quantity;
                $existingCost = $inventory->average_cost;

                $totalQty = $existingQty + $baseQty;

                $weightedCost = $totalQty > 0
                    ? (($existingQty * $existingCost) + ($baseQty * $newUnitCost)) / $totalQty
                    : $newUnitCost;

                $inventory->update([
                    'quantity'     => $totalQty,
                    'average_cost' => $weightedCost,
                ]);
            }

            DB::commit();
            alert()->success('Success', 'Stock added successfully');

            // 1. Notify Admins of the new purchase in a single envelope
            $this->notifyPurchase($stockIn, $totalSpent);

            // 2. Perform low stock check across all ingredients
            $this->checkLowStock();

            return back();

        } catch (\Throwable $e) {
            DB::rollBack();
            UserFacingError::log($e, 'Stock-in transaction failed');
            alert()->error('Stock Not Added', 'We could not record this stock-in. No inventory change has been confirmed. Please try again.');
            return back();
        }
    }

    /**
     * Send email notification for a completed Stock In purchase via single SMTP envelope
     */
    private function notifyPurchase($stockIn, $totalSpent) {
        try {
            $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (empty($adminEmails)) return;

            $mailable = new StockInRecorded($stockIn, $totalSpent, Auth::user());
            $primary = array_shift($adminEmails);

            $mail = Mail::to($primary);
            if (!empty($adminEmails)) {
                $mail->bcc($adminEmails);
            }
            $mail->send($mailable);
        } catch (\Throwable $e) {
            Log::error("Stock In Mail notification failed: " . $e->getMessage());
        }
    }

    /**
     * Scan inventory for items below reorder levels via single SMTP envelope
     */
    private function checkLowStock() {
        try {
            $lowStockItems = Inventory::with(['ingredient.baseUnit'])
                ->get()
                ->filter(function($inventory) {
                    $ingredient = $inventory->ingredient;
                    if (!$ingredient) return false;

                    return $inventory->quantity <= $ingredient->effective_reorder_level;
                });

            if ($lowStockItems->isNotEmpty()) {
                $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
                if (empty($adminEmails)) return;

                $mailable = new LowStockAlert($lowStockItems);
                $primary = array_shift($adminEmails);

                $mail = Mail::to($primary);
                if (!empty($adminEmails)) {
                    $mail->bcc($adminEmails);
                }
                $mail->send($mailable);
            }
        } catch (\Throwable $e) {
            Log::error("Low Stock Check Error: " . $e->getMessage());
        }
    }
}
