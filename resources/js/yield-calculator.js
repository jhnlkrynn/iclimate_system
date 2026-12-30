// Yield & Input Calculator: loads the server-rendered table for the chosen inputs. No yield is worked out here.
const RETRY_MS = 2500;
const MAX_TRIES = 24;   // about a minute, then "No estimate yet"

export function initYieldCalculator() {
    const box = document.querySelector('[data-yield-calculator]');
    if (!box || box.dataset.bound === 'true') return;
    box.dataset.bound = 'true';
    const result = box.querySelector('[data-yc-result]');
    const inputs = box.querySelector('[data-yc-inputs]');
    let version = 0;
    let timer = null;

    const say = (text) => {
        const line = document.createElement('p');
        line.className = 'mb-0 text-muted';
        line.textContent = text;
        result.replaceChildren(line);
    };

    const load = async (mine, tries = 0) => {
        const url = new URL(box.dataset.url, window.location.origin);
        inputs.querySelectorAll('[name]').forEach((el) => { if (el.value !== '') url.searchParams.set(el.name, el.value); });
        try {
            const response = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', loader: false });
            if (mine !== version) return;
            if (!response.ok) { say(box.dataset.error); return; }
            const html = await response.text();
            if (mine !== version) return;
            if (response.status === 202) {
                if (tries >= MAX_TRIES) say(box.dataset.none);
                else timer = window.setTimeout(() => void load(mine, tries + 1), RETRY_MS);
                return;
            }
            result.innerHTML = html;
        } catch (_) { if (mine === version) say(box.dataset.error); }
    };

    const start = () => {
        window.clearTimeout(timer);
        const mine = ++version;
        if (!(Number(inputs.querySelector('[name="area"]').value) > 0)) { say(box.dataset.invalid); return; }
        say(box.dataset.loading);
        void load(mine);
    };

    inputs.addEventListener('change', start);
    start();
}
