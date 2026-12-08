// Logging out leaves the page at once: nothing the page is still doing may hold the logout request up.
// Polling timers stop, requests still in flight are aborted, and the live connection (Echo/Reverb) is closed without
// waiting for the server to answer. On the single-worker local server, a poll left running would otherwise sit in
// front of POST /logout and keep the "Logging out..." overlay up.

let leaving = false;
const inFlightXhr = new Set();
const leaveSignal = typeof AbortController === 'function' ? new AbortController() : null;

// fetch(): every request also listens to the logout signal (its own signal, if any, still works).
if (leaveSignal && typeof window.fetch === 'function' && typeof AbortSignal.any === 'function') {
    const nativeFetch = window.fetch.bind(window);
    window.fetch = (input, init = {}) => {
        if (leaving) return Promise.reject(new DOMException('Logging out', 'AbortError'));
        const signal = init.signal ? AbortSignal.any([init.signal, leaveSignal.signal]) : leaveSignal.signal;

        return nativeFetch(input, { ...init, signal });
    };
}

// XMLHttpRequest (axios): remembered while open, so it can be aborted.
if (typeof XMLHttpRequest === 'function') {
    const nativeSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function send(...args) {
        if (leaving) return undefined;
        inFlightXhr.add(this);
        this.addEventListener('loadend', () => inFlightXhr.delete(this), { once: true });

        return nativeSend.apply(this, args);
    };
}

export function leaveForLogout() {
    if (leaving) return;
    leaving = true;

    try { window.Echo?.disconnect(); } catch { /* closing is enough; no answer is awaited */ }

    leaveSignal?.abort();
    inFlightXhr.forEach((xhr) => { try { xhr.abort(); } catch { /* already done */ } });
    inFlightXhr.clear();

    // Every timer and poll on the page (ids are shared by setTimeout and setInterval).
    const last = window.setTimeout(() => {}, 0);
    for (let id = last; id > 0; id -= 1) {
        window.clearTimeout(id);
        window.clearInterval(id);
    }
}

// Logout forms sent without the confirmation dialog (the landing page's "Sign out"). Forms with the dialog call
// leaveForLogout() themselves when the person confirms (app.js); their first submit only opens the dialog.
window.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || ! (form instanceof HTMLFormElement)) return;
    if (! /\/logout$/.test(new URL(form.getAttribute('action') || '', window.location.href).pathname)) return;
    leaveForLogout();
});
