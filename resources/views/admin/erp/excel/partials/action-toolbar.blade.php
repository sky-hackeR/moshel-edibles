<div class="card border-0 shadow-sm mb-4 bg-white" style="border-radius: 14px;">
    <div class="card-body p-3 d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="font-size-11 fw-bold text-muted text-uppercase me-1">Filter:</span>
            <button type="button" id="filterAllBtn" class="preview-filter-btn is-active" onclick="filterExcelPreviewRows('all', this)">
                All ({{ count($items) }})
            </button>
            @if($summary['unchanged'] > 0 && $visibleAlertCount > 0)
                <button type="button" id="filterChangesBtn" class="preview-filter-btn" onclick="filterExcelPreviewRows('changes', this)">
                    Actionable &amp; Notices ({{ $visibleAlertCount }})
                </button>
            @endif
            @if($summary['create'] > 0)
                <button type="button" class="preview-filter-btn" onclick="filterExcelPreviewRows('create', this)">
                    New ({{ $summary['create'] }})
                </button>
            @endif
            @if($summary['update'] > 0)
                <button type="button" class="preview-filter-btn" onclick="filterExcelPreviewRows('update', this)">
                    Updated ({{ $summary['update'] }})
                </button>
            @endif
            @if($restoreCount > 0)
                <button type="button" class="preview-filter-btn" style="border-color: #d8b4fe; color: #7e22ce;" onclick="filterExcelPreviewRows('restore', this)">
                    To Restore ({{ $restoreCount }})
                </button>
            @endif
            @if($deleteEligibleCount > 0)
                <button type="button" class="preview-filter-btn" style="border-color: #fda4af; color: #e11d48;" onclick="filterExcelPreviewRows('delete', this)">
                    Delete ({{ $deleteEligibleCount }})
                </button>
            @endif
            @if($deleteBlockedCount > 0)
                <button type="button" class="preview-filter-btn" style="border-color: #fca5a5; color: #991b1b;" onclick="filterExcelPreviewRows('delete_blocked', this)">
                    Delete Blocked ({{ $deleteBlockedCount }})
                </button>
            @endif
            @if($duplicateCount > 0)
                <button type="button" class="preview-filter-btn" style="border-color: #fdba74; color: #c2410c;" onclick="filterExcelPreviewRows('duplicate', this)">
                    Similar Warnings ({{ $duplicateCount }})
                </button>
            @endif
            @if($omittedCount > 0)
                <button type="button" class="preview-filter-btn" style="border-color: #a5b4fc; color: #4338ca;" onclick="filterExcelPreviewRows('omitted', this)">
                    Omitted ({{ $omittedCount }})
                </button>
            @endif
            @if($summary['unchanged'] > 0)
                <button type="button" class="preview-filter-btn" onclick="filterExcelPreviewRows('unchanged', this)">
                    Unchanged ({{ $summary['unchanged'] }})
                </button>
            @endif
            @if($errorCount > 0)
                <button type="button" class="preview-filter-btn" style="border-color: #fca5a5; color: #b91c1c;" onclick="filterExcelPreviewRows('error', this)">
                    Errors ({{ $errorCount }})
                </button>
            @endif
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-light border rounded-pill px-3 font-size-12 fw-medium" data-bs-toggle="modal" data-bs-target="#discardUploadModal">
                <i class="bx bx-x me-1"></i> Discard Upload
            </button>

            @if(!$canCommit)
                <button type="button" class="btn btn-light border rounded-pill px-4 font-size-12 fw-bold" disabled title="An assigned manager must commit this workbook">
                    <i class="bx bx-shield-quarter me-1"></i> Review Only
                </button>
            @elseif($blockingErrorCount > 0)
                <button type="button" class="btn btn-danger rounded-pill px-4 font-size-12 fw-bold" disabled title="Resolve all blocking errors before applying">
                    <i class="bx bx-lock-alt me-1"></i> Apply Blocked ({{ $blockingErrorCount }} Error{{ $blockingErrorCount > 1 ? 's' : '' }})
                </button>
            @elseif($deleteEligibleCount > 0)
                <button type="button" class="btn btn-danger rounded-pill px-4 font-size-12 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#deleteConfirmModal" {{ $actionableCount === 0 ? 'disabled' : '' }}>
                    <i class="bx bx-trash me-1 font-size-14"></i> Review &amp; Confirm Changes ({{ $actionableCount }})
                </button>
            @else
                <button type="button" class="btn btn-success rounded-pill px-4 font-size-12 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#commitConfirmModal" {{ $actionableCount === 0 ? 'disabled' : '' }}>
                    <i class="bx bx-check-double me-1 font-size-14"></i> Confirm &amp; Apply Changes ({{ $actionableCount }})
                </button>
            @endif
        </div>
    </div>
</div>
