@php
    $user = auth()->user();
    $isFarmer = $user->role === \App\Models\User::ROLE_FARMER;
    $isMao = $user->role === \App\Models\User::ROLE_MAO;
    $dashboardRoute = $user->dashboardRoute();

    $sidebarIcon = function (string $key): string {
        return match ($key) {
            'dashboard' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M2.5 8.5 9 3l6.5 5.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 7.5V15h10V7.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'heatmap' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M3 3.5h12v11H3z" stroke="currentColor" stroke-width="1.4"/><path d="M5.5 12V9.5M9 12V6M12.5 12V8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>',
            'advisories' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M9 2.5 16 15H2L9 2.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M9 8v3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><circle cx="9" cy="13" r=".9" fill="currentColor"/></svg>',
            'calendar' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><rect x="2.5" y="3.5" width="13" height="12" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="M2.5 7.5h13M6 2v3M12 2v3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>',
            'community' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><circle cx="6.5" cy="6.5" r="2.2" stroke="currentColor" stroke-width="1.4"/><circle cx="12.5" cy="7.5" r="1.8" stroke="currentColor" stroke-width="1.4"/><path d="M2 15c.5-2.7 2-4.2 4.5-4.2s4 1.5 4.5 4.2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M11 15c.4-2.2 1.6-3.4 3.2-3.4s2.8 1 3.2 3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
            'messages' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><rect x="2" y="4" width="14" height="10" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="m2.5 5 6.5 5 6.5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'notifications' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M5 7.2C5 4.6 6.8 3 9 3s4 1.6 4 4.2c0 3.6 1.3 4.6 1.3 4.6H3.7S5 10.8 5 7.2Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M7.3 14.5a1.8 1.8 0 0 0 3.4 0" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
            'climate-records' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M5 2.5h5.5L14 6v9.5H5V2.5Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M7 8h4M7 11h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
            'weather' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M5.5 10.5a3 3 0 0 1 .6-5.9 4 4 0 0 1 7.7.7A2.7 2.7 0 0 1 13.5 10.5h-8Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M6 13.5v1M9 13.5v1.6M12 13.5v1" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
            'yield-chart' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M3 15h12" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M4.5 12.5V9.5M9 12.5V7M13.5 12.5V5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M4.5 7.5 8.5 5l5-2.5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'rice-production' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M9 2c1.4 2 2.5 3.6 2.5 5.3A2.5 2.5 0 1 1 6.5 7.3C6.5 5.6 7.6 4 9 2Z" stroke="currentColor" stroke-width="1.4"/><path d="M9 9.8V16" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M9 12.5c-1.6 0-2.8.9-3.2 2.5M9 12.5c1.6 0 2.8.9 3.2 2.5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>',
            'farmer-profiles' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><circle cx="9" cy="6" r="2.8" stroke="currentColor" stroke-width="1.4"/><path d="M3 15c.7-3.4 2.8-5.2 6-5.2s5.3 1.8 6 5.2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
            'reports' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><rect x="3.5" y="2.5" width="11" height="13" rx="1.5" stroke="currentColor" stroke-width="1.4"/><path d="M6.5 6.5h5M6.5 9.5h5M6.5 12.5h3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
            'user-management' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><circle cx="7" cy="6.5" r="2.3" stroke="currentColor" stroke-width="1.4"/><path d="M2.3 15c.6-3 2.3-4.6 4.7-4.6s4.1 1.6 4.7 4.6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M12 4.5a2.2 2.2 0 0 1 0 4.3M14.2 10.6c1.5.5 2.4 1.9 2.8 4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
                    // Rice Varieties: a seedling with a grain head.
            'seedling' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none"><path d="M9 16V9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/><path d="M9 9c0-3 2.2-5.2 5.5-5.2C14.5 7 12.3 9 9 9Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M9 11c0-2.6-1.9-4.6-4.8-4.6C4.2 9.2 6.1 11 9 11Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M5.5 16h7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>',
            'ai' => '<svg width="16" height="16" viewBox="0 0 20 20" fill="none"><rect x="4" y="7" width="12" height="9" rx="3" stroke="currentColor" stroke-width="1.5"/><circle cx="7.8" cy="11.5" r="1" fill="currentColor"/><circle cx="12.2" cy="11.5" r="1" fill="currentColor"/><path d="M10 7V4M7.5 4.5l1-1.2M12.5 4.5l-1-1.2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>',
            default => '',
        };
    };

    // 2026-11 redesign: the drawer's own stroke icons (24px grid, 1.8 stroke, rounded). The phone tab bar keeps
    // $sidebarIcon (layouts/mobile-navigation.blade.php), so only the drawer changes.
    $drawerIcon = function (string $key) use ($sidebarIcon): string {
        $paths = match ($key) {
            'dashboard' => '<path d="M3 21V10l9-6 9 6v11"/><path d="M7 21v-7h10v7M7 10h.01M17 10h.01"/>',
            'heatmap' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 16v-5M12 16V7M17 16v-8"/>',
            'advisories' => '<path d="M10.3 2.9 1.8 17a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 2.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>',
            'yield-chart' => '<path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/>',
            'rice-production' => '<path d="M12 22V12M12 15C7 15 4 12 4 7c5 0 8 3 8 8ZM12 12c0-5 3-8 8-8 0 5-3 8-8 8Z"/>',
            'reports', 'climate-records' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>',
            'seedling' => '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/>',
            'weather' => '<path d="M17.5 19H9a7 7 0 1 1 6.7-9A5 5 0 1 1 17.5 19Z"/>',
            'farmer-profiles', 'user-management' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'messages' => '<path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4Z"/><path d="M8 9h8M8 13h5"/>',
            'notifications' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 7h18s-3 0-3-7"/><path d="M10 19h4"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
            default => null,
        };

        return $paths === null
            ? $sidebarIcon($key)
            : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'.$paths.'</svg>';
    };

    // Second element: every route that keeps the item highlighted. A page that has no menu item of its own (it is
    // opened from a button on another page) is listed under the item it is opened from, so one item is always
    // highlighted and people can see where they are.
    $routeDefs = [
        'dashboard' => [$dashboardRoute, [$dashboardRoute, 'farmer.dashboard.*', 'farmer.survey.*', 'farmer.boundary.*', 'mao.dashboard.*', 'mao.operations']],
        'field-reports' => ['field-reports.index', ['field-reports.*']],
        // MAO's "Records": Climate Records and Rice Production are two tabs of one item.
        'records' => ['climate-records.index', ['climate-records.*', 'rice-productions.*']],
        'heatmap' => ['heat-map.index', ['heat-map.*']],
        'advisories' => ['planting-advisories.index', ['planting-advisories.*', 'management.advisories.*', 'mao.alerts.*']],   // Manuscript – Naicel: + Send Alert
        'calendar' => ['calendar.index', ['calendar.*', 'farmer.planting-schedules.*']],
        'mao-planner' => ['mao.planner.index', ['mao.planner.*', 'calendar.*']],
        'community' => ['community-feed.index', ['community-feed.*']],
        'messages' => ['messages.index', ['messages.*']],
        'notifications' => ['notifications.index', ['notifications.*']],
        'climate-records' => ['climate-records.index', ['climate-records.*']],
        'weather' => ['weather-predictions.index', ['weather-predictions.*', 'analysis.*']],   // Manuscript – Naicel: + analysis tabs
        'rice-production' => ['rice-productions.index', ['rice-productions.*', 'historical-rice-productions.*']],
        'farmer-profiles' => ['farmer-profiles.index', ['farmer-profiles.*']],
        'reports' => ['reports.index', ['reports.*']],
        'user-management' => ['users.index', ['users.*']],
        // Manuscript – Naicel (2026-10-08): pages of the manuscript modules (routes/manuscript.php) open as tabs of an
        // existing item, so the menu stays short.
        'account-requests' => ['mao.farmer-approvals.index', ['mao.farmer-approvals.*']],
        'farmer-profiles-and-approvals' => ['farmer-profiles.index', ['farmer-profiles.*', 'mao.farmer-approvals.*', 'mao.farm-associations.*', 'mao.associations.*', 'mao.farm-verification.*', 'mao.association-reports.*']],
        'records-and-barangays' => ['climate-records.index', ['climate-records.*', 'rice-productions.*', 'records.*', 'mao.barangays.*', 'reports.*']],
        // Panel revision 4.4: MAO Office = Activity Log and MAO Personnel.
        'mao-office' => ['mao.activity-log.index', ['mao.activity-log.*', 'mao.personnel.*']],
        // End Manuscript – Naicel
        // Farmers: My Farm also covers their planting schedules and the Calendar it links to.
        'my-farm' => ['farmer.my-farm', ['farmer.my-farm', 'farmer.planting-schedules.*', 'calendar.*']],
        'analysis-weather' => ['analysis.weather', ['analysis.weather']],
        'analysis-yield' => ['analysis.yield', ['analysis.yield*']],
        'explore-results' => ['farmer.explore-results.index', ['farmer.explore-results.*']],
        'rice-varieties' => ['rice-varieties.index', ['rice-varieties.*']],
    ];

    $navLink = function (string $label, string $routeKey, string $iconKey, ?int $badge = null) use ($routeDefs): array {
        [$route, $patterns] = $routeDefs[$routeKey];

        return [$label, $route, $patterns, $iconKey, $badge, null, $routeKey];
    };

    $navLinkAnchor = function (string $label, string $anchor, string $iconKey) use ($dashboardRoute): array {
        return [$label, $dashboardRoute, [$dashboardRoute], $iconKey, null, $anchor, null];
    };

    if ($isFarmer) {
        // Eight items in the farmer's own language (English / Filipino). The Calendar opens from My Farm; announcements
        // are read on the Advisories page; notifications open from the bell in the top bar.
        $farmerLocale = \App\Support\FarmerLanguage::resolve(request());
        $nav = fn (string $key): string => __('farmer.nav.'.$key, [], $farmerLocale);
        $primaryGroup = [
            $navLink($nav('home'), 'dashboard', 'dashboard'),
            $navLink($nav('heat_map'), 'heatmap', 'heatmap'),
            $navLink($nav('advisories'), 'advisories', 'advisories'),
            $navLink(__('farmer.sidebar_links.yield_prediction', [], $farmerLocale), 'analysis-yield', 'yield-chart'),
            $navLink(__('farmer.sidebar_links.weather_analysis', [], $farmerLocale), 'analysis-weather', 'weather'),
            $navLink($nav('my_farm'), 'my-farm', 'rice-production'),
            $navLink(__('farmer.sidebar_links.explore_results', [], $farmerLocale), 'explore-results', 'reports'),
            $navLink($nav('varieties'), 'rice-varieties', 'seedling'),
        ];
        if (\Illuminate\Support\Facades\Cache::remember('navigation:association-chairman:'.$user->id, 30, fn () => $user->isAssociationChairman())) {
            $primaryGroup[] = [$nav('association_reports'), 'association-chairman.dashboard', ['association-chairman.*'], 'reports', null, null, null];
        }
        $moreGroup = [];
        $publishingGroup = [];
    } elseif ($isMao) {
        // MAO (2026-10): eleven items in one list, each page once. Records opens Climate Records, with Rice Production
        // as its second tab. Chatbot Knowledge is an IT page.
        // MAO Dashboard – Naicel (2026-10-08): the menu follows the MAO's language (English unless Filipino was picked
        // on the MAO Dashboard): lang/{en,fil}/mao.php, section "nav".
        $maoLocale = \App\Support\MaoLanguage::of($user);
        $maoNav = fn (string $key): string => __('mao.nav.'.$key, [], $maoLocale);
        $primaryGroup = [
            $navLink($maoNav('dashboard'), 'dashboard', 'dashboard'),
            $navLink($maoNav('heat_map'), 'heatmap', 'heatmap'),
            $navLink($maoNav('forecast'), 'weather', 'weather'),
            [
                __('farmer.sidebar_links.advisories_planner', [], $maoLocale),
                'planting-advisories.index',
                ['planting-advisories.*', 'management.advisories.*', 'mao.alerts.*', 'mao.planner.*', 'calendar.*'],
                'advisories',
                null,
                null,
                'advisories',
            ],
            [
                __('farmer.sidebar_links.records_reports', [], $maoLocale),
                'climate-records.index',
                ['climate-records.*', 'rice-productions.*', 'records.*', 'mao.barangays.*', 'reports.*'],
                'climate-records',
                null,
                null,
                'records-and-barangays',
            ],   // Manuscript – Naicel: + Import, Barangays, Reports
            [
                __('farmer.sidebar_links.farmers_approvals', [], $maoLocale),
                'farmer-profiles.index',
                ['farmer-profiles.*', 'mao.farmer-approvals.*', 'mao.farm-associations.*', 'mao.associations.*', 'mao.farm-verification.*', 'mao.association-reports.*'],
                'farmer-profiles',
                (($navCounts['pending'] ?? 0) + ($navCounts['pending_farms'] ?? 0)) ?: null,
                null,
                'farmer-profiles-and-approvals',
            ],
            $navLink($maoNav('varieties'), 'rice-varieties', 'seedling'),
            // MAO/IT – Naicel (2026-10-07): Field Reports is hidden unless FIELD_REPORTS_UI=true (config/iclimate.php).
            ...(\App\Http\Middleware\FieldReportsUi::enabled() ? [$navLink($maoNav('field_reports'), 'field-reports', 'reports')] : []),
        ];
        if ($user->isMaoHead()) {
            $primaryGroup[] = $navLink($maoNav('account_management'), 'user-management', 'user-management');
        }
        $moreGroup = [];
        $publishingGroup = [];
    } else {
        $primaryGroup = $moreGroup = $publishingGroup = [];
    }

    $sidebarSections = array_values(array_filter([
        [__('Menu'), $primaryGroup],
        [$isFarmer ? 'My farm' : 'More tools', $moreGroup],
        ['Community and updates', $publishingGroup],
    ], fn ($section) => ! empty($section[1])));

    // Flat sections (a small label over its links); the open page, or any page under it, is marked active.
    $renderSidebarNav = function (string $idPrefix) use ($sidebarSections, $drawerIcon): string {
        $html = '';

        foreach ($sidebarSections as $index => [$sectionLabel, $links]) {
            $labelId = $idPrefix.'-section-'.$index;
            $html .= '<div class="sidebar-group" role="group" aria-labelledby="'.$labelId.'">';
            $html .= '<div class="sidebar-section" id="'.$labelId.'">'.e($sectionLabel).'</div>';
            // --sb-count: how many links, so the stylesheet can cap how far they spread (resources/css/sidebar.css).
            $html .= '<div class="sidebar-stack" style="--sb-count: '.count($links).'">';
            foreach ($links as [$label, $route, $patterns, $iconKey, $badge, $anchor, $routeKey]) {
                $active = request()->routeIs(...$patterns) ? 'active' : '';
                $href = $anchor ? route($route).'#'.$anchor : route($route);
                $html .= '<a class="sidebar-link '.$active.'" href="'.e($href).'"'.($active ? ' aria-current="page"' : '').'>';
                $html .= '<span class="sidebar-icon" aria-hidden="true">'.$drawerIcon($iconKey).'</span>';
                $html .= '<span class="sidebar-label">'.e($label).'</span>';
                if (! empty($badge)) {
                    $html .= '<span class="sidebar-badge">'.(int) $badge.'</span>';
                }
                $html .= '</a>';
            }
            $html .= '</div>';
            $html .= '</div>';
        }

        return $html;
    };

@endphp

{{-- The navigation of the application shell (layouts/app.blade.php) for Farmer, MAO and IT: a drawer opened from the
     menu button in the top bar (layouts/navigation.blade.php) at every screen size; the page behind it is blurred and
     inactive until it closes. Only the menu items differ by role. Styles: resources/css/sidebar.css and app-shell.css. --}}
<div class="ic-sidebar ic-sidebar--drawer offcanvas offcanvas-start" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
    <div class="ic-sb-drawer-head">
        @include('layouts.partials.sidebar-brand')
        <h2 class="visually-hidden" id="mobileSidebarLabel">{{ __('Menu') }}</h2>
        <button type="button" class="ic-sb-close" data-bs-dismiss="offcanvas" aria-label="{{ __('farmer.topbar.close_menu') }}">
            <svg width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true"><path d="M4.5 4.5l9 9M13.5 4.5l-9 9" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        </button>
    </div>
    <nav class="ic-sb-nav sidebar-nav-scroll overflow-auto" aria-label="{{ __('farmer.topbar.main_menu') }}">
        {!! $renderSidebarNav('dr') !!}
    </nav>
    {{-- Pinned under the menu, which scrolls on its own. Farmers log out here (MAO and IT from the account menu in
         the top bar); the light/dark switch is in the top bar now, and the credit line stays. --}}
    <div class="ic-sb-foot">
        @if ($isFarmer)
            @include('layouts.partials.logout-form', ['variant' => 'sidebar', 'drawer' => true, 'label' => __('farmer.nav.logout', [], $farmerLocale)])
        @endif
        <div class="sidebar-foot">&copy; 2026 iClimate Research Group<br>BatStateU ARASOF-Nasugbu</div>
    </div>
</div>
@include('layouts.mobile-navigation')
