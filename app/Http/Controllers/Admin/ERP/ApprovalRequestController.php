<?php

namespace App\Http\Controllers\Admin\ERP;

use App\Http\Controllers\Controller;
use App\Exceptions\UserFacingException;
use App\Mail\POS\SaleVoided;
use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Sale;
use App\Services\Audit\AuditLogger;
use App\Services\Sales\SaleVoidService;
use App\Support\UserFacingError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ApprovalRequestController extends Controller
{
    public function index(Request $request)
    {
        $this->expireOutstandingRequests();

        $selectedStatus = $request->input('status', 'all');
        if (!in_array($selectedStatus, ['all', 'pending', 'approved', 'rejected', 'expired'], true)) {
            $selectedStatus = 'all';
        }

        $requests = ApprovalRequest::with(['requester', 'decidedBy'])
            ->when($selectedStatus !== 'all', fn ($query) => $query->where('status', $selectedStatus))
            ->latest('id')
            ->get();

        $counts = ApprovalRequest::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.erp.approvals.index', [
            'requests' => $requests,
            'selectedStatus' => $selectedStatus,
            'pendingCount' => (int) ($counts['pending'] ?? 0),
            'approvedCount' => (int) ($counts['approved'] ?? 0),
            'rejectedCount' => (int) ($counts['rejected'] ?? 0),
            'expiredCount' => (int) ($counts['expired'] ?? 0),
        ]);
    }

    public function approve(Request $request, ApprovalRequest $approvalRequest, SaleVoidService $sales)
    {
        $request->validate([
            'decision_note' => 'required|string|max:500',
        ]);

        try {
            $approval = DB::transaction(function () use ($approvalRequest, $request, $sales) {
                $approval = ApprovalRequest::with('requester')->lockForUpdate()->findOrFail($approvalRequest->id);

                if (!$approval->isPending()) {
                    throw new UserFacingException('This approval request is already closed and cannot be changed.');
                }

                $payloadUpdates = [];
                if ($approval->action === 'sales.void') {
                    $sale = Sale::withTrashed()->findOrFail($approval->payload['sale_id'] ?? 0);
                    $payloadUpdates = [
                        'reference_no' => $sale->reference_no,
                        'amount' => (float) $sale->payable_amount,
                    ];
                    $sales->void($sale->id);
                } elseif ($approval->action === 'inventory.product.clear') {
                    $product = Product::lockForUpdate()->findOrFail($approval->payload['item_id'] ?? 0);
                    $previousQuantity = (float) $product->stock_on_hand;
                    if ($previousQuantity <= 0) {
                        throw new UserFacingException("No stock was cleared because {$product->name} is already at zero.");
                    }
                    $product->update(['stock_on_hand' => 0]);
                    $payloadUpdates = [
                        'item_name' => $product->name,
                        'previous_quantity' => $previousQuantity,
                        'unit' => $product->salesUnitFor($previousQuantity),
                    ];
                } elseif ($approval->action === 'inventory.ingredient.clear') {
                    $ingredient = Ingredient::with('baseUnit')->findOrFail($approval->payload['item_id'] ?? 0);
                    $inventory = Inventory::where('ingredient_id', $ingredient->id)->lockForUpdate()->first();
                    $previousQuantity = (float) ($inventory?->quantity ?? 0);
                    if (!$inventory || $previousQuantity <= 0) {
                        throw new UserFacingException("No stock was cleared because {$ingredient->name} is already at zero.");
                    }
                    $inventory->update(['quantity' => 0]);
                    $payloadUpdates = [
                        'item_name' => $ingredient->name,
                        'previous_quantity' => $previousQuantity,
                        'unit' => $ingredient->baseUnit?->symbol ?: 'base units',
                    ];
                } else {
                    throw new UserFacingException('This approval action is no longer available.');
                }

                $approval->update([
                    'status' => 'approved',
                    'decided_by_admin_id' => $request->user('admin')->id,
                    'decided_at' => now(),
                    'decision_note' => $request->input('decision_note'),
                    'executed_at' => now(),
                    'payload' => array_merge($approval->payload ?? [], $payloadUpdates),
                ]);

                return $approval->fresh(['requester', 'decidedBy']);
            });

            if ($approval->action === 'sales.void') {
                $this->notifyVoid($approval);
            }
            AuditLogger::log('Approvals', 'Approved Staff ' . $approval->actionLabel() . ' Request', null, [
                'approval_request_uuid' => $approval->uuid,
                'target' => $approval->targetLabel(),
                'requested_by' => $approval->requester?->email,
            ], $request);

            $successMessage = $approval->action === 'sales.void'
                ? 'The sale was voided, stock was restored, and the action was audited.'
                : 'The stock was cleared only after your approval, and the action was audited.';
            alert()->success('Request Approved', $successMessage)->persistent('Close');
        } catch (UserFacingException $exception) {
            UserFacingError::log($exception, 'Approval could not be applied', ['approval_request_id' => $approvalRequest->id]);
            alert()->info('Approval Not Applied', $exception->getMessage())->persistent('Close');
        } catch (\Throwable $exception) {
            UserFacingError::log($exception, 'Approval failed unexpectedly', ['approval_request_id' => $approvalRequest->id]);
            alert()->error('Approval Not Applied', 'We could not apply this approval. No change has been confirmed. Please try again.')->persistent('Close');
        }

        return back();
    }

    public function reject(Request $request, ApprovalRequest $approvalRequest)
    {
        $request->validate([
            'decision_note' => 'nullable|string|max:500',
        ]);

        try {
            $approval = DB::transaction(function () use ($approvalRequest, $request) {
                $approval = ApprovalRequest::lockForUpdate()->findOrFail($approvalRequest->id);

                if (!$approval->isPending()) {
                    throw new UserFacingException('This approval request is already closed and cannot be changed.');
                }

                $approval->update([
                    'status' => 'rejected',
                    'decided_by_admin_id' => $request->user('admin')->id,
                    'decided_at' => now(),
                    'decision_note' => $request->input('decision_note'),
                ]);

                return $approval;
            });
        } catch (UserFacingException $exception) {
            UserFacingError::log($exception, 'Approval rejection could not be applied', ['approval_request_id' => $approvalRequest->id]);
            alert()->info('Request Closed', $exception->getMessage())->persistent('Close');
            return back();
        } catch (\Throwable $exception) {
            UserFacingError::log($exception, 'Approval rejection failed unexpectedly', ['approval_request_id' => $approvalRequest->id]);
            alert()->error('Request Not Updated', 'We could not close this request. No change has been confirmed. Please try again.')->persistent('Close');
            return back();
        }

        AuditLogger::log('Approvals', 'Rejected Staff Approval Request', null, [
            'approval_request_uuid' => $approval->uuid,
            'action' => $approval->action,
        ], $request);

        alert()->success('Request Rejected', 'The staff request has been closed without making a change.')->persistent('Close');
        return back();
    }

    private function notifyVoid(ApprovalRequest $approval): void
    {
        try {
            $emails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (empty($emails)) {
                return;
            }

            $primary = array_shift($emails);
            $mail = Mail::mailer('admin')->to($primary);
            if (!empty($emails)) {
                $mail->bcc($emails);
            }
            $mail->send(new SaleVoided(
                $approval->payload['reference_no'] ?? 'Unknown',
                $approval->payload['amount'] ?? 0,
                $approval->requester,
                $approval->reason
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function expireOutstandingRequests(): void
    {
        ApprovalRequest::where('status', 'pending')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);
    }
}
