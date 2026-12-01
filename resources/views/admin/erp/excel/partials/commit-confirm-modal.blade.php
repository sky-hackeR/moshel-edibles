<div class="modal fade" id="commitConfirmModal" tabindex="-1" aria-labelledby="commitConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-body p-4 text-center">
                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle" style="width: 52px; height: 52px; background: #ecfdf5; color: #059669;">
                    <i class="bx bx-check-shield font-size-28"></i>
                </div>
                <h5 class="font-size-16 fw-bold text-dark mb-1" id="commitConfirmModalLabel">Apply These Changes?</h5>
                <p class="text-muted font-size-12 mb-4">
                    This will apply <strong>{{ $actionableCount }}</strong> pending change(s) to your records.
                </p>

                <form action="{{ route('admin.excel.commit', $token) }}" method="POST" class="d-flex justify-content-center gap-2">
                    @csrf
                    <button type="button" class="btn btn-light border rounded-pill px-3 font-size-12 fw-medium" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 font-size-12 fw-bold">
                        Confirm &amp; Apply
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
