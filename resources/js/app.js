import './bootstrap';

import Alpine from 'alpinejs';
import { Notyf } from 'notyf';
import 'notyf/notyf.min.css';
import { registerUi } from './ui';
import { renderIcons } from './icons';

window.Alpine = Alpine;
window.Notyf = Notyf;

// Views call lucide.createIcons() after adding icons to the page.
window.lucide = { createIcons: () => renderIcons() };

registerUi(Alpine);
Alpine.start();
renderIcons();

/**
 * Chart.js is about a third of the bundle and only the dashboards draw charts,
 * so the chart manager is fetched the first time a chart canvas is on the page,
 * whether at load or added later.
 */
const CHART_SELECTOR = 'canvas[data-chart-type]';
let chartManager = null;

function startCharts() {
    chartManager ??= import('./chart-manager').then((charts) => {
        charts.initAllCharts();
        charts.watchForCharts();

        return charts;
    });
}

document.addEventListener('DOMContentLoaded', () => {
    if (document.querySelector(CHART_SELECTOR)) {
        startCharts();

        return;
    }

    const waitForChart = new MutationObserver(() => {
        if (document.querySelector(CHART_SELECTOR)) {
            waitForChart.disconnect();
            startCharts();
        }
    });

    waitForChart.observe(document.body, { childList: true, subtree: true });
});

// TODO: None
