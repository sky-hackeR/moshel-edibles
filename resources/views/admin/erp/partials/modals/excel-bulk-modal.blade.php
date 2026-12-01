{{-- 
    Reusable Excel Bulk Multi-Sheet Import/Export Modal Component
    Parameters:
    $modalId       => e.g. 'bulkIngredientsExcelModal'
    $title         => e.g. 'Ingredients & Raw Materials'
    $downloadRoute => route('admin.excel.ingredients.download')
    $uploadRoute   => route('admin.excel.ingredients.upload')
    $sheetsDesc    => array of sheet descriptions
--}}

<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header bg-dark text-white px-4 py-3 border-0">
                <div class="d-flex align-items-center">
                    <div class="bg-success text-white rounded-circle p-2 me-3 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px;">
                        <i class="bx bxs-file-export font-size-22"></i>
                    </div>
                    <div>
                        <h5 class="modal-title font-size-16 fw-bold mb-0 text-white" id="{{ $modalId }}Label">
                            {{ $title }} — Smart Excel Workbook
                        </h5>
                        <p class="text-white-50 font-size-12 mb-0">Multi-Sheet Interactive ERP Template & Bulk Processor</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                {{-- STEP 1: DOWNLOAD WORKBOOK --}}
                <div class="card bg-light border-0 mb-4" style="border-radius: 12px;">
                    <div class="card-body p-3">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <div>
                                <span class="badge bg-primary text-uppercase font-size-10 mb-1">Step 1 • Export / Template</span>
                                <h6 class="fw-bold mb-1 font-size-14 text-dark">Download Smart Excel Workbook (.xlsx)</h6>
                                <p class="text-muted font-size-12 mb-0">
                                    Contains live database snapshot, instructions, and data validation rules.
                                </p>
                            </div>
                            <a href="{{ $downloadRoute }}" class="btn btn-success rounded-pill px-4 py-2 font-size-13 fw-semibold shadow-sm">
                                <i class="bx bx-download me-1 font-size-16"></i> Download Excel Book
                            </a>
                        </div>
                    </div>
                </div>

                {{-- WORKBOOK SHEETS OVERVIEW --}}
                <div class="mb-4">
                    <h6 class="font-size-12 fw-bold text-uppercase text-muted mb-2 tracking-wider">
                        <i class="bx bx-layer me-1 text-primary"></i> Workbook Multi-Sheet Architecture
                    </h6>
                    <div class="row g-2">
                        @if(isset($sheetsDesc) && is_array($sheetsDesc))
                            @foreach($sheetsDesc as $sheetName => $sheetInfo)
                                <div class="col-md-6">
                                    <div class="border rounded p-2.5 h-100 bg-white" style="border-color: #e2e8f0 !important;">
                                        <div class="d-flex align-items-start">
                                            <i class="bx bxs-spreadsheet text-success font-size-18 me-2 mt-0.5"></i>
                                            <div>
                                                <span class="fw-bold font-size-12 text-dark">{{ $sheetName }}</span>
                                                <p class="text-muted font-size-11 mb-0 line-clamp-2">{{ $sheetInfo }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        @endif
                    </div>
                </div>

                {{-- STEP 2: UPLOAD WORKBOOK --}}
                <div class="border-top pt-3">
                    <span class="badge bg-success text-uppercase font-size-10 mb-1">Step 2 • Bulk Import</span>
                    <h6 class="fw-bold mb-2 font-size-14 text-dark">Upload Completed Workbook</h6>
                    <p class="text-muted font-size-12 mb-3">
                        Upload the completed workbook. The system will first simulate a <strong>Dry-Run Preview</strong> showing you all detected additions, modifications, and unchanged rows so you can review and confirm before anything touches the database.
                    </p>

                    <form action="{{ $uploadRoute }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label font-size-12 fw-medium text-dark">Choose .xlsx or .xls file</label>
                            <input type="file" name="excel_file" class="form-control" accept=".xlsx,.xls,.csv" required>
                            <div class="form-text font-size-11">Max size: 10MB. Automatically verified against live database models.</div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 pt-2">
                            <button type="button" class="btn btn-light rounded-pill px-3 font-size-12" data-bs-dismiss="modal" data-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary rounded-pill px-4 font-size-12 fw-semibold shadow-sm">
                                <i class="bx bx-show me-1 font-size-14"></i> Preview &amp; Analyze Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
