{{-- Compact brand row at the top of the sidebar (desktop and phone drawer), the same for every role. --}}
<a class="sidebar-brand ic-sb-brand" href="{{ route(auth()->user()->dashboardRoute()) }}" aria-label="{{ __('iClimate home') }}">
    {{-- Round leaf mark (2026-11 redesign). --}}
    <span class="rd-sb-mark" aria-hidden="true"><svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg></span>
    <span class="ic-sb-brand-text">
        <span class="ic-sb-wordmark">iClimate</span>
        <span class="ic-sb-place">Lian, Batangas</span>
    </span>
</a>
