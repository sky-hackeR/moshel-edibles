@extends('staff.layout.dashboard')

@section('content')
<div class="row justify-content-center" style="min-height: 62vh; align-items: center;">
    <div class="col-lg-8 col-xl-7">
        <div class="card border-0 shadow-sm mb-0" style="border-radius: 14px; overflow: hidden;">
            <div class="card-body p-4 p-md-5 text-center">
                <div class="avatar-lg mx-auto mb-3">
                    <span class="avatar-title rounded-circle bg-danger-subtle text-danger font-size-32">
                        <i class="bx bx-shield-x"></i>
                    </span>
                </div>

                <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3 py-1 mb-3">403 · Access Restricted</span>
                <h4 class="fw-bold text-dark mb-2">This workspace is not assigned to you</h4>
                <p class="text-muted mb-4 mx-auto" style="max-width: 520px;">
                    Your account does not currently have access to this action. No record was changed. Ask an administrator to update your role or grant the specific capability you need.
                </p>

                @if($staff)
                    <div class="border rounded-3 bg-light text-start p-3 mb-4">
                        <div class="d-flex align-items-start gap-2">
                            <i class="bx bx-user-check text-primary font-size-20 mt-1"></i>
                            <div>
                                <span class="d-block fw-semibold text-dark">Signed in as {{ $staff->name }}</span>
                                <small class="text-muted">Your menu and dashboard update automatically when an administrator changes your access.</small>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="d-flex flex-wrap justify-content-center gap-2">
                    @if($staff && $staff->hasPermission('dashboard.view'))
                        <a href="{{ url('/staff/home') }}" class="btn btn-primary rounded-pill px-4">
                            <i class="bx bx-home-alt me-1"></i> Return to Dashboard
                        </a>
                    @endif
                    @if($staff && $staff->hasPermission('profile.manage'))
                        <a href="{{ url('/staff/profile') }}" class="btn btn-outline-secondary rounded-pill px-4">
                            <i class="bx bx-user me-1"></i> View My Account
                        </a>
                    @endif
                    <button type="button" class="btn btn-light rounded-pill px-4" onclick="window.history.back()">
                        <i class="bx bx-left-arrow-alt me-1"></i> Go Back
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
