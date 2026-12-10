@php
    $eligibleDeleteItems = collect($items)->where('action', 'delete')->values();
@endphp

<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-labelledby="deleteConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header text-white px-4 py-3 border-0" style="background: #be123c;">
                <div class="d-flex align-items-center">
                    <div class="bg-white text-danger rounded-circle p-2 me-3 d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="bx bx-trash font-size-20"></i>
                    </div>
                    <div>
                        <h5 class="modal-title font-size-16 fw-bold mb-0 text-white" id="deleteConfirmModalLabel">
                            Confirm Bulk Deletion
                        </h5>
                        <p class="text-white-50 font-size-12 mb-0">Explicit Authorization Required</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form action="{{ route('admin.excel.commit', $token) }}" method="POST">
                @csrf
                <input type="hidden" name="confirm_deletions" value="1">
                <div class="modal-body p-4">
                    <p class="font-size-13 text-dark mb-2">
                        You are about to soft-delete <strong>{{ $deleteEligibleCount }}</strong> record(s) along with your other approved changes:
                    </p>

                    <div class="border rounded p-2.5 mb-3 bg-light" style="max-height: 160px; overflow-y: auto;">
                        <ul class="list-unstyled mb-0 font-size-12">
                            @foreach($eligibleDeleteItems as $delItem)
                                <li class="py-1 d-flex align-items-center justify-content-between border-bottom">
                                    <span class="fw-bold text-dark"><i class="bx bx-trash text-danger me-1"></i> {{ $delItem['identifier'] }}</span>
                                    <span class="text-muted">Row {{ $delItem['excel_row'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="alert alert-light border font-size-12 mb-3">
                        <i class="bx bx-shield-quarter text-primary me-1"></i>
                        Deletion uses the application's safe soft-delete mechanism. Dependencies will be rechecked during commit, and any blocked deletion requests will not be executed.
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="confirmDeletionCheckbox" required>
                        <label class="form-check-label font-size-12 fw-semibold text-dark" for="confirmDeletionCheckbox">
                            I confirm that I want to soft-delete these {{ $deleteEligibleCount }} record(s).
                        </label>
                    </div>
                </div>

                <div class="modal-footer bg-light border-0 px-4 py-3">
                    <button type="button" class="btn btn-light border rounded-pill px-3 font-size-12" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="confirmDeletionSubmitBtn" class="btn btn-danger rounded-pill px-4 font-size-12 fw-bold" disabled>
                        <i class="bx bx-check-double me-1"></i> Authorize &amp; Commit Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
