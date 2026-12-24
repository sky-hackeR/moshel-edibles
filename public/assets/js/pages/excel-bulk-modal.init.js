/**
 * Moshel Reusable Excel Bulk Modal Dropzone Controller
 */
(function () {
    'use strict';

    function formatBytes(bytes) {
        if (!bytes) return '0 KB';
        var kb = bytes / 1024;
        if (kb < 1024) return kb.toFixed(1) + ' KB';
        return (kb / 1024).toFixed(2) + ' MB';
    }

    function initDropzone(zone) {
        var form = zone.closest('form');
        var input = zone.querySelector('.excel-dropzone-input');
        var emptyState = zone.querySelector('.excel-dropzone-empty');
        var fileState = zone.querySelector('.excel-dropzone-selected');
        var fileNameEl = zone.querySelector('.excel-dropzone-filename');
        var fileSizeEl = zone.querySelector('.excel-dropzone-filesize');
        var clearBtn = zone.querySelector('.excel-dropzone-clear');
        var submitBtn = form ? form.querySelector('.excel-upload-submit') : null;
        var modal = zone.closest('.excel-bulk-modal');
        var analysisSkeleton = modal ? modal.querySelector('[data-excel-analysis-skeleton]') : null;

        if (!input) return;

        function updateUI(file) {
            if (file) {
                zone.classList.add('has-file');
                if (emptyState) emptyState.classList.add('d-none');
                if (fileState) fileState.classList.remove('d-none');
                if (fileNameEl) fileNameEl.textContent = file.name;
                if (fileSizeEl) fileSizeEl.textContent = formatBytes(file.size);
                if (submitBtn) submitBtn.disabled = false;
            } else {
                zone.classList.remove('has-file');
                if (emptyState) emptyState.classList.remove('d-none');
                if (fileState) fileState.classList.add('d-none');
                if (submitBtn) submitBtn.disabled = true;
            }
        }

        zone.addEventListener('click', function (e) {
            if (clearBtn && (e.target === clearBtn || clearBtn.contains(e.target))) {
                return;
            }
            input.click();
        });

        input.addEventListener('change', function () {
            var file = input.files && input.files[0] ? input.files[0] : null;
            updateUI(file);
        });

        zone.addEventListener('dragover', function (e) {
            e.preventDefault();
            zone.classList.add('is-dragover');
        });

        zone.addEventListener('dragleave', function () {
            zone.classList.remove('is-dragover');
        });

        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('is-dragover');
            var files = e.dataTransfer ? e.dataTransfer.files : null;
            if (files && files.length) {
                try {
                    var dt = new DataTransfer();
                    dt.items.add(files[0]);
                    input.files = dt.files;
                } catch (err) {
                    // Fallback if DataTransfer constructor is restricted
                }
                updateUI(files[0]);
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                input.value = '';
                updateUI(null);
            });
        }

        if (form && submitBtn) {
            form.dataset.defaultSubmitHtml = submitBtn.innerHTML;

            form.addEventListener('submit', function (event) {
                if (!input.files || !input.files.length) {
                    return;
                }

                if (form.dataset.submitting === 'true') {
                    event.preventDefault();
                    return;
                }

                form.dataset.submitting = 'true';
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="bx bx-loader-alt bx-spin me-1"></i> Preparing Preview...';
                if (analysisSkeleton) {
                    analysisSkeleton.classList.remove('d-none');
                    analysisSkeleton.setAttribute('aria-hidden', 'false');
                }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-excel-dropzone]').forEach(initDropzone);
    });

    window.addEventListener('pageshow', function () {
        document.querySelectorAll('[data-excel-upload-form]').forEach(function (form) {
            var submitBtn = form.querySelector('.excel-upload-submit');
            var input = form.querySelector('.excel-dropzone-input');
            var modal = form.closest('.excel-bulk-modal');
            var analysisSkeleton = modal ? modal.querySelector('[data-excel-analysis-skeleton]') : null;

            form.dataset.submitting = 'false';
            if (submitBtn) {
                submitBtn.disabled = !input || !input.files || !input.files.length;
                submitBtn.innerHTML = form.dataset.defaultSubmitHtml || '<i class="bx bx-show me-1 font-size-14"></i> Preview &amp; Analyze Changes';
            }
            if (analysisSkeleton) {
                analysisSkeleton.classList.add('d-none');
                analysisSkeleton.setAttribute('aria-hidden', 'true');
            }
        });
    });
})();
