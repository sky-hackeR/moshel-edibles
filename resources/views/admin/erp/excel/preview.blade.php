@extends('admin.layout.dashboard')

@section('content')
<style>
    .diff-badge-create {
        background-color: #dcfce7;
        color: #15803d;
        border: 1px solid #bbf7d0;
        font-weight: 700;
        font-size: 11px;
        padding: 4px 10px;
        border-radius: 20px;
    }
    .diff-badge-update {
        background-color: #fef3c7;
        color: #b45309;
        border: 1px solid #fde68a;
        font-weight: 700;
        font-size: 11px;
        padding: 4px 10px;
        border-radius: 20px;
    }
    .diff-badge-unchanged {
        background-color: #f1f5f9;
        color: #64748b;
        border: 1px solid #e2e8f0;
        font-weight: 600;
        font-size: 11px;
        padding: 4px 10px;
        border-radius: 20px;
    }
    .diff-badge-error {
        background-color: #fee2e2;
        color: #b91c1c;
        border: 1px solid #fecaca;
        font-weight: 700;
        font-size: 11px;
        padding: 4px 10px;
        border-radius: 20px;
    }
    .diff-field-pill {
        display: inline-block;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        padding: 6px 12px;
        margin-bottom: 6px;
        font-size: 12px;
        width: 100%;
    }
    .diff-old-val {
        color: #dc2626;
        text-decoration: line-through;
        background: #fef2f2;
        padding: 1px 6px;
        border-radius: 4px;
        font-family: monospace;
    }
    .diff-new-val {
        color: #16a34a;
        font-weight: 700;
        background: #f0fdf4;
        padding: 1px 6px;
        border-radius: 4px;
        font-family: monospace;
    }
    .preview-filter-btn {
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        padding: 6px 16px;
        transition: all 0.2s;
    }
</style>

@php
    $domainTitles = [
        'recipes'      => 'Recipes & Bill of Materials',
        'ingredients'  => 'Ingredients & Raw Materials',
        'products'     => 'Products & Pricing Catalog',
        'stockIn'      => 'Stock-In & Supplier Purchases',
        'openingStock' => 'Opening Stock & Physical Reconciliation',
        'customers'    => 'Customer Accounts',
    ];
    $domainTitle = $domainTitles[$domain] ?? ucfirst($domain);

    $summary = $analysis['summary'] ?? ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];
    $items = $analysis['items'] ?? [];
@endphp

{{-- =====================================================
     BREADCRUMB & HEADER
     ===================================================== --}}
<div class="row mb-3">
    <div class="col-12">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between pb-2">
            <div>
                <h4 class="mb-sm-0 font-size-18 fw-bold text-dark">
                    <i class="bx bxs-file-export me-1 text-success"></i> Bulk Import Impact &amp; Diff Preview
                </h4>
                <ol class="breadcrumb m-0 mt-1 font-size-12">
                    <li class="breadcrumb-item active">Dry-Run Preview</li>
                </ol>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border px-3 py-1.5 font-size-12 fw-medium">
                    <i class="bx bx-file me-1 text-primary"></i> {{ $analysis['filename'] ?? 'Workbook.xlsx' }}
                </span>
                <span class="badge bg-soft-info text-info border border-info px-3 py-1.5 font-size-12 fw-medium">
                    <i class="bx bx-shield me-1"></i> Dry-Run Simulation (Zero DB Changes Yet)
                </span>
            </div>
        </div>
    </div>
</div>

{{-- =====================================================
     KPI SUMMARY METRICS
     ===================================================== --}}
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; border-left: 4px solid #10b981 !important;">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted text-uppercase fw-semibold font-size-11">To Create (New)</span>
                        <h3 class="fw-bold mb-0 mt-1 text-success">{{ $summary['create'] }}</h3>
                        <small class="text-muted font-size-11">Brand new entries</small>
                    </div>
                    <div class="bg-soft-success text-success rounded-circle p-3 font-size-20">
                        <i class="bx bx-plus-circle"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; border-left: 4px solid #f59e0b !important;">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted text-uppercase fw-semibold font-size-11">To Modify / Update</span>
                        <h3 class="fw-bold mb-0 mt-1 text-warning">{{ $summary['update'] }}</h3>
                        <small class="text-muted font-size-11">Changed values detected</small>
                    </div>
                    <div class="bg-soft-warning text-warning rounded-circle p-3 font-size-20">
                        <i class="bx bx-edit"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; border-left: 4px solid #64748b !important;">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted text-uppercase fw-semibold font-size-11">Unchanged (No-op)</span>
                        <h3 class="fw-bold mb-0 mt-1 text-secondary">{{ $summary['unchanged'] }}</h3>
                        <small class="text-muted font-size-11">Identical to live DB</small>
                    </div>
                    <div class="bg-light text-secondary rounded-circle p-3 font-size-20">
                        <i class="bx bx-check-double"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; border-left: 4px solid {{ $summary['error'] > 0 ? '#ef4444' : '#cbd5e1' }} !important;">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted text-uppercase fw-semibold font-size-11">Validation Warnings</span>
                        <h3 class="fw-bold mb-0 mt-1 {{ $summary['error'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $summary['error'] }}</h3>
                        <small class="text-muted font-size-11">{{ $summary['error'] > 0 ? 'Requires attention' : 'All clean' }}</small>
                    </div>
                    <div class="bg-soft-danger text-danger rounded-circle p-3 font-size-20">
                        <i class="bx bx-error-alt"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- =====================================================
     CONFIRMATION ACTION TOOLBAR
     ===================================================== --}}
<div class="card border-0 shadow-sm mb-4 bg-white" style="border-radius: 12px;">
    <div class="card-body p-3 d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="d-flex align-items-center gap-2">
            <span class="font-size-12 fw-bold text-muted text-uppercase me-1">Filter View:</span>
            <button type="button" class="btn btn-sm btn-dark preview-filter-btn" onclick="filterRows('all')">
                All ({{ $summary['total'] }})
            </button>
            @if($summary['create'] > 0)
                <button type="button" class="btn btn-sm btn-outline-success preview-filter-btn" onclick="filterRows('create')">
                    To Create ({{ $summary['create'] }})
                </button>
            @endif
            @if($summary['update'] > 0)
                <button type="button" class="btn btn-sm btn-outline-warning preview-filter-btn" onclick="filterRows('update')">
                    To Update ({{ $summary['update'] }})
                </button>
            @endif
            @if($summary['unchanged'] > 0)
                <button type="button" class="btn btn-sm btn-outline-secondary preview-filter-btn" onclick="filterRows('unchanged')">
                    Unchanged ({{ $summary['unchanged'] }})
                </button>
            @endif
            @if($summary['error'] > 0)
                <button type="button" class="btn btn-sm btn-outline-danger preview-filter-btn" onclick="filterRows('error')">
                    Warnings ({{ $summary['error'] }})
                </button>
            @endif
        </div>

        <div class="d-flex align-items-center gap-2">
            {{-- Cancel / Discard Form --}}
            <form action="{{ route('admin.excel.cancel', $token) }}" method="POST" onsubmit="return confirm('Are you sure you want to discard this upload? No changes will be applied.');">
                @csrf
                <button type="submit" class="btn btn-light rounded-pill px-3 font-size-12 fw-medium">
                    <i class="bx bx-x me-1"></i> Discard Upload
                </button>
            </form>

            {{-- Confirm & Commit Form --}}
            <form action="{{ route('admin.excel.commit', $token) }}" method="POST" onsubmit="return confirm('Confirm and commit these changes into the database?');">
                @csrf
                <button type="submit" class="btn btn-success rounded-pill px-4 font-size-12 fw-bold shadow-sm" {{ ($summary['create'] === 0 && $summary['update'] === 0) ? 'disabled' : '' }}>
                    <i class="bx bx-check-double me-1 font-size-14"></i> Confirm &amp; Apply Changes ({{ $summary['create'] + $summary['update'] }})
                </button>
            </form>
        </div>
    </div>
</div>

{{-- =====================================================
     DETAILED DIFF & IMPACT TABLE
     ===================================================== --}}
<div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
    <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between">
        <div>
            <h6 class="fw-bold mb-0 font-size-14 text-dark">Detected Database Differences</h6>
            <p class="text-muted font-size-11 mb-0">Review before confirming commit. Changes are displayed side-by-side.</p>
        </div>
        <span class="font-size-11 text-muted">Showing {{ count($items) }} analyzed rows</span>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="diffTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 50px;" class="text-center font-size-11 text-uppercase text-muted">#</th>
                        <th style="width: 220px;" class="font-size-11 text-uppercase text-muted">Record Identifier</th>
                        <th style="width: 130px;" class="text-center font-size-11 text-uppercase text-muted">Operation</th>
                        <th class="font-size-11 text-uppercase text-muted">Proposed Changes &amp; Field Diffs</th>
                        <th style="width: 280px;" class="font-size-11 text-uppercase text-muted">Impact / Context</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $idx => $item)
                        <tr class="diff-row diff-type-{{ $item['action'] }}">
                            <td class="text-center text-muted font-size-12 fw-medium">{{ $idx + 1 }}</td>
                            <td>
                                <span class="fw-bold text-dark font-size-13 d-block">{{ $item['identifier'] }}</span>
                            </td>
                            <td class="text-center">
                                @if($item['action'] === 'create')
                                    <span class="diff-badge-create"><i class="bx bx-plus"></i> CREATE</span>
                                @elseif($item['action'] === 'update')
                                    <span class="diff-badge-update"><i class="bx bx-sync"></i> UPDATE</span>
                                @elseif($item['action'] === 'unchanged')
                                    <span class="diff-badge-unchanged"><i class="bx bx-check"></i> NO CHANGE</span>
                                @elseif($item['action'] === 'error')
                                    <span class="diff-badge-error"><i class="bx bx-x"></i> ERROR</span>
                                @endif
                            </td>
                            <td>
                                @if($item['action'] === 'error')
                                    <div class="text-danger font-size-12 fw-medium">
                                        <i class="bx bx-error-circle me-1"></i> {{ $item['error'] }}
                                    </div>
                                @elseif($item['action'] === 'unchanged')
                                    <span class="text-muted font-size-12 fst-italic">No modifications detected. Current database values match Excel values.</span>
                                @else
                                    <div class="d-flex flex-column gap-1">
                                        @foreach($item['diffs'] as $diff)
                                            <div class="diff-field-pill">
                                                <span class="fw-semibold text-dark me-2">{{ $diff['field'] }}:</span>
                                                @if($diff['old'] !== '-')
                                                    <span class="diff-old-val">{{ $diff['old'] }}</span>
                                                    <i class="bx bx-right-arrow-alt mx-1 text-muted"></i>
                                                @endif
                                                <span class="diff-new-val">{{ $diff['new'] }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="text-muted font-size-12">{{ $item['details'] ?? '-' }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="bx bx-info-circle font-size-24 d-block mb-1"></i>
                                No data rows found in the uploaded workbook.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function filterRows(type) {
    const rows = document.querySelectorAll('.diff-row');
    const buttons = document.querySelectorAll('.preview-filter-btn');

    buttons.forEach(btn => btn.classList.remove('btn-dark'));
    event.target.classList.add('btn-dark');

    rows.forEach(row => {
        if (type === 'all' || row.classList.contains('diff-type-' + type)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}
</script>
@endsection
