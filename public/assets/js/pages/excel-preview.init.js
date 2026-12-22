/**
 * Moshel Shared Excel Bulk Preview Interactive Controller
 */
(function () {
    'use strict';

    window.filterExcelPreviewRows = function (type, btn) {
        var rows = document.querySelectorAll('.diff-row');
        var buttons = document.querySelectorAll('.preview-filter-btn');

        buttons.forEach(function (b) {
            b.classList.remove('is-active');
        });

        var activeBtn = btn || (window.event ? window.event.target : null);
        if (activeBtn) {
            activeBtn.classList.add('is-active');
        }

        rows.forEach(function (row) {
            if (type === 'all') {
                row.style.display = '';
            } else if (type === 'changes') {
                row.style.display = row.classList.contains('diff-type-unchanged') ? 'none' : '';
            } else if (row.classList.contains('diff-type-' + type)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    };

    document.addEventListener('DOMContentLoaded', function () {
        var changesBtn = document.getElementById('filterChangesBtn');
        if (changesBtn) {
            window.filterExcelPreviewRows('changes', changesBtn);
        }

        var deleteCheckbox = document.getElementById('confirmDeletionCheckbox');
        var deleteSubmitBtn = document.getElementById('confirmDeletionSubmitBtn');
        if (deleteCheckbox && deleteSubmitBtn) {
            deleteCheckbox.addEventListener('change', function () {
                deleteSubmitBtn.disabled = !deleteCheckbox.checked;
            });
        }

        var editModalEl = document.getElementById('editPreviewRowModal');
        var editForm = document.getElementById('editPreviewRowForm');
        var clearBtn = document.getElementById('clearPreviewRowBtn');
        var clearInput = document.getElementById('editPreviewClearRow');

        if (editModalEl && editForm) {
            document.querySelectorAll('.js-edit-preview-row').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var rowNum = btn.getAttribute('data-excel-row') || '';
                    document.getElementById('editPreviewExcelRow').value = rowNum;
                    document.getElementById('editPreviewRowTitle').textContent = 'Row ' + rowNum;
                    if (clearInput) {
                        clearInput.value = '0';
                    }
                    document.getElementById('editPreviewAction').value = btn.getAttribute('data-action') || '';
                    document.getElementById('editPreviewName').value = btn.getAttribute('data-name') || '';
                    document.getElementById('editPreviewUnit').value = btn.getAttribute('data-unit') || '';
                    document.getElementById('editPreviewNumeric').value = btn.getAttribute('data-numeric') || '';
                    document.getElementById('editPreviewStatus').value = btn.getAttribute('data-status') || 'Active';

                    var issueAlert = document.getElementById('editPreviewIssueAlert');
                    var issueText = document.getElementById('editPreviewIssueText');
                    var issueMsg = btn.getAttribute('data-issue') || '';
                    if (issueAlert && issueText) {
                        if (issueMsg.trim() !== '') {
                            issueText.textContent = issueMsg;
                            issueAlert.classList.remove('d-none');
                            issueAlert.classList.add('d-flex');
                        } else {
                            issueText.textContent = '';
                            issueAlert.classList.add('d-none');
                            issueAlert.classList.remove('d-flex');
                        }
                    }

                    bootstrap.Modal.getOrCreateInstance(editModalEl).show();
                });
            });

            if (clearBtn && clearInput) {
                clearBtn.addEventListener('click', function () {
                    clearInput.value = '1';
                    editForm.submit();
                });
            }
        }
    });
})();
