{{-- Climora launcher: only the round button is part of every page. The assistant itself (components/ai-chat-widget,
     about 40 KB of markup, styles and script) is fetched from route('ai-chat.widget') on the first click, then opened.
     window.iClimateAi is available at once (open / prefill / ask / toggle) and loads the assistant when first used. --}}
<style>
    #icAiLauncher { position: fixed; right: 24px; bottom: 24px; z-index: 1040; } /* same spot and layer as the widget */
    #icAiLauncher .ic-ai-toggle { width: 62px; height: 62px; border-radius: 999px; display: grid; place-items: center; background: #fff; border: 2px solid var(--sage-700); box-shadow: 0 18px 34px rgb(var(--sage-950-rgb) / .28); padding: 0; overflow: hidden; transition: transform 200ms ease, box-shadow 200ms ease; }
    #icAiLauncher .ic-ai-toggle:hover { transform: translateY(-2px); box-shadow: 0 22px 38px rgb(var(--sage-950-rgb) / .32); }
    #icAiLauncher .ic-ai-toggle img { width: 100%; height: 100%; object-fit: cover; display: block; border-radius: 999px; }
    #icAiLauncher.is-loading .ic-ai-toggle { opacity: .6; cursor: progress; }
    @media (max-width: 639.98px) { #icAiLauncher { right: 16px; bottom: max(16px, env(safe-area-inset-bottom)); } }
    /* Phones: room under the page for the button (62px, its bottom offset and a 16px gap), so the last fields scroll
       clear of it. Beats the small-screen .page-shell padding in gov-theme.css; also while the full widget is shown. */
    @media (max-width: 639.98px) {
        html body:has(#icAiLauncher, .ic-ai-widget):not(:has(.mobile-context-strip)) .page-shell { padding-bottom: calc(62px + max(16px, env(safe-area-inset-bottom)) + 16px) !important; }
    }
    @media (prefers-reduced-motion: reduce) { #icAiLauncher .ic-ai-toggle, #icAiLauncher .ic-ai-toggle:hover { transition: none; transform: none; } }
</style>
<div id="icAiLauncher" data-widget-url="{{ route('ai-chat.widget') }}">
    <button type="button" class="ic-ai-toggle" data-ai-launch aria-label="{{ __('Open Climora AI') }}">
        <img src="{{ asset('images/climora-ai-icon-128.webp') }}" alt="Climora AI" width="62" height="62" loading="lazy" decoding="async" fetchpriority="low">
    </button>
</div>
<script @nonce>
    (() => {
        const launcher = document.getElementById('icAiLauncher');
        if (!launcher || window.iClimateAi) return;
        const button = launcher.querySelector('[data-ai-launch]');
        let loading = null;

        // Adds the fetched widget to the page in order; scripts are re-created so the browser runs them.
        const insert = (html) => {
            const box = document.createElement('div');
            box.innerHTML = html;
            [...box.childNodes].forEach((node) => {
                if (node.nodeName !== 'SCRIPT') return document.body.appendChild(node);
                const script = document.createElement('script');
                script.nonce = document.querySelector('script[nonce]')?.nonce || '';   // strict CSP: this page's nonce
                if (node.type) script.type = node.type;
                if (node.id) script.id = node.id;
                script.textContent = node.textContent;
                document.body.appendChild(script);
            });
        };

        const load = () => loading ??= fetch(launcher.dataset.widgetUrl, { headers: { Accept: 'text/html' }, credentials: 'same-origin', loader: false })
            .then((response) => {
                if (!response.ok) throw new Error('Climora ' + response.status);
                return response.text();
            })
            .then((html) => {
                insert(html);
                launcher.remove();
                return window.iClimateAi;
            })
            .catch((error) => {
                loading = null;
                launcher.classList.remove('is-loading');
                button.title = 'Climora AI is not available right now. Please try again.';
                throw error;
            });

        const use = (action) => {
            launcher.classList.add('is-loading');
            return load().then((ai) => action(ai)).catch(() => {});
        };

        window.iClimateAi = {
            open: () => use((ai) => ai.open()),
            close: () => {},
            toggle: () => use((ai) => ai.open()),
            prefill: (question) => use((ai) => ai.prefill(question)),
            ask: (question) => use((ai) => ai.ask(question)),
        };

        button.addEventListener('click', (event) => {
            event.preventDefault();
            window.iClimateAi.open();
        });

        // Other "Ask Climora" buttons on the page ([data-ai-open]) open it too until the widget, which handles them itself, is loaded.
        document.addEventListener('click', (event) => {
            if (!launcher.isConnected || !event.target.closest('[data-ai-open]')) return;
            event.preventDefault();
            window.iClimateAi.open();
        });
    })();
</script>
