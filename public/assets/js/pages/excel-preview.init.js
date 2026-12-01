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
    });
})();
