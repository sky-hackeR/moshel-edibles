{{-- Redesigned Edit Staged Excel Row Modal --}}
@php
    $isProductsDomain = $domain === 'products';
    $entityLabel      = $isProductsDomain ? 'Product' : 'Ingredient';
    $unitLabel        = $isProductsDomain ? 'Sales Unit' : 'Base Unit';
    $numericLabel     = $isProductsDomain ? 'Selling Price' : 'Reorder Level';
    $modalAccent      = $isProductsDomain ? '#2563EB' : '#059669';
    $modalIcon        = $isProductsDomain ? 'bx-package' : 'bx-droplet';
@endphp

<div class="modal fade excel-bulk-modal" id="editPreviewRowModal" tabindex="-1" aria-labelledby="editPreviewRowModalLabel" aria-hidden="true" style="--bulk-accent: {{ $modalAccent }};">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <form method="POST" action="{{ route('admin.excel.preview.updateRow', $token) }}" id="editPreviewRowForm">
                @csrf
                <input type="hidden" name="excel_row" id="editPreviewExcelRow" value="">
                <input type="hidden" name="clear_row" id="editPreviewClearRow" value="0">

                <div class="excel-bulk-modal-header d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center gap-3">
                        <div class="excel-bulk-icon-badge">
                            <i class="bx {{ $modalIcon }}"></i>
                        </div>
                        <div>
                            <h5 class="modal-title font-size-16 fw-bold mb-0 text-white" id="editPreviewRowModalLabel">
                                Edit <span id="editPreviewRowTitle">Row</span>
                            </h5>
                            <p class="text-white-50 font-size-12 mb-0">
                                Updates your staged {{ $entityLabel }} workbook and re-runs validation.
                            </p>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-4">
                    {{-- Contextual issue banner (shown automatically when row has an error/warning) --}}
                    <div id="editPreviewIssueAlert" class="alert border-0 d-none align-items-start gap-2 mb-3 py-2.5 px-3" style="background: #fef2f2; color: #991b1b; border-left: 3px solid #dc2626 !important; border-radius: 10px;">
                        <i class="bx bx-error-circle font-size-18 mt-0.5"></i>
                        <div class="font-size-12" id="editPreviewIssueText"></div>
                    </div>

                    {{-- Group 1: Row Action & Visibility --}}
                    <div class="p-3 mb-3 rounded-3 border" style="background: #f8fafc; border-color: #e2e8f0 !important;">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="font-size-11 fw-bold text-uppercase text-muted" style="letter-spacing: 0.4px;">
                                <i class="bx bx-slider-alt me-1" style="color: {{ $modalAccent }};"></i> Row Action &amp; Status
                            </span>
                        </div>
                        <div class="row g-2.5">
                            <div class="col-sm-6">
                                <label for="editPreviewAction" class="form-label font-size-12 fw-semibold text-dark mb-1">Action</label>
                                <select name="action" id="editPreviewAction" class="form-select form-select-sm bg-white">
                                    <option value="">Auto-Detect</option>
                                    <option value="NEW">NEW (Create)</option>
                                    <option value="UPDATE">UPDATE (Modify)</option>
                                    <option value="KEEP">KEEP (Leave As-Is)</option>
                                    <option value="RESTORE">RESTORE (Unarchive)</option>
                                    <option value="DELETE">DELETE (Remove)</option>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label for="editPreviewStatus" class="form-label font-size-12 fw-semibold text-dark mb-1">Catalog Status</label>
                                <select name="status" id="editPreviewStatus" class="form-select form-select-sm bg-white">
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    {{-- Group 2: Record Details --}}
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="editPreviewName" class="form-label font-size-12 fw-semibold text-dark mb-1">{{ $entityLabel }} Name</label>
                            <input type="text" name="name" id="editPreviewName" class="form-control form-control-sm" maxlength="190" placeholder="Enter {{ strtolower($entityLabel) }} name">
                        </div>

                        <div class="col-sm-6">
                            <label for="editPreviewUnit" class="form-label font-size-12 fw-semibold text-dark mb-1">{{ $unitLabel }}</label>
                            @if(!$isProductsDomain && isset($units) && $units->isNotEmpty())
                                <select name="unit" id="editPreviewUnit" class="form-select form-select-sm">
                                    <option value="">Select unit...</option>
                                    @foreach($units as $u)
                                        <option value="{{ $u->symbol }}">{{ $u->symbol }} ({{ $u->name }})</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="text" name="unit" id="editPreviewUnit" class="form-control form-control-sm" maxlength="20" placeholder="e.g. Loaf, Pcs, Box">
                            @endif
                        </div>

                        <div class="col-sm-6">
                            <label for="editPreviewNumeric" class="form-label font-size-12 fw-semibold text-dark mb-1">{{ $numericLabel }}</label>
                            @if($isProductsDomain)
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light fw-semibold text-muted">₦</span>
                                    <input type="number" step="0.01" min="0" name="numeric_value" id="editPreviewNumeric" class="form-control" placeholder="0.00">
                                </div>
                            @else
                                <input type="number" step="any" min="0" name="numeric_value" id="editPreviewNumeric" class="form-control form-control-sm" placeholder="Optional">
                            @endif
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light px-4 py-3 d-flex align-items-center justify-content-between">
                    <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none px-1 fw-semibold font-size-12" id="clearPreviewRowBtn">
                        <i class="bx bx-trash me-1"></i> Remove Row
                    </button>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 font-size-12 fw-medium" data-bs-dismiss="modal">
                            Cancel
                        </button>
                        <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 font-size-12 fw-semibold shadow-sm" style="background-color: {{ $modalAccent }}; border-color: {{ $modalAccent }};">
                            <i class="bx bx-check me-1"></i> Save &amp; Re-Analyze
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
