@extends('admin.layout.dashboard')

@section('content')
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
    $canCommit = $canCommit ?? true;

    $summary = array_merge([
        'total'           => 0,
        'create'          => 0,
        'update'          => 0,
        'restore'         => 0,
        'delete_eligible' => 0,
        'delete_blocked'  => 0,
        'unchanged'       => 0,
        'duplicate'       => 0,
        'omitted'         => 0,
        'error'           => 0,
    ], $analysis['summary'] ?? []);

    $restoreCount        = (int) $summary['restore'];
    $deleteEligibleCount = (int) $summary['delete_eligible'];
    $deleteBlockedCount  = (int) $summary['delete_blocked'];
    $duplicateCount      = (int) $summary['duplicate'];
    $omittedCount        = (int) $summary['omitted'];
    $errorCount          = (int) $summary['error'];
    $blockingErrorCount  = $errorCount + $deleteBlockedCount;
    $actionableCount     = (int) $summary['create'] + (int) $summary['update'] + $restoreCount + $deleteEligibleCount + $duplicateCount;
    $visibleAlertCount   = $actionableCount + $omittedCount + $blockingErrorCount;
    $items               = $analysis['items'] ?? [];
@endphp

{{-- PAGE HEADER --}}
<div class="row mb-3">
    <div class="col-12">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between pb-2 flex-wrap gap-2">
            <div>
                <h4 class="mb-sm-0 font-size-18 fw-bold text-dark">
                    <i class="bx bxs-spreadsheet me-1 text-success"></i> Bulk Import Impact &amp; Diff Preview
                </h4>
                <ol class="breadcrumb m-0 mt-1 font-size-12">
                    <li class="breadcrumb-item active">{{ $domainTitle }}</li>
                </ol>
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="badge bg-light text-dark border px-3 py-2 font-size-12 fw-medium rounded-pill">
                    <i class="bx bx-file me-1 text-primary"></i> {{ $analysis['filename'] ?? 'Workbook.xlsx' }}
                </span>
                <span class="badge px-3 py-2 font-size-12 fw-semibold rounded-pill" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;">
                    <i class="bx bx-shield-quarter me-1"></i> Preview Simulation (No Changes Applied Yet)
                </span>
            </div>
        </div>
    </div>
</div>

{{-- KPI SUMMARY CARDS --}}
@include('admin.erp.excel.partials.summary-cards')

{{-- CONTEXTUAL BANNERS (BLOCKING ERRORS / DUPLICATES / OMITTED) --}}
@if($blockingErrorCount > 0)
    <div class="alert border-0 shadow-sm d-flex align-items-start gap-2 mb-3" style="background: #fef2f2; color: #991b1b; border-left: 4px solid #dc2626 !important; border-radius: 10px;">
        <i class="bx bx-error-circle font-size-20 mt-0.5"></i>
        <div class="font-size-13">
            <strong>{{ $blockingErrorCount }} Blocking Error(s) Detected — Upload Cannot Be Committed:</strong>
            Please fix the highlighted rows in your Excel workbook (errors or blocked deletions) and re-upload before committing.
        </div>
    </div>
@endif

@if($restoreCount > 0)
    <div class="alert border-0 shadow-sm d-flex align-items-start gap-2 mb-3" style="background: #f5f3ff; color: #5b21b6; border-left: 4px solid #7c3aed !important; border-radius: 10px;">
        <i class="bx bx-revision font-size-20 mt-0.5"></i>
        <div class="font-size-13">
            <strong>{{ $restoreCount }} Archived Record(s) Will Be Unarchived (Restored):</strong>
            These previously deleted items matched an exact archived record and will be reactivated upon confirmation.
        </div>
    </div>
@endif

@if($duplicateCount > 0)
    <div class="alert border-0 shadow-sm d-flex align-items-start gap-2 mb-3" style="background: #fff7ed; color: #9a3412; border-left: 4px solid #ea580c !important; border-radius: 10px;">
        <i class="bx bx-copy-alt font-size-20 mt-0.5"></i>
        <div class="font-size-13">
            <strong>{{ $duplicateCount }} Similar Name Warning(s):</strong>
            Review the suggested matching existing records below before confirming.
        </div>
    </div>
@endif

@if($omittedCount > 0)
    <div class="alert border-0 shadow-sm d-flex align-items-start gap-2 mb-3" style="background: #eef2ff; color: #3730a3; border-left: 4px solid #4f46e5 !important; border-radius: 10px;">
        <i class="bx bx-info-circle font-size-20 mt-0.5"></i>
        <div class="font-size-13">
            <strong>{{ $omittedCount }} Existing Record(s) Omitted from Sheet:</strong>
            Omitted rows are <strong>never removed</strong>—they remain active and untouched in your records. To remove an unused ingredient, set its <code>Action</code> column to <code>DELETE</code>.
        </div>
    </div>
@endif

@if($domain === 'recipes')
    @include('admin.erp.excel.partials.recipe-formula-preview')
@endif

{{-- ACTION & FILTER TOOLBAR --}}
@include('admin.erp.excel.partials.action-toolbar')

{{-- DETAILED DIFF & IMPACT TABLE --}}
@php
    $supportsInlineEdit = in_array($domain, ['ingredients', 'products'], true);
@endphp
<div class="card border-0 shadow-sm" style="border-radius: 14px; overflow: hidden;">
    <div class="card-header bg-white py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
        <div>
            <h6 class="fw-bold mb-0 font-size-14 text-dark">Detected Changes &amp; Impact</h6>
            <p class="text-muted font-size-11 mb-0">Review proposed updates, removal eligibility, blocking errors, and omitted items before confirming.</p>
        </div>
        <span class="badge bg-light text-secondary border font-size-11 px-2.5 py-1 rounded-pill">
            {{ count($items) }} total items analyzed
        </span>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="diffTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 100px;" class="text-center font-size-11 text-uppercase text-muted">{{ $domain === 'recipes' ? 'Workbook Rows' : 'Row' }}</th>
                        <th style="width: 210px;" class="font-size-11 text-uppercase text-muted">Record Identifier</th>
                        <th style="width: 170px;" class="text-center font-size-11 text-uppercase text-muted">Operation</th>
                        <th class="font-size-11 text-uppercase text-muted">Proposed Changes &amp; Details</th>
                        <th style="width: 250px;" class="font-size-11 text-uppercase text-muted">Impact / Context</th>
                        @if($supportsInlineEdit)
                            <th style="width: 64px;" class="text-end pe-3 font-size-11 text-uppercase text-muted">Edit</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        <tr class="diff-row diff-type-{{ $item['action'] }}">
                            <td class="text-center text-muted font-size-12 fw-semibold">
                                @if($domain === 'recipes' && !empty($item['excel_rows']))
                                    <span class="badge bg-light text-dark border font-size-11">Rows {{ implode(', ', $item['excel_rows']) }}</span>
                                @elseif(!empty($item['excel_row']))
                                    <span class="badge bg-light text-dark border font-size-11">Row {{ $item['excel_row'] }}</span>
                                @else
                                    <span class="text-muted font-size-11">DB</span>
                                @endif
                            </td>
                            <td>
                                <span class="fw-bold text-dark font-size-13 d-block">{{ $item['identifier'] }}</span>
                            </td>
                            <td class="text-center">
                                @include('admin.erp.excel.partials.operation-badge', ['action' => $item['action']])
                            </td>
                            <td>
                                @include('admin.erp.excel.partials.diff-details', ['item' => $item])
                            </td>
                            <td>
                                <span class="text-muted font-size-12">{{ $item['details'] ?? '-' }}</span>
                            </td>
                            @if($supportsInlineEdit)
                                <td class="text-end pe-3">
                                    @if(!empty($item['excel_row']) && !empty($item['raw_row']))
                                        @php
                                            $raw = $item['raw_row'];
                                            $editAction = strtoupper(trim((string) ($raw['action'] ?? '')));
                                            $editName = $domain === 'products'
                                                ? trim((string) ($raw['product_name'] ?? ''))
                                                : trim((string) ($raw['ingredient_name'] ?? ''));
                                            $editUnit = $domain === 'products'
                                                ? trim((string) ($raw['sales_unit'] ?? ''))
                                                : trim((string) ($raw['base_unit'] ?? $raw['base_unit_symbol'] ?? ''));
                                            $editNumeric = $domain === 'products'
                                                ? preg_replace('/[₦,\s]/u', '', trim((string) ($raw['selling_price'] ?? $raw['selling_price_n'] ?? '')))
                                                : preg_replace('/[,\s]/u', '', trim((string) ($raw['reorder_level'] ?? '')));
                                            $rawStatusVal = trim((string) ($raw['status'] ?? $raw['is_active'] ?? 'Active'));
                                            $editStatus = in_array(strtolower($rawStatusVal), ['0', 'false', 'no', 'n', 'inactive'], true) ? 'Inactive' : 'Active';
                                        @endphp
                                        <button type="button"
                                            class="preview-row-edit-btn js-edit-preview-row"
                                            title="Edit Row {{ $item['excel_row'] }}"
                                            data-excel-row="{{ $item['excel_row'] }}"
                                            data-action="{{ $editAction }}"
                                            data-name="{{ $editName }}"
                                            data-unit="{{ $editUnit }}"
                                            data-numeric="{{ $editNumeric }}"
                                            data-status="{{ $editStatus }}"
                                            data-issue="{{ $item['error'] ?? ($item['action'] === 'duplicate' ? $item['details'] : '') }}">
                                            <i class="bx bx-pencil"></i>
                                        </button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $supportsInlineEdit ? 6 : 5 }}" class="text-center py-5 text-muted">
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

@include('admin.erp.excel.partials.discard-confirm-modal')

@if(in_array($domain, ['ingredients', 'products'], true))
    @include('admin.erp.excel.partials.edit-row-modal')
@endif

@if($canCommit && $deleteEligibleCount > 0 && $blockingErrorCount === 0)
    @include('admin.erp.excel.partials.delete-confirm-modal')
@elseif($canCommit && $blockingErrorCount === 0 && $actionableCount > 0)
    @include('admin.erp.excel.partials.commit-confirm-modal')
@endif
@endsection

@section('scripts')
<script src="{{ asset('assets/js/pages/excel-preview.init.js') }}?v={{ file_exists(public_path('assets/js/pages/excel-preview.init.js')) ? filemtime(public_path('assets/js/pages/excel-preview.init.js')) : '1.0.0' }}"></script>
@endsection
