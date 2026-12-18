<x-app-layout>
    @vite('resources/css/leaflet.css')
    @vite('resources/css/pages/heat-map.css')
    {{-- Heat Map (2026-10, DashboardController::heatMap): staff see the map beside the summary panel. Farmers see
         their live farmer/risk card in a compact top summary row, then the selected-period weekly summary/list beside
         the map; on smaller screens the cards stack above the map. The panel contains the clicked barangay's risk
         level, plain explanation ("Ibig sabihin") and recommended action ("Gawin ngayon"). [This Week] / [2 Weeks]
         come from the saved daily forecast (BarangayWeekRiskService); both ranges are in the page, so
         resources/js/heat-map.js only shows and hides them and colours the map. No pop-up, no request on click.
         data-heat-map-updating: a barangay has no forecast while new weather is on its way, so heat-map.js reads this
         page again a few times until it has. --}}
    @php
        $t = fn (string $key, array $replace = []) => trans('farmer.heat_map.'.$key, $replace, $locale);
        $colors = \App\Services\Risk\HeatMapPanel::colors() + ['drought_prone' => '#7C2D12'];   // panel revision 2.1: config/weather_risk.php; TC-HMP-004: MAO-marked drought-prone
        $levels = collect($ranges)->map(fn (array $r) => collect($r['barangays'])->map(fn (array $b) => $b['level'])->all())->all();
        $riskLevels = ['low', 'moderate', 'high', 'severe'];   // panel revision 2.1
        $labels = collect([...$riskLevels, 'nodata'])->mapWithKeys(fn (string $l) => [$l => $t('level.'.$l)])->all();
        $hasNoData = collect($ranges)->except($layerKeys ?? [])->contains(fn (array $r) => $r['counts']['nodata'] > 0);   // Manuscript – Naicel: weekly ranges only
        $caseCounts = collect(\App\Support\LianBarangays::all())->mapWithKeys(function (string $b) {
            $adv = rescue(fn () => \App\Models\PlantingAdvisory::query()->where('target_barangay', $b)->whereIn('severity', ['high', 'critical'])->count(), 0, false);
            $loss = rescue(fn () => \App\Support\SchemaCache::hasTable('farmer_planting_schedules')
                ? \App\Models\FarmerPlantingSchedule::query()->where('barangay', $b)->where('comparison_interpretation', 'lower')->count()
                : 0, 0, false);
            $risk = rescue(fn () => \App\Support\SchemaCache::hasTable('heatmap_areas')
                ? \App\Models\HeatmapArea::query()->where('barangay', $b)->whereIn('risk_level', ['high', 'severe'])->count()
                : 0, 0, false);
            return [$b => (int) $adv + (int) $loss + (int) $risk];
        })->all();
        $mapData = ['levels' => $levels, 'colors' => $colors + ['flood_prone' => '#C62828', 'drought_prone' => '#7C2D12', 'unavailable' => '#9CA3AF', 'neutral' => '#7fa890'], 'labels' => $labels, 'yours' => $t('your_barangay'), 'cases' => $caseCounts, 'caseLabel' => $locale === 'fil' ? 'Mga naitalang kaso' : 'Cases / occurrences'];
        $mapData['yieldCopy'] = [
            'card' => $t('layers.yield_lian_card'),
            'note' => $t('layers.yield_lian_note'),
            'noteBaseline' => $t('layers.yield_lian_note_baseline'),   // TC-HMP-005
            'noRice' => $t('layers.yield_no_rice'),
            'close' => $t('layers.yield_compare_close'),
            'above' => $t('layers.yield_compare_above'),
            'below' => $t('layers.yield_compare_below'),
            'split' => trans('farmer.yield_farm_type.split', [], $locale),
            'pending' => trans('farmer.yield_farm_type.pending', [], $locale),
        ];
        $mapData['versions'] = collect($ranges)->mapWithKeys(fn (array $r, string $key) => [$key => $r['updated_at'] ?? null])->all();
        // Panel revision 2.1: what the map tooltip / tap shows besides the name and level.
        $mapData['details'] = collect($ranges)->map(fn (array $r) => collect($r['barangays'])->map(fn (array $b) => ['factor' => $b['factor'] ?? null, 'impact' => $b['impact'] ?? null])->all())->all();
        $mapData['detailLabels'] = ['factor' => $t('factor_title'), 'impact' => $t('impact_title')];
        // Manuscript – Naicel (2026-10-08): the layer ranges (flood / drought / yield) carry their own level names.
        $layerKeys = $layerKeys ?? [];
        $mapData['layers'] = $layerKeys;
        $mapData['labelsByRange'] = collect($ranges)->only($layerKeys)->map(fn (array $r) => $r['labels'] ?? [])->all();
        // SQA 2026-12-05 (TC-HMP-004): the barangays the MAO marked drought-prone, outlined on the drought layer.
        $mapData['prone'] = collect($ranges)->only($layerKeys)->map(fn (array $r) => $r['prone'] ?? [])->filter()->all();
        $mapData['proneLegend'] = $t('layers.drought_marked_legend');
        $mapData['layerTitles'] = collect($layerKeys)->mapWithKeys(fn (string $k) => [$k => $t('layers.'.$k.'_title')])->all();
        $mapData['emptyByLayer'] = collect($layerKeys)->mapWithKeys(fn (string $k) => [$k => $t('layers.'.$k.'_empty')])->all();
        $mapData['updatedWord'] = trans('farmer.home.updated', [], $locale);
        $mapData['sourceWord'] = $locale === 'fil' ? 'Pinagmulan' : 'Source';
        // TC-LOC-001 (2026-12-07): the words heat-map.js writes itself (barangay count, zoom buttons, "updated").
        $mapData['words'] = trans('farmer.heat_map.layers.map_words', [], $locale) + [
            'count' => ['one' => trans_choice('farmer.heat_map.layers.count', 1, ['count' => ':count'], $locale), 'many' => trans_choice('farmer.heat_map.layers.count', 2, ['count' => ':count'], $locale)],
            'noEstimate' => trans('farmer.heat_map.layers.yield_levels.nodata', [], $locale),
        ];
        // 2026-11 redesign: the page's own words (lang/{en,fil}/redesign.php).
        $rd = fn (string $key, array $replace = []) => trans('redesign.heat_map.'.$key, $replace, $locale);
        $rdUpdated = $ranges[(string) ($range ?? 'week')]['updated_at'] ?? ($ranges['week']['updated_at'] ?? null);
        // 2026-11 Figma redesign, staff: the overview banner's words, so heat-map.js can rewrite it from the same map data
        // the panel and the map use (/api/heat-map). ':count' / ':when' stay as placeholders.
        if ($showNumbers) {
            $forms = fn (string $key, array $keep = ['count' => ':count', 'when' => ':when']) => ['one' => trans_choice('redesign.heat_map.'.$key, 1, $keep, $locale), 'many' => trans_choice('redesign.heat_map.'.$key, 2, $keep, $locale)];
            $mapData['overview'] = [
                'when' => ['week' => $rd('when.week'), '2weeks' => $rd('when.2weeks')],
                'headNone' => $rd('head_none', ['when' => ':when']),
                'headHigh' => $forms('head_high'),
                'headSevere' => $forms('head_severe'),
                'part' => collect(['severe', 'high', 'moderate', 'low', 'nodata'])->mapWithKeys(fn (string $l) => [$l => $forms('part.'.$l)])->all(),
                'and' => $rd('and'),
                'noSevere' => $rd('no_severe'),
                'areas' => $forms('metric_areas'),
                'labels' => $labels,
                'coverage' => $rd('coverage'),
                'coverageAll' => $rd('coverage_all'),
                'coverageSome' => $rd('coverage_some', ['count' => ':count', 'total' => ':total']),
                'focus' => collect(['severe', 'high', 'moderate', 'low'])->mapWithKeys(fn (string $l) => [$l => $rd('focus_level.'.$l)])->all(),
                'icons' => collect(['alert', 'sprout', 'map'])->mapWithKeys(fn (string $i) => [$i => trim(view('dashboards.mao.icon', ['name' => $i])->render())])->all(),
            ];
        }
    @endphp
    <div @class(['hmx', 'is-farmer' => ! $showNumbers]) data-heat-map data-range="{{ $range }}" lang="{{ $locale }}" @if ($updating ?? false) data-heat-map-updating @endif>
        {{-- 2026-11 redesign: the page title block (eyebrow, title, one line, "Updated" chip). Staff got it with the
             Figma MAO redesign (2026-11-30, owner request), with their own eyebrow and line; the title stays "Heat Map". --}}
        <header class="rd-title rd-hm-title">
            <div>
                <p class="rd-eyebrow">{{ $showNumbers ? $rd('staff_eyebrow') : $rd('eyebrow') }}</p>
                <h1>{{ $t('title') }}</h1>
                <p class="rd-title-sub">{{ $showNumbers ? $rd('staff_subtitle', ['count' => count(\App\Support\LianBarangays::all())]) : $rd('subtitle') }}</p>
            </div>
            @if ($rdUpdated)
                {{-- TC-WTH-007 (2026-12-07): no "live" dot on data older than the refresh window. --}}
                <span @class(['rd-updated', 'is-stale' => \App\Support\WeatherFreshness::isStale($rdUpdated)])>@unless (\App\Support\WeatherFreshness::isStale($rdUpdated))<span class="rd-live-dot" aria-hidden="true"></span>@endunless<x-updated-at :at="$rdUpdated" :label="trans('farmer.home.updated', [], $locale)" /></span>
            @endif
        </header>
        {{-- TC-WTH-007 (2026-12-07): the same out-of-date rule as the farmer dashboard, as a clear warning above the map. --}}
        @if ($rdUpdated)
            <x-stale-weather :at="$rdUpdated" :locale="$locale" variant="banner" message="farmer.home.map_stale" data-heat-map-stale :data-stale-kind="($ranges[$range]['follows_fetch'] ?? false) ? 'barangays' : null" />
        @endif

        {{-- 2026-11 Figma redesign, staff: the municipality overview banner, one per weekly range (heat-map.js shows the one
             for [This Week] or [2 Weeks] and hides them for a map layer). Everything comes from the range's own counts. --}}
        @if ($showNumbers)
            <div class="hmx-mine-wrap" data-heat-map-mine>
                @foreach (['week', '2weeks'] as $key)
                    @php $sr = $ranges[$key] ?? null; @endphp
                    @continue(! $sr || ($sr['state'] ?? 'nodata') === 'nodata')
                    @php
                        $c = $sr['counts'];
                        $areaTotal = count($sr['barangays']);
                        $worst = collect(['severe', 'high', 'moderate', 'low'])->first(fn (string $l): bool => ($c[$l] ?? 0) > 0) ?? 'low';
                        $when = $rd('when.'.$key);
                        $headline = ($c['severe'] ?? 0) > 0
                            ? trans_choice('redesign.heat_map.head_severe', $c['severe'], ['count' => $c['severe'], 'when' => $when], $locale)
                            : (($c['high'] ?? 0) > 0
                                ? trans_choice('redesign.heat_map.head_high', $c['high'], ['count' => $c['high'], 'when' => $when], $locale)
                                : $rd('head_none', ['when' => $when]));
                        $parts = collect(['severe', 'high', 'moderate', 'low', 'nodata'])->filter(fn (string $l): bool => ($c[$l] ?? 0) > 0)
                            ->map(fn (string $l): string => trans_choice('redesign.heat_map.part.'.$l, $c[$l], ['count' => $c[$l]], $locale))->values();
                        $sentence = ($parts->count() > 1 ? $parts->slice(0, -1)->implode(', ').' '.$rd('and').' '.$parts->last() : $parts->implode('')).'.';
                        if (($c['severe'] ?? 0) === 0) {
                            $sentence .= ' '.$rd('no_severe');
                        }
                        $metricLevels = collect(['severe', 'high', 'moderate', 'low'])->filter(fn (string $l): bool => ($c[$l] ?? 0) > 0)->take(2);
                        $rated = $areaTotal - ($c['nodata'] ?? 0);
                    @endphp
                    <section class="hmx-mine rd-hero rd-hm-hero rd-hm-staff" data-heat-map-mine-range="{{ $key }}" aria-labelledby="hmxOverview-{{ $key }}" @if ($key !== ($range === '2weeks' ? '2weeks' : 'week')) hidden @endif>
                        <div class="rd-hero-main">
                            <span class="rd-hm-ring is-{{ $worst }}" aria-hidden="true"><span><strong data-hm-ov="total">{{ $areaTotal }}</strong><small>{{ $rd('ring_areas') }}</small></span></span>
                            <div class="hmx-mine-text">
                                <p class="hmx-mine-label rd-eyebrow">{{ $rd('overview') }} · {{ $rd('period.'.$key) }}</p>
                                <h2 id="hmxOverview-{{ $key }}" data-hm-ov="head">{{ $headline }}</h2>
                                <p class="hmx-mine-meaning" data-hm-ov="text">{{ $sentence }}</p>
                            </div>
                        </div>
                        <div class="rd-hero-side rd-hm-metrics" data-hm-ov="metrics">
                            @foreach ($metricLevels as $level)
                                <p class="rd-hm-metric">@include('dashboards.mao.icon', ['name' => $level === 'low' ? 'sprout' : 'alert'])<span><span class="rd-hero-label">{{ $labels[$level] }}</span><span class="rd-hero-value">{{ trans_choice('redesign.heat_map.metric_areas', $c[$level], ['count' => $c[$level]], $locale) }}</span></span></p>
                            @endforeach
                            <p class="rd-hm-metric">@include('dashboards.mao.icon', ['name' => 'map'])<span><span class="rd-hero-label">{{ $rd('coverage') }}</span><span class="rd-hero-value">{{ $rated === $areaTotal ? $rd('coverage_all') : $rd('coverage_some', ['count' => $rated, 'total' => $areaTotal]) }}</span></span></p>
                        </div>
                        <p class="hmx-mine-action rd-hero-guide">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 22 20H2L12 3Z"/><path d="M12 10v4M12 17h.01"/></svg>
                            <span><strong>{{ $rd('focus') }}</strong> <span data-hm-ov="focus">{{ $rd('focus_level.'.$worst) }}</span></span>
                        </p>
                    </section>
                @endforeach
            </div>
        @endif

        {{-- Farmers (2026-10): their own barangay first, in colour and plain words with what to do; the map comes second.
             One card per weekly range; heat-map.js shows the one for [This Week] or [2 Weeks]. --}}
        @if ($ownBarangay && ! $showNumbers)
            <div class="hmx-mine-wrap" data-heat-map-mine>
                @foreach (['week', '2weeks'] as $key)
                    @php $own = $ranges[$key]['barangays'][$ownBarangay] ?? null; @endphp
                    @continue(! $own)
                    {{-- 2026-11 redesign: the deep green risk-overview hero (ring, headline, meaning | main weather factor,
                         then the "What to do now" strip). The colour key stays for screen readers; the map has the same. --}}
                    <section class="hmx-mine is-{{ $own['level'] }} rd-hero rd-hm-hero" data-heat-map-mine-range="{{ $key }}" aria-labelledby="hmxMine-{{ $key }}" @if ($key !== ($range === '2weeks' ? '2weeks' : 'week')) hidden @endif>
                        <div class="rd-hero-main">
                            <span class="hmx-mine-icon rd-hm-ring is-{{ $own['level'] }}" aria-hidden="true"><span>{{ $own['label'] }}</span></span>
                            <div class="hmx-mine-text">
                                <p class="hmx-mine-label rd-eyebrow">{{ $t('your_barangay') }} · {{ $t('mine_when.'.$key) }}</p>
                                <h2 id="hmxMine-{{ $key }}">{{ $own['name'] }} — {{ $own['level'] === 'nodata' ? $own['label'] : $t('risk_of', ['level' => $own['label']]) }}</h2>
                                <p class="hmx-mine-meaning">{{ $own['meaning'] }}</p>
                            </div>
                        </div>
                        @php $heroNumbers = array_slice((array) ($own['numbers'] ?? []), 0, 4, true); @endphp
                        @if (! empty($own['factor']) || $heroNumbers !== [])
                            <div class="rd-hero-side">
                                @if (! empty($own['factor']))
                                    <p class="hmx-mine-factor"><span class="rd-hero-label">{{ $t('factor_title') }}</span><span class="rd-hero-value">{{ $own['factor'] }}</span></p>
                                @endif
                                @if ($heroNumbers !== [])
                                    <div class="hmx-mine-stats">
                                        @foreach ($heroNumbers as $statLabel => $statValue)
                                            <p><span class="rd-hero-label">{{ $statLabel }}</span><span class="rd-hero-value">{{ $statValue }}</span></p>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                        <p class="hmx-mine-action rd-hero-guide">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg>
                            <span><strong>{{ $t('action_title') }}:</strong> {{ $own['action'] }}</span>
                        </p>
                        <p class="hmx-mine-key visually-hidden"><span>{{ $t('mine_key') }}:</span>
                            @foreach ($riskLevels as $level)
                                <span class="hmx-legend-item"><span class="hmx-dot" style="--hmx-color: {{ $colors[$level] }}"></span>{{ $labels[$level] }}</span>
                            @endforeach
                        </p>
                    </section>
                @endforeach
            </div>
        @endif

        <div class="hmx-map rd-hm-map">
            {{-- 2026-11 redesign: toolbar (place, title, This week / 2 weeks, map layer) above the map, legend strip below.
                 The Leaflet map itself is unchanged; it fills the stage. --}}
            <div class="rd-hm-toolbar">
                <div>
                    <p class="rd-eyebrow">{{ $showNumbers ? $rd('staff_map_eyebrow') : 'Lian, Batangas' }}</p>
                    <h2 class="rd-hm-toolbar-title">{{ $showNumbers ? $rd('map_title') : $t('legend') }}</h2>
                </div>
                <div class="rd-hm-toolbar-controls">
                    @include('heat-map._controls', $showNumbers ? ['part' => 'toggle'] : [])
                </div>
            </div>
            <div class="rd-hm-stage">
            <div id="heatMapCanvas" class="hmx-canvas" role="application" aria-label="{{ $t('map_label') }}"
                data-boundary-url="{{ url('/api/boundaries/lian-barangays').'?v='.count(\App\Support\LianBarangays::all()) }}"
                data-layer-api-url="{{ url('/api/heat-map') }}"
                data-detail-url-template="{{ route('heat-map.detail', ['range' => '__RANGE__', 'barangay' => '__BARANGAY__']) }}"
                @if ($ownBarangay) data-own-barangay="{{ $ownBarangay }}" @endif></div>
            <script type="application/json" data-heat-map-levels>@json($mapData)</script>
            <p class="hmx-api-status" data-heat-map-api-status role="status" hidden></p>
            @if ($showNumbers)
                @include('heat-map._controls', ['part' => 'layer'])   {{-- staff: the map layer choice sits over the map --}}
            @endif
            </div>

            <div class="hmx-legend" role="group" aria-label="{{ $t('legend') }}" data-heat-map-legend="risk" @if (in_array($range, $layerKeys, true)) hidden @endif>
                <span class="hmx-legend-title">{{ $t('legend') }}</span>
                @foreach ($riskLevels as $level)
                    <span class="hmx-legend-item"><span class="hmx-dot" style="--hmx-color: {{ $colors[$level] }}"></span>{{ $labels[$level] }}</span>
                @endforeach
                @if ($hasNoData)
                    <span class="hmx-legend-item"><span class="hmx-dot" style="--hmx-color: {{ $colors['nodata'] }}"></span>{{ $labels['nodata'] }}</span>
                @endif
                {{-- UAT Form A items 6 and 23 (2026-11-30): Drought-prone beside the levels; it opens the Drought layer. --}}
                @if (in_array('drought', $layerKeys, true))
                    <a class="hmx-legend-item rd-hm-drought-chip" href="{{ route('heat-map.index', ['range' => 'drought']) }}" data-heat-map-drought-chip>
                        <span class="hmx-dot" aria-hidden="true"></span>{{ $t('layers.drought') }}
                    </a>
                @endif
            </div>
            {{-- Manuscript – Naicel (2026-10-08): one legend per map layer, shown with its layer. --}}
            @foreach ($layerKeys as $layerKey)
                <div class="hmx-legend" role="group" aria-label="{{ $t('layers.'.$layerKey) }}" data-heat-map-legend="{{ $layerKey }}" @if ($range !== $layerKey) hidden @endif>
                    <span class="hmx-legend-title">{{ $t('layers.'.$layerKey) }}</span>
                    @foreach ($ranges[$layerKey]['labels'] as $level => $levelLabel)
                        <span class="hmx-legend-item"><span class="hmx-dot" style="--hmx-color: {{ $colors[$level] }}"></span>{{ $levelLabel }}</span>
                    @endforeach
                    @if (! empty($ranges[$layerKey]['prone']))
                        <span class="hmx-legend-item" data-heat-map-prone-legend><span class="hmx-dot" style="--hmx-color: transparent; box-shadow: inset 0 0 0 3px #9a3412"></span>{{ $t('layers.drought_marked_legend') }}</span>
                    @endif
                </div>
            @endforeach
        </div>

        <aside class="hmx-panel" aria-live="polite" data-heat-map-panel>
            {{-- 2026-11 redesign: the panel's header. Outside the views, which heat-map.js redraws from the map data. --}}
            <div class="rd-hm-panel-head">
                <p class="rd-eyebrow">{{ $rd('overview') }}</p>
                <span class="rd-hm-areas">{{ $rd('areas', ['count' => count(\App\Support\LianBarangays::all())]) }}</span>
            </div>
            @foreach ($ranges as $key => $r)
                {{-- Before a click: the municipal summary for the range. --}}
                <section class="hmx-view" data-heat-map-view="{{ $key }}:summary" @if ($key !== $range) hidden @endif>
                    <h2 class="hmx-title">{{ $r['title'] }}</h2>
                    @if ($r['state'] === 'nodata')
                        <x-no-data :label="trans('farmer.home.no_data', [], $locale)" :note="trans('farmer.home.no_data_note', [], $locale)" />
                    @else
                        <div class="hmx-summary">
                        <ul class="hmx-counts">
                            @foreach ($r['count_lines'] as $line)
                                <li class="is-{{ $line['level'] }}"><span class="hmx-dot" style="--hmx-color: {{ $colors[$line['level']] }}"></span>{{ $line['text'] }}</li>
                            @endforeach
                        </ul>
                        @if (! empty($r['prone']))
                            <p class="hmx-text" data-heat-map-prone-list>{{ $t('layers.drought_marked_list', ['names' => collect($r['prone'])->map(fn ($n) => \App\Services\Risk\HeatMapPanel::displayName($n))->implode(', ')]) }}</p>
                        @endif
                        @if (in_array($key, ['week', '2weeks'], true))
                            @include('partials.forecast-prediction-note', ['updatedAt' => $r['updated_at'] ?? null, 'locale' => $locale])
                        @endif
                        @if ($ownBarangay && isset($r['barangays'][$ownBarangay]))
                            @php $own = $r['barangays'][$ownBarangay]; @endphp
                            <button type="button" class="hmx-own" data-heat-map-pick="{{ $ownBarangay }}">
                                <span class="hmx-own-label">{{ $t('your_barangay') }}</span>
                                <strong>{{ $own['name'] }}</strong>
                                <span class="hmx-badge is-{{ $own['level'] }}">{{ $own['label'] }}</span>
                            </button>
                        @endif
                        @if ($showNumbers && $r['outlook'] !== [])
                            <h3 class="hmx-sub">{{ $t('outlook_title') }}</h3>
                            <dl class="hmx-numbers" data-heat-map-outlook>
                                @foreach ($r['outlook'] as $label => $value)
                                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                                @endforeach
                            </dl>
                        @endif
                        <p class="hmx-hint">{{ $t('pick') }}</p>
                        <h3 class="hmx-sub">{{ $t('all_barangays') }}</h3>
                        </div>
                        <ul class="hmx-list">
                            @foreach (collect($r['barangays'])->sortBy(fn (array $b) => array_search($b['level'], ['severe', 'high', 'moderate', 'low', 'nodata'], true))->values() as $b)
                                <li><button type="button" class="hmx-row" data-heat-map-pick="{{ $b['barangay'] }}">
                                    <span class="hmx-dot" style="--hmx-color: {{ $colors[$b['level']] }}"></span>
                                    <span class="hmx-row-name">{{ $b['name'] }}</span>
                                    <span class="hmx-row-level">{{ $b['label'] }}</span>
                                </button></li>
                            @endforeach
                        </ul>
                        <x-updated-at :at="$r['updated_at']" :label="trans('farmer.home.updated', [], $locale)" :data-weather-fetched="($r['follows_fetch'] ?? false) ? 'barangays' : null" />
                        @if ($r['delayed'])
                            <p class="hmx-source" data-heat-map-delayed>{{ $t('delayed') }}</p>
                        @endif
                        <p class="hmx-source">{{ $r['source'] ?? $t('source') }}</p>{{-- Manuscript – Naicel: a layer names its own source --}}
                        @if ($key === 'flood' && isset($r['api_summary']['standing_crop_hectares']))<p class="hmx-source">{{ $t('standing_crops', ['ha' => number_format((float) $r['api_summary']['standing_crop_hectares'], 2)]) }}</p>@endif
                        @if ($key === 'flood')<p class="hmx-source">{{ $t('how_rated', ['note' => config('weather_risk.flood_layer.note_'.$locale, config('weather_risk.flood_layer.note'))]) }}</p>@endif
                    @endif
                </section>

            @endforeach
            <div data-heat-map-detail-container hidden></div>
        </aside>
    </div>
</x-app-layout>
