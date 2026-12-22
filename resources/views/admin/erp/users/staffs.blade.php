@extends('admin.layout.dashboard')

@section('content')

@php
    $totalStaff = $staffs->count();
    $newThisMonth = $staffs->where('created_at', '>=', now()->startOfMonth())->count();
@endphp

{{-- PAGE HEADER & ACTION BAR --}}
<div class="row">
    <div class="col-12">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between mb-3">
            <div>
                <h4 class="mb-sm-0 font-size-18 text-primary fw-bold">
                    <i class="bx bx-group me-1 align-middle" style="color: #10b981;"></i> Operational Staff Directory
                </h4>
                <p class="text-muted font-size-12 mb-0">
                    Manage bakery floor operators, cashiers, and production staff credentials.
                </p>
            </div>
            <div class="page-title-right d-flex align-items-center gap-2">
                <a href="{{ route('pos') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-sm font-size-12">
                    <i class="bx bx-calculator me-1 align-middle"></i> Launch POS Terminal
                </a>
                <button class="btn btn-success btn-sm rounded-pill px-3 shadow-sm font-size-12 fw-semibold" data-bs-toggle="modal" data-bs-target="#addStaff">
                    <i class="bx bx-user-plus me-1 align-middle"></i> Add Staff Member
                </button>
                <ol class="breadcrumb m-0 ms-2 d-none d-md-flex">
                    <li class="breadcrumb-item active">Staff</li>
                </ol>
            </div>
        </div>
    </div>
</div>

{{-- EXECUTIVE KPI SUMMARY CARDS --}}
<div class="row g-3 mb-4">
    {{-- Card 1: Total Staff --}}
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card 
            label="Active Staff Members" 
            :value="$totalStaff" 
            color="success" 
            border-color="#10b981" 
            icon="bx bx-group" 
            subtitle="Floor & Sales Operations" 
            subicon="bx bx-check-circle" 
            subcolor="text-success" />
    </div>

    {{-- Card 2: New This Month --}}
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card 
            label="New Onboarding" 
            :value="$newThisMonth" 
            color="purple" 
            border-color="#581a62" 
            icon="bx bx-user-plus" 
            :subtitle="now()->format('F Y') . ' Cohort'" 
            subicon="bx bx-calendar" 
            subcolor="text-purple" />
    </div>

    {{-- Card 3: Scope of Authority --}}
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card 
            label="Operational Tier" 
            value="Staff Access" 
            color="info" 
            border-color="#0284c7" 
            icon="bx bx-id-card" 
            subtitle="POS & Production Batches" 
            subicon="bx bx-calculator" 
            subcolor="text-info" />
    </div>

    {{-- Card 4: Security Guardrails --}}
    <div class="col-sm-6 col-xl-3">
        <x-kpi-card 
            label="Security Isolation" 
            value="Restricted ERP" 
            color="warning" 
            border-color="#f59e0b" 
            icon="bx bx-shield-alt" 
            subtitle="No System Deletion Rights" 
            subicon="bx bx-lock-alt" 
            subcolor="text-warning" />
    </div>
</div>

{{-- MAIN STAFF DIRECTORY CARD --}}
<div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
    <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h5 class="card-title mb-0 fw-bold text-dark">
                <i class="bx bx-user-check me-1 text-success"></i> Operational Staff Register
            </h5>
            <small class="text-muted">Staff accounts assigned to bakery production floors, stock tracking, and point of sale stations.</small>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge rounded-pill bg-light text-dark border px-3 py-1 font-size-11">
                {{ $totalStaff }} {{ Str::plural('Staff Member', $totalStaff) }} Enrolled
            </span>
        </div>
    </div>

    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="datatable-buttons" class="table table-hover align-middle dt-responsive nowrap w-100 font-size-13 mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 50px;">S/N</th>
                        <th>Staff Member</th>
                        <th>Email Address</th>
                        <th>Assigned Roles</th>
                        <th>Onboarded Date</th>
                        <th class="text-center" style="width: 130px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($staffs as $staff)
                    @php
                        $initial = strtoupper(substr(trim($staff->name), 0, 1)) ?: 'S';
                    @endphp
                    <tr>
                        <td class="text-center text-muted fw-semibold">{{ $loop->iteration }}</td>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="avatar-sm me-3 flex-shrink-0">
                                    <span class="avatar-title rounded-circle font-size-13 fw-bold shadow-sm" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: #ffffff;">
                                        {{ $initial }}
                                    </span>
                                </div>
                                <div>
                                    <h6 class="font-size-14 mb-0 fw-bold text-dark">{{ $staff->name }}</h6>
                                    <small class="text-muted font-size-11">Bakery Operations Staff</small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="font-monospace text-dark font-size-12">{{ $staff->email }}</span>
                                <button type="button" 
                                        class="btn btn-sm btn-link text-muted p-0" 
                                        onclick="navigator.clipboard.writeText('{{ $staff->email }}'); this.classList.add('text-success'); setTimeout(() => this.classList.remove('text-success'), 1500);" 
                                        title="Copy email address">
                                    <i class="bx bx-copy font-size-14"></i>
                                </button>
                            </div>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                @forelse($staff->roles as $role)
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill font-size-10 px-2 py-0">
                                        <i class="bx bx-shield-quarter me-1"></i>{{ $role->name }}
                                    </span>
                                @empty
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill font-size-10 px-2 py-0">
                                        <i class="bx bx-error-circle me-1"></i>No role assigned
                                    </span>
                                @endforelse
                                @if($staff->directPermissions->isNotEmpty())
                                    <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill font-size-10 px-2 py-0">
                                        <i class="bx bx-key me-1"></i>{{ $staff->directPermissions->count() }} direct grant{{ $staff->directPermissions->count() === 1 ? '' : 's' }}
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td>
                            <div class="d-flex flex-column">
                                <span class="text-dark fw-medium">{{ $staff->created_at->format('d M, Y') }}</span>
                                <small class="text-muted font-size-11">{{ $staff->created_at->diffForHumans() }}</small>
                            </div>
                        </td>
                        <td class="text-center">
                            <div class="d-inline-flex align-items-center gap-1">
                                {{-- View Staff Profile --}}
                                <button type="button" 
                                        class="btn btn-sm btn-outline-info rounded-pill px-2 py-1 font-size-11" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#viewStaff{{ $staff->id }}"
                                        title="View Staff Profile">
                                    <i class="bx bx-user me-1"></i>Profile
                                </button>

                                <button type="button"
                                        class="btn btn-sm btn-outline-primary rounded-pill px-2 py-1 font-size-11"
                                        data-bs-toggle="modal"
                                        data-bs-target="#accessStaff{{ $staff->id }}"
                                        title="Manage staff access">
                                    <i class="bx bx-shield-quarter me-1"></i>Access
                                </button>

                                {{-- Revoke Staff Modal Trigger --}}
                                <button type="button" 
                                        class="btn btn-sm btn-outline-danger rounded-pill px-2 py-1 font-size-11" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#deleteStaff{{ $staff->id }}"
                                        title="Revoke Staff Access">
                                    <i class="bx bx-trash me-1"></i>Revoke
                                </button>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- =========================================================================
     MODALS SECTION (VIEW PROFILE, DELETE CONFIRMATION, ADD STAFF)
========================================================================= --}}

@foreach($staffs as $staff)
    @php
        $nameParts = preg_split('/\s+/', trim($staff->name), -1, PREG_SPLIT_NO_EMPTY);
        $surname = $nameParts[0] ?? null;
        $firstName = $nameParts[1] ?? null;
        $middleName = count($nameParts) > 2 ? implode(' ', array_slice($nameParts, 2)) : null;
        $initial = strtoupper(substr(trim($staff->name), 0, 1)) ?: 'S';
        $staffRoleIds = $staff->roles->pluck('id')->all();
        $staffDirectPermissionIds = $staff->directPermissions->pluck('id')->all();
        $staffPermissionSources = $staff->permissionSources();
    @endphp

    {{-- VIEW STAFF PROFILE MODAL --}}
    <div class="modal fade" id="viewStaff{{ $staff->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow" style="border-radius: 12px; overflow: hidden;">
                {{-- Header Banner --}}
                <div class="modal-header text-white border-0 py-3 px-4" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bx bx-id-card font-size-22"></i>
                        <h5 class="modal-title text-white fw-bold mb-0">Staff Profile Details</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-4">
                    {{-- User Hero Summary --}}
                    <div class="d-flex flex-wrap align-items-center gap-3 p-3 bg-light rounded-3 mb-4 border">
                        <div class="avatar-lg flex-shrink-0">
                            <span class="avatar-title rounded-circle font-size-26 fw-bold shadow-sm" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: #ffffff;">
                                {{ $initial }}
                            </span>
                        </div>
                        <div class="flex-grow-1">
                            <h4 class="mb-0 fw-bold text-dark">{{ $staff->name }}</h4>
                            <p class="text-muted font-size-12 mb-1">
                                <i class="bx bx-envelope me-1 text-success"></i>{{ $staff->email }}
                            </p>
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-10 px-2 py-0">
                                <i class="bx bx-check-circle me-1"></i>Operational Staff &bull; POS &amp; Bakery Floor
                            </span>
                        </div>
                    </div>

                    {{-- Two-Column Metadata Matrix --}}
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="card border bg-white h-100 mb-0 shadow-none rounded-3">
                                <div class="card-header bg-light py-2 px-3 border-bottom">
                                    <span class="text-uppercase fw-bold text-muted font-size-11">Identity Breakdown</span>
                                </div>
                                <div class="card-body p-3 font-size-12">
                                    <div class="d-flex justify-content-between py-1 border-bottom">
                                        <span class="text-muted">Surname:</span>
                                        <span class="fw-bold text-dark">{{ $surname ?? '—' }}</span>
                                    </div>
                                    <div class="d-flex justify-content-between py-1 border-bottom">
                                        <span class="text-muted">First Name:</span>
                                        <span class="fw-semibold text-dark">{{ $firstName ?? '—' }}</span>
                                    </div>
                                    <div class="d-flex justify-content-between py-1">
                                        <span class="text-muted">Middle Name:</span>
                                        <span class="fw-semibold text-dark">{{ $middleName ?? '—' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card border bg-white h-100 mb-0 shadow-none rounded-3">
                                <div class="card-header bg-light py-2 px-3 border-bottom">
                                    <span class="text-uppercase fw-bold text-muted font-size-11">System Account Record</span>
                                </div>
                                <div class="card-body p-3 font-size-12">
                                    <div class="d-flex justify-content-between py-1 border-bottom">
                                        <span class="text-muted">Staff ID:</span>
                                        <span class="font-monospace text-dark fw-bold">#STF-{{ str_pad($staff->id, 4, '0', STR_PAD_LEFT) }}</span>
                                    </div>
                                    <div class="d-flex justify-content-between py-1 border-bottom">
                                        <span class="text-muted">Onboarded:</span>
                                        <span class="text-dark fw-medium">{{ $staff->created_at->format('M d, Y h:i A') }}</span>
                                    </div>
                                    <div class="d-flex justify-content-between py-1">
                                        <span class="text-muted">Account Status:</span>
                                        <span class="badge bg-soft-success text-success">Active &bull; Operational</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Staff Role Privileges Overview --}}
                    <div class="card border bg-white mt-3 mb-0 shadow-none rounded-3">
                        <div class="card-header bg-light py-2 px-3 border-bottom d-flex align-items-center justify-content-between">
                            <span class="text-uppercase fw-bold text-muted font-size-11">Assigned Roles &amp; Effective Permissions</span>
                            <span class="badge bg-success text-white font-size-10">RBAC Controlled</span>
                        </div>
                        <div class="card-body p-3 font-size-12">
                            <div class="mb-3">
                                <span class="text-muted d-block mb-1">Roles</span>
                                @forelse($staff->roles as $role)
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill font-size-10 px-2 py-1 me-1 mb-1">
                                        <i class="bx bx-shield-quarter me-1"></i>{{ $role->name }}
                                    </span>
                                @empty
                                    <span class="text-warning"><i class="bx bx-error-circle me-1"></i>No role assigned</span>
                                @endforelse
                            </div>
                            <div class="row g-2">
                                @forelse($staff->effectivePermissions() as $permission)
                                    @php
                                        $source = $staffPermissionSources->get($permission->id);
                                    @endphp
                                    <div class="col-sm-6 d-flex align-items-center gap-2">
                                        <i class="bx bx-check-circle text-success font-size-15"></i>
                                        <span>
                                            {{ $permission->label }}
                                            <small class="d-block text-muted">
                                                @if($source['direct'] && $source['roles']->isNotEmpty())
                                                    Direct grant + {{ $source['roles']->implode(', ') }}
                                                @elseif($source['direct'])
                                                    Direct grant
                                                @else
                                                    Via {{ $source['roles']->implode(', ') }}
                                                @endif
                                            </small>
                                        </span>
                                    </div>
                                @empty
                                    <div class="col-12 text-muted">No operational permission is currently assigned.</div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-4 d-flex align-items-center justify-content-between">
                    <span class="text-muted font-size-11">
                        <i class="bx bx-shield me-1 text-success"></i>Managed securely under business security governance.
                    </span>
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal">Close Profile</button>
                </div>
            </div>
        </div>
    </div>

    {{-- STAFF ACCESS CONTROL MODAL --}}
    <div class="modal fade" id="accessStaff{{ $staff->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form method="POST" action="{{ route('staff.access.update', $staff) }}" class="w-100">
                @csrf
                <div class="modal-content border-0 shadow" style="border-radius: 12px; overflow: hidden;">
                    <div class="modal-header text-white border-0 py-3 px-4" style="background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bx bx-shield-quarter font-size-22"></i>
                            <h5 class="modal-title text-white fw-bold mb-0">Manage Staff Access</h5>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body p-4">
                        <div class="d-flex align-items-center gap-2 mb-3 p-3 bg-light border rounded-3">
                            <span class="avatar-title rounded-circle bg-primary-subtle text-primary fw-bold" style="width: 36px; height: 36px;">{{ $initial }}</span>
                            <div>
                                <h6 class="mb-0 fw-bold text-dark">{{ $staff->name }}</h6>
                                <small class="text-muted">{{ $staff->email }}</small>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold text-dark font-size-13 mb-1">Operational Roles</label>
                            <p class="text-muted font-size-11 mb-2">Roles provide the normal workspace access for this account. An account can have more than one role.</p>
                            <div class="row g-2">
                                @foreach($roles as $role)
                                    <div class="col-md-6">
                                        <label class="border rounded-3 p-2 w-100 h-100 d-flex align-items-start gap-2 cursor-pointer">
                                            <input class="form-check-input mt-1 js-role-assignment" type="checkbox" name="role_ids[]" value="{{ $role->id }}" data-permission-ids='@json($role->permissions->pluck('id')->values()->all())' {{ in_array($role->id, $staffRoleIds, true) ? 'checked' : '' }}>
                                            <span>
                                                <span class="d-block fw-semibold text-dark font-size-12">{{ $role->name }}</span>
                                                <small class="text-muted font-size-11">{{ $role->description }}</small>
                                            </span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <label class="form-label fw-bold text-dark font-size-13 mb-1">Effective &amp; Direct Permission Access</label>
                            <p class="text-muted font-size-11 mb-2">A checked permission marked <strong>Via role</strong> is already active through an assigned role and is not saved as a duplicate grant. Select an unchecked item only when this account needs an individual exception.</p>
                            <div class="accordion" id="permissionGroups{{ $staff->id }}">
                                @foreach($permissionsByGroup as $group => $permissions)
                                    <div class="accordion-item border mb-2 rounded-3 overflow-hidden">
                                        <h2 class="accordion-header" id="permissionHeading{{ $staff->id }}{{ $loop->index }}">
                                            <button class="accordion-button {{ $loop->first ? '' : 'collapsed' }} py-2 px-3 fw-semibold font-size-12" type="button" data-bs-toggle="collapse" data-bs-target="#permissionCollapse{{ $staff->id }}{{ $loop->index }}">
                                                {{ $group }}
                                            </button>
                                        </h2>
                                        <div id="permissionCollapse{{ $staff->id }}{{ $loop->index }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}" data-bs-parent="#permissionGroups{{ $staff->id }}">
                                            <div class="accordion-body p-3">
                                                <div class="row g-2">
                                                    @foreach($permissions as $permission)
                                                        @php
                                                            $source = $staffPermissionSources->get($permission->id, ['direct' => false, 'roles' => collect()]);
                                                            $isDirect = $source['direct'];
                                                            $roleNames = $source['roles'];
                                                            $isInherited = $roleNames->isNotEmpty();
                                                        @endphp
                                                        <div class="col-md-6">
                                                            <label class="form-check d-flex align-items-start gap-2 mb-0">
                                                                <input class="form-check-input mt-1 js-permission-grant"
                                                                    type="checkbox"
                                                                    value="{{ $permission->id }}"
                                                                    data-permission-id="{{ $permission->id }}"
                                                                    data-direct="{{ $isDirect ? '1' : '0' }}"
                                                                    {{ $isDirect ? 'name=permission_ids[] checked' : '' }}
                                                                    {{ !$isDirect && $isInherited ? 'checked disabled' : '' }}>
                                                                <span>
                                                                    <span class="d-block text-dark font-size-12">{{ $permission->label }}</span>
                                                                    <small class="text-muted font-size-10">{{ $permission->name }}</small>
                                                                    <small class="d-block font-size-10 js-permission-source {{ $isInherited && !$isDirect ? 'text-success' : 'text-primary' }}" data-source-for="{{ $permission->id }}">
                                                                        @if($isDirect && $isInherited)
                                                                            Direct grant + via {{ $roleNames->implode(', ') }}
                                                                        @elseif($isDirect)
                                                                            Direct grant
                                                                        @elseif($isInherited)
                                                                            Already active via {{ $roleNames->implode(', ') }}
                                                                        @endif
                                                                    </small>
                                                                </span>
                                                            </label>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light py-2 px-4 d-flex align-items-center justify-content-between">
                        <span class="text-muted font-size-11"><i class="bx bx-shield me-1 text-primary"></i>Every access change is recorded in the audit log.</span>
                        <div>
                            <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm fw-semibold"><i class="bx bx-save me-1"></i>Save Access</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- DELETE STAFF CONFIRMATION MODAL --}}
    <div class="modal fade" id="deleteStaff{{ $staff->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ url('admin/deleteStaff') }}" class="w-100">
                @csrf
                <input type="hidden" name="staff_id" value="{{ $staff->id }}">
                <div class="modal-content border-0 shadow" style="border-radius: 12px; overflow: hidden;">
                    <div class="modal-body text-center p-4">
                        <div class="avatar-lg mx-auto mb-3">
                            <span class="avatar-title rounded-circle font-size-32 bg-danger-subtle text-danger shadow-sm">
                                <i class="bx bx-user-x"></i>
                            </span>
                        </div>
                        <h4 class="text-danger fw-bold mb-1">Revoke Staff Access?</h4>
                        <p class="text-muted font-size-13 mb-3">
                            You are about to revoke access for <strong class="text-dark">{{ $staff->name }}</strong> (<span class="font-monospace">{{ $staff->email }}</span>).
                        </p>

                        <div class="alert alert-soft-warning border-warning font-size-12 text-start mb-3">
                            <i class="bx bx-alert-triangle me-1 text-warning font-size-15 align-middle"></i>
                            <strong>Account Consequence:</strong> The staff member will be logged out of all POS terminals and floor devices immediately and will no longer be able to log in.
                        </div>

                        <div class="d-flex gap-2 justify-content-center">
                            <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger rounded-pill px-4 shadow-sm fw-semibold">
                                <i class="bx bx-trash me-1"></i>Confirm Revocation
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endforeach

{{-- ADD STAFF MODAL --}}
<div class="modal fade" id="addStaff" data-bs-backdrop="static" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ url('admin/newStaff') }}" class="w-100" id="formAddStaff">
            @csrf
            <div class="modal-content border-0 shadow" style="border-radius: 12px; overflow: hidden;">
                <div class="modal-header text-white border-0 py-3 px-4" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bx bx-user-plus font-size-22"></i>
                        <h5 class="modal-title text-white fw-bold mb-0">Enrol New Staff Member</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark font-size-13">
                            Staff Full Name <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0 text-muted">
                                <i class="bx bx-user font-size-16"></i>
                            </span>
                            <input type="text" 
                                   name="name" 
                                   class="form-control border-start-0 ps-0" 
                                   value="{{ old('name') }}" 
                                   placeholder="e.g. Samuel Adekunle" 
                                   required 
                                   autocomplete="off">
                        </div>
                        <small class="text-muted font-size-11">Legal full name as recognized on operational roster.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark font-size-13">
                            Corporate / Work Email Address <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0 text-muted">
                                <i class="bx bx-envelope font-size-16"></i>
                            </span>
                            <input type="email" 
                                   name="email" 
                                   class="form-control border-start-0 ps-0" 
                                   value="{{ old('email') }}" 
                                   placeholder="staff@moshedibles.com" 
                                   required 
                                   autocomplete="off">
                        </div>
                        <small class="text-muted font-size-11">A secure password setup invitation will be automatically dispatched to this inbox.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark font-size-13">Initial Operational Role</label>
                        <select name="role_ids[]" class="form-select" size="4" aria-label="Initial operational role">
                            @foreach($roles as $role)
                                <option value="{{ $role->id }}" {{ old('role_ids.0', $role->slug === 'cashier' ? $role->id : null) == $role->id ? 'selected' : '' }}>
                                    {{ $role->name }}
                                </option>
                            @endforeach
                        </select>
                        <small class="text-muted font-size-11">Choose the normal role for this account. You can assign extra roles or one-off permissions from the staff directory after enrolment.</small>
                    </div>

                    <div class="alert alert-soft-success border-success font-size-12 d-flex align-items-center gap-2 mb-0">
                        <i class="bx bx-shield-quarter font-size-18 text-success flex-shrink-0"></i>
                        <div>
                            <strong>Instant Onboarding Invitation:</strong> The staff member will receive an encrypted password setup link to configure their private terminal login.
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-4 d-flex align-items-center justify-content-between">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Discard</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm fw-semibold" id="btnSubmitAddStaff">
                        <i class="bx bx-check-circle me-1"></i>Enrol Staff Member
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const formAddStaff = document.getElementById('formAddStaff');
    const btnSubmit = document.getElementById('btnSubmitAddStaff');

    if (formAddStaff && btnSubmit) {
        formAddStaff.addEventListener('submit', function () {
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Enrolling Staff...';
        });
    }

    document.querySelectorAll('[id^="accessStaff"]').forEach(function (modal) {
        const roleInputs = modal.querySelectorAll('.js-role-assignment');
        const permissionInputs = modal.querySelectorAll('.js-permission-grant');

        function selectedRoleNamesByPermission() {
            const sources = {};

            roleInputs.forEach(function (roleInput) {
                if (!roleInput.checked) return;

                let permissionIds = [];
                try {
                    permissionIds = JSON.parse(roleInput.dataset.permissionIds || '[]');
                } catch (error) {
                    permissionIds = [];
                }

                const roleName = roleInput.closest('label')?.querySelector('.fw-semibold')?.textContent?.trim() || 'assigned role';
                permissionIds.forEach(function (permissionId) {
                    if (!sources[permissionId]) sources[permissionId] = [];
                    sources[permissionId].push(roleName);
                });
            });

            return sources;
        }

        function refreshEffectivePermissionState() {
            const roleSources = selectedRoleNamesByPermission();

            permissionInputs.forEach(function (input) {
                const permissionId = input.dataset.permissionId;
                const roles = roleSources[permissionId] || [];
                const hasDirectGrant = input.dataset.direct === '1';
                const isInherited = roles.length > 0;
                const sourceLabel = modal.querySelector('[data-source-for="' + permissionId + '"]');

                if (hasDirectGrant) {
                    input.checked = true;
                    input.disabled = false;
                    input.name = 'permission_ids[]';
                } else if (isInherited) {
                    input.checked = true;
                    input.disabled = true;
                    input.removeAttribute('name');
                } else {
                    input.checked = false;
                    input.disabled = false;
                    input.name = 'permission_ids[]';
                }

                if (!sourceLabel) return;

                sourceLabel.classList.remove('text-primary', 'text-success');
                if (hasDirectGrant && isInherited) {
                    sourceLabel.textContent = 'Direct grant + via ' + roles.join(', ');
                    sourceLabel.classList.add('text-primary');
                } else if (hasDirectGrant) {
                    sourceLabel.textContent = 'Direct grant';
                    sourceLabel.classList.add('text-primary');
                } else if (isInherited) {
                    sourceLabel.textContent = 'Already active via ' + roles.join(', ');
                    sourceLabel.classList.add('text-success');
                } else {
                    sourceLabel.textContent = '';
                }
            });
        }

        roleInputs.forEach(function (input) {
            input.addEventListener('change', refreshEffectivePermissionState);
        });

        permissionInputs.forEach(function (input) {
            input.addEventListener('change', function () {
                if (!input.disabled) {
                    input.dataset.direct = input.checked ? '1' : '0';
                    refreshEffectivePermissionState();
                }
            });
        });

        refreshEffectivePermissionState();
    });
});
</script>
@endsection
