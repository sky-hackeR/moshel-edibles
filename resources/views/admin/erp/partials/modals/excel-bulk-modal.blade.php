{{-- 
    Reusable Excel Bulk Multi-Sheet Import/Export Modal Component
    Parameters:
    $modalId       => e.g. 'bulkIngredientsModal'
    $title         => e.g. 'Ingredients & Raw Materials'
    $subtitle      => Optional domain-specific subtitle
    $icon          => Optional Boxicons class (e.g. 'bx-leaf')
    $accent        => Optional hex color (e.g. '#059669')
    $downloadRoute => route('admin.excel.ingredients.download')
    $uploadRoute   => route('admin.excel.ingredients.upload')
    $sheetsDesc    => array of sheet descriptions
--}}
@php
    $modalAccent = $accent ?? '#059669';
    $modalIcon   = $icon ?? 'bx-spreadsheet';
    $modalSub    = $subtitle ?? 'Guided Multi-Sheet Workbook & Bulk Manager';
    $canDownload = $canDownload ?? true;
    $canUpload   = $canUpload ?? true;
    $uploadAcknowledgement = $uploadAcknowledgement ?? null;
@endphp

@include('shared.components.skeleton-styles')

<div class="modal fade excel-bulk-modal" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true" style="--bulk-accent: {{ $modalAccent }};">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow-lg position-relative">
            <div class="excel-bulk-modal-header d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="excel-bulk-icon-badge">
                        <i class="bx {{ $modalIcon }}"></i>
                    </div>
                    <div>
                        <h5 class="modal-title font-size-16 fw-bold mb-0 text-white" id="{{ $modalId }}Label">
                            {{ $title }} — Excel Workbook
                        </h5>
                        <p class="text-white-50 font-size-12 mb-0">{{ $modalSub }}</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                {{-- STEP 1: DOWNLOAD WORKBOOK --}}
                <div class="excel-download-card mb-4">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                        <div>
                            <span class="badge bg-dark text-white text-uppercase font-size-10 mb-1 px-2 py-1 rounded-pill">
                                Step 1 • Download Workbook
                            </span>
                            <h6 class="fw-bold mb-1 font-size-14 text-dark">Get Your Latest Excel Workbook (.xlsx)</h6>
                            <p class="text-muted font-size-12 mb-0">
                                Includes your current records, clear instructions, and built-in dropdown validations.
                            </p>
                        </div>
                        @if($canDownload)
                            <a href="{{ $downloadRoute }}" class="btn btn-success rounded-pill px-4 py-2 font-size-13 fw-semibold shadow-sm" style="background-color: {{ $modalAccent }}; border-color: {{ $modalAccent }};">
                                <i class="bx bx-download me-1 font-size-16"></i> Download Workbook
                            </a>
                        @else
                            <span class="badge bg-light text-muted border">Download not assigned</span>
                        @endif
                    </div>
                </div>

                {{-- WORKBOOK SHEETS OVERVIEW --}}
                @if(isset($sheetsDesc) && is_array($sheetsDesc) && count($sheetsDesc) > 0)
                    <div class="mb-4">
                        <h6 class="font-size-11 fw-bold text-uppercase text-muted mb-2" style="letter-spacing: 0.5px;">
                            <i class="bx bx-layer me-1" style="color: {{ $modalAccent }};"></i> What's Inside This Workbook
                        </h6>
                        <div class="row g-2">
                            @foreach($sheetsDesc as $sheetName => $sheetInfo)
                                <div class="col-md-6">
                                    <div class="excel-sheet-card">
                                        <div class="d-flex align-items-start gap-2">
                                            <i class="bx bxs-spreadsheet font-size-18 mt-0.5" style="color: {{ $modalAccent }};"></i>
                                            <div>
                                                <span class="fw-bold font-size-12 text-dark d-block">{{ $sheetName }}</span>
                                                <p class="text-muted font-size-11 mb-0">{{ $sheetInfo }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- STEP 2: DROPZONE UPLOAD --}}
                @if($canUpload)
                <div class="border-top pt-3">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <div>
                            <span class="badge bg-primary text-uppercase font-size-10 mb-1 px-2 py-1 rounded-pill">
                                Step 2 • Upload &amp; Review
                            </span>
                            <h6 class="fw-bold mb-0 font-size-14 text-dark">Upload Completed Workbook</h6>
                        </div>
                        <span class="text-muted font-size-11">
                            <i class="bx bx-shield-quarter text-success me-1"></i> Previewed before any changes apply
                        </span>
                    </div>
                    <p class="text-muted font-size-12 mb-3">
                        Drop your edited workbook below. You will see a clear summary of additions, updates, removals, and any items needing attention before confirming.
                    </p>

                    <form action="{{ $uploadRoute }}" method="POST" enctype="multipart/form-data" data-excel-upload-form>
                        @csrf
                        <div class="excel-dropzone mb-3" data-excel-dropzone>
                            <input type="file" name="excel_file" class="d-none excel-dropzone-input" accept=".xlsx,.xls,.csv" required>

                            <div class="excel-dropzone-empty">
                                <div class="excel-dropzone-icon">
                                    <i class="bx bx-cloud-upload"></i>
                                </div>
                                <h6 class="fw-bold text-dark font-size-13 mb-1">Drag &amp; drop your Excel workbook here</h6>
                                <p class="text-muted font-size-12 mb-0">
                                    or <span class="fw-semibold text-decoration-underline" style="color: {{ $modalAccent }};">browse from your computer</span> · Supports .xlsx, .xls, .csv (Max 10MB)
                                </p>
                            </div>

                            <div class="excel-dropzone-selected d-none">
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 text-start">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="excel-dropzone-icon">
                                            <i class="bx bxs-file"></i>
                                        </div>
                                        <div>
                                            <span class="fw-bold text-dark font-size-13 d-block excel-dropzone-filename">workbook.xlsx</span>
                                            <span class="text-muted font-size-11 excel-dropzone-filesize">0 KB · Ready to preview</span>
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 font-size-11 excel-dropzone-clear">
                                        <i class="bx bx-x me-1"></i> Change File
                                    </button>
                                </div>
                            </div>
                        </div>

                        @if(is_array($uploadAcknowledgement) && !empty($uploadAcknowledgement['field']) && !empty($uploadAcknowledgement['label']))
                            <div class="form-check border rounded-3 bg-light p-3 mb-3 text-start">
                                <input class="form-check-input ms-0 me-2" type="checkbox" value="1"
                                    id="{{ $modalId }}Acknowledgement"
                                    name="{{ $uploadAcknowledgement['field'] }}"
                                    required>
                                <label class="form-check-label font-size-12 text-dark fw-semibold" for="{{ $modalId }}Acknowledgement">
                                    {{ $uploadAcknowledgement['label'] }}
                                </label>
                                @if(!empty($uploadAcknowledgement['help']))
                                    <small class="d-block text-muted font-size-11 mt-1">{{ $uploadAcknowledgement['help'] }}</small>
                                @endif
                            </div>
                        @endif

                        <div class="d-flex justify-content-end gap-2 pt-1">
                            <button type="button" class="btn btn-light border rounded-pill px-3 font-size-12" data-bs-dismiss="modal" data-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary rounded-pill px-4 font-size-12 fw-semibold shadow-sm excel-upload-submit" disabled>
                                <i class="bx bx-show me-1 font-size-14"></i> Preview &amp; Analyze Changes
                            </button>
                        </div>
                    </form>
                </div>
                @else
                    <div class="border-top pt-3 text-muted font-size-12">
                        <i class="bx bx-lock-alt me-1"></i> Upload and preview access is not assigned to this account.
                    </div>
                @endif
            </div>

            <div class="moshel-excel-analysis-skeleton d-none" data-excel-analysis-skeleton aria-hidden="true">
                <div class="moshel-excel-analysis-card" role="status" aria-live="polite">
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <span class="moshel-skeleton flex-shrink-0" style="width: 42px; height: 42px; border-radius: 12px;"></span>
                        <div class="flex-grow-1">
                            <span class="moshel-skeleton moshel-skeleton-line" style="width: 58%;"></span>
                            <span class="moshel-skeleton moshel-skeleton-line mb-0" style="width: 82%;"></span>
                        </div>
                    </div>
                    <span class="moshel-skeleton moshel-skeleton-line" style="width: 100%;"></span>
                    <span class="moshel-skeleton moshel-skeleton-line" style="width: 92%;"></span>
                    <span class="moshel-skeleton moshel-skeleton-line mb-4" style="width: 70%;"></span>
                    <p class="text-center text-muted font-size-12 mb-0">Preparing your workbook preview&hellip;</p>
                </div>
            </div>
        </div>
    </div>
</div>
