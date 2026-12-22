/**
 * Loads the DataTables stack only on pages that render an application table.
 * Plain HTML tables remain fully usable while the optional enhancement loads.
 */
(function () {
    'use strict';

    var loaderScript = document.currentScript;
    var assetsRoot = loaderScript && loaderScript.src
        ? loaderScript.src.replace(/\/js\/pages\/lazy-datatables\.init\.js(?:\?.*)?$/, '')
        : '/assets';

    function asset(path) {
        return assetsRoot + '/' + path;
    }

    function loadStyle(path) {
        return new Promise(function (resolve, reject) {
            if (document.querySelector('link[data-moshel-asset="' + path + '"]')) {
                resolve();
                return;
            }

            var link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = asset(path);
            link.dataset.moshelAsset = path;
            link.onload = resolve;
            link.onerror = reject;
            document.head.appendChild(link);
        });
    }

    function loadScript(path) {
        return new Promise(function (resolve, reject) {
            if (document.querySelector('script[data-moshel-asset="' + path + '"]')) {
                resolve();
                return;
            }

            var script = document.createElement('script');
            script.src = asset(path);
            script.dataset.moshelAsset = path;
            script.onload = resolve;
            script.onerror = reject;
            document.body.appendChild(script);
        });
    }

    function loadSequentially(paths) {
        return paths.reduce(function (chain, path) {
            return chain.then(function () {
                return loadScript(path);
            });
        }, Promise.resolve());
    }

    function loadDataTables() {
        var plainTable = document.querySelector('#datatable');
        var exportTable = document.querySelector('#datatable-buttons');

        if (!plainTable && !exportTable) {
            return;
        }

        var styles = [
            'libs/datatables.net-bs4/css/dataTables.bootstrap4.min.css',
            'libs/datatables.net-responsive-bs4/css/responsive.bootstrap4.min.css'
        ];
        var scripts = [
            'libs/datatables.net/js/jquery.dataTables.min.js',
            'libs/datatables.net-bs4/js/dataTables.bootstrap4.min.js'
        ];

        if (exportTable) {
            styles.push('libs/datatables.net-buttons-bs4/css/buttons.bootstrap4.min.css');
            scripts.push(
                'libs/datatables.net-buttons/js/dataTables.buttons.min.js',
                'libs/datatables.net-buttons-bs4/js/buttons.bootstrap4.min.js',
                'libs/jszip/jszip.min.js',
                'libs/pdfmake/build/pdfmake.min.js',
                'libs/pdfmake/build/vfs_fonts.js',
                'libs/datatables.net-buttons/js/buttons.html5.min.js',
                'libs/datatables.net-buttons/js/buttons.print.min.js',
                'libs/datatables.net-buttons/js/buttons.colVis.min.js'
            );
        }

        scripts.push(
            'libs/datatables.net-responsive/js/dataTables.responsive.min.js',
            'libs/datatables.net-responsive-bs4/js/responsive.bootstrap4.min.js',
            'js/pages/datatables.init.js'
        );

        Promise.all(styles.map(loadStyle))
            .then(function () {
                return loadSequentially(scripts);
            })
            .then(function () {
                document.dispatchEvent(new CustomEvent('moshel:datatables-ready'));
            })
            .catch(function (error) {
                // A table remains readable and usable as normal HTML if this optional enhancement cannot load.
                console.warn('DataTables enhancement was not loaded:', error);
            });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadDataTables, { once: true });
    } else {
        loadDataTables();
    }
})();
