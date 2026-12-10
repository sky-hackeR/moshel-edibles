<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl">
        <div class="preview-kpi-card" style="border-left: 4px solid #10b981;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted text-uppercase fw-semibold font-size-11">New</span>
                    <h3 class="fw-bold mb-0 mt-1" style="color: #059669;">{{ $summary['create'] }}</h3>
                    <small class="text-muted font-size-11">
                        To create{{ $restoreCount > 0 ? " · {$restoreCount} to restore" : '' }}
                    </small>
                </div>
                <div class="preview-kpi-icon tone-create">
                    <i class="bx bx-plus-circle"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl">
        <div class="preview-kpi-card" style="border-left: 4px solid #f59e0b;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted text-uppercase fw-semibold font-size-11">Updated</span>
                    <h3 class="fw-bold mb-0 mt-1" style="color: #d97706;">{{ $summary['update'] }}</h3>
                    <small class="text-muted font-size-11">Modified rows</small>
                </div>
                <div class="preview-kpi-icon tone-update">
                    <i class="bx bx-edit"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl">
        <div class="preview-kpi-card" style="border-left: 4px solid {{ $deleteEligibleCount > 0 ? '#e11d48' : '#cbd5e1' }};">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted text-uppercase fw-semibold font-size-11">Delete (Eligible)</span>
                    <h3 class="fw-bold mb-0 mt-1" style="color: {{ $deleteEligibleCount > 0 ? '#e11d48' : '#64748b' }};">{{ $deleteEligibleCount }}</h3>
                    <small class="text-muted font-size-11">{{ $deleteBlockedCount }} blocked</small>
                </div>
                <div class="preview-kpi-icon {{ $deleteEligibleCount > 0 ? 'tone-delete' : 'tone-unchanged' }}">
                    <i class="bx bx-trash"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl">
        <div class="preview-kpi-card" style="border-left: 4px solid #64748b;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted text-uppercase fw-semibold font-size-11">Unchanged</span>
                    <h3 class="fw-bold mb-0 mt-1 text-secondary">{{ $summary['unchanged'] }}</h3>
                    <small class="text-muted font-size-11">{{ $omittedCount }} omitted</small>
                </div>
                <div class="preview-kpi-icon tone-unchanged">
                    <i class="bx bx-check-double"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl">
        <div class="preview-kpi-card" style="border-left: 4px solid {{ $blockingErrorCount > 0 ? '#dc2626' : ($duplicateCount > 0 ? '#ea580c' : '#cbd5e1') }};">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-muted text-uppercase fw-semibold font-size-11">Blocking Errors</span>
                    <h3 class="fw-bold mb-0 mt-1" style="color: {{ $blockingErrorCount > 0 ? '#dc2626' : '#64748b' }};">{{ $blockingErrorCount }}</h3>
                    <small class="text-muted font-size-11">{{ $duplicateCount }} fuzzy warning(s)</small>
                </div>
                <div class="preview-kpi-icon {{ $blockingErrorCount > 0 ? 'tone-error' : ($duplicateCount > 0 ? 'tone-duplicate' : 'tone-unchanged') }}">
                    <i class="bx bx-error-alt"></i>
                </div>
            </div>
        </div>
    </div>
</div>
