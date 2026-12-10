<div class="modal fade" id="discardUploadModal" tabindex="-1" aria-labelledby="discardUploadModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-body p-4 text-center">
                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle" style="width: 52px; height: 52px; background: #fef2f2; color: #dc2626;">
                    <i class="bx bx-x-circle font-size-28"></i>
                </div>
                <h5 class="font-size-16 fw-bold text-dark mb-1" id="discardUploadModalLabel">Discard This Upload?</h5>
                <p class="text-muted font-size-12 mb-4">
                    Your previewed changes will be cleared and no records will be modified.
                </p>

                <form action="{{ route('admin.excel.cancel', $token) }}" method="POST" class="d-flex justify-content-center gap-2">
                    @csrf
                    <button type="button" class="btn btn-light border rounded-pill px-3 font-size-12 fw-medium" data-bs-dismiss="modal">
                        Keep Reviewing
                    </button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4 font-size-12 fw-bold">
                        Discard Upload
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
