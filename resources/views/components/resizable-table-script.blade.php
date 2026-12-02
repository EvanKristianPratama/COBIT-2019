{{--
    Drag-to-resize columns for any <table data-resizable-table="storage-key"> that has a <colgroup>.
    Widths persist per table in localStorage. Include once per page: <x-resizable-table-script />
--}}
@once
    @push('styles')
        <style>
            [data-resizable-table] thead th { position: relative; }
            .col-resize-handle { position: absolute; top: 0; right: -4px; width: 8px; height: 100%; cursor: col-resize; z-index: 3; }
            .col-resize-handle:hover, .col-resize-handle.is-dragging { background: rgba(15, 43, 92, .18); }
            body.is-col-resizing { cursor: col-resize; user-select: none; }
        </style>
    @endpush

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const MIN_WIDTH = 60;

                document.querySelectorAll('table[data-resizable-table]').forEach(function (table) {
                    const cols = Array.from(table.querySelectorAll('colgroup col'));
                    const headers = Array.from(table.querySelectorAll('thead tr:first-child th'));
                    const storageKey = 'table-widths:' + table.dataset.resizableTable;

                    const saved = JSON.parse(localStorage.getItem(storageKey) || 'null');
                    if (Array.isArray(saved) && saved.length === cols.length) {
                        cols.forEach(function (col, i) { col.style.width = saved[i] + 'px'; });
                    }

                    const syncTableWidth = function () {
                        table.style.width = cols.reduce(function (sum, col) { return sum + parseInt(col.style.width, 10); }, 0) + 'px';
                    };
                    syncTableWidth();

                    headers.forEach(function (th, i) {
                        if (!cols[i]) { return; }
                        const handle = document.createElement('span');
                        handle.className = 'col-resize-handle';
                        handle.title = 'Tarik untuk ubah lebar, klik dua kali untuk reset';
                        th.appendChild(handle);

                        handle.addEventListener('dblclick', function () {
                            localStorage.removeItem(storageKey);
                            window.location.reload();
                        });

                        handle.addEventListener('mousedown', function (event) {
                            event.preventDefault();
                            const startX = event.pageX;
                            const startWidth = parseInt(cols[i].style.width, 10) || th.offsetWidth;
                            handle.classList.add('is-dragging');
                            document.body.classList.add('is-col-resizing');

                            const onMove = function (moveEvent) {
                                cols[i].style.width = Math.max(MIN_WIDTH, startWidth + moveEvent.pageX - startX) + 'px';
                                syncTableWidth();
                            };
                            const onUp = function () {
                                handle.classList.remove('is-dragging');
                                document.body.classList.remove('is-col-resizing');
                                document.removeEventListener('mousemove', onMove);
                                document.removeEventListener('mouseup', onUp);
                                localStorage.setItem(storageKey, JSON.stringify(cols.map(function (col) { return parseInt(col.style.width, 10); })));
                            };

                            document.addEventListener('mousemove', onMove);
                            document.addEventListener('mouseup', onUp);
                        });
                    });
                });
            });
        </script>
    @endpush
@endonce
