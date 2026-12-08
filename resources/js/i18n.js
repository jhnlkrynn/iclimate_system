// TC-LOC-001 (2026-12-08): the words the scripts show, in the page's language. They live in lang/en/js.php and
// lang/fil/js.php; layouts/app.blade.php prints the current language's copy as <script id="icJsText">.
// t('key', 'English fallback', { name: 'x' }) replaces :name. The fallback is used only on a page without the block.
let words;

function load() {
    if (words) return words;
    try {
        words = JSON.parse(document.getElementById('icJsText')?.textContent || '{}') || {};
    } catch {
        words = {};
    }
    return words;
}

export function t(key, fallback = key, vars = {}) {
    let text = load()[key] ?? fallback;
    for (const [name, value] of Object.entries(vars)) text = String(text).split(`:${name}`).join(String(value));
    return text;
}

export function isFilipino() {
    return (document.documentElement.lang || '').toLowerCase().startsWith('fil');
}
