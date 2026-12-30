// Farmer Home's two charts (dashboards/farmer/charts.blade.php), Farmer – Naicel: "My Harvest per Season" (bars, with
// the barangay average as a line) and "Next 14 Days" (highest temperature and chance of rain). The numbers come with
// the page (a JSON block per chart, from saved data); nothing is fetched. Chart.js is the one app.js already loads.

const FONT = 13;   // 2026-11 redesign: the design's chart labels (12-13px), not the old 18px

function read(root, name) {
    const el = root.querySelector('[data-fh-chart-data="' + name + '"]');
    if (!el) return null;
    try { return JSON.parse(el.textContent); } catch (e) { return null; }
}

function css(root, name, fallback) {
    return getComputedStyle(root).getPropertyValue(name).trim() || fallback;
}

export async function initFarmerHomeCharts(root) {
    const harvest = read(root, 'harvest');
    const weather = read(root, 'weather');
    const compare = read(root, 'compare');
    if (!harvest && !weather && !compare) return;

    await window.iClimateVisualsReady;
    const Chart = window.Chart;
    if (!Chart) return;                                     // the page keeps its text; only the drawing is missing

    const brand = css(root, '--brand', '#485A42');                  // sage-700 if the page sets no --brand
    const warm = '#c2570c';
    const blue = '#1d6fb8';
    const narrow = window.matchMedia('(max-width: 575.98px)').matches;
    const common = {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,                                   // drawn complete at once: quicker on slow phones
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'bottom', labels: { font: { size: FONT }, boxWidth: 18, padding: 14 } } },
    };

    const harvestCanvas = root.querySelector('#fhHarvestChart');
    if (harvest && harvestCanvas) {
        const datasets = [{ type: 'bar', label: harvest.text.mine, data: harvest.mine, backgroundColor: brand, borderRadius: 999, borderSkipped: false, maxBarThickness: 44, order: 2 }];
        if (harvest.has_average) {
            datasets.push({ type: 'line', label: harvest.text.average, data: harvest.average, borderColor: warm, backgroundColor: warm, borderWidth: 3, pointRadius: 5, spanGaps: true, order: 1 });
        }
        new Chart(harvestCanvas, {
            type: 'bar',
            data: { labels: harvest.labels, datasets },
            options: {
                ...common,
                scales: {
                    x: { ticks: { font: { size: FONT } }, grid: { display: false } },
                    y: { beginAtZero: true, title: { display: !narrow, text: harvest.text.axis, font: { size: FONT } }, ticks: { font: { size: FONT } } },
                },
                plugins: { ...common.plugins, tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + (c.parsed.y ?? '—') } } },
            },
        });
    }

    const weatherCanvas = root.querySelector('#fhWeatherChart');
    if (weather && weatherCanvas) {
        // 2026-11-30 Figma (owner request): smooth solid temperature line, dashed rain line, one temperature axis on the
        // left (the rain line keeps its own 0–100% scale, unlabelled; the tooltip gives the % per day), line legend.
        const tempColor = '#b5582a';
        const rainColor = '#4a7088';
        const datasets = [{ label: weather.text.temp, data: weather.temperature, yAxisID: 'y', borderColor: tempColor, backgroundColor: tempColor, borderWidth: 2.5, pointRadius: 3.5, pointHoverRadius: 5, tension: 0.45, spanGaps: true }];
        if (weather.has_rain) {
            datasets.push({ label: weather.text.rain, data: weather.rain, yAxisID: 'y1', borderColor: rainColor, backgroundColor: rainColor, borderWidth: 2.5, borderDash: [6, 5], pointRadius: 3.5, pointHoverRadius: 5, tension: 0.45, spanGaps: false });
        }
        new Chart(weatherCanvas, {
            type: 'line',
            data: { labels: weather.labels, datasets },
            options: {
                ...common,
                scales: {
                    x: { ticks: { font: { size: FONT }, color: '#6e7670', maxRotation: 0, autoSkip: true, maxTicksLimit: narrow ? 5 : 14 }, grid: { display: false }, border: { display: false } },
                    y: { position: 'left', grace: '5%', title: { display: false }, ticks: { font: { size: FONT }, color: '#6e7670', callback: (v) => v + '°' }, grid: { color: '#edf0eb' }, border: { display: false } },
                    y1: { display: false, min: 0, max: 100 },
                },
                plugins: {
                    ...common.plugins,
                    legend: { position: 'bottom', labels: { font: { size: FONT }, color: '#3f4a42', usePointStyle: true, pointStyle: 'line', pointStyleWidth: 28, padding: 18 } },
                    tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + (c.parsed.y ?? '—') + (c.dataset.yAxisID === 'y1' ? '%' : '°C') } },
                },
            },
        });
    }

    // Farmer – Naicel (2026-10-08): "Yield Comparison": this season's estimate, the usual Lian yield and the farmer's
    // last harvest as two or three bars in t/ha. One colour per figure, the same in both themes.
    const compareCanvas = root.querySelector('#fhCompareChart');
    if (compare && compareCanvas) {
        const colors = { estimate: brand, usual: '#6b7f8c', last: warm, predicted: brand, actual: '#2d8a58', historical: '#d9a441' };
        new Chart(compareCanvas, {
            type: 'bar',
            data: { labels: compare.labels, datasets: [{ label: compare.text.axis, data: compare.values, backgroundColor: compare.keys.map((k, i) => {
                if (k === 'historical') return '#d9a441';
                const deviation = compare.deviations?.[i];
                if (deviation == null) return colors[k] || brand;
                return deviation > 10 ? '#2d8a58' : (deviation < -10 ? '#c94b4b' : '#d9a441');
            }), borderRadius: 999, borderSkipped: false, maxBarThickness: 30 }] },
            options: {
                ...common,
                indexAxis: 'y',
                layout: { padding: { left: 10 } },             // room for the longest bar name
                scales: {
                    x: { beginAtZero: true, title: { display: !narrow, text: compare.text.axis, font: { size: FONT } }, ticks: { font: { size: FONT } } },
                    y: { ticks: { font: { size: FONT } }, grid: { display: false } },
                },
                plugins: {
                    // Each bar has its own colour, so the legend names every bar; clicking it hides nothing.
                    legend: { position: 'bottom', onClick: () => {}, labels: { font: { size: FONT }, boxWidth: 14, generateLabels: (chart) => chart.data.labels.map((label, i) => {
                        const color = chart.data.datasets[0].backgroundColor[i];
                        return { text: Array.isArray(label) ? label.join(' ') : String(label), fillStyle: color, strokeStyle: color, fontColor: Chart.defaults.color, index: i };
                    }) } },
                    tooltip: { callbacks: { label: (c) => c.parsed.x.toFixed(2) + ' t/ha' } },
                },
            },
        });
    }
}
