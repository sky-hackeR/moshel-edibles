@extends('admin.layout.dashboard')

@section('content')
<div class="row">
    <div class="col-12">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between mb-3">
            <div>
                <h4 class="mb-sm-0 font-size-18 fw-bold"><i class="bx bx-check-shield me-1 text-primary"></i> Staff Approval Queue</h4>
                <p class="text-muted font-size-12 mb-0">Review sensitive staff requests. The first administrator decision closes each request and is written to the audit trail.</p>
            </div>
            <ol class="breadcrumb m-0 d-none d-md-flex"><li class="breadcrumb-item active">Staff Approvals</li></ol>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card label="Awaiting Decision" :value="$pendingCount" color="warning" border-color="#f59e0b" icon="bx bx-time-five" subtitle="Requires an Admin" subicon="bx bx-shield-quarter" subcolor="text-warning" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card label="Approved Requests" :value="$approvedCount" color="success" border-color="#10b981" icon="bx bx-check-circle" subtitle="Executed actions" subicon="bx bx-check-double" subcolor="text-success" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card label="Rejected Requests" :value="$rejectedCount" color="danger" border-color="#dc2626" icon="bx bx-x-circle" subtitle="No action executed" subicon="bx bx-shield-x" subcolor="text-danger" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card label="Expired Requests" :value="$expiredCount" color="secondary" border-color="#64748b" icon="bx bx-time" subtitle="Closed without a decision" subicon="bx bx-history" subcolor="text-muted" />
    </div>
</div>

<div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
    <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h5 class="card-title mb-0 fw-bold text-dark"><i class="bx bx-list-check me-1 text-primary"></i> Approval Request Register</h5>
            <small class="text-muted">A request is locked once a decision is recorded. Rejections require a note for the requester.</small>
        </div>
        <div class="btn-group btn-group-sm" role="group" aria-label="Filter approval requests">
            @foreach(['all' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'expired' => 'Expired'] as $statusValue => $statusLabel)
                <a href="{{ route('admin.approval-requests.index', ['status' => $statusValue]) }}" class="btn {{ $selectedStatus === $statusValue ? 'btn-primary' : 'btn-light border' }}">{{ $statusLabel }}</a>
            @endforeach
        </div>
    </div>
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="datatable-buttons" class="table table-hover align-middle dt-responsive nowrap w-100 font-size-13 mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Requested By</th>
                        <th>Action &amp; Target</th>
                        <th>Reason</th>
                        <th>Submitted / Expiry</th>
                        <th>Status</th>
                        <th class="text-center">Review</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $approval)
                        @php
                            $expired = $approval->isExpired();
                            $status = $expired ? 'expired' : $approval->status;
                            $statusColor = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'expired' => 'secondary'][$status] ?? 'secondary';
                            $actionLabel = $approval->actionLabel();
                        @endphp
                        <tr>
                            <td>
                                <span class="fw-bold text-dark d-block">{{ $approval->requester?->name ?? 'Removed staff account' }}</span>
                                <small class="text-muted">{{ $approval->requester?->email }}</small>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark">{{ $actionLabel }}</span>
                                @if($approval->targetLabel())
                                    <small class="d-block font-monospace text-muted">{{ $approval->targetLabel() }}</small>
                                @endif
                                @if(isset($approval->payload['amount']))
                                    <small class="d-block text-muted">₦{{ number_format((float) $approval->payload['amount'], 2) }}</small>
                                @endif
                                @if(isset($approval->payload['previous_quantity']))
                                    <small class="d-block text-danger">Clear {{ number_format((float) $approval->payload['previous_quantity'], 3) }} {{ $approval->payload['unit'] ?? 'units' }}</small>
                                @endif
                            </td>
                            <td class="text-wrap" style="min-width: 220px;">{{ $approval->reason }}</td>
                            <td>
                                <span class="text-dark">{{ $approval->created_at->format('d M, Y h:i A') }}</span>
                                <small class="text-muted d-block">{{ $expired ? 'Expired' : 'Expires' }} {{ $approval->expires_at->format('d M, h:i A') }}</small>
                            </td>
                            <td>
                                <span class="badge bg-soft-{{ $statusColor }} text-{{ $statusColor }} px-2 py-1 fw-bold">{{ ucfirst($status) }}</span>
                                @if($approval->decidedBy)
                                    <small class="d-block text-muted mt-1">{{ $approval->decidedBy->name }}</small>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($approval->isPending())
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-success rounded-pill px-2 font-size-11" data-decision="approve" data-uuid="{{ $approval->uuid }}" data-action="{{ $actionLabel }}" data-requester="{{ $approval->requester?->name ?? 'Staff member' }}" data-reason="{{ $approval->reason }}" onclick="openApprovalDecision(this)">
                                            <i class="bx bx-check me-1"></i>Approve
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 font-size-11" data-decision="reject" data-uuid="{{ $approval->uuid }}" data-action="{{ $actionLabel }}" data-requester="{{ $approval->requester?->name ?? 'Staff member' }}" data-reason="{{ $approval->reason }}" onclick="openApprovalDecision(this)">
                                            <i class="bx bx-x me-1"></i>Reject
                                        </button>
                                    </div>
                                @elseif($approval->decision_note)
                                    <small class="text-muted text-wrap d-inline-block" style="max-width: 160px;">{{ $approval->decision_note }}</small>
                                @else
                                    <small class="text-muted">No further action</small>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <i class="bx bx-check-shield font-size-24 d-block mb-1"></i>
                                No staff approval requests have been submitted.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="approvalDecisionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="approvalDecisionForm" method="POST" class="w-100">
            @csrf
            <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                <div id="approvalDecisionHeader" class="modal-header text-white border-0 px-4 py-3 bg-primary">
                    <div class="d-flex align-items-center gap-2">
                        <i id="approvalDecisionIcon" class="bx bx-check-shield font-size-22"></i>
                        <h5 id="approvalDecisionTitle" class="modal-title text-white fw-bold mb-0">Review Staff Request</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="p-3 bg-light border rounded-3 mb-3">
                        <span id="approvalDecisionAction" class="fw-bold text-dark d-block"></span>
                        <small id="approvalDecisionRequester" class="text-muted d-block"></small>
                        <small id="approvalDecisionReason" class="text-muted d-block mt-2"></small>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted text-uppercase">Decision Note <span id="approvalDecisionNoteHint" class="text-muted fw-normal">(optional for approval)</span></label>
                        <textarea id="approvalDecisionNote" name="decision_note" class="form-control" rows="3" maxlength="500" placeholder="Record the decision context for the staff member and audit review..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3 bg-light">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                    <button id="approvalDecisionSubmit" type="submit" class="btn btn-primary px-4 fw-bold">Confirm Decision</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    function openApprovalDecision(button) {
        const decision = button.dataset.decision;
        const uuid = button.dataset.uuid;
        const action = button.dataset.action;
        const requester = button.dataset.requester;
        const reason = button.dataset.reason;
        const form = document.getElementById('approvalDecisionForm');
        const approveUrl = @json(route('admin.approval-requests.approve', ['approvalRequest' => '__REQUEST__']));
        const rejectUrl = @json(route('admin.approval-requests.reject', ['approvalRequest' => '__REQUEST__']));
        const isApproval = decision === 'approve';

        form.action = (isApproval ? approveUrl : rejectUrl).replace('__REQUEST__', uuid);
        document.getElementById('approvalDecisionHeader').className = 'modal-header text-white border-0 px-4 py-3 ' + (isApproval ? 'bg-success' : 'bg-danger');
        document.getElementById('approvalDecisionIcon').className = 'bx ' + (isApproval ? 'bx-check-circle' : 'bx-x-circle') + ' font-size-22';
        document.getElementById('approvalDecisionTitle').innerText = isApproval ? 'Approve Staff Request' : 'Reject Staff Request';
        document.getElementById('approvalDecisionAction').innerText = action;
        document.getElementById('approvalDecisionRequester').innerText = 'Requested by ' + requester;
        document.getElementById('approvalDecisionReason').innerText = 'Reason: ' + reason;
        const submit = document.getElementById('approvalDecisionSubmit');
        submit.className = 'btn px-4 fw-bold ' + (isApproval ? 'btn-success' : 'btn-danger');
        submit.innerText = isApproval ? 'Approve & Execute' : 'Reject Request';
        const note = document.getElementById('approvalDecisionNote');
        note.required = !isApproval;
        document.getElementById('approvalDecisionNoteHint').innerText = isApproval ? '(optional for approval)' : '(required for rejection)';
        new bootstrap.Modal(document.getElementById('approvalDecisionModal')).show();
    }
</script>
@endsection
