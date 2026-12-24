<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Exceptions\UserFacingException;
use App\Mail\Admin\StaffApprovalRequested;
use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Sale;
use App\Services\Audit\AuditLogger;
use App\Support\UserFacingError;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class ApprovalRequestController extends Controller
{
    public function index(Request $request)
    {
        $staff = $request->user('staff');

        ApprovalRequest::where('requester_staff_id', $staff->id)
            ->where('status', 'pending')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $selectedStatus = $request->input('status', 'all');
        if (!in_array($selectedStatus, ['all', 'pending', 'approved', 'rejected', 'expired'], true)) {
            $selectedStatus = 'all';
        }

        $requests = ApprovalRequest::with('decidedBy')
            ->where('requester_staff_id', $staff->id)
            ->when($selectedStatus !== 'all', fn ($query) => $query->where('status', $selectedStatus))
            ->latest('id')
            ->get();

        $allRequests = ApprovalRequest::where('requester_staff_id', $staff->id)->get(['status']);

        $canRequestStockClear = $staff->hasPermission('inventory.stock-clear.request');
        $clearableProducts = $canRequestStockClear
            ? Product::where('stock_on_hand', '>', 0)->orderBy('name')->get(['id', 'name', 'sales_unit', 'stock_on_hand'])
            : collect();
        $clearableIngredients = $canRequestStockClear
            ? Ingredient::with(['baseUnit', 'inventory'])
                ->whereHas('inventory', fn ($query) => $query->where('quantity', '>', 0))
                ->orderBy('name')
                ->get()
            : collect();

        return view('staff.approvals.index', [
            'requests' => $requests,
            'selectedStatus' => $selectedStatus,
            'totalCount' => $allRequests->count(),
            'pendingCount' => $allRequests->where('status', 'pending')->count(),
            'approvedCount' => $allRequests->where('status', 'approved')->count(),
            'rejectedCount' => $allRequests->where('status', 'rejected')->count(),
            'expiredCount' => $allRequests->where('status', 'expired')->count(),
            'canRequestStockClear' => $canRequestStockClear,
            'clearableProducts' => $clearableProducts,
            'clearableIngredients' => $clearableIngredients,
        ]);
    }

    public function requestSaleVoid(Request $request)
    {
        $staff = $request->user('staff');
        $validator = Validator::make($request->all(), [
            'sale_id' => 'required|exists:sales,id',
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            alert()->error('Request Not Sent', $validator->errors()->first())->persistent('Close');
            return back()->withInput();
        }

        $saleQuery = Sale::withTrashed()
            ->where('id', $request->sale_id)
            ->where('user_type', 'staff');

        if (!$staff->hasAnyPermission(['sales.view.team', 'sales.view.all'])) {
            $saleQuery->where('user_id', $staff->id);
        }

        $sale = $saleQuery->first();
        if (!$sale || $sale->trashed() || $sale->voided_at) {
            alert()->error('Request Not Sent', 'Only active in-store sales in your authorised scope can be submitted for void approval.')->persistent('Close');
            return back();
        }

        $dedupeKey = 'sale-' . $sale->id;

        try {
            $approval = DB::transaction(function () use ($staff, $sale, $request, $dedupeKey) {
                $pending = ApprovalRequest::where('action', 'sales.void')
                    ->where('status', 'pending')
                    ->where('dedupe_key', $dedupeKey)
                    ->lockForUpdate()
                    ->get();

                $activeRequest = $pending->first(fn ($pendingRequest) => $pendingRequest->isPending());
                if ($activeRequest) {
                    return null;
                }

                if ($pending->isNotEmpty()) {
                    ApprovalRequest::whereIn('id', $pending->pluck('id'))
                        ->update(['status' => 'expired']);
                }

                return ApprovalRequest::create([
                    'requester_staff_id' => $staff->id,
                    'action' => 'sales.void',
                    'dedupe_key' => $dedupeKey,
                    'payload' => [
                        'sale_id' => $sale->id,
                        'reference_no' => $sale->reference_no,
                        'amount' => (float) $sale->payable_amount,
                    ],
                    'reason' => $request->reason,
                    'expires_at' => now()->addMinutes(30),
                ]);
            });
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                alert()->info('Already Awaiting Approval', 'A void request for this sale is already awaiting an administrator decision.')->persistent('Close');
                return back();
            }

            UserFacingError::log($exception, 'Staff sale-void approval request failed', ['staff_id' => $staff->id, 'sale_id' => $sale->id]);
            alert()->error('Request Not Sent', 'We could not send this request. The sale was not changed. Please try again.')->persistent('Close');
            return back()->withInput();
        } catch (\Throwable $exception) {
            UserFacingError::log($exception, 'Staff sale-void approval request failed unexpectedly', ['staff_id' => $staff->id, 'sale_id' => $sale->id]);
            alert()->error('Request Not Sent', 'We could not send this request. The sale was not changed. Please try again.')->persistent('Close');
            return back()->withInput();
        }

        if (!$approval) {
            alert()->info('Already Awaiting Approval', 'A void request for this sale is already awaiting an administrator decision.')->persistent('Close');
            return back();
        }

        AuditLogger::log('Approvals', 'Requested Sale Void Approval', null, [
            'approval_request_uuid' => $approval->uuid,
            'sale_reference' => $sale->reference_no,
            'reason' => $approval->reason,
        ], $request);

        $this->notifyAdmins($approval);

        alert()->success('Approval Requested', 'All administrators have been notified. The request expires in 30 minutes.')->persistent('Close');
        return back();
    }

    public function requestStockClear(Request $request)
    {
        $staff = $request->user('staff');
        $validator = Validator::make($request->all(), [
            'item_type' => 'required|in:product,ingredient',
            'item_id' => 'required|integer',
            'reason' => 'required|string|max:500',
            'confirm_request' => 'required|accepted',
        ], [
            'confirm_request.accepted' => 'Confirm that you are requesting an administrator review before submitting.',
        ]);

        if ($validator->fails()) {
            alert()->error('Request Not Sent', $validator->errors()->first())->persistent('Close');
            return back()->withInput();
        }

        $itemType = $request->input('item_type');
        $unavailableMessage = null;
        try {
            $approval = DB::transaction(function () use ($staff, $request, $itemType, &$unavailableMessage) {
                $itemId = (int) $request->input('item_id');
                if ($itemType === 'product') {
                    $product = Product::lockForUpdate()->findOrFail($itemId);
                    $quantity = (float) $product->stock_on_hand;
                    $unit = $product->salesUnitFor($quantity);
                    $action = 'inventory.product.clear';
                    $itemName = $product->name;
                } else {
                    $ingredient = Ingredient::with('baseUnit')->findOrFail($itemId);
                    $inventory = Inventory::where('ingredient_id', $ingredient->id)->lockForUpdate()->first();
                    $quantity = (float) ($inventory?->quantity ?? 0);
                    $unit = $ingredient->baseUnit?->symbol ?: 'base units';
                    $action = 'inventory.ingredient.clear';
                    $itemName = $ingredient->name;
                }

                if ($quantity <= 0) {
                    $unavailableMessage = "{$itemName} no longer has stock available to clear.";
                    throw new UserFacingException('The selected item is no longer available for stock clearing.');
                }

                $dedupeKey = "{$itemType}-{$itemId}";
                $pending = ApprovalRequest::where('action', $action)
                    ->where('status', 'pending')
                    ->where('dedupe_key', $dedupeKey)
                    ->lockForUpdate()
                    ->get();

                if ($pending->first(fn ($pendingRequest) => $pendingRequest->isPending())) {
                    return null;
                }

                if ($pending->isNotEmpty()) {
                    ApprovalRequest::whereIn('id', $pending->pluck('id'))->update(['status' => 'expired']);
                }

                return ApprovalRequest::create([
                    'requester_staff_id' => $staff->id,
                    'action' => $action,
                    'dedupe_key' => $dedupeKey,
                    'payload' => [
                        'item_type' => $itemType,
                        'item_id' => $itemId,
                        'item_name' => $itemName,
                        'previous_quantity' => $quantity,
                        'unit' => $unit,
                    ],
                    'reason' => $request->input('reason'),
                    'expires_at' => now()->addMinutes(30),
                ]);
            });
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                alert()->info('Already Awaiting Approval', 'A stock-clear request for this item is already awaiting an administrator decision.')->persistent('Close');
                return back();
            }

            UserFacingError::log($exception, 'Staff stock-clear approval request failed', ['staff_id' => $staff->id, 'item_type' => $itemType]);
            alert()->error('Request Not Sent', 'We could not send this request. No stock was changed. Please try again.')->persistent('Close');
            return back()->withInput();
        } catch (UserFacingException $exception) {
            UserFacingError::log($exception, 'Staff stock-clear approval request was unavailable', ['staff_id' => $staff->id, 'item_type' => $itemType]);
            alert()->info('Request Not Sent', $unavailableMessage ?? $exception->getMessage())->persistent('Close');
            return back()->withInput();
        } catch (\Throwable $exception) {
            UserFacingError::log($exception, 'Staff stock-clear approval request failed unexpectedly', ['staff_id' => $staff->id, 'item_type' => $itemType]);
            alert()->error('Request Not Sent', 'We could not send this request. No stock was changed. Please try again.')->persistent('Close');
            return back()->withInput();
        }

        if (!$approval) {
            alert()->info('Already Awaiting Approval', 'A stock-clear request for this item is already awaiting an administrator decision.')->persistent('Close');
            return back();
        }

        AuditLogger::log('Approvals', 'Requested Stock Clear Approval', null, [
            'approval_request_uuid' => $approval->uuid,
            'item_name' => $approval->payload['item_name'],
            'previous_quantity' => $approval->payload['previous_quantity'],
            'reason' => $approval->reason,
        ], $request);

        $this->notifyAdmins($approval);
        alert()->success('Approval Requested', 'Administrators have been notified. No stock was changed while this request is pending.')->persistent('Close');
        return back();
    }

    private function notifyAdmins(ApprovalRequest $approval): void
    {
        try {
            $approval->loadMissing('requester');
            $emails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (empty($emails)) {
                return;
            }

            $primary = array_shift($emails);
            $mail = Mail::mailer('admin')->to($primary);
            if (!empty($emails)) {
                $mail->bcc($emails);
            }
            $mail->send(new StaffApprovalRequested($approval));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
