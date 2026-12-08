// Status-only prediction updates. Authorized HTTP responses remain the source
// of truth; Reverb never carries inputs, results, or failure details.
import { t } from './i18n.js'; // TC-LOC-001 (2026-12-08): words in the page's language

const STATUS_RANK = { requested: 0, pending: 0, queued: 0, processing: 1, completed: 2, failed: 2 };

const normalizeStatus = (status) => status === 'pending' || status === 'queued' ? 'requested' : String(status || '');

function labelsFor(element) {
    try { return JSON.parse(element.closest('[data-prediction-realtime]')?.dataset.predictionLabels || '{}'); } catch (_) { return {}; }
}

function reasonSvg(icon) {
    if (icon === 'heat') {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 14.76V3.5a2.5 2.5 0 0 0-5 0v11.26a4.5 4.5 0 1 0 5 0Z"/></svg>';
    }
    if (icon === 'rain') {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/><path d="M8 19v2m4-4v2m4-2v2"/></svg>';
    }
    if (icon === 'humidity') {
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>';
    }
    return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';
}

function fmtTemplate(tpl, vars) {
    let out = String(tpl || '');
    Object.entries(vars || {}).forEach(([k, v]) => {
        out = out.replaceAll(`:${k}`, String(v));
    });
    return out;
}

function applyYieldCardUpdate(payload) {
    const card = document.querySelector('[data-yield-latest]');
    if (!card || !payload || payload.predicted_yield === null || payload.predicted_yield === undefined) return;
    // A baseline (average of past seasons) is shown by the server-rendered card with its label, never as a forecast.
    if (payload.method === 'baseline' || card.querySelector('[data-yield-method="baseline"]')) return;
    if (payload.kind === 'yield_prediction' && payload.farm_id && card.dataset.yieldFarmId && String(payload.farm_id) !== String(card.dataset.yieldFarmId)) return;

    let ui = {};
    try { ui = JSON.parse(card.dataset.yieldUiLabels || '{}'); } catch (_) { ui = {}; }

    const perHa = Number(payload.predicted_yield);
    if (!Number.isFinite(perHa)) return;
    const perHa1d = Math.round(perHa * 10) / 10;
    const perHaSacksNum = Math.round(perHa1d * 20);
    const perHaSacks = perHaSacksNum.toLocaleString();

    const usualRaw = payload.historical_average !== null && payload.historical_average !== undefined ? Number(payload.historical_average) : null;
    const usual1d = usualRaw !== null && Number.isFinite(usualRaw) ? Math.round(usualRaw * 10) / 10 : null;
    const usualSacksNum = usual1d !== null ? Math.round(usual1d * 20) : null;
    const usualSacks = usualSacksNum !== null ? usualSacksNum.toLocaleString() : null;

    const diffPct = usualRaw && usualRaw > 0 ? ((perHa - usualRaw) / usualRaw) * 100 : null;
    const verdict = payload.verdict || (diffPct !== null && diffPct < -10 ? 'lower' : (diffPct !== null && diffPct > 10 ? 'higher' : 'normal'));
    const icons = { lower: '↓', higher: '↑', normal: '✓' };

    const badge = card.querySelector('[data-yield-verdict]');
    if (badge) {
        badge.dataset.yieldVerdict = verdict;
        badge.classList.remove('is-lower', 'is-normal', 'is-higher');
        badge.classList.add(`is-${verdict}`);
    }
    const badgeIcon = card.querySelector('[data-yield-verdict-icon]');
    if (badgeIcon) badgeIcon.textContent = icons[verdict] || '✓';
    const badgeLabel = card.querySelector('[data-yield-verdict-label]');
    if (badgeLabel && ui[`verdict_${verdict}`]) badgeLabel.textContent = ui[`verdict_${verdict}`];

    const bigSacks = card.querySelector('[data-yield-big-sacks]');
    if (bigSacks && ui.big_sacks_per_ha) bigSacks.textContent = fmtTemplate(ui.big_sacks_per_ha, { sacks: perHaSacks });
    const tonsEl = card.querySelector('[data-yield-tons]');
    if (tonsEl) tonsEl.textContent = `(${perHa1d.toFixed(1)} t/ha)`;

    const diffEl = card.querySelector('[data-yield-usual-diff]');
    if (diffEl && usualSacks !== null) {
        const diffSacks = Math.abs(perHaSacksNum - usualSacksNum).toLocaleString();
        const pct = diffPct !== null ? Math.round(Math.abs(diffPct)) : 0;
        const tpl = ui[`usual_diff_${verdict}`];
        if (tpl) diffEl.textContent = fmtTemplate(tpl, { usual: usualSacks, diff: diffSacks, pct });
    }

    if (usualSacksNum !== null) {
        const barMax = Math.max(perHaSacksNum, usualSacksNum, 1);
        const thisBar = card.querySelector('[data-yield-bar-this]');
        if (thisBar) {
            thisBar.classList.remove('is-lower', 'is-normal', 'is-higher');
            thisBar.classList.add(`is-${verdict}`);
            thisBar.style.width = `${Math.round((perHaSacksNum / barMax) * 1000) / 10}%`;
        }
        const thisVal = card.querySelector('[data-yield-bar-this-val]');
        if (thisVal) thisVal.textContent = perHaSacks;
        const usualBar = card.querySelector('[data-yield-bar-usual]');
        if (usualBar) usualBar.style.width = `${Math.round((usualSacksNum / barMax) * 1000) / 10}%`;
        const usualVal = card.querySelector('[data-yield-bar-usual-val]');
        if (usualVal) usualVal.textContent = usualSacks;
    }

    const rangeEl = card.querySelector('[data-yield-range]');
    if (rangeEl && payload.predicted_yield_low !== undefined && payload.predicted_yield_high !== undefined && ui.footnote_sacks_range) {
        const lowSacks = Math.round(Number(payload.predicted_yield_low) * 20).toLocaleString();
        const highSacks = Math.round(Number(payload.predicted_yield_high) * 20).toLocaleString();
        rangeEl.textContent = fmtTemplate(ui.footnote_sacks_range, { low: lowSacks, high: highSacks });
    }

    const wholeEl = card.querySelector('[data-yield-whole-sacks]');
    if (wholeEl && payload.total_tons !== null && payload.total_tons !== undefined && payload.area_hectares && ui.whole_farm_sacks) {
        const wholeTons = Math.round(Number(payload.total_tons));
        const wholeSacks = Math.round(Number(payload.total_tons) * 20).toLocaleString();
        const area = Number(payload.area_hectares).toFixed(2);
        wholeEl.innerHTML = `${fmtTemplate(ui.whole_farm_sacks, { area, sacks: wholeSacks })} <span class="rd-yp-tons-muted">(${wholeTons.toLocaleString()} t)</span>`;
    }

    const whyBox = card.querySelector('[data-yield-why]');
    if (whyBox) {
        if (verdict === 'normal') {
            whyBox.hidden = true;
        } else {
            whyBox.hidden = false;
            const titleEl = whyBox.querySelector('[data-yield-why-title]');
            if (titleEl && ui[`why_${verdict}`]) titleEl.textContent = ui[`why_${verdict}`];
            const listEl = whyBox.querySelector('[data-yield-why-list]');
            if (listEl) {
                const items = Array.isArray(payload.display_reasons) && payload.display_reasons.length
                    ? payload.display_reasons
                    : [{ feature: 'weather', icon: 'weather', text: ui.why_close_to_usual || '' }];
                listEl.innerHTML = '';
                items.slice(0, 2).forEach((item) => {
                    const li = document.createElement('li');
                    li.className = 'rd-yp-why-item';
                    li.dataset.reasonFeature = String(item.feature || 'weather');
                    const iconSpan = document.createElement('span');
                    iconSpan.className = 'rd-yp-why-icon';
                    iconSpan.setAttribute('aria-hidden', 'true');
                    iconSpan.innerHTML = reasonSvg(item.icon);
                    const textSpan = document.createElement('span');
                    textSpan.textContent = String(item.text || '');
                    li.append(iconSpan, textSpan);
                    listEl.appendChild(li);
                });
            }
        }
    }

    const updatedEl = card.querySelector('[data-yield-updated]');
    if (updatedEl && payload.updated_at_human && ui.updated_label) {
        updatedEl.textContent = fmtTemplate(ui.updated_label, { time: payload.updated_at_human });
    }
}

// A finished baseline estimate (average of past seasons) is drawn by the server with its label, range and sources, so
// the card and rows for that request are swapped in from a fresh copy of this page instead of being redrawn here.
const baselineRefreshed = new Set();
async function showServerBaseline(reference) {
    if (!reference || baselineRefreshed.has(reference)) return;
    baselineRefreshed.add(reference);
    try {
        const response = await fetch(window.location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin', loader: false });
        if (!response.ok) { baselineRefreshed.delete(reference); return; }
        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
        const selector = `[data-prediction-reference="${CSS.escape(String(reference))}"]`;
        const next = [...fresh.querySelectorAll(selector)];
        [...document.querySelectorAll(selector)].forEach((current, i) => { if (next[i]) current.replaceWith(document.importNode(next[i], true)); });
    } catch (_) { baselineRefreshed.delete(reference); }
}

function renderStatus(element, run) {
    const status = normalizeStatus(run.status);
    const current = normalizeStatus(element.dataset.predictionStatus);
    if ((STATUS_RANK[current] ?? -1) > (STATUS_RANK[status] ?? -1)) return;
    element.dataset.predictionStatus = status;

    const labels = labelsFor(element);
    const label = labels[status] || ({ requested: t('run_requested', 'Requested'), processing: t('run_processing', 'Processing'), completed: t('run_completed', 'Completed'), failed: t('run_failed', 'Failed') }[status] || status);
    const text = element.querySelector('[data-prediction-status-text]');
    if (text) text.textContent = label;
    const detail = element.querySelector('[data-prediction-status-detail]');
    if (detail) detail.textContent = status === 'failed' ? (run.error || labels.failedDetail || t('run_failed_detail', 'The prediction could not be completed.')) : (labels[`${status}Detail`] || t('run_current', 'This status is current.'));
    element.classList.toggle('alert-info', status === 'requested' || status === 'processing');
    element.classList.toggle('alert-success', status === 'completed');
    element.classList.toggle('alert-danger', status === 'failed');

    const rowText = element.matches('tr') ? element.querySelector('[data-prediction-live-status]') : null;
    if (rowText) {
        rowText.textContent = label;
        rowText.classList.toggle('text-bg-secondary', status === 'requested' || status === 'processing');
        rowText.classList.toggle('text-bg-success', status === 'completed');
        rowText.classList.toggle('text-bg-danger', status === 'failed');
    }
    element.dispatchEvent(new CustomEvent('iclimate:prediction-updated', { bubbles: true, detail: run }));
    // TC-MYP-005: a request that was waiting or running when the page was drawn is redrawn by the server once it ends.
    const wasWaiting = current === 'requested' || current === 'processing';
    if ((status === 'completed' || status === 'failed') && (wasWaiting || run.method === 'baseline')) void showServerBaseline(element.dataset.predictionReference);
    else if (status === 'completed') applyYieldCardUpdate(run);
}

export function initPredictionRealtime() {
    if (document.documentElement.dataset.predictionRealtimeBound === 'true') return;
    if (!window.Echo) { window.iClimateWhenEcho?.(() => initPredictionRealtime()); return; }
    const targets = [...document.querySelectorAll('[data-analytics-run]')];
    const rows = [...document.querySelectorAll('[data-prediction-status-url]')];
    if (!targets.length && !rows.length) return;
    document.documentElement.dataset.predictionRealtimeBound = 'true';

    const seen = new Set();
    const requestVersions = new WeakMap();
    let connected = window.iClimateRealtime?.state === 'connected';
    const refetch = async (element) => {
        const version = (requestVersions.get(element) || 0) + 1;
        requestVersions.set(element, version);
        const url = element.dataset.analyticsRun || element.dataset.predictionStatusUrl;
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', loader: false });
            if (!response.ok || requestVersions.get(element) !== version) return;
            renderStatus(element, await response.json());
        } catch (_) { /* polling remains the recovery path */ }
    };
    const refetchAll = () => [...targets, ...rows].forEach((element) => void refetch(element));
    const onChange = (payload = {}) => {
        const eventId = String(payload.event_id || '');
        if (eventId && seen.has(eventId)) return;
        if (eventId) {
            seen.add(eventId);
            if (seen.size > 100) seen.delete(seen.values().next().value);
        }
        const reference = String(payload.reference || '');
        if (payload.kind === 'yield_prediction' || payload.kind === 'yield_request') {
            applyYieldCardUpdate(payload);
        }
        const matchingRows = rows.filter((row) => String(row.dataset.predictionReference) === reference);
        const matchingTargets = targets.filter((target) => target.dataset.analyticsRun?.endsWith(`/${reference}`));
        (matchingRows.length || matchingTargets.length ? [...matchingRows, ...matchingTargets] : [...targets, ...rows]).forEach((element) => void refetch(element));
    };

    const channel = window.Echo.private(`user.${document.body.dataset.userId || ''}`);
    if (typeof channel.listenToAll === 'function') {
        channel.listenToAll((event, payload) => {
            if (String(event || '').replace(/^\./, '') === 'prediction.changed') onChange(payload);
        });
    } else channel.listen('.prediction.changed', onChange);

    window.addEventListener('iclimate:realtime-state', (event) => {
        const state = event.detail?.state || 'disabled';
        if (state === 'connected' && !connected) refetchAll();
        connected = state === 'connected';
    });
    window.addEventListener('iclimate:prediction-poll', (event) => {
        if (event.detail?.element && event.detail?.run) renderStatus(event.detail.element, event.detail.run);
    });
    if (rows.length) window.setInterval(() => { if (document.visibilityState === 'visible') refetchAll(); }, 8000);
    window.iClimatePredictionApply = renderStatus;

    const form = document.querySelector('[data-yield-form]');
    const select = form?.querySelector('[data-yield-farm-select]');
    if (form && select) {
        let farms = {};
        try { farms = JSON.parse(form.dataset.farms || '{}'); } catch {}
        const summary = form.querySelector('[data-farm-summary]');
        const editLink = form.querySelector('[data-farm-edit-link]');
        const sizeWrap = form.querySelector('[data-missing-size-wrap]');
        const areaInput = form.querySelector('#ypArea');
        const saveBox = form.querySelector('#ypSaveSize');
        select.addEventListener('change', () => {
            const f = farms[select.value];
            if (!f) return;
            if (summary) summary.textContent = f.summary;
            if (editLink) editLink.href = f.edit_url;
            if (sizeWrap && areaInput && saveBox) {
                sizeWrap.hidden = !!f.has_size;
                areaInput.disabled = !!f.has_size;
                areaInput.required = !f.has_size;
                saveBox.disabled = !!f.has_size;
            }
        });
    }
}
