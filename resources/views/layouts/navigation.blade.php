@php
    $user = auth()->user();
    $avatarUrl = $user->avatarUrl();
    $isFarmerNav = $user->role === \App\Models\User::ROLE_FARMER;
    // English / Filipino for the roles that have it (farmers and MAO); IT works in English.
    $navLangRoute = $isFarmerNav ? 'farmer.dashboard.language' : ($user->role === \App\Models\User::ROLE_MAO ? 'mao.dashboard.language' : null);
    $navLocale = $isFarmerNav ? \App\Support\FarmerLanguage::resolve(request()) : ($navLangRoute ? \App\Support\MaoLanguage::of($user) : null);
    $navBarangay = $isFarmerNav ? $user->registeredBarangay() : null;
    // "Good afternoon, Naicel!" by Manila time, in the account's language (the farmer.greeting lines).
    $navNow = now('Asia/Manila');
    $navHour = $navNow->hour;
    $navPeriod = $navHour >= 5 && $navHour < 12 ? 'morning' : ($navHour >= 12 && $navHour < 18 ? 'afternoon' : 'evening');
    $navGreeting = __('farmer.greeting.'.$navPeriod, ['name' => $user->greetingName()], $navLocale ?? 'en');
    $navDate = $navNow->copy()->locale($navLocale ?? 'en')->translatedFormat('l, M j');
    // Every role gets the same bell: it opens their own notifications in the shared pop-up (resources/js/notifications-popup.js).
    $showNavBell = true;
    // The My Farm selector: the farmer's farms (read once per request) and the one their pages show.
    $navFarmsOn = $isFarmerNav && \App\Support\ActiveFarm::available();
    $navFarms = $navFarmsOn ? \App\Support\ActiveFarm::farms($user) : collect();
    $navFarm = $navFarmsOn ? \App\Support\ActiveFarm::current($user) : null;
    $navFarmLabel = $navFarm ? ($navFarm->farm_name.($navFarm->barangay ? ' · '.$navFarm->barangay : '')) : null;
    // The bell and the MAO/IT pending-account badge share one request-local count query.
    $navCounts = $showNavBell ? \App\Support\NavigationCounts::for($user) : ['unread' => 0, 'pending' => 0];
    $navUnread = $navCounts['unread'];
    $navPendingCount = $navCounts['pending'];
    $isMaoNav = $user->isMao();
    $navMaoCoverage = $isMaoNav ? $user->coverageLabel() : null;
    $navMaoView = $isMaoNav ? \App\Support\MaoScope::view($user) : null;
    $navMaoCanSwitch = $isMaoNav && \App\Support\MaoScope::canSwitch($user);
@endphp

{{-- Top bar of every signed-in page (all roles): single 64px white row, sage-200 bottom border. --}}
<nav class="topbar ic-topbar" aria-label="{{ __('farmer.topbar.aria_label', [], $navLocale ?? 'en') }}">
    <div class="ic-topbar-left">
        <button class="ic-icon-btn ic-topbar-menu-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar" aria-expanded="false" aria-label="{{ __('farmer.nav.open_menu', [], $navLocale ?? 'en') }}">
            <svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3.5 6h13M3.5 10h13M3.5 14h13" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
        </button>
        <a class="ic-topbar-brand gov-brand" href="{{ route($user->dashboardRoute()) }}" aria-label="{{ __('farmer.topbar.brand_aria', [], $navLocale ?? 'en') }}">
            <img class="gov-mao-logo" src="{{ asset('images/mao-lian-seal.png') }}" alt="{{ __('farmer.topbar.office_logo_alt', [], $navLocale ?? 'en') }}" width="46" height="46">
            <span class="ic-brand-divider" aria-hidden="true"></span>
            <img class="gov-app-logo" src="{{ asset('images/iclimate-logo.png') }}" alt="iClimate" width="48" height="38">
            <span class="gov-brand-text">
                <span class="gov-brand-office">Municipal Agriculture Office</span>
                <span class="gov-brand-place">Lian, Batangas</span>
            </span>
        </a>
    </div>

    <div class="ic-topbar-middle">
        <p class="ic-topbar-greeting">{{ $navGreeting }}</p>
        <p class="ic-topbar-date">{{ $navDate }}</p>
    </div>

    <div class="ic-topbar-right">
        @if ($navFarmsOn)
            @if ($navFarms->isNotEmpty())
                @php
                    $navFarmStatus = $navFarm?->isPendingVerification() ? 'pending' : ($navFarm?->isRejected() ? 'rejected' : null);
                    $navFarmStatusLabel = $navFarmStatus === 'pending'
                        ? __('farmer.topbar.pending_mao_review', [], $navLocale ?? 'en')
                        : ($navFarmStatus === 'rejected' ? __('farmer.topbar.rejected', [], $navLocale ?? 'en') : null);
                @endphp
                <div class="dropdown ic-topbar-farm-wrap" data-farm-select>
                    <button class="ic-farm-btn" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" title="{{ $navFarmLabel }}" aria-label="{{ __('farms.select_label') }}: {{ $navFarmLabel }}">
                        <span class="ic-farm-icon-tile" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z"/></svg>
                        </span>
                        <span class="ic-farm-btn-text">
                            <span class="ic-farm-btn-label">{{ __('farms.select_label') }}</span>
                            <span class="ic-farm-btn-name">{{ $navFarmLabel }}</span>
                            @if ($navFarmStatus)
                                <span class="ic-farm-status is-{{ $navFarmStatus }}">
                                    <span class="ic-farm-status-dot" aria-hidden="true"></span>
                                    <span>{{ $navFarmStatusLabel }}</span>
                                </span>
                            @endif
                        </span>
                        <svg class="ic-farm-chevron" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end ic-farm-menu">
                        @foreach ($navFarms as $navOption)
                            @php
                                $optStatus = $navOption->isPendingVerification() ? ' · '.__('farmer.topbar.pending_mao_review', [], $navLocale ?? 'en') : ($navOption->isRejected() ? ' · '.__('farmer.topbar.rejected', [], $navLocale ?? 'en') : '');
                                $optLabel = $navOption->farm_name.($navOption->barangay ? ' · '.$navOption->barangay : '').$optStatus;
                            @endphp
                            <form method="POST" action="{{ route('farmer.farms.select') }}">
                                @csrf
                                <input type="hidden" name="farm_id" value="{{ $navOption->id }}">
                                <button type="submit" @class(['dropdown-item ic-farm-option', 'is-selected' => $navOption->id === $navFarm?->id])>
                                    <span class="ic-farm-option-label">{{ $optLabel }}</span>
                                    @if ($navOption->id === $navFarm?->id)
                                        <svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3.5 8.5l3 3 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    @endif
                                </button>
                            </form>
                        @endforeach
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item ic-farm-option-add" href="{{ route('farmer.farms.create') }}">+ {{ __('farms.add') }}</a>
                    </div>
                </div>
            @else
                <a class="ic-farm-add ic-topbar-farm-wrap" href="{{ route('farmer.farms.create') }}">+ {{ __('farms.add_first') }}</a>
            @endif
        @elseif ($isMaoNav)
            <div @class(['dropdown ic-topbar-farm-wrap', 'is-municipal' => $navMaoView === \App\Support\MaoScope::VIEW_MUNICIPAL && $navMaoCanSwitch]) data-mao-coverage>
                @if ($navMaoCanSwitch)
                    <button class="ic-farm-btn" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" title="{{ $navMaoCoverage }}" aria-label="{{ __('farmer.topbar.coverage', [], $navLocale ?? 'en') }} {{ $navMaoCoverage }}">
                        <span class="ic-farm-icon-tile" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                        </span>
                        <span class="ic-farm-btn-text">
                            <span class="ic-farm-btn-label">{{ rtrim(__('farmer.topbar.coverage', [], $navLocale ?? 'en'), ':') }}</span>
                            <span class="ic-farm-btn-name">{{ $navMaoCoverage }}</span>
                        </span>
                        <svg class="ic-farm-chevron" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end ic-farm-menu">
                        <form method="POST" action="{{ route('mao.view.switch') }}">
                            @csrf
                            <input type="hidden" name="view" value="{{ \App\Support\MaoScope::VIEW_ASSIGNED }}">
                            <button type="submit" @class(['dropdown-item ic-farm-option', 'is-selected' => $navMaoView === \App\Support\MaoScope::VIEW_ASSIGNED])>
                                <span class="ic-farm-option-label">{{ __('farmer.topbar.my_barangays', [], $navLocale ?? 'en') }}</span>
                                @if ($navMaoView === \App\Support\MaoScope::VIEW_ASSIGNED)
                                    <svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3.5 8.5l3 3 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                @endif
                            </button>
                        </form>
                        <form method="POST" action="{{ route('mao.view.switch') }}">
                            @csrf
                            <input type="hidden" name="view" value="{{ \App\Support\MaoScope::VIEW_MUNICIPAL }}">
                            <button type="submit" @class(['dropdown-item ic-farm-option', 'is-selected' => $navMaoView === \App\Support\MaoScope::VIEW_MUNICIPAL])>
                                <span class="ic-farm-option-label">{{ __('farmer.topbar.municipal_view', [], $navLocale ?? 'en') }}</span>
                                @if ($navMaoView === \App\Support\MaoScope::VIEW_MUNICIPAL)
                                    <svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3.5 8.5l3 3 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                @endif
                            </button>
                        </form>
                    </div>
                @else
                    <div class="ic-farm-btn is-static" title="{{ $navMaoCoverage }}">
                        <span class="ic-farm-icon-tile" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                        </span>
                        <span class="ic-farm-btn-text">
                            <span class="ic-farm-btn-label">{{ rtrim(__('farmer.topbar.coverage', [], $navLocale ?? 'en'), ':') }}</span>
                            <span class="ic-farm-btn-name">{{ $navMaoCoverage }}</span>
                        </span>
                    </div>
                @endif
            </div>
        @endif

        @if ($navLangRoute)
            <div class="ic-lang ic-topbar-lang" role="group" aria-label="{{ __('farmer.topbar.language', [], $navLocale ?? 'en') }}">
                @foreach (['en' => 'English', 'fil' => 'Filipino'] as $langCode => $langName)
                    <form method="POST" action="{{ route($navLangRoute) }}">
                        @csrf
                        <input type="hidden" name="language" value="{{ $langCode }}">
                        <button type="submit" lang="{{ $langCode }}" aria-pressed="{{ $navLocale === $langCode ? 'true' : 'false' }}" title="{{ $langName }}" aria-label="{{ $langName }}">@include('layouts.partials.lang-flag', ['code' => $langCode])</button>
                    </form>
                @endforeach
            </div>
        @endif

        @if (($isFarmerNav || $isMaoNav) && \Illuminate\Support\Facades\Route::has('messages.index'))
            @php($messagesLabel = $isFarmerNav ? __('farmer.nav.messages', [], $navLocale ?? 'en') : __('mao.nav.messages', [], $navLocale ?? 'en'))
            <a class="ic-icon-btn position-relative {{ request()->routeIs('messages.*') ? 'is-active' : '' }}" href="{{ route('messages.index') }}"
                title="{{ $messagesLabel }}" aria-label="{{ $messagesLabel }}" @if (request()->routeIs('messages.*')) aria-current="page" @endif>
                <svg width="22" height="22" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3.5 5.5h13a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1h-13a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="m3.5 6.5 6.5 4.5 6.5-4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
        @endif

        @if ($showNavBell)
            <a class="ic-icon-btn position-relative" href="{{ route('notifications.index') }}" data-ic-notifications aria-haspopup="dialog"
                data-feed-url="{{ route('notifications.feed') }}" data-index-url="{{ route('notifications.index') }}" data-mark-all-url="{{ route('notifications.mark-all-read') }}"
                data-notification-user-id="{{ $user->id }}"
                data-fast-nav-bound="true" data-no-loader aria-label="{{ $navUnread > 0 ? __('farmer.topbar.notifications_unread', ['count' => $navUnread], $navLocale ?? 'en') : __('farmer.topbar.notifications', [], $navLocale ?? 'en') }}">
                <svg width="24" height="24" viewBox="0 0 18 18" fill="none" aria-hidden="true"><path d="M5 7.2C5 4.6 6.8 3 9 3s4 1.6 4 4.2c0 3.6 1.3 4.6 1.3 4.6H3.7S5 10.8 5 7.2Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M7.5 14.5a1.6 1.6 0 0 0 3 0" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                <span class="sidebar-badge topbar-bell-badge" data-ic-notif-badge @if ($navUnread <= 0) hidden @endif>{{ $navUnread > 9 ? '9+' : $navUnread }}</span>
            </a>
        @endif

        <div class="dropdown">
            <button class="ic-avatar-btn" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false" aria-label="{{ __('farmer.nav.account_menu', ['name' => $user->name], $navLocale ?? 'en') }}">
                <x-user-avatar :user="$user" :size="40" class="ic-avatar-inner" />
            </button>
            <div class="dropdown-menu dropdown-menu-end ic-account-menu">
                <div class="ic-account-head">
                    <x-user-avatar :user="$user" :size="44" class="ic-account-avatar" />
                    <span class="ic-account-id">
                        <strong>{{ $user->name }}</strong>
                        <span>{{ $isMaoNav ? $user->positionLabel() : $user->roleLabel() }}{{ $navBarangay ? ' · '.$navBarangay : '' }}</span>
                        @if ($isMaoNav)<span class="ic-account-coverage">{{ __('farmer.topbar.covers', [], $navLocale ?? 'en') }} {{ $navMaoCoverage }}</span>@endif
                    </span>
                </div>
                <a @class(['dropdown-item', 'active' => request()->routeIs('profile.*')]) href="{{ route('profile.edit') }}">
                    <svg width="16" height="16" viewBox="0 0 18 18" fill="none" aria-hidden="true"><circle cx="9" cy="6" r="2.8" stroke="currentColor" stroke-width="1.4"/><path d="M3 15c.7-3.4 2.8-5.2 6-5.2s5.3 1.8 6 5.2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                    {{ __('farmer.topbar.profile', [], $navLocale ?? 'en') }}
                </a>
                <a class="dropdown-item" href="{{ route('profile.edit') }}#password">
                    <svg width="16" height="16" viewBox="0 0 18 18" fill="none" aria-hidden="true"><circle cx="9" cy="9" r="2.2" stroke="currentColor" stroke-width="1.4"/><path d="M9 2.5v1.6M9 13.9v1.6M2.5 9h1.6M13.9 9h1.6M4.4 4.4l1.1 1.1M12.5 12.5l1.1 1.1M13.6 4.4l-1.1 1.1M5.5 12.5l-1.1 1.1" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                    {{ __('farmer.topbar.settings', [], $navLocale ?? 'en') }}
                </a>
                @if ($isMaoNav && \Illuminate\Support\Facades\Route::has('mao.activity-log.index'))
                    <a @class(['dropdown-item', 'active' => request()->routeIs('mao.activity-log.*', 'mao.personnel.*')]) href="{{ route('mao.activity-log.index') }}">
                        <svg width="16" height="16" viewBox="0 0 18 18" fill="none" aria-hidden="true"><rect x="3" y="3" width="12" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M6 7h6M6 10h6M6 13h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                        {{ __('mao.nav.mao_office', [], $navLocale ?? 'en') }}
                    </a>
                @endif
                <div class="dropdown-divider"></div>
                @include('layouts.partials.logout-form', ['variant' => 'menu', 'label' => __('farmer.topbar.logout', [], $navLocale ?? 'en')])
            </div>
        </div>
    </div>
</nav>
<script @nonce>
(function () {
    var bar = document.querySelector('nav.ic-topbar');
    if (!bar) return;
    var main = document.querySelector('.app-main');
    var sync = function () {
        var y = Math.max(window.scrollY || 0, main ? main.scrollTop : 0);
        bar.classList.toggle('is-scrolled', y > 4);
    };
    window.addEventListener('scroll', sync, { passive: true });
    if (main) main.addEventListener('scroll', sync, { passive: true });
    sync();
})();
</script>
