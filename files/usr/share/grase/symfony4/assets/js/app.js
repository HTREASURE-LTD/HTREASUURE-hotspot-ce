// HT Hotspot CE admin: AdminLTE 4 + Bootstrap 5.3 + DataTables 3
import * as bootstrap from 'bootstrap';
import 'admin-lte';
import DataTable from 'datatables.net-bs5';

// jQuery is kept only for page scripts that still use it (pageJs) and the JSON viewer
const $ = require('jquery');
global.$ = global.jQuery = $;
require('jquery.json-viewer/json-viewer/jquery.json-viewer.js');

require('../css/global.scss');

global.bootstrap = bootstrap;
global.DataTable = DataTable;

// Colour mode: follow the system unless the admin picked one (toggle in the header)
const THEME_KEY = 'ht-admin-theme';
function storedTheme() {
    try { return localStorage.getItem(THEME_KEY); } catch { return null; }
}
function applyTheme(theme) {
    const resolved = theme === 'auto' || !theme
        ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
        : theme;
    document.documentElement.setAttribute('data-bs-theme', resolved);
    document.querySelectorAll('[data-theme-icon]').forEach((el) => {
        el.textContent = resolved === 'dark' ? 'dark_mode' : 'light_mode';
    });
}
applyTheme(storedTheme());
window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => applyTheme(storedTheme()));

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            try { localStorage.setItem(THEME_KEY, next); } catch { /* private mode */ }
            applyTheme(next);
        });
    });

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
    document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => new bootstrap.Popover(el));

    // Tables marked .dataTable get sorting, search and paging; options come from data-* attributes
    document.querySelectorAll('table.dataTable').forEach((table) => {
        if (!DataTable.isDataTable(table) && !table.hasAttribute('data-manual-init')) {
            new DataTable(table);
        }
    });

    // Page specific scripts
    if (typeof window.pageJs === 'function') {
        window.pageJs($, DataTable);
    }

    // JSON viewer (audit log context)
    $('.json-renderer').each(function () {
        const jsondata = $(this).data('json');
        if (jsondata && jsondata.length !== 0) {
            $(this).jsonViewer(jsondata, { collapsed: true });
        }
    });
});
