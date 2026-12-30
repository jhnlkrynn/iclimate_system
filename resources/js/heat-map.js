// Heat Map page (resources/views/heat-map/index.blade.php): the map on the left and one panel on the right.
// Every rating and every sentence is already in the page for both ranges, so this module only colours the 19
// barangays, switches [This Week] / [2 Weeks], and shows the clicked barangay's panel. No request on click. When the
// page opened while new weather was on its way (data-heat-map-updating), it reads the page again a few times and
// swaps in the panel, legend and colours once a forecast is there.

import { canonicalName, displayName } from './barangay-risk-map';
import { t } from './i18n.js'; // TC-LOC-001 (2026-12-08): words in the page's language
import { initLiveRefresh } from './live-page';

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));

export function initHeatMap() {
    const root = document.querySelector('[data-heat-map]');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = 'true';

    const canvas = root.querySelector('#heatMapCanvas');
    let views = [...root.querySelectorAll('[data-heat-map-view]')];
    const detailContainer = root.querySelector('[data-heat-map-detail-container]');
    const readLevels = (scope) => JSON.parse(scope.querySelector('[data-heat-map-levels]')?.textContent || '{}');
    let data = { levels: {}, colors: {}, labels: {}, yours: '' };
    try {
        data = readLevels(root);
    } catch (error) {
        console.error('iClimate could not read the heat map ratings.', error);
    }
    const own = canonicalName(canvas?.dataset.ownBarangay);
    const apiStatus = root.querySelector('[data-heat-map-api-status]');
    const layers = new Map();
    // Manuscript – Naicel (2026-10-08): a range may also be a map layer (flood / drought / yield) listed in data.layers.
    const validRange = (key) => (key === '2weeks' || (data.layers || []).includes(key) ? key : 'week');
    let range = validRange(root.dataset.range);
    let period = new URL(window.location.href).searchParams.get('range') === '2weeks' ? '2weeks' : 'week';
    const initialLayer = new URL(window.location.href).searchParams.get('layer');
    if (initialLayer && (data.layers || []).includes(initialLayer)) range = initialLayer;
    let caseSeason = root.querySelector('[data-heat-map-case-season]')?.value || 'current';   // Cases layer: current | previous | all
    let selected = null;
    const detailCache = new Map();
    let detailController = null;
    let detailSequence = 0;

    const levelOf = (name) => data.levels?.[range]?.[name] || 'nodata';
    const labelOf = (level) => data.labelsByRange?.[range]?.[level] || data.labels?.[level] || '';
    // SQA 2026-12-05 (TC-HMP-004): a barangay the MAO marked drought-prone gets a thick dark-orange outline on that layer.
    const isProne = (name) => (data.prone?.[range] || []).includes(name);
    const styleFor = (name, hovered = false) => {
        const level = levelOf(name);
        const isSelected = name === selected;
        const prone = isProne(name);
        const isCases = range === 'cases';   // light-to-dark red: opaque enough that the shades match the legend
        return {
            pane: 'hmxPolygons',
            color: isSelected ? '#111c17' : prone ? '#9a3412' : name === own ? '#0d47a1' : '#26352f',
            weight: isSelected ? 4 : prone ? 4 : name === own ? 3.5 : hovered ? 3 : 1.4,
            opacity: 1,
            fillColor: data.colors?.[level] || '#8a939b',   // TC-HMP-005: the yield layer is always coloured by value
            fillOpacity: isCases ? 0.9 : isSelected ? 0.78 : 0.56,
            dashArray: level === 'nodata' ? '4 4' : undefined,
        };
    };
    // Panel revision 2.1: name, risk level (Cases layer: the number of cases), the main weather factor and the possible crop impact.
    const tooltipFor = (name) => {
        const level = levelOf(name);
        const detail = data.details?.[range]?.[name] || {};
        const dot = `<span class="hmx-tip-dot" style="background:${escapeHtml(data.colors?.[level] || '#9CA3AF')}"></span>`;
        return `<strong>${escapeHtml(displayName(name))}</strong>${name === own ? ` <span class="your-barangay-pill">${escapeHtml(data.yours)}</span>` : ''}`
            + `<br>${dot}<b>${escapeHtml(range === 'cases' ? (data.caseTexts?.[name] || labelOf(level)) : labelOf(level))}</b>`
            + (range === 'yield' && yieldValues[name] != null ? `<br><b data-heat-map-tip-value>${escapeHtml(tHa(yieldValues[name]))}</b>` : '')
            + (detail.factor ? `<br><span class="hmx-tip-line"><em>${escapeHtml(data.detailLabels?.factor || '')}:</em> ${escapeHtml(detail.factor)}</span>` : '')
            + (detail.impact ? `<br><span class="hmx-tip-line"><em>${escapeHtml(data.detailLabels?.impact || '')}:</em> ${escapeHtml(detail.impact)}</span>` : '');
    };

    const show = () => {
        const key = `${range}:${selected || 'summary'}`;
        views.forEach((view) => { view.hidden = view.dataset.heatMapView !== key; });
        if (detailContainer) detailContainer.hidden = !selected;
        // Farmers: the own-barangay card above the map follows [This Week] / [2 Weeks] (a map layer keeps this week's).
        root.querySelectorAll('[data-heat-map-mine-range]').forEach((card) => { card.hidden = card.dataset.heatMapMineRange !== (range === '2weeks' ? '2weeks' : 'week'); });
        root.dataset.range = range;
        root.querySelectorAll('[data-heat-map-range]').forEach((button) => {
            const active = button.dataset.heatMapRange === period;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        // Manuscript – Naicel: the legend and the layer choice follow the shown range.
        const isLayer = (data.layers || []).includes(range);
        root.querySelectorAll('[data-heat-map-legend]').forEach((legend) => {
            const matches = legend.dataset.heatMapLegend === (isLayer ? range : 'risk');
            legend.hidden = !matches;
        });
        const layerSelect = root.querySelector('[data-heat-map-layer]');
        if (layerSelect) layerSelect.value = isLayer ? range : '';
        // The Cases layer counts a rice season, so its season choice takes the place of [This Week] / [2 Weeks].
        const weeks = root.querySelector('[data-heat-map-weeks]');
        if (weeks) weeks.hidden = range === 'cases';
        const seasonWrap = root.querySelector('[data-heat-map-case-season-wrap]');
        if (seasonWrap) seasonWrap.hidden = range !== 'cases';
        layers.forEach((layer, name) => layer.setStyle(styleFor(name)));
        if (selected) layers.get(selected)?.bringToFront();
        drawValueLabels();
    };
    // TC-HMP-005 (2026-12-07): on the Expected yield layer each barangay shows its t/ha on the map itself.
    let yieldValues = {};
    let valueLabels = null;
    let mapRef = null;
    const drawValueLabels = () => {
        const Lf = window.L;
        if (!mapRef || !Lf) return;
        if (!valueLabels) valueLabels = Lf.layerGroup().addTo(mapRef);
        valueLabels.clearLayers();
        if (range !== 'yield') return;
        layers.forEach((layer, name) => {
            const value = yieldValues[name];
            if (value == null) return;
            const at = typeof layer.getCenter === 'function' ? layer.getCenter() : layer.getBounds().getCenter();
            Lf.marker(at, { pane: 'hmxLabels', interactive: false, keyboard: false,
                icon: Lf.divIcon({ className: 'hmx-value-label', html: `<span data-heat-map-value="${escapeHtml(name)}">${escapeHtml(Number(value).toFixed(2))}</span>`, iconSize: null }) }).addTo(valueLabels);
        });
    };
    let apiController = null;
    let apiSequence = 0;
    const updatedText = (iso) => {
        const date = iso ? new Date(iso) : null;
        return date && !Number.isNaN(date.getTime())
            ? date.toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Manila' })
            : '';
    };
    // Expected yield for [This Week] / [2 Weeks]: every barangay by its t/ha, highest first (no estimate last), its
    // class beside the number (they are often all Fair), your barangay against the season, and where it comes from.
    const tHa = (value) => `${Number(value).toFixed(2)} t/ha`;
    // TC-LOC-001: the page's words (English or Filipino) for what this file writes itself.
    const words = data.words || {};
    const noEstimate = words.noEstimate || 'No estimate yet';
    const barangayCount = (count) => ((Number(count) === 1 ? words.count?.one : words.count?.many) || ':count barangays').replace(':count', String(count));
    let yieldAllClose = false;
    const renderYieldPanel = (view, payload) => {
        const rows = (Array.isArray(payload.barangays) ? payload.barangays.slice() : [])
            .sort((a, b) => (b.yield?.t_ha ?? -1) - (a.yield?.t_ha ?? -1) || String(a.name).localeCompare(String(b.name)));
        const title = view.querySelector('.hmx-title')?.textContent || 'Expected rice yield this season (t/ha)';
        const counts = payload.summary?.levels || {};
        const allClose = Boolean(payload.summary?.all_close);
        const baseline = payload.summary?.basis === 'baseline';
        yieldAllClose = allClose;
        yieldValues = {};
        rows.forEach((row) => { const name = canonicalName(row.name); if (name && row.yield?.t_ha != null) yieldValues[name] = row.yield.t_ha; });
        const lianWide = payload.summary?.lian_wide || null;
        const anyEstimate = rows.some((row) => row.yield?.t_ha != null);
        const updated = updatedText(payload.updated_at);
        const copy = data.yieldCopy || {};
        const mine = own ? rows.find((row) => canonicalName(row.name) === own) : null;
        const mineCard = mine ? `<button type="button" class="hmx-own" data-heat-map-pick="${escapeHtml(mine.name)}" data-heat-map-yield-mine><span class="hmx-own-label">${escapeHtml(data.yours || 'Your barangay')}</span><strong>${escapeHtml(mine.name)}</strong><span class="hmx-badge is-${escapeHtml(mine.level)}">${escapeHtml(mine.yield?.t_ha != null ? tHa(mine.yield.t_ha) : (mine.label || noEstimate))}</span></button>` : '';

        // TC-HMP-005: when every barangay has the same figure, one line says why (above the list, not instead of it).
        let lianHtml = '';
        if (allClose && anyEstimate && lianWide) {
            const cmpKey = lianWide.compare === 'above' ? 'above' : (lianWide.compare === 'below' ? 'below' : 'close');
            const cmpTpl = copy[cmpKey] || `${cmpKey} Lian's usual :usual`;
            const cmpText = lianWide.usual != null ? cmpTpl.replace(':usual', Number(lianWide.usual).toFixed(2)) : '';
            const cardText = (copy.card || 'Lian-wide estimate, :season: :value t/ha (:compare)')
                .replace(':season', lianWide.season || '')
                .replace(':value', Number(lianWide.t_ha).toFixed(2))
                .replace(':compare', cmpText);
            const noteText = baseline
                ? (copy.noteBaseline || 'This is the average of past seasons, not a model prediction.')
                : (copy.note || "The model uses Lian's weather, so all barangays share this estimate. Barangay-level estimates need more local harvest records.");
            const split = lianWide.farm_type_split || null;
            let splitHtml = '';
            if (split && split.active) {
                const splitText = (copy.split || 'Rainfed farms: :rainfed t/ha · Irrigated farms: :irrigated t/ha')
                    .replace(':rainfed', Number(split.rainfed_t_ha).toFixed(1))
                    .replace(':irrigated', Number(split.irrigated_t_ha).toFixed(1));
                splitHtml = `<p class="hmx-hint mt-1 mb-0" data-heat-map-yield-split>${escapeHtml(splitText)}${split.basis ? ` (${escapeHtml(split.basis)})` : ''}</p>`;
            } else if (split && !baseline) {
                const pendingText = (copy.pending || 'Rainfed and irrigated estimates will appear once enough harvests are recorded (rainfed: :count of :min)')
                    .replace(':count', String(split.rainfed_count ?? 0))
                    .replace(':min', String(split.min_harvests ?? 10));
                splitHtml = `<p class="hmx-hint mt-1 mb-0" data-heat-map-yield-pending>${escapeHtml(pendingText)}</p>`;
            }
            lianHtml = `<div class="hmx-text" data-heat-map-yield-lian><strong>${escapeHtml(cardText)}</strong>${splitHtml}<p class="hmx-hint mt-1 mb-0">${escapeHtml(noteText)}</p></div>`;
        }
        const countLines = ['low', 'moderate', 'high', 'unavailable'].filter((level) => Number(counts[level]) > 0).map((level) => `<li class="is-${escapeHtml(level)}"><span class="hmx-dot" style="--hmx-color:${escapeHtml(data.colors?.[level] || '#9CA3AF')}"></span>${escapeHtml(String(counts[level]))}: ${escapeHtml(level === 'unavailable' ? (rows.find((row) => row.level === level)?.label || noEstimate) : (rows.find((row) => row.level === level)?.label || level))}</li>`).join('');
        const season = rows.find((row) => row.yield?.season)?.yield.season;
        const valueText = (row) => (row.yield?.t_ha != null ? tHa(row.yield.t_ha) : (row.label || noEstimate));
        const list = rows.map((row) => `<li><button type="button" class="hmx-row" data-heat-map-pick="${escapeHtml(row.name)}" data-heat-map-yield-row="${escapeHtml(row.name)}"><span class="hmx-dot" style="--hmx-color:${escapeHtml(data.colors?.[row.level] || '#9CA3AF')}"></span><span class="hmx-row-name">${escapeHtml(row.name)}</span><span class="hmx-row-level">${escapeHtml(valueText(row))}</span></button></li>`).join('');
        view.innerHTML = `<h2 class="hmx-title">${escapeHtml(title)}</h2>${season ? `<p class="hmx-hint">${escapeHtml(season)}</p>` : ''}${anyEstimate ? '' : `<p class="hmx-text">${escapeHtml(noEstimate)}</p>`}<div class="hmx-summary">${lianHtml}${countLines ? `<ul class="hmx-counts">${countLines}</ul>` : ''}${mineCard}<p class="hmx-hint">${escapeHtml(barangayCount(rows.length))}</p></div><ul class="hmx-list">${list}</ul><p class="hmx-source" data-heat-map-yield-source>${escapeHtml(payload.source || words.model_source || 'Based on trained model')}${updated ? ` · ${escapeHtml(words.updated || 'updated')} ${escapeHtml(updated)}` : ''}</p>`;
        views = [...root.querySelectorAll('[data-heat-map-view]')];
        drawValueLabels();
    };
    // 2026-11 Figma redesign, staff: the municipality overview banner above the map follows the same map data as the
    // panel and the colours (/api/heat-map), so its numbers never disagree with them. Words come from the page
    // (data.overview, English or Filipino); only the counts are filled in here.
    const isStaff = !root.classList.contains('is-farmer');
    const overviewLevels = {};
    const forms = (pair, count) => (pair ? (Number(count) === 1 ? pair.one : pair.many) : '').replace(':count', String(count));
    const overviewMetric = (icon, label, value) => `<p class="rd-hm-metric">${icon || ''}<span><span class="rd-hero-label">${escapeHtml(label)}</span><span class="rd-hero-value">${escapeHtml(value)}</span></span></p>`;
    const updateOverview = (key, levels) => {
        const o = data.overview;
        const card = root.querySelector(`[data-heat-map-mine-range="${key}"]`);
        if (!o || !card) return;
        overviewLevels[key] = levels;
        const c = { severe: Number(levels.severe) || 0, high: Number(levels.high) || 0, moderate: Number(levels.moderate) || 0, low: Number(levels.low) || 0,
            nodata: (Number(levels.unavailable) || 0) + (Number(levels.nodata) || 0) };
        const total = Object.values(c).reduce((sum, n) => sum + n, 0);
        if (!total) return;
        const worst = ['severe', 'high', 'moderate', 'low'].find((l) => c[l] > 0) || 'low';
        const head = (c.severe ? forms(o.headSevere, c.severe) : c.high ? forms(o.headHigh, c.high) : o.headNone).replace(':when', o.when?.[key] || '');
        const parts = ['severe', 'high', 'moderate', 'low', 'nodata'].filter((l) => c[l] > 0).map((l) => forms(o.part?.[l], c[l]));
        let text = `${parts.length > 1 ? `${parts.slice(0, -1).join(', ')} ${o.and} ${parts[parts.length - 1]}` : parts.join('')}.`;
        if (!c.severe) text += ` ${o.noSevere}`;
        const set = (hook, value) => { const el = card.querySelector(`[data-hm-ov="${hook}"]`); if (el) el.textContent = value; };
        set('total', String(total));
        set('head', head);
        set('text', text);
        set('focus', o.focus?.[worst] || '');
        const ring = card.querySelector('.rd-hm-ring');
        if (ring) ring.className = `rd-hm-ring is-${worst}`;
        const metrics = card.querySelector('[data-hm-ov="metrics"]');
        if (metrics) {
            const rated = total - c.nodata;
            metrics.innerHTML = ['severe', 'high', 'moderate', 'low'].filter((l) => c[l] > 0).slice(0, 2)
                .map((l) => overviewMetric(l === 'low' ? o.icons?.sprout : o.icons?.alert, o.labels?.[l] || l, forms(o.areas, c[l]))).join('')
                + overviewMetric(o.icons?.map, o.coverage, rated === total ? o.coverageAll : o.coverageSome.replace(':count', String(rated)).replace(':total', String(total)));
        }
    };
    const renderApiPanel = (payload) => {
        const view = root.querySelector(`[data-heat-map-view="${range}:summary"]`);
        if (!view) return;
        if (range === 'yield') return renderYieldPanel(view, payload);
        if (range === 'cases') {   // written by the server in the reader's language (heat-map/cases-*.blade.php)
            view.innerHTML = payload.html;
            const legend = root.querySelector('[data-heat-map-legend="cases"]');
            if (legend) legend.innerHTML = payload.legend;
            views = [...root.querySelectorAll('[data-heat-map-view]')];
            return;
        }
        const rows = Array.isArray(payload.barangays) ? payload.barangays.slice() : [];
        const order = { drought_prone: -1, flood_prone: 0, severe: 0, high: 0, moderate: 1, low: 2, unavailable: 3 };   // TC-HMP-004: MAO-marked first
        rows.sort((a, b) => (order[a.level] ?? 9) - (order[b.level] ?? 9) || String(a.name).localeCompare(String(b.name)));
        const title = data.layerTitles?.[range] || view.querySelector('.hmx-title')?.textContent || (range === 'drought' ? 'Drought-prone barangays' : range === 'flood' ? 'Flood-prone barangays' : 'Heat Map');
        const counts = payload.summary?.levels || {};
        const total = rows.length;
        const available = rows.filter((row) => row.level !== 'unavailable').length;
        const countLines = Object.entries(counts).filter(([, count]) => Number(count) > 0).map(([level, count]) => {
            const dot = `<span class="hmx-dot" style="--hmx-color:${escapeHtml(data.colors?.[level] || (level === 'flood_prone' ? '#EF6C00' : '#9CA3AF'))}"></span>`;
            const label = rows.find((row) => row.level === level)?.label || level.replace('_', ' ');
            // 2026-11 Figma redesign, staff weekly ranges: the number and the level; "N: level" is still read out.
            return isStaff && (range === 'week' || range === '2weeks')
                ? `<li class="is-${escapeHtml(level)} rd-hm-count">${dot}<strong aria-hidden="true">${escapeHtml(String(count))}</strong><small aria-hidden="true">${escapeHtml(label)}</small><span class="visually-hidden">${escapeHtml(String(count))}: ${escapeHtml(label)}</span></li>`
                : `<li class="is-${escapeHtml(level)}">${dot}${escapeHtml(String(count))}: ${escapeHtml(label)}</li>`;
        }).join('');
        const list = rows.map((row) => `<li><button type="button" class="hmx-row" data-heat-map-pick="${escapeHtml(row.name)}"><span class="hmx-dot" style="--hmx-color:${escapeHtml(data.colors?.[row.level] || (row.level === 'flood_prone' ? '#EF6C00' : '#9CA3AF'))}"></span><span class="hmx-row-name">${escapeHtml(row.name)}</span><span class="hmx-row-level">${escapeHtml(row.label || row.level)}</span></button></li>`).join('');
        const formatManila = (raw) => {
            if (!raw) return '';
            const d = new Date(raw);
            if (Number.isNaN(d.getTime())) return String(raw);
            return new Intl.DateTimeFormat('en-US', {
                timeZone: 'Asia/Manila',
                month: 'short',
                day: 'numeric',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
            }).format(d).replace(/, (\d{1,2}:)/, ' $1');
        };
        const updatedWord = data.updatedWord || 'Updated';
        const sourceWord = data.sourceWord || 'Source';
        const metaParts = [];
        if (payload.updated_at) metaParts.push(`${updatedWord} ${formatManila(payload.updated_at)}`);
        if (payload.source) metaParts.push(`${sourceWord}: ${payload.source}`);
        const metaLine = metaParts.length ? `<p class="hmx-source">${escapeHtml(metaParts.join(' · '))}</p>` : '';
        const noDataText = data.emptyByLayer?.[range] || `${title} — No data yet`;
        const noData = available === 0 ? `<p class="hmx-text">${escapeHtml(noDataText)}</p>` : '';
        view.innerHTML = `<h2 class="hmx-title">${escapeHtml(title)}</h2>${noData}<div class="hmx-summary"><ul class="hmx-counts">${countLines}</ul><p class="hmx-hint">${escapeHtml(barangayCount(total))}</p></div><ul class="hmx-list">${list}</ul>${metaLine}`;
        views = [...root.querySelectorAll('[data-heat-map-view]')];
        if (isStaff && (range === 'week' || range === '2weeks')) updateOverview(range, counts);
    };
    const fetchLayer = async (key, selectedPeriod = period) => {
        if (!canvas?.dataset.layerApiUrl) return;
        apiController?.abort();
        apiController = new AbortController();
        const sequence = ++apiSequence;
        if (apiStatus) { apiStatus.hidden = false; apiStatus.textContent = t('map_loading', 'Loading map data…'); }
        try {
            const url = new URL(canvas.dataset.layerApiUrl, window.location.origin);
            url.searchParams.set('layer', key === 'week' || key === '2weeks' ? 'weather_risk' : key);
            url.searchParams.set('period', selectedPeriod);
            if (key === 'cases') url.searchParams.set('season', caseSeason);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: apiController.signal });
            if (!response.ok) throw new Error(`Map data request failed (${response.status})`);
            const payload = await response.json();
            if (sequence !== apiSequence) return; // a newer layer or period was chosen meanwhile
            if (!Array.isArray(payload.barangays)) throw new Error('Incomplete map data response');
            data.levels[key] = {};
            data.details[key] = {};
            data.labelsByRange[key] = data.labelsByRange[key] || {};
            payload.barangays.forEach((entry) => { const name = canonicalName(entry.name); if (name) { data.levels[key][name] = entry.level === 'unavailable' ? 'nodata' : entry.level; data.labelsByRange[key][entry.level] = entry.label || entry.level; data.details[key][name] = { factor: (entry.drivers || []).join(', '), impact: entry.details?.reason || '' }; } });
            if (key === 'cases') data.caseTexts = Object.fromEntries(payload.barangays.map((entry) => [canonicalName(entry.name), entry.text]));
            renderApiPanel(payload);
            if (apiStatus) { apiStatus.hidden = true; apiStatus.textContent = ''; }
            show();
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error('iClimate heat-map API request failed.', error);
            if (apiStatus) { apiStatus.hidden = false; apiStatus.textContent = t('map_failed', 'Map data could not be loaded. Please try again.'); }
        }
    };
    // The Expected yield detail follows [This Week] / [2 Weeks] (?period=); the other ranges ignore it.
    const detailUrl = (key, name) => (canvas?.dataset.detailUrlTemplate || '')
        .replace('__RANGE__', encodeURIComponent(key))
        .replace('__BARANGAY__', encodeURIComponent(name)) + (key === 'yield' ? `?period=${encodeURIComponent(period)}` : key === 'cases' ? `?season=${encodeURIComponent(caseSeason)}` : '');
    const detailLoading = () => {
        if (!detailContainer) return;
        detailContainer.innerHTML = '<section class="hmx-view"><p class="hmx-text" role="status"></p></section>';
        detailContainer.querySelector('.hmx-text').textContent = t('map_details_loading', 'Loading details…');
        detailContainer.hidden = false;
    };
    const loadDetail = async (name) => {
        if (!detailContainer || !name) return;
        const version = data.versions?.[range] || '';
        const cacheKey = `${range}:${name}:${version}:${range === 'yield' ? period : range === 'cases' ? caseSeason : ''}`;
        const cached = detailCache.get(cacheKey);
        if (cached) {
            detailContainer.innerHTML = cached;
            detailContainer.hidden = false;
            return;
        }

        detailController?.abort();
        const controller = new AbortController();
        detailController = controller;
        const sequence = ++detailSequence;
        detailLoading();
        try {
            const response = await fetch(detailUrl(range, name), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error(`Heat Map detail answered ${response.status}`);
            const payload = await response.json();
            if (controller.signal.aborted || sequence !== detailSequence || selected !== name) return;
            if (payload.range !== range || payload.barangay !== name || typeof payload.html !== 'string') throw new Error('Incomplete Heat Map detail');
            detailCache.set(cacheKey, payload.html);
            detailContainer.innerHTML = payload.html;
            detailContainer.hidden = false;
        } catch (error) {
            if (!controller.signal.aborted && sequence === detailSequence && selected === name) {
                detailContainer.innerHTML = '<section class="hmx-view"><p class="hmx-text" role="status"></p></section>';
                detailContainer.querySelector('.hmx-text').textContent = t('map_details_failed', 'Unable to load this barangay’s details.');
            }
        } finally {
            if (detailController === controller) detailController = null;
        }
    };
    const pick = (name, fromPanel = false) => {
        selected = name && data.levels?.[range]?.[name] !== undefined ? name : null;
        detailController?.abort();
        detailSequence += 1;
        show();
        void fetchLayer(range, period);
        if (selected) void loadDetail(selected);
        // On a phone the panel sits under the map: bring the answer into view after a map click.
        if (selected && !fromPanel && window.matchMedia('(max-width: 991.98px)').matches) {
            root.querySelector('[data-heat-map-panel]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    const setPeriod = (key) => {
        period = key === '2weeks' ? '2weeks' : 'week';
        if (!(data.layers || []).includes(range)) range = period;
        if (selected && data.levels?.[range]?.[selected] === undefined) selected = null;
        detailController?.abort();
        detailSequence += 1;
        const url = new URL(window.location.href);
        url.searchParams.set('range', period);
        if ((data.layers || []).includes(range)) url.searchParams.set('layer', range); else url.searchParams.delete('layer');
        window.history.replaceState(null, '', url);
        show();
        void fetchLayer(range, period);
        if (selected) void loadDetail(selected);
    };
    const setLayer = (key) => {
        range = (data.layers || []).includes(key) ? key : period;
        selected = null;
        const url = new URL(window.location.href);
        url.searchParams.set('range', period);
        if ((data.layers || []).includes(range)) url.searchParams.set('layer', range); else url.searchParams.delete('layer');
        window.history.replaceState(null, '', url);
        show();
        void fetchLayer(range, period);
    };
    const setCaseSeason = (key) => {
        caseSeason = key;
        const url = new URL(window.location.href);
        url.searchParams.set('season', caseSeason);
        window.history.replaceState(null, '', url);
        detailController?.abort();
        detailSequence += 1;
        void fetchLayer(range, period);
        if (selected) void loadDetail(selected);
    };
    // Manuscript – Naicel: choosing a map layer shows it; the empty choice goes back to this week's risk.
    root.addEventListener('change', (event) => {
        if (event.target.matches('[data-heat-map-layer]')) setLayer(event.target.value || '');
        if (event.target.matches('[data-heat-map-case-season]')) setCaseSeason(event.target.value);
    });

    root.addEventListener('click', (event) => {
        const rangeButton = event.target.closest('[data-heat-map-range]');
        if (rangeButton) {
            event.preventDefault();
            setPeriod(rangeButton.dataset.heatMapRange);
            return;
        }
        const pickButton = event.target.closest('[data-heat-map-pick]');
        if (pickButton) pick(canonicalName(pickButton.dataset.heatMapPick), true);
    });

    // New weather is on its way: read this page again after 5, 15 and 30 seconds (the shared refresh runs once on the
    // server however often it is read), and stop as soon as no barangay is missing its forecast. Keep the request and
    // timer cancellable so leaving the page or hiding the tab does not leave work running in the background.
    // A fresh server render of this page: take its ratings, summaries, legend and own-barangay card. The map (position,
    // zoom, polygons), the chosen period / layer and the selected barangay stay as they are; only colours and text
    // change. Each summary view is replaced on its own so the open barangay detail (in the same panel) is kept.
    const applyFresh = (fresh, next) => {
        data = next;
        detailCache.clear();
        fresh.querySelectorAll('[data-heat-map-view]').forEach((source) => {
            const target = root.querySelector(`[data-heat-map-view="${CSS.escape(source.dataset.heatMapView)}"]`);
            if (target) target.innerHTML = source.innerHTML;
        });
        ['[data-heat-map-legend="risk"]', '[data-heat-map-legend="cases"]', '[data-heat-map-mine]'].forEach((selector) => {   // Manuscript – Naicel: the risk legend (layer legends come first now)
            const target = root.querySelector(selector);
            const source = fresh.querySelector(selector);
            if (target && source) target.innerHTML = source.innerHTML;
        });
        views = [...root.querySelectorAll('[data-heat-map-view]')];
        Object.entries(overviewLevels).forEach(([key, levels]) => updateOverview(key, levels));   // keep the map data's counts
        if (selected && data.levels?.[range]?.[selected] === undefined) selected = null;
        show();
    };
    const hasRating = (levels) => Object.entries(levels || {}).some(([key, range]) => key !== 'cases' && Object.values(range || {}).some((level) => level !== 'nodata'));
    const missing = (levels) => Object.values(levels || {}).some((range) => Object.values(range || {}).includes('nodata'));
    let refreshTimer = null;
    let refreshController = null;
    let refreshGeneration = 0;
    let pendingRefreshDelays = [];
    const cancelRefresh = () => {
        if (refreshTimer) window.clearTimeout(refreshTimer);
        refreshTimer = null;
        refreshController?.abort();
        refreshController = null;
        refreshGeneration += 1;
    };
    const update = (delays) => {
        pendingRefreshDelays = delays;
        if (!delays.length || document.hidden || refreshTimer) return;
        const [delay, ...remaining] = delays;
        pendingRefreshDelays = remaining;
        const generation = refreshGeneration;
        refreshTimer = window.setTimeout(() => {
            refreshTimer = null;
            if (document.hidden || generation !== refreshGeneration) return;
            const controller = new AbortController();
            refreshController = controller;
            fetch(window.location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin', signal: controller.signal })
                .then((response) => (response.ok ? response.text() : Promise.reject(new Error(`Heat Map page answered ${response.status}`))))
                .then((html) => {
                    if (controller.signal.aborted || generation !== refreshGeneration) return;
                    const fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-heat-map]');
                    const next = fresh ? readLevels(fresh) : null;
                    if (!next || !hasRating(next.levels)) return update(remaining);
                    applyFresh(fresh, next);
                    if (missing(next.levels) && fresh.hasAttribute('data-heat-map-updating')) update(remaining);
                    return undefined;
                })
                .catch((error) => {
                    if (!controller.signal.aborted && generation === refreshGeneration) update(remaining);
                })
                .finally(() => {
                    if (refreshController === controller) refreshController = null;
                });
        }, delay);
    };
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            cancelRefresh();
            return;
        }
        if (pendingRefreshDelays.length) update([0, ...pendingRefreshDelays]);
    });
    window.addEventListener('pagehide', cancelRefresh, { once: true });
    if (root.hasAttribute('data-heat-map-updating')) update([5000, 10000, 15000]);

    // Live (2026-11-11): new ratings, weather, a barangay profile (flood), a planting plan (drought) or yield estimates
    // reach the open map without a reload — the Reverb signal at once, a quiet check every minute while it is down,
    // and a catch-up on reconnect or when the tab is shown again (live-page.js). The page is read again under the
    // viewer's own permissions; the shown layer's API answer and an open barangay detail are read again too.
    let liveController = null;
    const liveRefresh = async () => {
        liveController?.abort();
        const controller = new AbortController();
        liveController = controller;
        try {
            const response = await fetch(window.location.href, {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: controller.signal, loader: false,
            });
            if (!response.ok || response.redirected) return;
            const fresh = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-heat-map]');
            const next = fresh ? readLevels(fresh) : null;
            if (controller.signal.aborted || !next?.levels) return;
            applyFresh(fresh, next);
            void fetchLayer(range, period);
            if (selected) void loadDetail(selected);
            root.dataset.liveUpdatedAt = String(Date.now());
        } catch (error) {
            if (error?.name !== 'AbortError') console.warn('iClimate could not update the open Heat Map.', error);
        } finally {
            if (liveController === controller) liveController = null;
        }
    };
    window.addEventListener('pagehide', () => liveController?.abort(), { once: true });
    initLiveRefresh({ root, refresh: liveRefresh, areas: ['risk', 'weather', 'barangays', 'planting', 'yield', 'typhoon'] });

    if (!canvas || !window.L) return;
    void fetchLayer(range, period);
    const L = window.L;
    // Panel revision 2.1 / 4.3: pinch-zoom and tap work on phones (touchZoom, tap tolerance); the page still scrolls.
    const map = L.map(canvas, { zoomControl: false, scrollWheelZoom: true, touchZoom: true, tapTolerance: 20, zoomSnap: 0.25, minZoom: 11, maxZoom: 18 });
    // OSM base -> opaque mask outside Lian (so only Lian's own place names show) -> the 19 risk polygons.
    map.createPane('hmxBase').style.zIndex = 200;
    const maskPane = map.createPane('hmxOutside');
    maskPane.style.zIndex = 350;
    maskPane.style.pointerEvents = 'none';
    map.createPane('hmxPolygons').style.zIndex = 400;
    const labelPane = map.createPane('hmxLabels');   // TC-HMP-005: t/ha values above the polygons
    labelPane.style.zIndex = 450;
    labelPane.style.pointerEvents = 'none';
    mapRef = map;
    // TC-LOC-001: the zoom buttons and the Leaflet credit in the page's language.
    L.control.zoom({ zoomInTitle: words.zoom_in || 'Zoom in', zoomOutTitle: words.zoom_out || 'Zoom out' }).addTo(map);
    map.attributionControl?.setPrefix(`<a href="https://leafletjs.com" title="${escapeHtml(words.leaflet || 'A JavaScript library for interactive maps')}">Leaflet</a>`);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { pane: 'hmxBase', attribution: '&copy; OpenStreetMap contributors', maxZoom: 19 }).addTo(map);
    map.setView([14.02, 120.65], 12);
    // A click on the map outside every barangay returns to the municipal summary.
    map.on('click', () => pick(null));

    const boundaryController = new AbortController();
    window.addEventListener('pagehide', () => boundaryController.abort(), { once: true });
    fetch(canvas.dataset.boundaryUrl, { headers: { Accept: 'application/json' }, signal: boundaryController.signal })
        .then((response) => (response.ok ? response.json() : Promise.reject(new Error('Boundary request failed'))))
        .then((boundary) => {
            const seen = new Set();
            const geoLayer = L.geoJSON(boundary, {
                pane: 'hmxPolygons',
                filter: (feature) => {
                    const props = feature?.properties || {};
                    const name = canonicalName(props.brgy_name);
                    if (!name || seen.has(name) || (props.city_name && props.city_name !== 'Lian')) return false;
                    seen.add(name);
                    return true;
                },
                style: (feature) => styleFor(canonicalName(feature?.properties?.brgy_name)),
                onEachFeature: (feature, layer) => {
                    const name = canonicalName(feature?.properties?.brgy_name);
                    layers.set(name, layer);
                    layer.bindTooltip(() => tooltipFor(name), {
                        sticky: true,
                        // Let Leaflet flip the card when the hovered polygon is close to a map edge.
                        direction: 'auto',
                        offset: [0, -8],
                        className: `hmx-map-tooltip${name === own ? ' your-barangay-tooltip' : ''}`,
                    });
                    layer.on({
                        mouseover: () => layer.setStyle(styleFor(name, true)),
                        mouseout: () => layer.setStyle(styleFor(name)),
                        click: (event) => { L.DomEvent.stopPropagation(event); pick(name); },
                    });
                },
            }).addTo(map);
            const holes = [];
            geoLayer.eachLayer((layer) => {
                const rings = layer.getLatLngs();
                (L.LineUtil.isFlat(rings[0]) ? [rings] : rings).forEach((polygon) => holes.push(polygon[0]));
            });
            L.polygon([[[15.5, 119], [15.5, 122.5], [12.5, 122.5], [12.5, 119]], ...holes], { pane: 'hmxOutside', interactive: false, stroke: false, fillColor: '#f4f7f5', fillOpacity: 1 }).addTo(map);
            const ownLayer = own ? layers.get(own) : null;
            if (ownLayer) {
                ownLayer.bringToFront();
                L.marker(ownLayer.getBounds().getCenter(), { icon: L.divIcon({ className: 'risk-home-pin', html: '<span></span>', iconSize: [16, 16], iconAnchor: [8, 8] }), interactive: false, keyboard: false }).addTo(map);
            }
            const bounds = geoLayer.getBounds();
            if (bounds.isValid()) map.fitBounds(bounds, { padding: [16, 16] });
            canvas.dataset.loaded = 'true';
            show();
        })
        .catch((error) => {
            if (boundaryController.signal.aborted) return;
            console.error('iClimate could not load the Lian barangay boundaries.', error);
            canvas.dataset.loaded = 'failed';
        });
}

// The MAO dashboard's small Heat Map preview: the same 19 barangays in this week's colours, with no controls. The
// whole frame is a link to the Heat Map page, so the map itself takes no clicks, drags or zooms.
export function initHeatMapPreview() {
    const frame = document.querySelector('[data-heat-map-preview]');
    const canvas = frame?.querySelector('#heatMapPreviewCanvas');
    if (!canvas || canvas.dataset.ready || !window.L) return;
    canvas.dataset.ready = 'true';

    let data = { levels: {}, colors: {} };
    try {
        data = JSON.parse(frame.querySelector('[data-heat-map-preview-levels]')?.textContent || '{}');
    } catch (error) {
        console.error('iClimate could not read the heat map preview ratings.', error);
    }
    const L = window.L;
    const map = L.map(canvas, { zoomControl: false, attributionControl: false, dragging: false, scrollWheelZoom: false, doubleClickZoom: false, boxZoom: false, keyboard: false, touchZoom: false, zoomSnap: 0.25 });
    map.setView([14.02, 120.65], 11);

    const boundaryController = new AbortController();
    window.addEventListener('pagehide', () => boundaryController.abort(), { once: true });
    fetch(canvas.dataset.boundaryUrl, { headers: { Accept: 'application/json' }, signal: boundaryController.signal })
        .then((response) => (response.ok ? response.json() : Promise.reject(new Error('Boundary request failed'))))
        .then((boundary) => {
            const seen = new Set();
            const layer = L.geoJSON(boundary, {
                interactive: false,
                filter: (feature) => {
                    const props = feature?.properties || {};
                    const name = canonicalName(props.brgy_name);
                    if (!name || seen.has(name) || (props.city_name && props.city_name !== 'Lian')) return false;
                    seen.add(name);
                    return true;
                },
                style: (feature) => {
                    const level = data.levels?.[canonicalName(feature?.properties?.brgy_name)] || 'nodata';
                    return { color: '#26352f', weight: 1, opacity: 1, fillColor: data.colors?.[level] || '#8a939b', fillOpacity: 0.8, dashArray: level === 'nodata' ? '4 4' : undefined };
                },
            }).addTo(map);
            const bounds = layer.getBounds();
            // The frame can get its final size after the map is made; fit the 19 barangays again whenever it changes.
            const fit = () => { if (bounds.isValid() && canvas.clientWidth > 0) { map.invalidateSize({ pan: false }); map.fitBounds(bounds, { padding: [8, 8], animate: false }); } };
            fit();
            if ('ResizeObserver' in window) new ResizeObserver(fit).observe(canvas);
            canvas.dataset.loaded = 'true';
        })
        .catch((error) => {
            if (boundaryController.signal.aborted) return;
            console.error('iClimate could not load the Lian barangay boundaries.', error);
            canvas.dataset.loaded = 'failed';
        });
}
