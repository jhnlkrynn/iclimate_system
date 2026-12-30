<x-app-layout>
    <x-slot:title>{{ auth()->user()?->isMaoHead() ? __('mao.dashboard.head_title') : __('mao.dashboard.title') }}</x-slot:title>
    {{-- MAO Dashboard (2026-10, MaoHomeService): KPI tiles, the "Needs Action" list, a small Heat Map preview and the
         charts. Everything is saved data; the pages behind each number are one click away. The former
         Operations page's parts live on their own pages (Advisories, Calendar, Reports).
         MAO/IT – Naicel (2026-10-07): a section with no data is not shown at all (no empty card, no placeholder text).
         Data the MAO can add (climate records this month, production this season, advisories, planner activities) is
         asked for in the notification bell instead (App\Services\Mao\MaoMissingDataNotifier).
         MAO Dashboard – Naicel (2026-10-08): the page is in English, or in Filipino when the MAO picks it with the
         selector in the header (App\Support\MaoLanguage; every word is in lang/{en,fil}/mao.php, section "dashboard").
         Four more tiles (farmers with a planting plan, harvests due, rice production, advisories in effect) and one
         more chart (registered farmers by barangay). --}}
    @php
        $locale = app()->getLocale();
        $t = fn (string $key, array $replace = []): string => (string) __('mao.dashboard.'.$key, $replace);
        $num = fn ($value, int $decimals = 0) => $value === null ? null : number_format((float) $value, $decimals);
        $seasonText = fn (?array $parts, string $fallback = ''): string => $parts ? $t('season.'.$parts['season'], ['years' => $parts['years']]) : $fallback;
        $monthText = fn (string $ym, string $format): string => \Carbon\CarbonImmutable::parse($ym.'-01')->locale($locale)->translatedFormat($format);

        $season = $seasonText($mao['season_parts'] ?? null, (string) $mao['season']);
        $y = $mao['yield'];
        $risk = $mao['risk'];
        $chart = $mao['chart'];
        $plans = $mao['plans'] ?? null;
        $harvests = $mao['harvests'] ?? null;
        $production = $mao['production'] ?? null;
        $inEffect = $mao['advisories'] ?? null;
        $barangays = count(\App\Support\LianBarangays::all());
        $scopedBarangays = ! empty($mao['scope']['filtered']) ? count($mao['scope']['barangays'] ?? []) : $barangays;
        $dueDays = \App\Services\Analytics\MaoHomeService::HARVEST_DUE_DAYS;

        // Panel revision 4.1: all registered farmer accounts; labelled "(filtered)" when limited to the MAO user's barangays.
        $fk = $mao['farmer_kpi'] ?? null;
        $farmersFiltered = (bool) ($fk['filtered'] ?? false);
        $farmersNote = $fk
            ? ($farmersFiltered
                ? $t('tiles.farmers.filtered_note', ['all' => $num($fk['all_total'])])
                : $t('tiles.farmers.note')).' · '.$t('tiles.farmers.breakdown', ['active' => $num($fk['active']), 'pending' => $num($fk['pending'])])
            : $t('tiles.farmers.note');
        $tiles = [
            ['key' => 'farmers', 'label' => $farmersFiltered ? $t('tiles.farmers.label_filtered') : $t('tiles.farmers.label'), 'icon' => 'farmers', 'href' => route('farmer-profiles.index'),
                'value' => $num($fk['total'] ?? $mao['farmers']), 'unit' => null, 'note' => $farmersNote,
                'short' => $fk ? $t('tiles.farmers.breakdown', ['active' => $num($fk['active']), 'pending' => $num($fk['pending'])]) : null],
            ['key' => 'area', 'label' => $t('tiles.area.label'), 'icon' => 'sprout', 'href' => route('mao.planner.index'),
                'value' => $num($mao['area']['hectares'], 1), 'unit' => 'ha',
                'note' => trans_choice('mao.dashboard.tiles.area.note', (int) $mao['area']['plans'], ['count' => $mao['area']['plans'], 'season' => $season]),
                'short' => trans_choice('mao.dashboard.tiles.area.short', (int) $mao['area']['plans'], ['count' => $mao['area']['plans']])],
            ['key' => 'yield', 'label' => $t('tiles.yield.label'), 'icon' => 'chart', 'href' => route('weather-predictions.index'),
                'value' => $num($y['expected'], 2), 'unit' => 't/ha',
                'note' => $y['expected'] === null ? $t('tiles.yield.none') : ($y['last'] !== null
                    ? $t('tiles.yield.last', ['season' => $seasonText($y['last_parts'] ?? null, (string) $y['last_label']), 'value' => $num($y['last'], 2)])
                    : $t('tiles.yield.no_last'))],
            ['key' => 'risk', 'label' => $t('tiles.risk.label'), 'icon' => 'alert', 'href' => route('heat-map.index'),
                'value' => $num($risk['high']), 'unit' => $t('tiles.risk.of', ['total' => $scopedBarangays]),
                'note' => $risk['names'] ? implode(', ', array_slice($risk['names'], 0, 3)).(count($risk['names']) > 3 ? ' '.$t('more', ['count' => count($risk['names']) - 3]) : '') : $t('tiles.risk.none')],
            // MAO Dashboard – Naicel (2026-10-08): the second row.
            ['key' => 'plans', 'label' => $t('tiles.plans.label'), 'icon' => 'calendar', 'href' => route('mao.planner.index'),
                'value' => $plans ? $num($plans['with']) : null, 'unit' => $plans ? $t('tiles.plans.of', ['total' => $num($plans['of'])]) : null,
                'note' => $plans ? $t('tiles.plans.note', ['percent' => $plans['percent'], 'season' => $season]) : null,
                'short' => $plans ? $t('tiles.plans.short', ['percent' => $plans['percent']]) : null],
            ['key' => 'harvests', 'label' => $t('tiles.harvests.label', ['days' => $dueDays]), 'icon' => 'clock', 'href' => route('mao.planner.index'),
                'value' => $harvests ? $num($harvests['count']) : null, 'unit' => $harvests ? trans_choice('mao.dashboard.tiles.harvests.unit', (int) $harvests['count']) : null,
                'note' => $harvests ? ($harvests['count'] > 0 ? $t('tiles.harvests.note', ['hectares' => $num($harvests['hectares'], 1)]) : $t('tiles.harvests.none', ['days' => $dueDays])) : null,
                'short' => $harvests && $harvests['count'] > 0 ? $t('tiles.harvests.short', ['hectares' => $num($harvests['hectares'], 1), 'days' => $dueDays]) : null],
            ['key' => 'production', 'label' => $t('tiles.production.label', ['year' => $production['year'] ?? '']), 'icon' => 'report', 'href' => route('rice-productions.index'),
                'value' => $production ? $num($production['production'], 1) : null, 'unit' => $t('tiles.production.unit'),
                // Season totals split across barangays are not barangay reports, and an unvalidated record says so.
                'note' => $production ? (($production['provenance'] ?? null) === \App\Support\RecordProvenance::DERIVED
                    ? $t('tiles.production.note_derived', ['area' => $num($production['area'], 1), 'yield' => $production['yield'] !== null ? $num($production['yield'], 2) : '—'])
                    : (($production['yield'] !== null
                        ? $t('tiles.production.note', ['area' => $num($production['area'], 1), 'yield' => $num($production['yield'], 2), 'count' => $production['barangays'], 'total' => $barangays])
                        : $t('tiles.production.note_no_yield', ['count' => $production['barangays'], 'total' => $barangays]))
                        .(($production['provenance'] ?? null) === \App\Support\RecordProvenance::VERIFIED ? '' : ' · '.$t('tiles.production.unverified')))) : null,
                'short' => $production && ! empty($production['year']) ? $t('tiles.production.short', ['year' => $production['year']]) : null],
            ['key' => 'advisories', 'label' => $t('tiles.advisories.label'), 'icon' => 'advisory', 'href' => route('planting-advisories.index'),
                'value' => $num($inEffect), 'unit' => null,
                'note' => $inEffect === null ? null : ($inEffect > 0 ? $t('tiles.advisories.note') : $t('tiles.advisories.none'))],
        ];
        // Only figures that exist are shown; a tile or an action whose number cannot be worked out is left out.
        // 2026-11 Figma redesign (owner decision): Expected yield always keeps its place and says when there is no estimate yet.
        $tiles = array_values(array_filter($tiles, fn (array $tile): bool => $tile['value'] !== null || $tile['key'] === 'yield'));
        $actions = array_values(array_filter($mao['actions'], fn (array $action): bool => $action['count'] !== null));
        $waiting = collect($actions)->reject(fn ($a) => ! empty($a['status_only']))->sum(fn ($a) => (int) $a['count']);
        $showMap = $risk['state'] === 'ok';
        $byBarangay = $mao['by_barangay'] ?? ['state' => 'nodata'];
        // Panel revisions 3.1 / 3.2 / 4.2: the full series; the Year range / Season filter is applied in the browser.
        $series = $mao['yield_series'] ?? ['state' => 'nodata'];
        $rainYield = $mao['rain_yield'] ?? ['state' => 'nodata', 'periods' => []];
        $accuracy = $mao['accuracy'] ?? ['state' => 'nodata'];
        $charts = [
            'yield' => $chart['state'] === 'ok' && ($series['state'] ?? '') === 'ok',
            'climate' => $mao['climate']['state'] === 'ok',
            'impact' => $mao['impact']['state'] === 'ok' && ($rainYield['state'] ?? '') === 'ok',
            'planted' => $mao['planted']['state'] === 'ok',
            'farmers' => $byBarangay['state'] === 'ok',
            'accuracy' => ($accuracy['state'] ?? '') === 'ok',
        ];
        // Rice production in tons, all of Lian: short season names under the points, the full ones in the tooltip.
        $riceProduction = $mao['rice_production'] ?? ['state' => 'nodata'];
        $charts['production'] = ($riceProduction['state'] ?? '') === 'ok';
        if ($charts['production']) {
            $riceProduction['seasons'] = array_map(fn (array $s): array => $s + [
                'short' => $t('season_short.'.strtolower($s['season'])).' '.($s['season'] === 'Dry' ? $s['year'].'–'.substr((string) ($s['year'] + 1), 2) : $s['year']),
                'label' => \App\Support\RiceSeason::label($s['season'], $s['year'], $locale),
            ], $riceProduction['seasons']);
            $productionGaps = array_column(array_filter($riceProduction['seasons'], fn (array $s): bool => $s['tons'] === null), 'label');
        }
        $filterYears = $series['years'] ?? [];
        $filterFrom = $chartFilter['from'] ?? null;
        $filterTo = $chartFilter['to'] ?? null;
        // The panel's "Rice Yield by Year (2020–2025)" until the MAO picks another range.
        $rangeFrom = $filterFrom ?? \App\Services\Analytics\MaoHomeService::CHART_FROM_YEAR;
        $rangeTo = $filterTo ?? \App\Services\Analytics\MaoHomeService::CHART_TO_YEAR;
        $filterSeason = $chartFilter['season'] ?? 'all';

        // The charts' words and month names in the page's language (the figures themselves are shared by every MAO).
        $climate = $mao['climate'];
        if ($charts['climate'] && ! empty($climate['months'])) {
            $climate['labels'] = array_map(fn (string $ym): string => $monthText($ym, 'M Y'), $climate['months']);
        }
        $impact = $mao['impact'];
        if ($charts['impact']) {
            $impact['points'] = array_map(fn (array $p): array => ['label' => strtr((string) $p['label'], ['Wet' => $t('season_short.wet'), 'Dry' => $t('season_short.dry')])] + $p, $impact['points']);
            $impactReading = isset($impact['reading_key'])
                ? $t('charts.impact.'.$impact['reading_key']).' '.$t('charts.impact.based', ['count' => $impact['seasons']])
                : (string) $impact['reading'];
        }
        $text = [
            'production' => ['dataset' => $t('charts.production.dataset'), 'axisY' => $t('charts.production.axis_y'), 'axisX' => $t('charts.production.axis_x'), 'unit' => $t('tiles.production.unit'), 'area' => $t('charts.production.tip_area')],
            'yield' => ['dataset' => $t('charts.yield.dataset'), 'axis' => $t('charts.yield.axis'), 'year' => $t('charts.yield.tip_year'), 'value' => $t('charts.yield.tip_value'), 'records' => $t('charts.yield.tip_records'), 'months' => $t('charts.yield.tip_months')],
            'climate' => ['rain' => $t('charts.climate.rain'), 'temp' => $t('charts.climate.temp')],
            'impact' => ['dataset' => $t('charts.impact.dataset'), 'x' => $t('charts.impact.axis_x'), 'y' => $t('charts.impact.axis_y'), 'rain' => $t('charts.impact.tip_rain'),
                'rainSeries' => $t('charts.impact.rain'), 'yieldSeries' => $t('charts.impact.yield'), 'axisRain' => $t('charts.impact.axis_rain'),
                'more' => $t('charts.impact.more'), 'less' => $t('charts.impact.less'), 'none' => $t('charts.impact.none'), 'based' => $t('charts.impact.based')],
            // Panel revisions 3.1 / 4.2
            'filter' => ['invalid' => $t('filter.invalid'), 'avg' => $t('filter.summary_avg'), 'high' => $t('filter.summary_high'), 'low' => $t('filter.summary_low'), 'change' => $t('filter.summary_change'),
                'title' => $t('charts.yield.title', ['from' => ':from', 'to' => ':to'])],
            'accuracy' => ['predicted' => $t('charts.accuracy.predicted'), 'actual' => $t('charts.accuracy.actual'), 'none' => $t('charts.accuracy.none_in_range'),
                'trained' => $t('charts.accuracy.trained'), 'heldOut' => $t('charts.accuracy.held_out'), 'error' => $t('charts.accuracy.error')],
            'planted' => ['dataset' => $t('charts.planted.dataset'), 'axis' => $t('charts.planted.axis'), 'tip' => $t('charts.planted.tip')],
            'farmers' => ['dataset' => $t('charts.farmers.dataset'), 'axis' => $t('charts.farmers.axis'), 'one' => trans_choice('mao.dashboard.charts.farmers.tip', 1), 'many' => trans_choice('mao.dashboard.charts.farmers.tip', 2)],
        ];
    @endphp

    <div class="mtd mhd" data-mao-dashboard data-dashboard-realtime data-dashboard-user-id="{{ auth()->id() }}" data-dashboard-role="mao" lang="{{ $locale }}">
        {{-- 2026-11 redesign (second design version): the deep-green hero of the prototype. Coverage and season chips
             from the existing scope and season; the municipal status is worked out here from values the page already
             has: an active typhoon alert or a Severe barangay → alert, any High/Severe barangay → monitoring N, else
             normal (only when this week's risk ratings exist). --}}
        @php
            $heroAlert = $mao['weather_alert'] ?? null;
            $heroSevere = in_array('severe', array_values($risk['levels'] ?? []), true);
            $heroStatus = match (true) {
                ($heroAlert['kind'] ?? null) === 'typhoon' || $heroSevere => ['key' => 'alert', 'text' => $t('status.alert')],
                ($risk['high'] ?? 0) > 0 => ['key' => 'monitoring', 'text' => trans_choice('mao.dashboard.status.monitoring', (int) $risk['high'], ['count' => $risk['high']])],
                $risk['state'] === 'ok' => ['key' => 'normal', 'text' => $t('status.normal')],
                default => null,
            };
            $heroAt = $mao['generated_at'];
            $heroUpdated = $heroAt->isToday()
                ? $t('status.updated_today', ['time' => $heroAt->format('g:i A')])
                : $t('status.updated_on', ['date' => $heroAt->locale($locale)->translatedFormat('M j'), 'time' => $heroAt->format('g:i A')]);
        @endphp
        <header class="mtd-header rd-mhd-hero">
            <div class="mtd-header-main">
                <span class="mtd-kicker">{{ $t('office') }}</span>
                <h1>{{ auth()->user()?->isMaoHead() ? $t('head_title') : $t('title') }}</h1>
                <p class="rd-mhd-sub">{{ $t('subtitle') }}</p>
                <div class="rd-mhd-chips" data-mao-scope="{{ ! empty($mao['scope']['filtered']) ? 'filtered' : 'all' }}">
                    <span class="rd-mhd-chip" @if (! empty($mao['scope']['filtered'])) title="{{ implode(', ', $mao['scope']['barangays']) }}" @endif>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 16v-5M12 16V7M17 16v-8"/></svg>
                        {{ ! empty($mao['scope']['filtered']) ? trans_choice('mao.dashboard.scope.chip_mine', $scopedBarangays, ['count' => $scopedBarangays]) : $t('scope.chip_all', ['count' => $barangays]) }}
                    </span>
                    @if ($season !== '')
                        <span class="rd-mhd-chip">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
                            {{ $season }}
                        </span>
                    @endif
                </div>
            </div>
            <div class="rd-mhd-status" @if ($heroStatus) data-mao-status="{{ $heroStatus['key'] }}" @endif>
                <span class="rd-mhd-dot is-{{ $heroStatus['key'] ?? 'normal' }}" aria-hidden="true"></span>
                <div>
                    @if ($heroStatus)
                        <small>{{ $t('status.label') }}</small>
                        <strong>{{ $heroStatus['text'] }}</strong>
                    @endif
                    <p>{{ $heroUpdated }}</p>
                </div>
            </div>
        </header>
        {{-- Panel revision 1.4: find a farmer as you type, from the dashboard. --}}
        @include('partials.live-search', ['url' => route('farmers.search'), 'id' => 'maoFarmerFinder', 'label' => $t('finder.label'), 'placeholder' => $t('finder.placeholder'), 'class' => 'mhd-finder', 'icon' => 'user'])

        {{-- SQA 2026-12-05 (TC-MDB-004): which climate months the models still need (MaoHomeService::climateGaps). --}}
        @php
            $gaps = $mao['climate_gaps'] ?? ['missing' => [], 'unvalidated' => []];
            $monthNames = fn (array $months): string => collect($months)->map(fn (string $m): string => \Carbon\CarbonImmutable::parse($m.'-01')->locale(app()->getLocale())->translatedFormat('F Y'))->implode(', ');
        @endphp
        @if (! empty($gaps['missing']) || ! empty($gaps['unvalidated']))
            <section class="mhd-climate-gaps" role="status" aria-labelledby="mhdClimateGapsTitle" data-mao-climate-gaps>
                @include('dashboards.mao.icon', ['name' => 'alert'])
                <div>
                    <h2 id="mhdClimateGapsTitle">{{ $t('climate_gaps.title') }}</h2>
                    @if (! empty($gaps['missing']))<p data-climate-missing>{{ $t('climate_gaps.missing', ['months' => $monthNames($gaps['missing'])]) }}</p>@endif
                    @if (! empty($gaps['unvalidated']))<p data-climate-unvalidated>{{ $t('climate_gaps.unvalidated', ['months' => $monthNames($gaps['unvalidated'])]) }}</p>@endif
                    <p class="mhd-climate-gaps-why">{{ $t('climate_gaps.why') }}</p>
                </div>
                <div class="mhd-climate-gaps-actions">
                    @if (! empty($gaps['missing']))<a class="mtd-btn" href="{{ route('climate-records.create') }}">{{ $t('climate_gaps.add') }}</a>@endif
                    @if (! empty($gaps['unvalidated']))<a class="mtd-btn is-ghost" href="{{ route('climate-records.index') }}">{{ $t('climate_gaps.validate') }}</a>@endif
                </div>
            </section>
        @endif

        {{-- 1. KPI tiles: up to eight, four in a row on a wide screen --}}
        @if ($tiles !== [])
        <section class="mhd-tiles" aria-label="{{ $t('key_figures') }}" data-mao-kpis style="--mhd-tile-cols: {{ min(4, count($tiles)) }}">
            @foreach ($tiles as $tile)
                <a class="mhd-tile" href="{{ $tile['href'] }}" data-kpi="{{ $tile['key'] }}">
                    <span class="mhd-tile-label">@include('dashboards.mao.icon', ['name' => $tile['icon']]){{ $tile['label'] }}<span class="rd-mhd-go" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg></span></span>
                    <span class="mhd-tile-value"><span data-kpi-value>{{ $tile['value'] ?? '—' }}</span>@if ($tile['unit'] && $tile['value'] !== null)<small>{{ $tile['unit'] }}</small>@endif</span>
                    @if ($tile['key'] === 'yield' && $tile['value'] !== null)
                        @include('components.unvalidated-estimate', ['compact' => true])
                    @endif
                    @if ($tile['key'] === 'yield' && $y['change_percent'] !== null)
                        <span class="mtd-trend {{ $y['change_percent'] > 0 ? 'is-up' : ($y['change_percent'] < 0 ? 'is-down' : 'is-flat') }}" data-kpi-change>
                            <span aria-hidden="true">{{ $y['change_percent'] > 0 ? '↑' : ($y['change_percent'] < 0 ? '↓' : '→') }}</span>
                            <strong>{{ $y['change_percent'] > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($y['change_percent'], 1), '0'), '.') }}%</strong> {{ $t('tiles.yield.vs') }}
                        </span>
                    @endif
                    {{-- One short helper line on the card (2026-11 redesign); the full explanation is its tooltip and is read out. --}}
                    @php
                        $tileShort = $tile['short'] ?? null;
                    @endphp
                    @if ($tileShort && $tileShort !== $tile['note'])
                        <span class="mhd-tile-note rd-mhd-short" aria-hidden="true" title="{{ $tile['note'] }}">{{ $tileShort }}</span>
                        <span class="visually-hidden">{{ $tile['note'] }}</span>
                    @else
                        <span class="mhd-tile-note" title="{{ $tile['note'] }}">{{ $tile['note'] }}</span>
                    @endif
                </a>
            @endforeach
        </section>
        @endif

        @include('partials.season-months')

        @if ($actions !== [] || $showMap)
        <div @class(['mhd-grid', 'is-single' => $actions === [] || ! $showMap])>
            {{-- 2. Needs Action ("Kailangan ng Aksyon" in Filipino) --}}
            @if ($actions !== [])
            <section class="mtd-card mhd-actions" aria-labelledby="mhdActionsTitle" data-mao-actions>
                <div class="mtd-card-head">
                    <div>
                        <p class="mtd-eyebrow">{{ $t('actions.eyebrow') }}</p>
                        <h2 id="mhdActionsTitle">{{ $t('actions.title') }}</h2>
                    </div>
                    @if ($waiting > 0)<span class="mtd-count">{{ $waiting }}</span>@endif
                </div>
                <ul class="mhd-action-list">
                    @foreach ($actions as $action)
                        <li @class(['mhd-action', 'is-waiting' => (int) $action['count'] > 0]) data-mao-action="{{ $action['key'] }}">
                            <strong class="mhd-action-count">{{ $action['count'] === null ? '—' : number_format($action['count']) }}</strong>
                            <span class="mhd-action-text">
                                <span class="mhd-action-label">{{ $t('actions.'.$action['key'], $action['params'] ?? []) }}</span>
                                <small class="mhd-action-sub">{{ $t('actions.sub.'.$action['key'], $action['params'] ?? []) }}</small>
                            </span>
                            <a class="mtd-btn @if ((int) $action['count'] === 0) is-ghost @endif" href="{{ $action['href'] }}">{{ $t('actions.'.strtolower($action['action'])) }}</a>
                        </li>
                    @endforeach
                </ul>
                @if ($waiting === 0)
                    <p class="mtd-allgood">@include('dashboards.mao.icon', ['name' => 'check']) {{ $t('actions.none') }}</p>
                @endif
            </section>
            @endif

            {{-- 3. Small Heat Map preview: the whole card opens the Heat Map. Not shown before the first saved forecast. --}}
            @if ($showMap)
            <section class="mtd-card mhd-map" aria-labelledby="mhdMapTitle">
                <div class="mtd-card-head">
                    <div>
                        <p class="mtd-eyebrow">{{ $t('map.eyebrow') }}</p>
                        <h2 id="mhdMapTitle">{{ $t('map.title') }}</h2>
                        <p class="mtd-sub">{{ $t('map.sub') }}</p>
                    </div>
                    <a class="mtd-link" href="{{ route('heat-map.index') }}">{{ $t('map.open') }}</a>
                </div>
                <a class="mhd-map-frame" href="{{ route('heat-map.index') }}" aria-label="{{ $t('map.open_label') }}" data-heat-map-preview>
                    <div id="heatMapPreviewCanvas" class="mhd-map-canvas" data-boundary-url="{{ url('/api/boundaries/lian-barangays').'?v='.count(\App\Support\LianBarangays::all()) }}"></div>
                    <script type="application/json" data-heat-map-preview-levels>@json(['levels' => $risk['levels'], 'colors' => \App\Services\Risk\HeatMapPanel::colors()])</script>
                </a>
                <p class="mhd-legend">
                    @foreach (['low', 'moderate', 'high', 'severe'] as $level)   {{-- panel revision 2.1 --}}
                        <span><span class="mhd-dot" style="--mhd-color: {{ \App\Services\Risk\HeatMapPanel::colors()[$level] }}"></span>{{ $t('map.'.$level) }}</span>
                    @endforeach
                    <x-updated-at :at="$risk['updated_at']" />
                </p>
            </section>
            @endif
        </div>
        @endif

        {{-- Panel revisions 3.1 / 3.2 / 4.2: one Year range and Season filter for the yield, rain and prediction charts.
             Works without scripts (a GET form); with scripts the charts and their totals change at once. --}}
        @if ($charts['yield'] || $charts['impact'] || $charts['accuracy'])
        <form class="mtd-card chart-filter" method="GET" action="{{ route('mao.dashboard') }}" data-chart-filter
              data-years="{{ json_encode($filterYears) }}" aria-label="{{ $t('filter.title') }}">
            <div class="chart-filter-fields">
                <label>
                    <span>{{ $t('filter.from') }}</span>
                    <select name="from" data-filter-from>
                        @foreach ($filterYears as $yearOption)<option value="{{ $yearOption }}" @selected((int) $rangeFrom === (int) $yearOption)>{{ $yearOption }}</option>@endforeach
                    </select>
                </label>
                <label>
                    <span>{{ $t('filter.to') }}</span>
                    <select name="to" data-filter-to>
                        @foreach ($filterYears as $yearOption)<option value="{{ $yearOption }}" @selected((int) $rangeTo === (int) $yearOption)>{{ $yearOption }}</option>@endforeach
                    </select>
                </label>
                <label>
                    <span>{{ $t('filter.season') }}</span>
                    <select name="season" data-filter-season>
                        <option value="all" @selected($filterSeason === 'all')>{{ $t('filter.all_seasons') }}</option>
                        <option value="Wet" @selected($filterSeason === 'Wet')>{{ $t('filter.wet') }}</option>
                        <option value="Dry" @selected($filterSeason === 'Dry')>{{ $t('filter.dry') }}</option>
                    </select>
                </label>
                <noscript><button type="submit" class="mtd-btn">{{ $t('filter.apply') }}</button></noscript>
                <p class="chart-filter-note">{{ $t('filter.note') }}</p>
            </div>
            <p class="chart-filter-error" role="alert" data-filter-error @if (empty($chartFilter['error'])) hidden @endif>{{ $chartFilter['error'] ?? '' }}</p>
        </form>
        @endif

        {{-- 4. The charts, all from saved records (MaoHomeService): no provider is called and no model is run. --}}
        @if (in_array(true, $charts, true))
        <div class="mhd-charts">
            {{-- Dashboard redesign – Naicel (2026-10-09): this week's risk rating of the barangays as one half-donut
                 (the same ratings as the Heat Map preview and the High-risk tile). --}}
            @if ($showMap)
            @php
                $riskCounts = array_count_values(array_map('strval', $risk['levels']));
                $riskRated = array_sum(array_intersect_key($riskCounts, ['low' => 1, 'moderate' => 1, 'high' => 1, 'severe' => 1]));
                $riskSegments = array_map(fn (string $level): array => ['value' => (int) ($riskCounts[$level] ?? 0), 'color' => \App\Services\Risk\HeatMapPanel::colors()[$level],
                    'label' => $t('map.'.$level).': '.(int) ($riskCounts[$level] ?? 0)], ['low', 'moderate', 'high', 'severe']);
                $riskLow = $riskRated > 0 ? (int) round(($riskCounts['low'] ?? 0) / $riskRated * 100) : 0;
            @endphp
            @if ($riskRated > 0)
            <section class="mtd-card mhd-gauge-card" aria-labelledby="mhdRiskGaugeTitle" data-mao-risk-gauge>
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdRiskGaugeTitle">{{ $t('charts.risk.title') }}</h2>
                        <p class="mtd-sub">{{ $t('charts.risk.sub', ['count' => $riskRated]) }}</p>
                    </div>
                </div>
                @include('partials.half-donut', ['segments' => $riskSegments, 'big' => $riskLow.'%', 'small' => $t('charts.risk.center'),
                    'label' => $t('charts.risk.title').': '.implode(', ', array_column($riskSegments, 'label'))])
            </section>
            @endif
            @endif

            @if ($charts['yield'])
            <section class="mtd-card" aria-labelledby="mhdYieldTitle" data-mao-yield>
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdYieldTitle" data-yield-title>{{ $t('charts.yield.title', ['from' => $rangeFrom, 'to' => $rangeTo]) }}</h2>
                        <p class="mtd-sub">{{ $t('charts.yield.sub') }} · {{ $t('filter.municipal') }}</p>
                    </div>
                </div>
                {{-- Panel revision 3.1: totals for the selected years (recomputed in the browser when the range changes). --}}
                <dl class="range-summary" data-yield-summary aria-live="polite">
                    <div><dt>{{ $t('filter.summary_avg') }}</dt><dd data-sum="avg">—</dd></div>
                    <div><dt>{{ $t('filter.summary_high') }}</dt><dd data-sum="high">—</dd></div>
                    <div><dt>{{ $t('filter.summary_low') }}</dt><dd data-sum="low">—</dd></div>
                    <div><dt>{{ $t('filter.summary_change') }}</dt><dd data-sum="change">—</dd></div>
                </dl>
                <div class="mtd-chart">
                    <canvas id="riceYieldTrendChart" data-yield="{{ json_encode($chart) }}" data-series="{{ json_encode($series) }}"
                        data-chart-source="{{ $chart['source'] }}" data-chart-type="historical" data-chart-unit="t/ha" data-chart-info-style="icon"
                        data-chart-note="{{ $t('charts.yield.note') }}"
                        aria-label="{{ $t('charts.yield.aria', ['from' => $chart['labels'][0], 'to' => end($chart['labels'])]) }}"></canvas>
                </div>
            </section>
            @endif

            {{-- Total tons per rice season for all of Lian; a season without a Lian-wide total is a gap in the line. --}}
            @if ($charts['production'])
            <section class="mtd-card" aria-labelledby="mhdProductionTitle" data-mao-production>
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdProductionTitle">{{ $t('charts.production.title') }}</h2>
                        <p class="mtd-sub">{{ $t('charts.production.sub', ['wet' => \App\Support\RiceSeason::months('Wet', $locale), 'dry' => \App\Support\RiceSeason::months('Dry', $locale)]) }}</p>
                    </div>
                </div>
                <div class="mtd-chart" style="height: 380px">
                    <canvas id="maoProductionChart" data-chart="{{ json_encode($riceProduction) }}" data-chart-type="historical" data-chart-unit="tons" data-chart-info-style="icon"
                        data-chart-source="{{ $t('charts.production.source') }}" data-chart-note="{{ $t('charts.production.note') }}"
                        aria-label="{{ $t('charts.production.aria', ['from' => $riceProduction['seasons'][0]['label'], 'to' => $riceProduction['seasons'][count($riceProduction['seasons']) - 1]['label']]) }}"></canvas>
                </div>
                <p class="mhd-reading" data-mao-production-note>{{ $t('charts.production.note') }}@if ($productionGaps !== []) {{ $t('charts.production.gaps', ['seasons' => implode(', ', $productionGaps)]) }}@endif</p>
            </section>
            @endif

            @if ($charts['climate'])
            <section class="mtd-card" aria-labelledby="mhdClimateTitle" data-mao-climate>
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdClimateTitle">{{ $t('charts.climate.title') }}</h2>
                        <p class="mtd-sub">{{ app()->getLocale() === 'fil'
                            ? 'Buwanang ulan sa nakaraang 12 buwan. Itutok sa bar para makita ang ulan at temperatura.'
                            : 'Monthly rainfall over the last 12 months. Hover a bar to see rainfall and temperature.' }}</p>
                    </div>
                </div>
                <div class="mtd-chart">
                    <canvas id="maoClimateChart" data-chart="{{ json_encode($climate) }}" data-chart-type="historical" data-chart-info-style="icon"
                        aria-label="{{ $t('charts.climate.aria', ['from' => $climate['labels'][0], 'to' => end($climate['labels'])]) }}"></canvas>
                </div>
                @php
                    $cLabels = $climate['labels'] ?? [];
                    $cRain = $climate['rainfall'] ?? [];
                    $cTemp = $climate['temperature'] ?? [];
                    $wetIdx = ! empty($cRain) ? array_keys($cRain, max($cRain))[0] : null;
                    $dryIdx = ! empty($cRain) ? array_keys($cRain, min($cRain))[0] : null;
                    $hotIdx = ! empty($cTemp) ? array_keys($cTemp, max($cTemp))[0] : null;
                    $cFil = app()->getLocale() === 'fil';
                @endphp
                @if ($wetIdx !== null || $hotIdx !== null)
                    <p class="mhd-reading" data-mao-climate-reading>
                        @if ($wetIdx !== null && isset($cLabels[$wetIdx]))
                            {{ $cFil ? 'Pinakamaulan' : 'Rainiest month' }}: <strong>{{ $cLabels[$wetIdx] }}</strong> ({{ number_format((float) $cRain[$wetIdx], 0) }} mm)
                        @endif
                        @if ($dryIdx !== null && isset($cLabels[$dryIdx]) && $dryIdx !== $wetIdx)
                            · {{ $cFil ? 'Pinakatuyo' : 'Driest' }}: <strong>{{ $cLabels[$dryIdx] }}</strong> ({{ number_format((float) $cRain[$dryIdx], 0) }} mm)
                        @endif
                        @if ($hotIdx !== null && isset($cLabels[$hotIdx]))
                            · {{ $cFil ? 'Pinakamainit' : 'Warmest' }}: <strong>{{ $cLabels[$hotIdx] }}</strong> ({{ number_format((float) $cTemp[$hotIdx], 1) }} °C)
                        @endif
                    </p>
                @endif
            </section>
            @endif

            @if ($charts['impact'])
            <section class="mtd-card" aria-labelledby="mhdImpactTitle" data-mao-impact>
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdImpactTitle">{{ $t('charts.impact.title') }}</h2>
                        <p class="mtd-sub">{{ app()->getLocale() === 'fil'
                            ? 'Karaniwang ani (t/ha) bawat taniman. Asul = Tag-ulan (May–Okt), Berde = Tag-araw (Nob–Abr).'
                            : 'Average harvest (t/ha) each season. Blue = Wet season (May–Oct), Green = Dry season (Nov–Apr).' }}</p>
                    </div>
                </div>
                {{-- Panel revision 3.2: rainfall (bars, mm, left axis) and yield (line, t/ha, right axis) per rice season. --}}
                <div class="mtd-chart">
                    <canvas id="maoImpactChart" data-chart="{{ json_encode($rainYield) }}" data-chart-type="historical" data-chart-info-style="icon"
                        aria-label="{{ $t('charts.impact.aria') }}"></canvas>
                </div>
                <p class="mhd-reading" data-mao-impact-reading>{{ $impactReading }}</p>
            </section>
            @endif

            @if ($charts['planted'])
            <section class="mtd-card" aria-labelledby="mhdPlantedTitle" data-mao-planted>
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdPlantedTitle">{{ $t('charts.planted.title') }}</h2>
                        <p class="mtd-sub">{{ $t('charts.planted.sub', ['season' => $season]) }}</p>
                    </div>
                </div>
                <div class="mtd-chart">
                    <canvas id="maoPlantedChart" data-chart="{{ json_encode($mao['planted']) }}" data-chart-type="recorded" data-chart-unit="ha" data-chart-info-style="icon"
                        aria-label="{{ $t('charts.planted.aria') }}"></canvas>
                </div>
            </section>
            @endif

            {{-- MAO Dashboard – Naicel (2026-10-08): where the registered farmers are. One bar per barangay that has any. --}}
            @if ($charts['farmers'])
            <section class="mtd-card" aria-labelledby="mhdFarmersTitle" data-mao-farmers>
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdFarmersTitle">{{ $t('charts.farmers.title') }}</h2>
                        <p class="mtd-sub">{{ trans_choice('mao.dashboard.charts.farmers.sub', (int) $byBarangay['counted'], ['count' => number_format($byBarangay['counted'])]) }}</p>
                    </div>
                </div>
                <div class="mtd-chart" style="height: {{ max(320, count($byBarangay['labels']) * 30 + 90) }}px">
                    <canvas id="maoFarmersChart" data-chart="{{ json_encode($byBarangay) }}" data-chart-type="recorded" data-chart-info-style="icon"
                        aria-label="{{ $t('charts.farmers.aria') }}"></canvas>
                </div>
            </section>
            @endif
        </div>
        @endif

        {{-- Panel revision 4.2: predicted vs actual yield for the whole municipality of Lian, with the model's error. --}}
        @if ($charts['accuracy'])
        @php
            $acc = $accuracy;
            $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%';
        @endphp
        <section class="mtd-card accuracy-card" aria-labelledby="mhdAccuracyTitle" data-mao-accuracy>
            <div class="mtd-card-head">
                <div>
                    <h2 id="mhdAccuracyTitle">{{ $t('charts.accuracy.title') }}</h2>
                    <p class="mtd-sub">{{ $t('charts.accuracy.sub') }}</p>
                </div>
                <div class="seg" role="group" aria-label="{{ $t('charts.accuracy.by') }}">
                    <button type="button" data-accuracy-by="year" aria-pressed="true">{{ $t('charts.accuracy.by_year') }}</button>
                    <button type="button" data-accuracy-by="season" aria-pressed="false">{{ $t('charts.accuracy.by_season') }}</button>
                </div>
            </div>
            <dl class="range-summary" data-accuracy-summary aria-live="polite">
                <div><dt>{{ $t('charts.accuracy.predicted') }}</dt><dd data-acc="predicted">{{ number_format($acc['overall']['predicted'] ?? 0, 2) }}</dd></div>
                <div><dt>{{ $t('charts.accuracy.actual') }}</dt><dd data-acc="actual">{{ number_format($acc['overall']['actual'] ?? 0, 2) }}</dd></div>
                <div><dt>{{ $t('charts.accuracy.difference') }}</dt><dd data-acc="difference">{{ number_format($acc['overall']['difference'] ?? 0, 2) }} t/ha</dd></div>
                <div><dt>{{ $t('charts.accuracy.mape') }}</dt><dd data-acc="mape">{{ $pct($acc['overall']['mape'] ?? null) }}</dd></div>
                <div><dt>{{ $t('charts.accuracy.accuracy') }}</dt><dd data-acc="accuracy">{{ $pct($acc['overall']['accuracy'] ?? null) }}</dd></div>
            </dl>
            <div class="mtd-chart">
                <canvas id="maoAccuracyChart" data-chart="{{ json_encode(['months' => $acc['months']]) }}" data-chart-type="historical" data-chart-unit="t/ha" data-chart-info-style="icon"
                    aria-label="{{ $t('charts.accuracy.aria') }}"></canvas>
            </div>
            @if (! empty($acc['test']))
                <p class="mhd-reading" data-accuracy-test>{{ $t('charts.accuracy.test_note', ['mape' => rtrim(rtrim(number_format($acc['test']['mape'], 1), '0'), '.'), 'count' => $acc['test']['count']]) }} {{ $t('charts.accuracy.train_note') }}</p>
            @endif
            @if (! empty($acc['model']) && auth()->user()?->role !== \App\Models\User::ROLE_MAO)<p class="mtd-sub">{{ $t('charts.accuracy.model', ['model' => $acc['model']]) }}</p>@endif
            {{-- What this comparison is and is not: a stored backtest against unvalidated records, with a plain guess beside it. --}}
            @php $trimPct = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.'); @endphp
            <p class="mtd-sub" data-accuracy-provenance>
                {{ $t('charts.accuracy.provenance', ['train' => $acc['train']['count'] ?? 0, 'count' => $acc['overall']['count'] ?? 0]) }}
                @if (! empty($acc['baseline']) && ! empty($acc['test']))
                    {{ $t('charts.accuracy.baseline_note', ['count' => $acc['test']['count'], 'baseline' => $trimPct($acc['baseline']['mape']), 'mape' => $trimPct($acc['test']['mape'])]) }}
                @endif
            </p>

            {{-- The rows behind the chart, for the selected years (filled by the page script; also readable without it). --}}
            <div class="mtd-table-wrap">
                <table class="mtd-table is-stack" data-accuracy-table>
                    <thead><tr><th>{{ $t('charts.accuracy.period') }}</th><th>{{ $t('charts.accuracy.predicted') }}</th><th>{{ $t('charts.accuracy.actual') }}</th><th>{{ $t('survey.difference') }}</th><th>{{ $t('charts.accuracy.error') }}</th><th>{{ $t('charts.accuracy.months') }}</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>

            {{-- Optional drill-down: the same comparison per barangay, from farmers' own recorded harvests. --}}
            <details class="accuracy-drill" data-accuracy-barangays>
                <summary>{{ $t('charts.accuracy.barangay_title') }}</summary>
                @if (empty($acc['barangays']))
                    <p class="mtd-sub">{{ $t('charts.accuracy.barangay_none') }}</p>
                @else
                    <div class="mtd-table-wrap">
                        <table class="mtd-table is-stack">
                            <thead><tr><th>{{ $t('charts.accuracy.barangay') }}</th><th>{{ $t('charts.accuracy.predicted') }}</th><th>{{ $t('charts.accuracy.actual') }}</th><th>{{ $t('survey.difference') }}</th><th>MAPE</th><th>{{ $t('charts.accuracy.count') }}</th></tr></thead>
                            <tbody>
                                @foreach ($acc['barangays'] as $row)
                                    <tr>
                                        <td data-label="{{ $t('charts.accuracy.barangay') }}">{{ $row['barangay'] }}</td>
                                        <td data-label="{{ $t('charts.accuracy.predicted') }}">{{ number_format($row['predicted'], 2) }}</td>
                                        <td data-label="{{ $t('charts.accuracy.actual') }}">{{ number_format($row['actual'], 2) }}</td>
                                        <td data-label="{{ $t('survey.difference') }}">{{ $row['difference'] > 0 ? '+' : '' }}{{ number_format($row['difference'], 2) }}</td>
                                        <td data-label="MAPE">{{ $pct($row['mape']) }}</td>
                                        <td data-label="{{ $t('charts.accuracy.count') }}">{{ $row['count'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </details>
        </section>
        @endif

        {{-- Survey Results: farmers' answers about the forecast, and predicted against harvested yield. Saved answers only. --}}
        @php $survey = $mao['survey'] ?? ['accuracy' => [], 'yield' => ['count' => 0, 'rows' => collect()]]; @endphp
        @if ($survey['accuracy'] !== [] || $survey['yield']['count'] > 0)
        <div class="mhd-charts" data-mao-survey>
            @if ($survey['accuracy'] !== [])
            <section class="mtd-card" aria-labelledby="mhdSurveyTitle">
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdSurveyTitle">{{ $t('survey.accuracy_title') }}</h2>
                        <p class="mtd-sub">{{ $t('survey.accuracy_sub') }}</p>
                    </div>
                </div>
                <div class="mtd-table-wrap">
                    <table class="mtd-table">
                        <thead><tr><th>{{ $t('survey.month') }}</th><th>{{ $t('survey.answers') }}</th><th>{{ $t('survey.correct') }}</th><th>{{ $t('survey.partly') }}</th><th>{{ $t('survey.wrong') }}</th></tr></thead>
                        <tbody>
                            @foreach ($survey['accuracy'] as $row)
                                <tr><td>{{ isset($row['ym']) ? $monthText($row['ym'], 'F Y') : $row['month'] }}</td><td>{{ $row['reports'] }}</td><td><strong>{{ $row['tama'] }}%</strong></td><td>{{ $row['medyo'] }}%</td><td>{{ $row['mali'] }}%</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            @endif

            @if ($survey['yield']['count'] > 0)
            <section class="mtd-card" aria-labelledby="mhdSurveyYieldTitle">
                <div class="mtd-card-head">
                    <div>
                        <h2 id="mhdSurveyYieldTitle">{{ $t('survey.yield_title') }}</h2>
                        <p class="mtd-sub">{{ $t('survey.yield_sub') }}</p>
                    </div>
                </div>
                <p class="mhd-reading mhd-reading-flat">{{ trans_choice('mao.dashboard.survey.summary', (int) $survey['yield']['count'], ['predicted' => number_format($survey['yield']['predicted'], 2), 'actual' => number_format($survey['yield']['actual'], 2), 'count' => $survey['yield']['count']]) }}</p>
                <div class="mtd-table-wrap">
                    <table class="mtd-table">
                        <thead><tr><th>{{ $t('survey.harvested') }}</th><th>{{ $t('survey.barangay') }}</th><th>{{ $t('survey.predicted') }}</th><th>{{ $t('survey.actual') }}</th><th>{{ $t('survey.difference') }}</th></tr></thead>
                        <tbody>
                            @foreach ($survey['yield']['rows'] as $row)
                                <tr><td>{{ $row['date'] }}</td><td>{{ $row['barangay'] }}</td><td>{{ number_format($row['predicted'], 2) }}</td><td>{{ number_format($row['actual'], 2) }}</td><td>{{ $row['difference'] > 0 ? '+' : '' }}{{ number_format($row['difference'], 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            @endif
        </div>
        @endif
    </div>

    {{-- The charts' words in the page's language. --}}
    <script type="application/json" id="mhdChartText">@json($text)</script>
    <script @nonce>
        (() => {
            let dashboardRoot = document.querySelector('[data-mao-dashboard]');
            if (!dashboardRoot) return;

            const bindLanguage = () => {
                const language = document.querySelector('[data-mao-language] select');
                if (language && language.dataset.langBound !== 'true') {
                    language.dataset.langBound = 'true';
                    language.addEventListener('change', () => language.form.submit());
                }
            };

            // Re-render only the authorized dashboard root after an invalidation; the surrounding app shell stays put.
            const refreshDashboard = async () => {
                const response = await fetch(window.location.href, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error('dashboard refresh failed');
                const documentText = await response.text();
                const parsed = new DOMParser().parseFromString(documentText, 'text/html');
                const nextRoot = parsed.querySelector('[data-mao-dashboard]');
                if (!nextRoot) throw new Error('dashboard fragment missing');
                dashboardRoot.querySelectorAll('canvas').forEach((canvas) => window.Chart?.getChart(canvas)?.destroy());
                dashboardRoot.replaceWith(nextRoot);
                dashboardRoot = nextRoot;
                dashboardRoot.__icDashboardRefresh = refreshDashboard;
                bindLanguage();
                window.iClimateInitVisuals?.();
                window.iClimateEnhance?.(dashboardRoot);
                if (typeof start === 'function') await start();
                window.iClimateInitDashboardRealtime?.({ root: dashboardRoot, refresh: refreshDashboard });
            };
            dashboardRoot.__icDashboardRefresh = refreshDashboard;
            bindLanguage();

            // Clean, readable labels sized so x-axis categories and y-axis ticks never crowd or disappear.
            const FONT = { size: 13 };
            const T = JSON.parse(document.getElementById('mhdChartText')?.textContent || '{}');
            const read = (id, attr = 'chart') => { const el = document.getElementById(id); return el ? [el, JSON.parse(el.dataset[attr] || '{}')] : [null, {}]; };
            const base = (legend) => ({ responsive: true, maintainAspectRatio: false, plugins: { legend: { display: legend, position: 'bottom', labels: { font: FONT, usePointStyle: true } } } });

            // 2026-11 Figma "Dashboard Redesign" chart look (display only; data and calculations are unchanged):
            // plain columns without axes or grid lines, a light baseline, small labels, values printed on the bars.
            // Text colours meet 4.5:1 (#6f7971 is the approved darker value of Figma's #7d867f).
            const FIG = { tick: '#6f7971', value: '#59665d', label: '#667169', baseline: '#dfe5dc', track: '#edf0eb',
                yield: '#6f8d6b', rain: '#6d9ec0', wet: '#6092b6', dry: '#76906e', hbar: '#789373', actual: '#9bad96', expected: '#2e6e9d', expectedText: '#55705a' };
            const FIG_FONT = { family: 'Manrope, sans-serif', size: 12 };
            // Every chart names its series below it.
            const CHART_LEGEND = { display: true, position: 'bottom', align: 'center', labels: { font: FIG_FONT, color: FIG.label, usePointStyle: true, boxWidth: 8, boxHeight: 8 } };
            const columns = (y = {}, x = {}) => ({
                x: { grid: { display: false }, border: { color: FIG.baseline }, ticks: { font: FIG_FONT, color: FIG.tick, maxRotation: 0, autoSkip: false, ...(x.ticks || {}) } },
                y: { display: false, beginAtZero: true, grace: '14%', ...y },
            });
            const bars = (y = {}) => ({   // horizontal bars: names on the left, no value axis
                x: { display: false, beginAtZero: true, ...y },
                y: { grid: { display: false }, border: { display: false }, ticks: { font: FIG_FONT, color: FIG.label, autoSkip: false } },
            });
            // Values written above each column (or after each horizontal bar).
            const valueLabels = { id: 'mtdValueLabels', afterDatasetsDraw(chart, _args, o) {
                if (!o || typeof o.format !== 'function') return;
                const meta = chart.getDatasetMeta(o.dataset || 0);
                if (meta.hidden) return;
                const data = chart.data.datasets[o.dataset || 0].data;
                const { ctx, chartArea } = chart;
                ctx.save();
                ctx.font = `${o.weight || 600} 12px Manrope, sans-serif`;
                ctx.fillStyle = o.color || FIG.value;
                meta.data.forEach((el, i) => {
                    if (data[i] == null) return;
                    const text = o.format(data[i], i, chart);
                    if (text == null || text === '') return;
                    if (chart.options.indexAxis === 'y') { ctx.textAlign = 'left'; ctx.textBaseline = 'middle'; ctx.fillText(text, chartArea.right + 10, el.y); }
                    else {
                        const mark = o.above != null ? chart.getDatasetMeta(o.above).data[i] : null;   // keep clear of a marker
                        const top = Math.min(el.y, el.base, mark && !mark.skip ? mark.y - 6 : Infinity);
                        ctx.textAlign = 'center'; ctx.textBaseline = 'bottom'; ctx.fillText(text, el.x, top - 5);
                    }
                });
                ctx.restore();
            } };
            // The light full-width track behind each horizontal bar.
            const barTrack = { id: 'mtdBarTrack', beforeDatasetsDraw(chart, _args, o) {
                if (!o || !o.color) return;
                const { ctx, chartArea: a } = chart;
                ctx.save();
                ctx.fillStyle = o.color;
                chart.getDatasetMeta(0).data.forEach((el) => {
                    const h = el.height || 9;
                    ctx.beginPath();
                    if (ctx.roundRect) ctx.roundRect(a.left, el.y - h / 2, a.right - a.left, h, 2); else ctx.rect(a.left, el.y - h / 2, a.right - a.left, h);
                    ctx.fill();
                });
                ctx.restore();
            } };
            // Expected value: a short line across each column under its diamond.
            const expectedMarker = { id: 'mtdExpectedMarker', beforeDatasetDraw(chart, args, o) {
                if (!o || !o.color || args.index !== (o.dataset ?? 1)) return;
                const points = chart.getDatasetMeta(args.index);
                if (points.hidden) return;
                const columnsMeta = chart.getDatasetMeta(0).data;
                const { ctx } = chart;
                ctx.save();
                ctx.strokeStyle = o.color;
                ctx.lineWidth = 2;
                points.data.forEach((p, i) => {
                    if (p.skip) return;
                    const half = ((columnsMeta[i]?.width) || 30) / 2 + 6;
                    ctx.beginPath(); ctx.moveTo(p.x - half, p.y); ctx.lineTo(p.x + half, p.y); ctx.stroke();
                });
                ctx.restore();
            } };
            // Horizontal bar charts get a row height instead of one fixed box height.
            const fitRows = (el, count) => { if (el?.parentElement) el.parentElement.style.height = `${Math.max(1, count) * 30 + 40}px`; };

            const start = async () => {
                if (!window.Chart) {
                    if (window.iClimateVisualsReady) {
                        try { await window.iClimateVisualsReady; } catch (e) { /* no chart library: the headings and notes stay */ }
                    }
                    if (!window.Chart) {
                        await new Promise((resolve) => {
                            const onReady = () => {
                                window.removeEventListener('iclimate:visuals-ready', onReady);
                                resolve();
                            };
                            window.addEventListener('iclimate:visuals-ready', onReady, { once: true });
                            if (window.__icVisualsDone || window.Chart) onReady();
                        });
                        if (window.iClimateVisualsReady) {
                            try { await window.iClimateVisualsReady; } catch (e) { /* no chart library: the headings and notes stay */ }
                        }
                    }
                }
                if (!window.Chart) return;

                // ---------------------------------------------------------------- panel revisions 3.1 / 3.2 / 4.2
                // One Year range / Season filter (the form above the charts) redraws the yield, rain and prediction
                // charts and their totals at once. All yields are t/ha.
                const filterForm = document.querySelector('[data-chart-filter]');
                const allYears = filterForm ? JSON.parse(filterForm.dataset.years || '[]') : [];
                const fromSel = filterForm?.querySelector('[data-filter-from]');
                const toSel = filterForm?.querySelector('[data-filter-to]');
                const seasonSel = filterForm?.querySelector('[data-filter-season]');
                const errorBox = filterForm?.querySelector('[data-filter-error]');
                const f2 = (v) => (v == null || Number.isNaN(v) ? '—' : Number(v).toFixed(2));
                const avg = (list) => { const v = list.filter((x) => x != null); return v.length ? v.reduce((a, b) => a + b, 0) / v.length : null; };
                const state = () => ({
                    from: Number(fromSel?.value ?? allYears[0]),
                    to: Number(toSel?.value ?? allYears[allYears.length - 1]),
                    season: seasonSel?.value || 'all',
                });

                const [yieldEl, y] = read('riceYieldTrendChart', 'yield');
                const ys = yieldEl ? JSON.parse(yieldEl.dataset.series || '{}') : {};
                const yieldChart = yieldEl ? new window.Chart(yieldEl, {
                    type: 'line',
                    data: { labels: [], datasets: [{
                        label: T.yield.dataset,
                        data: [],
                        borderColor: FIG.yield,
                        backgroundColor: 'rgba(111, 141, 107, 0.14)',
                        pointBackgroundColor: FIG.yield,
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2,
                        pointRadius: 5,
                        pointHoverRadius: 7,
                        borderWidth: 2.5,
                        fill: true,
                        tension: 0.25,
                    }] },
                    plugins: [valueLabels],
                    options: { ...base(true), scales: {
                            x: { grid: { display: false }, border: { color: FIG.baseline }, ticks: { font: FIG_FONT, color: FIG.tick } },
                            y: { display: true, beginAtZero: false, grace: '16%', grid: { color: FIG.track }, border: { display: false },
                                ticks: { font: FIG_FONT, color: FIG.tick, callback: (v) => Number(v).toFixed(1) + ' t/ha' } },
                        },
                        plugins: {
                            legend: { display: true, position: 'bottom', align: 'center', labels: { font: FIG_FONT, color: FIG.label, usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8 } },
                            mtdValueLabels: { format: (v) => Number(v).toFixed(2) },
                            tooltip: { callbacks: {
                                title: (items) => T.yield.year + ' ' + items[0]?.label,
                                label: (c) => T.yield.value + ': ' + (c.parsed.y != null ? c.parsed.y.toFixed(2) : 'n/a') + ' t/ha',
                                afterLabel: (c) => T.yield.records + ': ' + (yieldChart.$months?.[c.dataIndex] || 0) + ' ' + T.yield.months,
                            } }
                        } },
                }) : null;

                const [impactEl, ry] = read('maoImpactChart');
                const impactChart = impactEl ? new window.Chart(impactEl, {
                    type: 'line',
                    data: { labels: [], datasets: [
                        {
                            label: @json(app()->getLocale() === 'fil' ? 'Tag-ulan (May–Okt)' : 'Wet season (May–Oct)'),
                            data: [],
                            borderColor: FIG.wet,
                            backgroundColor: 'rgba(96, 146, 182, 0.12)',
                            pointBackgroundColor: FIG.wet,
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2,
                            pointRadius: 5,
                            pointHoverRadius: 7,
                            borderWidth: 2.5,
                            tension: 0.25,
                            spanGaps: true,
                        },
                        {
                            label: @json(app()->getLocale() === 'fil' ? 'Tag-araw (Nob–Abr)' : 'Dry season (Nov–Apr)'),
                            data: [],
                            borderColor: FIG.dry,
                            backgroundColor: 'rgba(118, 144, 110, 0.12)',
                            pointBackgroundColor: FIG.dry,
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2,
                            pointRadius: 5,
                            pointHoverRadius: 7,
                            borderWidth: 2.5,
                            tension: 0.25,
                            spanGaps: true,
                        },
                    ] },
                    options: { ...base(true), interaction: { mode: 'index', intersect: false },
                        scales: {
                            x: { grid: { display: false }, border: { color: FIG.baseline }, ticks: { font: FIG_FONT, color: FIG.tick } },
                            y: { display: true, beginAtZero: false, grace: '15%', grid: { color: FIG.track }, border: { display: false },
                                ticks: { font: FIG_FONT, color: FIG.tick, callback: (v) => Number(v).toFixed(1) + ' t/ha' } },
                        },
                        plugins: {
                            legend: {
                                display: true,
                                position: 'bottom',
                                align: 'center',
                                labels: { font: FIG_FONT, color: FIG.label, usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8 },
                            },
                            tooltip: { callbacks: {
                                label: (c) => {
                                    const y = Number(c.label);
                                    const p = c.datasetIndex === 0 ? impactChart.$wetByYear?.get(y) : impactChart.$dryByYear?.get(y);
                                    const yVal = c.parsed.y != null ? c.parsed.y.toFixed(2) : '—';
                                    const rVal = p && p.rain != null ? ` (${Math.round(p.rain)} mm)` : '';
                                    return `${c.dataset.label}: ${yVal} t/ha${rVal}`;
                                },
                            } },
                        },
                    },
                }) : null;

                // Rice production in tons per season, all of Lian. spanGaps stays off: a missing season is a gap.
                const [productionEl, pr] = read('maoProductionChart');
                const tons = (v) => Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 });
                const productionChart = productionEl ? new window.Chart(productionEl, {
                    type: 'line',
                    data: { labels: [], datasets: [{
                        label: T.production.dataset, data: [], borderColor: FIG.yield, backgroundColor: FIG.yield,
                        pointBackgroundColor: FIG.yield, pointBorderColor: '#ffffff', pointBorderWidth: 2, pointRadius: 5, pointHoverRadius: 7,
                        borderWidth: 2.5, tension: 0, spanGaps: false,
                    }] },
                    options: { ...base(true), scales: {
                            x: { title: { display: true, text: T.production.axisX, font: FIG_FONT, color: FIG.label }, grid: { display: false }, border: { color: FIG.baseline }, ticks: { font: FIG_FONT, color: FIG.tick, autoSkip: false, maxRotation: 90, minRotation: window.innerWidth < 640 ? 90 : 0 } },
                            y: { title: { display: true, text: T.production.axisY, font: FIG_FONT, color: FIG.label }, beginAtZero: true, grid: { color: FIG.track }, border: { display: false }, ticks: { font: FIG_FONT, color: FIG.tick } },
                        },
                        plugins: {
                            legend: { display: true, position: 'bottom', align: 'center', labels: { font: FIG_FONT, color: FIG.label, usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8 } },
                            tooltip: { callbacks: {
                                title: (items) => productionChart.$rows?.[items[0]?.dataIndex]?.label || '',
                                label: (c) => `${T.production.dataset}: ${tons(c.parsed.y)}`,
                                afterLabel: (c) => { const row = productionChart.$rows?.[c.dataIndex]; return row?.area ? `${T.production.area}: ${tons(row.area)} ha` : ''; },
                            } },
                        } },
                }) : null;

                const [accEl, acc] = read('maoAccuracyChart');
                const accTable = document.querySelector('[data-accuracy-table] tbody');
                let accBy = 'year';
                const accChart = accEl ? new window.Chart(accEl, {
                    type: 'bar',
                    data: { labels: [], datasets: [
                        { type: 'bar', label: T.accuracy.actual, data: [], backgroundColor: FIG.actual, borderRadius: { topLeft: 5, topRight: 5 }, borderSkipped: 'bottom', maxBarThickness: 42, barPercentage: .7, categoryPercentage: 1, order: 2 },
                        { type: 'line', label: T.accuracy.predicted, data: [], showLine: false, borderColor: FIG.expected, backgroundColor: FIG.expected, pointRadius: 5, pointHoverRadius: 6, pointStyle: 'rectRot', order: 1 },
                    ] },
                    plugins: [valueLabels, expectedMarker],
                    options: { ...base(false), interaction: { mode: 'index', intersect: false },
                        scales: columns({ suggestedMax: 4.5 }, { ticks: { autoSkip: true } }),
                        plugins: { legend: CHART_LEGEND, mtdExpectedMarker: { color: FIG.expected, dataset: 1 },
                            // Figma prints the expected value above each column; the table below lists both values.
                            mtdValueLabels: { dataset: 0, above: 1, color: FIG.expectedText, weight: 700, format: (_v, i, chart) => { const e = chart.data.datasets[1].data[i]; return e == null ? '' : Number(e).toFixed(2); } },
                            tooltip: { callbacks: {
                            label: (c) => `${c.dataset.label}: ${c.parsed.y.toFixed(2)} t/ha`,
                            afterBody: (items) => {
                                const row = accChart.$rows?.[items[0]?.dataIndex];
                                return row ? [`${T.accuracy.error}: ${row.diff > 0 ? '+' : ''}${row.diff.toFixed(2)} t/ha (${row.ape.toFixed(1)}%)`] : [];
                            },
                        } } } },
                }) : null;

                const setSum = (box, key, text) => { const el = box?.querySelector(`[data-sum="${key}"], [data-acc="${key}"]`); if (el) el.textContent = text; };

                const apply = () => {
                    const s = state();
                    if (errorBox) {
                        const bad = s.from > s.to;
                        errorBox.hidden = !bad;
                        if (bad) { errorBox.textContent = T.filter.invalid; return; }   // keep the last valid charts
                    }
                    const inRange = (year) => year >= s.from && year <= s.to;

                    // 3.1 Rice Yield by Year: the selected years, all months or one season.
                    if (yieldChart) {
                        const key = s.season === 'Wet' ? 'wet' : s.season === 'Dry' ? 'dry' : 'all';
                        const idx = (ys.years || []).map((yr, i) => (inRange(yr) ? i : -1)).filter((i) => i >= 0);
                        const labels = idx.map((i) => String(ys.years[i]));
                        const values = idx.map((i) => (ys[key] || [])[i]);
                        yieldChart.data.labels = labels;
                        yieldChart.data.datasets[0].data = values;
                        yieldChart.$months = idx.map((i) => (ys.months || [])[i]);
                        yieldChart.update();
                        const title = document.querySelector('[data-yield-title]');
                        if (title) title.textContent = T.filter.title.replace(':from', s.from).replace(':to', s.to);
                        const box = document.querySelector('[data-yield-summary]');
                        const pairs = labels.map((l, i) => [l, values[i]]).filter((p) => p[1] != null);
                        const hi = pairs.reduce((m, p) => (!m || p[1] > m[1] ? p : m), null);
                        const lo = pairs.reduce((m, p) => (!m || p[1] < m[1] ? p : m), null);
                        const first = pairs[0]?.[1];
                        const last = pairs[pairs.length - 1]?.[1];
                        setSum(box, 'avg', pairs.length ? f2(avg(pairs.map((p) => p[1]))) + ' t/ha' : '—');
                        setSum(box, 'high', hi ? `${f2(hi[1])} t/ha (${hi[0]})` : '—');
                        setSum(box, 'low', lo ? `${f2(lo[1])} t/ha (${lo[0]})` : '—');
                        setSum(box, 'change', pairs.length > 1 && first ? `${last - first >= 0 ? '+' : ''}${f2(last - first)} t/ha (${(((last - first) / first) * 100).toFixed(1)}%)` : '—');
                    }

                    // Production in tons: the chosen years and season. The last End year also keeps the seasons after it,
                    // so seasons that have no total yet stay visible as gaps.
                    if (productionChart) {
                        const open = !allYears.length || s.to === Math.max(...allYears);
                        const rows = (pr.seasons || []).filter((row) => (!filterForm || (row.year >= s.from && (open || row.year <= s.to))) && (s.season === 'all' || row.season === s.season));
                        productionChart.$rows = rows;
                        productionChart.data.labels = rows.map((row) => row.short);
                        productionChart.data.datasets[0].data = rows.map((row) => row.tons);
                        productionChart.update();
                    }

                    // 3.2 Weather Impact: Wet (blue) vs Dry (green) season yield lines by year.
                    if (impactChart) {
                        const periods = (ry.periods || []).filter((p) => inRange(p.year) && (s.season === 'all' || p.season === s.season));
                        const years = [...new Set(periods.map((p) => Number(p.year)))].sort((a, b) => a - b);
                        const wetByYear = new Map();
                        const dryByYear = new Map();
                        periods.forEach((p) => {
                            const yr = Number(p.year);
                            if (p.season === 'Wet') wetByYear.set(yr, p);
                            else if (p.season === 'Dry') dryByYear.set(yr, p);
                        });
                        impactChart.$periods = periods;
                        impactChart.$wetByYear = wetByYear;
                        impactChart.$dryByYear = dryByYear;
                        impactChart.data.labels = years.map(String);
                        impactChart.data.datasets[0].data = years.map((y) => wetByYear.get(y)?.yield ?? null);
                        impactChart.data.datasets[1].data = years.map((y) => dryByYear.get(y)?.yield ?? null);
                        impactChart.data.datasets[0].hidden = s.season === 'Dry';
                        impactChart.data.datasets[1].hidden = s.season === 'Wet';
                        impactChart.update();
                        const reading = document.querySelector('[data-mao-impact-reading]');
                        const wetAvg = avg(periods.filter((p) => p.season === 'Wet').map((p) => p.yield));
                        const dryAvg = avg(periods.filter((p) => p.season === 'Dry').map((p) => p.yield));
                        const seasonAvgNote = [
                            wetAvg != null ? `Wet avg: ${f2(wetAvg)} t/ha` : null,
                            dryAvg != null ? `Dry avg: ${f2(dryAvg)} t/ha` : null,
                        ].filter(Boolean).join(' · ');
                        if (reading && periods.length >= 3) {
                            const mx = avg(periods.map((p) => p.rain)); const my = avg(periods.map((p) => p.yield));
                            let sxy = 0; let sx = 0; let sy = 0;
                            periods.forEach((p) => { sxy += (p.rain - mx) * (p.yield - my); sx += (p.rain - mx) ** 2; sy += (p.yield - my) ** 2; });
                            const r = sx > 0 && sy > 0 ? sxy / Math.sqrt(sx * sy) : 0;
                            const baseText = (r >= 0.3 ? T.impact.more : r <= -0.3 ? T.impact.less : T.impact.none) + ' ' + T.impact.based.replace(':count', periods.length);
                            reading.textContent = seasonAvgNote ? `${baseText} (${seasonAvgNote})` : baseText;
                        } else if (reading) {
                            const baseText = T.impact.based.replace(':count', periods.length);
                            reading.textContent = seasonAvgNote ? `${baseText} (${seasonAvgNote})` : baseText;
                        }
                    }

                    // 4.2 Predicted vs Actual for Lian, per year or season, with the error measures.
                    if (accChart) {
                        const months = (acc.months || []).filter((m) => inRange(m.season_year) && (s.season === 'all' || m.season === s.season));
                        const groups = new Map();
                        months.forEach((m) => {
                            const key = accBy === 'year' ? String(m.year) : `${m.season} ${m.season === 'Dry' ? `${m.season_year}–${m.season_year + 1}` : m.season_year}`;
                            if (!groups.has(key)) groups.set(key, []);
                            groups.get(key).push(m);
                        });
                        const rows = [...groups.entries()].map(([label, list]) => {
                            const p = avg(list.map((m) => m.predicted)); const a = avg(list.map((m) => m.actual));
                            const trained = list.every((m) => m.split === 'TRAIN'); const held = list.every((m) => m.split === 'TEST');
                            return { label, predicted: p, actual: a, diff: p - a, ape: Math.abs(p - a) / a * 100, count: list.length, split: trained ? T.accuracy.trained : held ? T.accuracy.heldOut : '' };
                        });
                        accChart.data.labels = rows.map((r) => r.label);
                        accChart.data.datasets[0].data = rows.map((r) => Number(r.actual.toFixed(2)));
                        accChart.data.datasets[1].data = rows.map((r) => Number(r.predicted.toFixed(2)));
                        accChart.$rows = rows;
                        accChart.update();

                        const box = document.querySelector('[data-accuracy-summary]');
                        const mape = months.length ? avg(months.map((m) => Math.abs(m.predicted - m.actual) / m.actual * 100)) : null;
                        setSum(box, 'predicted', months.length ? f2(avg(months.map((m) => m.predicted))) : '—');
                        setSum(box, 'actual', months.length ? f2(avg(months.map((m) => m.actual))) : '—');
                        setSum(box, 'difference', months.length ? `${f2(avg(months.map((m) => m.predicted - m.actual)))} t/ha` : '—');
                        setSum(box, 'mape', mape == null ? '—' : `${mape.toFixed(1)}%`);
                        setSum(box, 'accuracy', mape == null ? '—' : `${Math.max(0, 100 - mape).toFixed(1)}%`);
                        if (accTable) {
                            const head = [...document.querySelectorAll('[data-accuracy-table] thead th')].map((th) => th.textContent);
                            accTable.innerHTML = rows.length ? rows.map((r) => `<tr>
                                <td data-label="${head[0]}">${r.label}${r.split ? ` <small class="split-tag">${r.split}</small>` : ''}</td>
                                <td data-label="${head[1]}">${f2(r.predicted)}</td>
                                <td data-label="${head[2]}">${f2(r.actual)}</td>
                                <td data-label="${head[3]}">${r.diff > 0 ? '+' : ''}${f2(r.diff)}</td>
                                <td data-label="${head[4]}">${r.ape.toFixed(1)}%</td>
                                <td data-label="${head[5]}">${r.count}</td></tr>`).join('')
                                : `<tr><td colspan="6">${T.accuracy.none}</td></tr>`;
                        }
                    }

                    // Keep the choice in the address, so a refresh or a shared link opens the same view.
                    const url = new URL(window.location.href);
                    url.searchParams.set('from', s.from); url.searchParams.set('to', s.to);
                    s.season === 'all' ? url.searchParams.delete('season') : url.searchParams.set('season', s.season);
                    window.history.replaceState(null, '', url);
                };

                if (filterForm) {
                    [fromSel, toSel, seasonSel].forEach((el) => el && el.addEventListener('change', apply));
                    filterForm.addEventListener('submit', (e) => { e.preventDefault(); apply(); });
                }
                document.querySelectorAll('[data-accuracy-by]').forEach((btn) => btn.addEventListener('click', () => {
                    accBy = btn.dataset.accuracyBy;
                    document.querySelectorAll('[data-accuracy-by]').forEach((b) => b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'));
                    apply();
                }));
                apply();
                // ---------------------------------------------------------------- end panel revisions

                const [climateEl, c] = read('maoClimateChart');
                if (climateEl) new window.Chart(climateEl, {
                    type: 'bar',
                    data: {
                        labels: (c.labels || []).map((l) => String(l).split(' ')[0]),
                        datasets: [
                            { label: T.climate.rain, data: c.rainfall || [], backgroundColor: FIG.rain, borderRadius: { topLeft: 5, topRight: 5 }, borderSkipped: 'bottom', minBarLength: 2, maxBarThickness: 28, barPercentage: .7, categoryPercentage: 1 },
                        ],
                    },
                    options: { ...base(false), interaction: { mode: 'index', intersect: false },
                        scales: columns(),
                        plugins: {
                            legend: CHART_LEGEND,
                            tooltip: { callbacks: {
                                title: (items) => (c.labels || [])[items[0]?.dataIndex] || items[0]?.label,
                                label: (ctx) => {
                                    const rainVal = ctx.parsed.y != null ? ctx.parsed.y.toFixed(0) : '—';
                                    const tempVal = (c.temperature || [])[ctx.dataIndex];
                                    const lines = [`${T.climate.rain}: ${rainVal} mm`];
                                    if (tempVal != null) lines.push(`${T.climate.temp}: ${Number(tempVal).toFixed(1)} °C`);
                                    return lines;
                                },
                            } },
                        },
                    },
                });

                // (Weather Impact is drawn above with the Year range / Season filter: panel revision 3.2.)

                const [plantedEl, p] = read('maoPlantedChart');
                fitRows(plantedEl, (p.labels || []).length);
                if (plantedEl) new window.Chart(plantedEl, {
                    type: 'bar',
                    data: { labels: p.labels || [], datasets: [{ label: T.planted.dataset, data: p.values || [], backgroundColor: FIG.hbar, borderRadius: 2, borderSkipped: false, minBarLength: 3, maxBarThickness: 9 }] },
                    plugins: [barTrack, valueLabels],
                    options: { ...base(false), indexAxis: 'y', layout: { padding: { right: 64 } }, scales: bars(),
                        plugins: { legend: CHART_LEGEND, mtdBarTrack: { color: FIG.track }, mtdValueLabels: { color: FIG.label, weight: 600, format: (v) => `${v} ha` },
                            tooltip: { callbacks: { label: (b) => b.parsed.x + ' ' + T.planted.tip } } } },
                });

                // MAO Dashboard – Naicel (2026-10-08): registered farmers per barangay (whole numbers only).
                const [farmersEl, f] = read('maoFarmersChart');
                fitRows(farmersEl, (f.labels || []).length);
                if (farmersEl) new window.Chart(farmersEl, {
                    type: 'bar',
                    data: { labels: f.labels || [], datasets: [{ label: T.farmers.dataset, data: f.values || [], backgroundColor: FIG.hbar, borderRadius: 2, borderSkipped: false, minBarLength: 3, maxBarThickness: 9 }] },
                    plugins: [barTrack, valueLabels],
                    options: { ...base(false), indexAxis: 'y', layout: { padding: { right: 48 } }, scales: bars({ ticks: { precision: 0 } }),
                        plugins: { legend: CHART_LEGEND, mtdBarTrack: { color: FIG.track }, mtdValueLabels: { color: FIG.label, weight: 600, format: (v) => String(v) },
                            tooltip: { callbacks: { label: (b) => b.parsed.x + ' ' + (b.parsed.x === 1 ? T.farmers.one : T.farmers.many) } } } },
                });
            };
            document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
        })();
    </script>
    @php
        $rawAlert = $mao['weather_alert'] ?? null;
        $maoWeatherAlert = null;
        if (is_array($rawAlert) && ! empty($rawAlert['kind'])) {
            $params = (array) ($rawAlert['params'] ?? []);
            if (! empty($params['when_key'])) {
                $params['when'] = __('farmer.home.message.'.$params['when_key']);
                unset($params['when_key']);
            }
            $maoWeatherAlert = [
                'id' => (string) ($rawAlert['id'] ?? 'alert'),
                'date' => (string) ($rawAlert['date'] ?? now('Asia/Manila')->toDateString()),
                'tone' => (string) ($rawAlert['tone'] ?? 'danger'),
                'icon' => (string) ($rawAlert['icon'] ?? 'alert'),
                'title' => $t('weather_alert.title'),
                'message' => $t('weather_alert.'.$rawAlert['kind'], $params),
            ];
        }
    @endphp
    <x-weather-alert-modal :alert="$maoWeatherAlert" />
</x-app-layout>
