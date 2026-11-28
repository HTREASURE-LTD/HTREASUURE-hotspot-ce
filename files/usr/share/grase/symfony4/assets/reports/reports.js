// Reports page charts (Chart.js, registered piece by piece to keep the bundle small)
import {
    Chart, BarController, LineController, BarElement, LineElement, PointElement,
    CategoryScale, LinearScale, Tooltip, Legend,
} from 'chart.js';
import './reports.scss';

Chart.register(BarController, LineController, BarElement, LineElement, PointElement, CategoryScale, LinearScale, Tooltip, Legend);

const UNITS = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];

/** Same binary units as the format_bytes Twig filter */
export function formatBytes(bytes) {
    let value = Math.max(0, Number(bytes) || 0);
    let unit = 0;
    while (value >= 1024 && unit < UNITS.length - 1) {
        value /= 1024;
        unit++;
    }
    return unit === 0 ? `${value} B` : `${value.toFixed(value < 10 ? 2 : 1)} ${UNITS[unit]}`;
}

function themeColours() {
    const css = getComputedStyle(document.documentElement);
    const v = (name) => css.getPropertyValue(name).trim();
    return {
        text: v('--bs-secondary-color') || '#6c757d',
        grid: v('--bs-border-color-translucent') || 'rgba(0,0,0,.1)',
        download: v('--bs-primary') || '#0d6efd',
        upload: v('--bs-info') || '#0dcaf0',
        sessions: v('--bs-warning') || '#ffc107',
        hourly: v('--bs-success') || '#198754',
    };
}

function applyTheme(chart, c) {
    Object.values(chart.options.scales).forEach((scale) => {
        scale.ticks.color = c.text;
        scale.grid.color = c.grid;
        if (scale.title) scale.title.color = c.text;
    });
    chart.options.plugins.legend.labels.color = c.text;
}

const el = document.getElementById('report-data');
if (el) {
    const data = JSON.parse(el.textContent);
    const c = themeColours();
    // Plot the data axis in one unit (e.g. GiB) so its ticks fall on round numbers
    const maxDay = Math.max(1, ...data.download.map((d, i) => d + data.upload[i]));
    const unit = Math.min(Math.floor(Math.log(maxDay) / Math.log(1024)), UNITS.length - 1);
    const scale = 1024 ** unit;
    const inUnit = (values) => values.map((v) => v / scale);
    const charts = [];

    charts.push(new Chart(document.getElementById('chart-daily'), {
        data: {
            labels: data.days,
            datasets: [
                { type: 'bar', label: data.labels.download, data: inUnit(data.download), backgroundColor: c.download, stack: 'data', yAxisID: 'bytes', order: 2 },
                { type: 'bar', label: data.labels.upload, data: inUnit(data.upload), backgroundColor: c.upload, stack: 'data', yAxisID: 'bytes', order: 2 },
                { type: 'line', label: data.labels.sessions, data: data.sessions, borderColor: c.sessions, backgroundColor: c.sessions, yAxisID: 'sessions', tension: 0.3, pointRadius: 2, order: 1 },
            ],
        },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                x: { stacked: true, ticks: { autoSkip: true, maxRotation: 0 }, grid: { display: false } },
                bytes: { stacked: true, beginAtZero: true, position: 'left', ticks: { callback: (value) => `${value} ${UNITS[unit]}` }, grid: {} },
                sessions: { beginAtZero: true, position: 'right', ticks: { precision: 0 }, grid: { drawOnChartArea: false } },
            },
            plugins: {
                legend: { position: 'bottom', labels: {} },
                tooltip: {
                    callbacks: {
                        label: (ctx) => `${ctx.dataset.label}: ${ctx.dataset.yAxisID === 'bytes' ? formatBytes(ctx.parsed.y * scale) : ctx.parsed.y}`,
                    },
                },
            },
        },
    }));

    charts.push(new Chart(document.getElementById('chart-hourly'), {
        type: 'bar',
        data: {
            labels: data.hourly.map((_, h) => String(h).padStart(2, '0')),
            datasets: [{ label: data.labels.sessions, data: data.hourly, backgroundColor: c.hourly, borderRadius: 3 }],
        },
        options: {
            maintainAspectRatio: false,
            scales: {
                x: { ticks: { autoSkip: true, maxRotation: 0 }, grid: { display: false } },
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: {} },
            },
            plugins: { legend: { display: false, labels: {} }, tooltip: { callbacks: { title: (items) => `${items[0].label}:00` } } },
        },
    }));

    charts.forEach((chart) => { applyTheme(chart, c); chart.update(); });

    // Follow the admin's light/dark toggle
    new MutationObserver(() => {
        const colours = themeColours();
        charts.forEach((chart) => { applyTheme(chart, colours); chart.update('none'); });
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
}
