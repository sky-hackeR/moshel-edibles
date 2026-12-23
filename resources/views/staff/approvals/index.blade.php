@extends('staff.layout.dashboard')

@section('content')
<div class="row">
    <div class="col-12">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between mb-3">
            <div>
                <h4 class="mb-sm-0 font-size-18 fw-bold"><i class="bx bx-shield-quarter me-1 text-primary"></i> My Approval Requests</h4>
                <p class="text-muted font-size-12 mb-0">Sensitive actions remain pending until an administrator approves or rejects them.</p>
            </div>
            <div class="page-title-right">
                @if($canRequestStockClear && ($clearableProducts->isNotEmpty() || $clearableIngredients->isNotEmpty()))
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 shadow-sm font-size-12 me-1" data-bs-toggle="modal" data-bs-target="#stockClearRequestModal">
                        <i class="bx bx-shield-x me-1"></i> Request Stock Clear
                    </button>
                @endif
                <a href="{{ url('/staff/salesHistory') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 shadow-sm font-size-12">
                    <i class="bx bx-receipt me-1"></i> Sales History
                </a>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card label="Awaiting Admin Review" :value="$pendingCount" color="warning" border-color="#f59e0b" icon="bx bx-time-five" subtitle="Open requests" subicon="bx bx-shield-quarter" subcolor="text-warning" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card label="Requests Submitted" :value="$totalCount" color="primary" border-color="#2563eb" icon="bx bx-send" subtitle="Your recorded requests" subicon="bx bx-list-check" subcolor="text-primary" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card label="Approved" :value="$approvedCount" color="success" border-color="#10b981" icon="bx bx-check-circle" subtitle="Actions completed" subicon="bx bx-check-double" subcolor="text-success" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card label="Closed / Expired" :value="$rejectedCount + $expiredCount" color="secondary" border-color="#64748b" icon="bx bx-history" subtitle="No change was made" subicon="bx bx-x-circle" subcolor="text-muted" />
    </div>
</div>

<div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
    <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h5 class="card-title mb-0 fw-bold text-dark"><i class="bx bx-history me-1 text-primary"></i> Request History</h5>
            <small class="text-muted">You can track the outcome and administrator note for every sensitive action you submit.</small>
        </div>
        <div class="btn-group btn-group-sm" role="group" aria-label="Filter your approval requests">
            @foreach(['all' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'expired' => 'Expired'] as $statusValue => $statusLabel)
                <a href="{{ route('approval-requests.index', ['status' => $statusValue]) }}" class="btn {{ $selectedStatus === $statusValue ? 'btn-primary' : 'btn-light border' }}">{{ $statusLabel }}</a>
            @endforeach
        </div>
    </div>
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="datatable-buttons" class="table table-hover align-middle dt-responsive nowrap w-100 font-size-13 mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Action &amp; Target</th>
                        <th>Reason</th>
                        <th>Submitted</th>
                        <th>Status</th>
                        <th>Administrator Decision</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $approval)
                        @php
                            $expired = $approval->isExpired();
                            $status = $expired ? 'expired' : $approval->status;
                            $statusColor = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'expired' => 'secondary'][$status] ?? 'secondary';
                        @endphp
                        <tr>
                            <td>
                                <span class="fw-bold text-dark d-block">{{ $approval->actionLabel() }}</span>
                                @if($approval->targetLabel())
                                    <small class="font-monospace text-muted d-block">{{ $approval->targetLabel() }}</small>
                                @endif
                                @if(isset($approval->payload['amount']))
                                    <small class="text-muted">₦{{ number_format((float) $approval->payload['amount'], 2) }}</small>
                                @endif
                                @if(isset($approval->payload['previous_quantity']))
                                    <small class="text-danger d-block">Clear {{ number_format((float) $approval->payload['previous_quantity'], 3) }} {{ $approval->payload['unit'] ?? 'units' }}</small>
                                @endif
                            </td>
                            <td class="text-wrap" style="min-width: 220px;">{{ $approval->reason }}</td>
                            <td>
                                <span class="text-dark">{{ $approval->created_at->format('d M, Y h:i A') }}</span>
                                <small class="text-muted d-block">{{ $expired ? 'Expired' : 'Expires' }} {{ $approval->expires_at->format('d M, h:i A') }}</small>
                            </td>
                            <td>
                                <span class="badge bg-soft-{{ $statusColor }} text-{{ $statusColor }} px-2 py-1 fw-bold">{{ ucfirst($status) }}</span>
                            </td>
                            <td>
                                @if($approval->decidedBy)
                                    <span class="text-dark d-block">{{ $approval->decidedBy->name }}</span>
                                    <small class="text-muted">{{ $approval->decision_note ?: 'No note recorded.' }}</small>
                                    @if($approval->executed_at)
                                        <small class="d-block text-success mt-1"><i class="bx bx-check-double me-1"></i>Executed {{ $approval->executed_at->format('d M, h:i A') }}</small>
                                    @endif
                                @elseif($expired)
                                    <small class="text-muted">No decision before expiry.</small>
                                @else
                                    <small class="text-muted">Awaiting administrator decision.</small>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="bx bx-shield-quarter font-size-24 d-block mb-1"></i>
                                No approval requests have been submitted.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($canRequestStockClear)
<div class="modal fade" id="stockClearRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('approval-requests.stock-clear') }}" class="w-100">
            @csrf
            <div class="modal-content border-0 shadow" style="border-radius: 14px; overflow: hidden;">
                <div class="modal-header text-white border-0 px-4 py-3 bg-danger">
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0"><i class="bx bx-shield-x me-1"></i> Request a Stock Clear</h5>
                        <small class="text-white-50">An administrator must approve before any quantity is set to zero.</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-soft-warning border-warning font-size-12">
                        <i class="bx bx-error-circle me-1"></i> This request applies to one item only. Emergency full-catalog resets are never delegated to staff.
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold font-size-12">Stock Type</label>
                        <select name="item_type" id="stockClearType" class="form-select" required>
                            @if($clearableProducts->isNotEmpty())<option value="product">Finished Product</option>@endif
                            @if($clearableIngredients->isNotEmpty())<option value="ingredient">Raw Ingredient</option>@endif
                        </select>
                    </div>
                    <div class="mb-3" id="stockClearProducts">
                        <label class="form-label fw-semibold font-size-12">Product to Clear</label>
                        <select name="product_item_id" class="form-select">
                            <option value="">Select a product...</option>
                            @foreach($clearableProducts as $product)
                                <option value="{{ $product->id }}">{{ $product->name }} — {{ number_format((float) $product->stock_on_hand, 3) }} {{ $product->salesUnitFor($product->stock_on_hand) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3 d-none" id="stockClearIngredients">
                        <label class="form-label fw-semibold font-size-12">Ingredient to Clear</label>
                        <select name="ingredient_item_id" class="form-select">
                            <option value="">Select a raw ingredient...</option>
                            @foreach($clearableIngredients as $ingredient)
                                <option value="{{ $ingredient->id }}">{{ $ingredient->name }} — {{ number_format((float) $ingredient->inventory?->quantity, 3) }} {{ $ingredient->baseUnit?->symbol ?? 'units' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input type="hidden" name="item_id" id="stockClearItemId">
                    <div class="mb-3">
                        <label class="form-label fw-semibold font-size-12">Reason for Administrator Review</label>
                        <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Explain the reconciliation, spoilage, or operational reason..."></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="confirm_request" value="1" id="confirmStockClearRequest" required>
                        <label class="form-check-label font-size-12" for="confirmStockClearRequest">I understand no stock will be changed unless an administrator approves this request.</label>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 px-4 py-3">
                    <button type="button" class="btn btn-light border rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4"><i class="bx bx-send me-1"></i> Send for Approval</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const type = document.getElementById('stockClearType');
    if (!type) return;
    const products = document.getElementById('stockClearProducts');
    const ingredients = document.getElementById('stockClearIngredients');
    const productSelect = products.querySelector('select');
    const ingredientSelect = ingredients.querySelector('select');
    const itemId = document.getElementById('stockClearItemId');

    function syncStockClearItem() {
        const isProduct = type.value === 'product';
        products.classList.toggle('d-none', !isProduct);
        ingredients.classList.toggle('d-none', isProduct);
        itemId.value = isProduct ? productSelect.value : ingredientSelect.value;
    }

    type.addEventListener('change', syncStockClearItem);
    productSelect.addEventListener('change', syncStockClearItem);
    ingredientSelect.addEventListener('change', syncStockClearItem);
    syncStockClearItem();
});
</script>
@endsection
