<x-app-layout>
    @php
        $title = __('farmer.explore_results.title', [], $locale);
        $E = fn (string $key) => __('redesign.explore.'.$key, [], $locale);
        $farmWord = fn (int $n) => $n === 1 ? __('farmer.explore_results.farm_singular', [], $locale) : __('farmer.explore_results.farm_plural', [], $locale);
    @endphp
    <x-slot:title>{{ $title }}</x-slot:title>

    {{-- 2026-11 redesign: title block with the privacy chip, filter card, deep green result hero, figure cards, then
         planting months, varieties and past seasons. Same data and filters as before. --}}
    <div class="fad frec rd-ex" data-explore-results>
        <header class="rd-title rd-ex-title">
            <div>
                <p class="rd-eyebrow">{{ __('farmer.explore_results.kicker', [], $locale) }}</p>
                <h1>{{ $title }}</h1>
                <p class="rd-title-sub">{{ __('farmer.explore_results.intro', [], $locale) }}</p>
            </div>
            <span class="rd-ex-privacy">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                <span><strong>{{ $E('privacy_title') }}</strong><small>{{ $E('privacy_note') }}</small></span>
            </span>
        </header>

        <section class="rd-card rd-ex-filters" aria-label="{{ __('farmer.explore_results.filters_aria', [], $locale) }}">
            <div class="ic-seg rd-seg" role="group" aria-label="{{ __('farmer.explore_results.farm_type_aria', [], $locale) }}">
                @foreach (['Rainfed', 'Irrigated'] as $typeOption)
                    <a href="{{ route('farmer.explore-results.index', array_filter(['farm_type' => $typeOption, 'barangay' => $result['barangay'], 'season' => $result['season'], 'year' => $result['year'], 'variety_id' => $result['variety_id']])) }}"
                        @class(['ic-seg-btn', 'is-active' => $result['farm_type'] === $typeOption])
                        @if ($result['farm_type'] === $typeOption) aria-current="page" @endif>
                        @if ($typeOption === 'Rainfed')
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 13a4 4 0 1 0-1-7.87A6 6 0 1 0 6 13"/><path d="m8 17-1 2M12 17l-1 2M16 17l-1 2"/></svg>
                        @else
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21V10l9-6 9 6v11"/><path d="M7 21v-7h10v7"/></svg>
                        @endif
                        {{ __($typeOption, [], $locale) }}
                    </a>
                @endforeach
            </div>
            <form method="GET" action="{{ route('farmer.explore-results.index') }}" class="rd-ex-form">
                <input type="hidden" name="farm_type" value="{{ $result['farm_type'] }}">
                <div>
                    <label class="fad-label" for="expBarangay">{{ __('farmer.explore_results.barangay', [], $locale) }}</label>
                    <select id="expBarangay" name="barangay" class="fad-input" data-autosubmit>
                        <option value="">{{ __('farmer.explore_results.all_lian', [], $locale) }}</option>
                        @foreach ($options['barangays'] as $b)
                            <option value="{{ $b }}" @selected($result['barangay'] === $b)>{{ $b }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="fad-label" for="expSeason">{{ __('farmer.explore_results.season', [], $locale) }}</label>
                    <select id="expSeason" name="season" class="fad-input" data-autosubmit>
                        <option value="">{{ __('farmer.explore_results.all_seasons', [], $locale) }}</option>
                        <option value="Wet" @selected($result['season'] === 'Wet')>{{ \App\Support\RiceSeason::label('Wet', null, $locale) }}</option>
                        <option value="Dry" @selected($result['season'] === 'Dry')>{{ \App\Support\RiceSeason::label('Dry', null, $locale) }}</option>
                    </select>
                </div>
                <div>
                    <label class="fad-label" for="expYear">{{ __('farmer.explore_results.year', [], $locale) }}</label>
                    <select id="expYear" name="year" class="fad-input" data-autosubmit>
                        <option value="">{{ __('farmer.explore_results.all_years', [], $locale) }}</option>
                        @foreach ($options['years'] as $y)
                            <option value="{{ $y }}" @selected((int) $result['year'] === (int) $y)>{{ $result['season'] === 'Dry' ? $y.'–'.($y + 1) : $y }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="fad-label" for="expVariety">{{ __('farmer.explore_results.variety', [], $locale) }}</label>
                    <select id="expVariety" name="variety_id" class="fad-input" data-autosubmit>
                        <option value="">{{ __('farmer.explore_results.all_varieties', [], $locale) }}</option>
                        @foreach ($options['varieties'] as $v)
                            <option value="{{ $v->id }}" @selected((int) $result['variety_id'] === (int) $v->id)>{{ $v->displayName() }}</option>
                        @endforeach
                    </select>
                </div>
                <a class="rd-btn-text rd-ex-reset" href="{{ route('farmer.explore-results.index', ['reset' => 1]) }}">{{ $E('reset') }}</a>
            </form>
        </section>

        @php
            $est = $result['estimate'] ?? ['state' => 'none'];
            $baseYear = $result['year'] ?? ($currentYear ?? (int) date('Y'));
            $lastSeasonName = $result['season'] === 'Dry' ? 'Wet' : 'Dry';
            $lastSeasonYear = $result['season'] === 'Dry' ? $baseYear : $baseYear - 1;
        @endphp
        @if (! $result['sufficient'])
            <section class="rd-hero rd-ex-hero is-empty" data-explore-empty>
                <div class="rd-hero-main">
                    <span class="rd-ex-hero-icon" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/></svg></span>
                    <div>
                        <p class="rd-ex-hero-text">{{ $result['insight'] }}</p>
                        <div class="rd-ex-empty-actions">
                            <a class="rd-ex-empty-btn is-primary" href="{{ route('farmer.explore-results.index', array_filter(['farm_type' => $result['farm_type'], 'barangay' => $result['barangay'], 'season' => $lastSeasonName, 'year' => $lastSeasonYear, 'variety_id' => $result['variety_id']], fn ($v) => $v !== null)) }}" data-explore-last-season>{{ $E('show_last_season') }}</a>
                            <a class="rd-ex-empty-btn" href="{{ route('farmer.explore-results.index', array_merge(['farm_type' => $result['farm_type'], 'season' => '', 'year' => ''], array_filter(['barangay' => $result['barangay'], 'variety_id' => $result['variety_id']], fn ($v) => $v !== null))) }}" data-explore-all-years>{{ $E('show_all_years') }}</a>
                        </div>
                    </div>
                </div>
            </section>
        @else
            <section class="rd-hero rd-ex-hero">
                <div class="rd-hero-main">
                    <span class="rd-ex-hero-icon" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/></svg></span>
                    <div>
                        @if (! empty($est['badge']))<p class="rd-ex-badge"><span></span>{{ $est['badge'] }}</p>@endif
                        @if ($result['has_harvests'])
                            <p class="rd-ex-hero-label">{{ __('farmer.explore_results.actual_avg', [], $locale) }}</p>
                            <p class="rd-ex-big"><strong>{{ number_format((float) $result['avg_yield'], 2) }}</strong><span>t/ha</span></p>
                        @elseif (($est['state'] ?? 'none') === 'ok')
                            <p class="rd-ex-hero-label">{{ $E('estimate_label') }}</p>
                            <p class="rd-ex-big"><strong>{{ number_format((float) $est['t_ha'], 2) }}</strong><span>t/ha</span></p>
                            @if ($est['total_tons'] !== null)
                                <p class="rd-ex-based">{{ number_format((float) $est['total_tons'], 2) }} t {{ __('farmer.explore_results.total_unit', [], $locale) }} · {{ $est['disclaimer'] }}</p>
                            @else
                                <p class="rd-ex-based">{{ $est['disclaimer'] }}</p>
                            @endif
                        @elseif (! empty($est['none_note']))
                            <p class="rd-ex-hero-label">{{ $E('estimate_label') }}</p>
                            <p class="rd-ex-based">{{ $est['none_note'] }}</p>
                        @endif
                    </div>
                </div>
                <div class="rd-ex-hero-context" data-explore-insight>
                    <p class="rd-eyebrow">{{ $E('what_means') }}</p>
                    <p class="rd-ex-insight">{{ $result['insight'] }}</p>
                    <p class="rd-ex-based" data-explore-based-on>
                        {{ $result['based_on'] }}@if (! empty($result['few_farms_note'])) · {{ $result['few_farms_note'] }}@endif
                    </p>
                </div>
                @php
                    // 2026-11 Figma "Dashboard Redesign": how much to trust the result, from the number of approved farms
                    // (results need 3 farms; 3-4 = few, as the service's own "Few farms" note; 10 or more = good).
                    $exN = (int) $result['farm_count'];
                    $exLevel = $exN < 5 ? 'low' : ($exN < 10 ? 'moderate' : 'good');
                    $exWords = ['low' => ['Low data confidence', 'Mababa ang katiyakan'], 'moderate' => ['Moderate data confidence', 'Katamtaman ang katiyakan'], 'good' => ['Good data confidence', 'Mataas ang katiyakan']][$exLevel];
                @endphp
                <div class="rd-ex-confidence is-{{ $exLevel }}">
                    <span class="rd-ex-confidence-bar" aria-hidden="true"><i style="width: {{ ['low' => 25, 'moderate' => 60, 'good' => 100][$exLevel] }}%"></i></span>
                    <span>{{ $locale === 'fil' ? $exWords[1] : $exWords[0] }}</span>
                </div>
            </section>

            <div class="rd-ex-metrics">
                <div class="rd-ex-metric">
                    <span class="rd-ex-metric-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21V10l9-6 9 6v11"/><path d="M7 21v-7h10v7"/></svg></span>
                    <p class="rd-eyebrow">{{ __('farmer.explore_results.farms', [], $locale) }}</p>
                    <p class="rd-ex-metric-value">{{ number_format($result['farm_count']) }}</p>
                    <p class="rd-ex-metric-note">{{ $E('farms_note') }}</p>
                </div>
                <div class="rd-ex-metric">
                    <span class="rd-ex-metric-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 16v-5M12 16V7M17 16v-8"/></svg></span>
                    <p class="rd-eyebrow">{{ __('farmer.explore_results.total_area', [], $locale) }}</p>
                    <p class="rd-ex-metric-value">{{ $result['total_area'] !== null ? number_format((float) $result['total_area'], 2).' ha' : '—' }}</p>
                    <p class="rd-ex-metric-note">{{ $E('area_note') }}</p>
                </div>
                <div class="rd-ex-metric" data-explore-actual-card>
                    <span class="rd-ex-metric-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/></svg></span>
                    @if ($result['has_harvests'])
                        <p class="rd-eyebrow">{{ $E('actual_harvest_label') }}</p>
                        <p class="rd-ex-metric-value">{{ number_format((float) $result['avg_yield'], 2) }} <small>t/ha</small></p>
                        <p class="rd-ex-metric-note">{{ number_format((float) $result['min_yield'], 2) }}–{{ number_format((float) $result['max_yield'], 2) }} t/ha</p>
                        @if (($est['state'] ?? 'none') === 'ok')
                            <p class="rd-ex-metric-note">{{ __('farmer.explore_results.estimated_yield', [], $locale) }}: {{ number_format((float) $est['t_ha'], 2) }} t/ha</p>
                        @endif
                        @if ($result['diff_t_ha'] !== null)
                            @php
                                $sign = $result['diff_t_ha'] > 0 ? '+' : '';
                                $pctSign = ($result['diff_pct'] ?? 0) > 0 ? '+' : '';
                            @endphp
                            <p class="rd-ex-metric-note" data-explore-diff>
                                {{ __('farmer.explore_results.actual_vs_est', [], $locale) }} {{ $sign }}{{ number_format((float) $result['diff_t_ha'], 2) }} t/ha @if ($result['diff_pct'] !== null)({{ $pctSign }}{{ $result['diff_pct'] }}%)@endif
                            </p>
                        @endif
                    @else
                        <p class="rd-eyebrow">{{ $E('actual_harvest_label') }}</p>
                        <p class="rd-ex-metric-note fw-semibold">{{ $E('harvest_records_none') }}</p>
                        @if (($est['state'] ?? 'none') === 'ok' && ! empty($est['updated_at']))
                            <p class="rd-ex-metric-note"><x-updated-at :at="$est['updated_at']" :label="__('farmer.explore_results.updated', [], $locale)" /></p>
                        @endif
                    @endif
                </div>
            </div>

            <div class="rd-ex-lower">
                <section class="rd-card rd-card-pad" aria-labelledby="expMonthTitle">
                    <p class="rd-eyebrow">{{ $E('planting_eyebrow') }}</p>
                    <h2 id="expMonthTitle" class="rd-ex-h2">{{ __('farmer.explore_results.month_title', [], $locale) }}</h2>
                    @if (empty($result['common_months']))
                        <p class="rd-ex-none">{{ __('farmer.explore_results.no_planting_dates', [], $locale) }}</p>
                    @else
                        @php $maxFarms = max(1, collect($result['common_months'])->max('farms')); @endphp
                        <ul class="rd-ex-bars">
                            @foreach ($result['common_months'] as $m)
                                <li>
                                    <span class="rd-ex-bar" aria-hidden="true"><span style="width: {{ round($m['farms'] / $maxFarms * 100) }}%"></span></span>
                                    <span class="rd-ex-bar-text"><span class="rd-ex-bar-label">{{ $m['month'] }}</span><span class="rd-ex-bar-value">{{ $m['farms'] }} {{ $farmWord($m['farms']) }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
                <section class="rd-card rd-card-pad" aria-labelledby="expVarTitle">
                    <p class="rd-eyebrow">{{ $E('crop_eyebrow') }}</p>
                    <h2 id="expVarTitle" class="rd-ex-h2">{{ $result['has_harvests'] ? __('farmer.explore_results.top_varieties_title', [], $locale) : __('farmer.explore_results.planted_varieties_title', [], $locale) }}</h2>
                    @if (empty($result['top_varieties']))
                        <div class="rd-ex-empty">
                            <span class="rd-icon-tile" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22V12M12 15C7 15 4 12 4 7c5 0 8 3 8 8ZM12 12c0-5 3-8 8-8 0 5-3 8-8 8Z"/></svg></span>
                            <p>{{ __('farmer.explore_results.no_varieties', [], $locale) }}</p>
                            <a class="rd-ex-link" href="{{ route('rice-varieties.index') }}">{{ $E('learn_varieties') }}<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></a>
                        </div>
                    @else
                        <ul class="rd-ex-list">
                            @foreach ($result['top_varieties'] as $v)
                                <li>
                                    <span class="fw-semibold">{{ $v['name'] }}</span>
                                    <span>@if ($v['avg'] !== null){{ number_format($v['avg'], 2) }} t/ha · @endif{{ $v['farms'] }} {{ $farmWord($v['farms']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            @if (! empty($result['by_season']))
                <section class="rd-card rd-card-pad" aria-labelledby="expSeasonTitle">
                    <p class="rd-eyebrow">{{ $E('season_eyebrow') }}</p>
                    <h2 id="expSeasonTitle" class="rd-ex-h2">{{ __('farmer.explore_results.season_title', [], $locale) }}</h2>
                    <div style="height: 250px;"><canvas id="exploreSeasonChart"></canvas></div>
                    <script type="application/json" id="exploreSeasonData">@json($result['by_season'])</script>
                </section>
            @endif
        @endif

        {{-- All of Lian, whatever the filters above say: yield and production line graphs from the MAO planting summary. --}}
        @if (($lianProduction['state'] ?? '') === 'ok')
            @php
                $M = fn (string $key, array $replace = []) => __('mao.dashboard.charts.production.'.$key, $replace, $locale);
                $lianRows = array_map(fn (array $s): array => [
                    'short' => __('mao.dashboard.season_short.'.strtolower($s['season']), [], $locale).' '.($s['season'] === 'Dry' ? $s['year'].'–'.substr((string) ($s['year'] + 1), 2) : $s['year']),
                    'label' => \App\Support\RiceSeason::label($s['season'], $s['year'], $locale),
                    'tons' => $s['tons'],
                    'yield' => $s['tons'] !== null && (float) ($s['area'] ?? 0) > 0 ? round($s['tons'] / $s['area'], 2) : null,
                ], $lianProduction['seasons']);
                $lianGaps = array_column(array_filter($lianRows, fn (array $r): bool => $r['tons'] === null), 'label');
            @endphp
            {{-- One card, two graphs: side by side on a wide screen, one above the other on a phone. --}}
            <div class="rd-card rd-card-pad" data-lian-charts>
                <p class="rd-eyebrow">{{ $E('lian_eyebrow') }}</p>
                <div class="lian-pair">
            @foreach ([['yield', $E('lian_yield_title'), $E('lian_yield_sub'), $E('lian_yield_dataset')], ['tons', $M('title'), $M('sub', ['wet' => \App\Support\RiceSeason::months('Wet', $locale), 'dry' => \App\Support\RiceSeason::months('Dry', $locale)]), $M('dataset')]] as [$lianKey, $lianTitle, $lianSub, $lianDataset])
                <section class="lian-graph" aria-labelledby="lian-{{ $lianKey }}" data-lian-chart>
                    <h2 id="lian-{{ $lianKey }}" class="rd-ex-h2">{{ $lianTitle }}</h2>
                    <p class="small text-muted mb-2 lian-sub">{{ $lianSub }}</p>
                    <div style="height: 360px;"><canvas id="lian{{ ucfirst($lianKey) }}Chart" data-lian-series="{{ $lianKey }}" data-lian-label="{{ $lianDataset }}" data-chart-unit="{{ $lianKey === 'yield' ? 't/ha' : 'tons' }}" data-chart-type="historical"
                        data-chart-source="{{ $M('source') }}" data-chart-note="{{ $M('note') }}" role="img" aria-label="{{ $lianTitle }}"></canvas></div>
                </section>
            @endforeach
                </div>
                <p class="small text-muted mb-0 mt-3">{{ $M('note') }}@if ($lianGaps !== []) {{ $M('gaps', ['seasons' => implode(', ', $lianGaps)]) }}@endif</p>
            </div>
            <style>
                .lian-pair { display: grid; grid-template-columns: minmax(0, 1fr); gap: 32px; }
                .lian-graph { display: flex; flex-direction: column; min-width: 0; }
                @media (min-width: 992px) {
                    .lian-pair { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; }
                    .lian-graph + .lian-graph { padding-left: 28px; border-left: 1px solid #dfe5dc; }
                    .lian-graph .lian-sub { flex: 1 0 auto; }
                }
            </style>
            <script type="application/json" id="lianSeasonData">@json($lianRows)</script>
        @endif
    </div>

    <script @nonce>
        // Lian-wide line graphs: a season without a total stays a gap in the line, never zero.
        document.addEventListener('DOMContentLoaded', async () => {
            const data = document.getElementById('lianSeasonData');
            if (!data) return;
            try { await window.iClimateVisualsReady; } catch (e) { /* no chart library: the headings and notes stay */ }
            if (!window.Chart) return;
            const rows = JSON.parse(data.textContent || '[]');
            const font = { size: 14 };
            const narrow = window.matchMedia('(max-width: 640px)').matches;
            document.querySelectorAll('[data-lian-series]').forEach((canvas) => {
                const label = canvas.dataset.lianLabel;
                new window.Chart(canvas, {
                    type: 'line',
                    data: { labels: rows.map((r) => r.short), datasets: [{ label, data: rows.map((r) => r[canvas.dataset.lianSeries]), borderColor: '#2e6f40', backgroundColor: '#2e6f40', borderWidth: 2.5, pointRadius: 4, tension: 0, spanGaps: false }] },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            x: { title: { display: true, text: @json(__('mao.dashboard.charts.production.axis_x', [], $locale)), font }, ticks: { font, autoSkip: false, maxRotation: 90, minRotation: narrow ? 90 : 55 }, grid: { display: false } },
                            y: { beginAtZero: true, title: { display: true, text: label, font }, ticks: { font } },
                        },
                        plugins: {
                            legend: { position: 'bottom', labels: { font, boxWidth: 14 } },
                            tooltip: { callbacks: { title: (items) => rows[items[0]?.dataIndex]?.label || '' } },
                        },
                    },
                });
            });
        });

        document.addEventListener('DOMContentLoaded', async () => {
            const el = document.getElementById('exploreSeasonData');
            const canvas = document.getElementById('exploreSeasonChart');
            if (!el || !canvas) return;
            try { await window.iClimateVisualsReady; } catch (e) { /* no chart library: the heading stays */ }   // app.js loads Chart.js when the chart is near the screen
            if (!window.Chart) return;
            const rows = JSON.parse(el.textContent || '[]');
            const narrow = window.matchMedia('(max-width: 640px)').matches;   // phones: lying bars, so the season names stay readable
            if (narrow) canvas.parentElement.style.height = `${rows.length * 56 + 90}px`;
            new window.Chart(canvas, {
                type: 'bar',
                data: {
                    labels: rows.map(r => narrow ? r.label.split(/ (?=\d)/) : r.label),
                    datasets: [{
                        label: @json(__('farmer.charts.harvest_axis', [], $locale)),
                        data: rows.map(r => r.avg),
                        backgroundColor: '#2e6f40',
                        borderRadius: 6,
                        maxBarThickness: narrow ? 26 : 90,
                    }],
                },
                options: {
                    indexAxis: narrow ? 'y' : 'x',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 14, font: { size: 14 } } } },
                    scales: { [narrow ? 'x' : 'y']: { beginAtZero: true, ticks: { font: { size: 14 } } }, [narrow ? 'y' : 'x']: { ticks: { font: { size: 14 } }, grid: { display: false } } },
                },
            });
        });
    </script>
</x-app-layout>
