@extends('staff.layout.dashboard')

@section('content')
<div class="row">
    <div class="col-12">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between mb-3">
            <div>
                <h4 class="mb-sm-0 font-size-18 fw-bold"><i class="bx bxs-spreadsheet me-1 text-success"></i> Bulk Operations</h4>
                <p class="text-muted font-size-12 mb-0">Only the workbooks assigned to your account appear here. Every upload is previewed before changes can be committed.</p>
            </div>
            <div class="page-title-right">
                <a href="{{ url('/staff/home') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 font-size-12">
                    <i class="bx bx-home-alt me-1"></i> Dashboard
                </a>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    @forelse($domains as $domain)
        <div class="col-md-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100 mb-0" style="border-radius: 12px;">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="d-flex align-items-start justify-content-between mb-3">
                        <span class="avatar-md rounded-3 d-inline-flex align-items-center justify-content-center" style="background: {{ $domain['accent'] }}18; color: {{ $domain['accent'] }};">
                            <i class="bx {{ $domain['icon'] }} font-size-24"></i>
                        </span>
                        @if($domain['domain'] === 'customers')
                            <span class="badge bg-light text-muted border rounded-pill font-size-10">Download Only</span>
                        @elseif($domain['canCommit'])
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-10">Can Commit</span>
                        @else
                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill font-size-10">Review Only</span>
                        @endif
                    </div>
                    <h5 class="fw-bold text-dark font-size-14">{{ $domain['title'] }}</h5>
                    <p class="text-muted font-size-12 mb-4">{{ $domain['subtitle'] }}</p>
                    <div class="mt-auto d-flex flex-wrap gap-2">
                        @if($domain['domain'] === 'customers' && $domain['canDownload'])
                            <a href="{{ route('admin.excel.customers.download') }}" class="btn btn-outline-primary rounded-pill px-3 font-size-12"><i class="bx bx-download me-1"></i> Download Register</a>
                        @elseif($domain['canDownload'] || $domain['canUpload'])
                            <button type="button" class="btn btn-outline-primary rounded-pill px-3 font-size-12" data-bs-toggle="modal" data-bs-target="#bulk{{ Str::studly(str_replace('-', ' ', $domain['domain'])) }}Modal">
                                <i class="bx bx-spreadsheet me-1"></i> Open Workbook
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                <div class="card-body p-5 text-center text-muted">
                    <i class="bx bx-shield-quarter font-size-32 d-block mb-2"></i>
                    No bulk-workbook access is assigned to this account.
                </div>
            </div>
        </div>
    @endforelse
</div>

@foreach($domains as $domain)
    @if($domain['domain'] !== 'customers')
    @include('admin.erp.partials.modals.excel-bulk-modal', [
        'modalId' => 'bulk' . Str::studly(str_replace('-', ' ', $domain['domain'])) . 'Modal',
        'title' => $domain['title'],
        'subtitle' => $domain['subtitle'],
        'icon' => $domain['icon'],
        'accent' => $domain['accent'],
        'downloadRoute' => route('admin.excel.' . $domain['routeKey'] . '.download'),
        'uploadRoute' => route('admin.excel.' . $domain['routeKey'] . '.upload'),
        'sheetsDesc' => $domain['sheets'],
        'canDownload' => $domain['canDownload'],
        'canUpload' => $domain['canUpload'],
        'uploadAcknowledgement' => $domain['uploadAcknowledgement'] ?? null,
    ])
    @endif
@endforeach
@endsection

@section('scripts')
<script src="{{ asset('assets/js/pages/excel-bulk-modal.init.js') }}?v={{ file_exists(public_path('assets/js/pages/excel-bulk-modal.init.js')) ? filemtime(public_path('assets/js/pages/excel-bulk-modal.init.js')) : '1.0.0' }}"></script>
@endsection
