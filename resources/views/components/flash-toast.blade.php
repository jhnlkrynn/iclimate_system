@php
    $reviewFlash = session('review');
    $showValidationToast = isset($errors) && $errors->any() && request()->is('/');
    $flashType = session('error') || $showValidationToast
        ? 'error'
        : ($reviewFlash ? 'review' : (session('success') ? 'success' : (session('status') ? 'info' : null)));
    $flashMessage = session('error')
        ?: (is_array($reviewFlash) ? ($reviewFlash['message'] ?? null) : $reviewFlash)
        ?: session('success')
        ?: session('status')
        ?: ($showValidationToast ? $errors->first() : null);
    $isFil = app()->getLocale() === 'fil';
    $flashTitle = match ($flashType) {
        'error' => $isFil ? 'Hindi nagtagumpay' : 'Action failed',
        'review' => is_array($reviewFlash) && ! empty($reviewFlash['title'])
            ? $reviewFlash['title']
            : ($isFil ? 'Ipinadala para sa pagsusuri' : 'Sent for review'),
        'success' => $isFil ? 'Matagumpay' : 'Action successful',
        'info' => $isFil ? 'Paalala' : 'Notice',
        default => null,
    };
@endphp
@if($flashType && $flashMessage)
    <div id="flashToastStack" class="flash-toast-stack">
        <div id="flashToast" class="flash-toast {{ $flashType }} show" role="alertdialog" aria-live="polite" aria-labelledby="flashToastTitle">
            <div class="flash-toast-accent" aria-hidden="true"></div>
            <div class="flash-toast-body">
                <div class="flash-toast-icon" aria-hidden="true">
                    @if ($flashType === 'review')
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    @elseif ($flashType === 'success')
                        ✓
                    @elseif ($flashType === 'error')
                        !
                    @else
                        i
                    @endif
                </div>
                <div class="flash-toast-text">
                    <h2 id="flashToastTitle" class="flash-toast-title">{{ $flashTitle }}</h2>
                    <p class="flash-toast-message">{{ $flashMessage }}</p>
                </div>
                <button type="button" class="flash-toast-close" data-flash-toast-close aria-label="{{ __('Dismiss') }}">&times;</button>
            </div>
            <div class="flash-toast-timer" aria-hidden="true"><span></span></div>
        </div>
    </div>
    <style>
        .flash-toast-stack { position: fixed; top: 76px; right: 20px; z-index: 2400; display: flex; flex-direction: column; gap: 8px; width: min(360px, calc(100vw - 2rem)); }
        .flash-toast { position: relative; border: 1px solid #dfe5dc; border-radius: 12px; overflow: hidden; background: #ffffff; box-shadow: 0 10px 28px rgb(29 45 34 / 12%); animation: flashToastIn .2s ease-out; }
        .flash-toast.success { --toast-accent: #3d5d43; --toast-tint: #eaf2e8; }
        .flash-toast.review { --toast-accent: #9a6715; --toast-tint: #fff3da; }
        .flash-toast.error { --toast-accent: #b5503a; --toast-tint: #fdecea; }
        .flash-toast.info { --toast-accent: #39748d; --toast-tint: #eaf2f6; }
        .flash-toast-accent { display: none; }
        .flash-toast-body { display: grid; grid-template-columns: auto minmax(0,1fr) auto; gap: 12px; align-items: center; padding: 13px 14px; }
        .flash-toast-icon { width: 34px; height: 34px; border-radius: 9px; display: grid; place-items: center; color: var(--toast-accent); background: var(--toast-tint); font-weight: 800; font-size: 15px; flex-shrink: 0; }
        .flash-toast-title { margin: 0 0 2px; color: #1e2922; font-weight: 700; font-size: 14px; line-height: 1.35; }
        .flash-toast-message { margin: 0; color: #5c6860; line-height: 1.45; font-size: 13px; }
        .flash-toast-close { display: grid; place-items: center; width: 32px; height: 32px; border: 0; border-radius: 8px; background: transparent; color: #68736b; font-size: 18px; line-height: 1; padding: 0; flex-shrink: 0; cursor: pointer; transition: background .15s, color .15s; }
        .flash-toast-close:hover { background: #f0f3ed; color: #1e2922; }
        .flash-toast-timer { height: 2px; background: #edf0eb; }
        .flash-toast-timer span { display: block; height: 100%; width: 100%; background: var(--toast-accent); opacity: .55; animation: flashToastTimer 5s linear forwards; }
        @keyframes flashToastIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes flashToastTimer { from { width: 100%; } to { width: 0%; } }
        @media (max-width: 480px) {
            .flash-toast-stack { top: 68px; right: 12px; left: 12px; width: auto; }
        }
    </style>
    <script @nonce>
        document.addEventListener('DOMContentLoaded', () => {
            const toast = document.getElementById('flashToast');
            if (!toast) return;
            const close = () => toast.remove();
            toast.querySelector('[data-flash-toast-close]')?.addEventListener('click', close);
            setTimeout(close, 5000);
        });
    </script>
@endif
