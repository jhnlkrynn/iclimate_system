<x-app-layout>
    <x-slot:title>{{ __('weather_analysis.title') }}</x-slot:title>
    @vite('resources/css/pages/weather-predictions.css')
    <style @nonce>
        .wa-stat-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        @media (max-width: 767.98px) { .wa-stat-grid { grid-template-columns: 1fr; } }
        .wa-stat-tile { background: var(--sage-50); border-radius: 12px; padding: 16px; box-shadow: none; }
        .wa-stat-label { font-size: 13px; font-weight: 500; color: var(--sage-600); margin-bottom: 4px; }
        .wa-stat-big { font-size: 28px; font-weight: 600; line-height: 1.15; color: var(--sage-900); }
        .wa-stat-pair { font-size: 18px; font-weight: 600; line-height: 1.25; color: var(--sage-900); }
        .wa-stat-muted { font-size: 13px; color: var(--sage-500); margin-top: 4px; }
        .wa-rain-bars { display: grid; gap: 4px; margin-top: 10px; }
        .wa-rain-bar-track { height: 6px; border-radius: 999px; background: var(--sage-100); overflow: hidden; }
        .wa-rain-bar-fill { display: block; height: 100%; border-radius: 999px; }
        .wa-rain-bar-fill.is-current { background: var(--sage-700); }
        .wa-rain-bar-fill.is-usual { background: var(--sage-200); }
        .wa-dots-row { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 4px; margin-top: 10px; text-align: center; }
        .wa-dot-col { display: flex; flex-direction: column; align-items: center; gap: 3px; }
        .wa-dot { width: 10px; height: 10px; border-radius: 50%; background: var(--sage-200); }
        .wa-dot.is-filled { background: var(--sage-700); }
        .wa-dot-lbl { font-size: 10px; font-weight: 600; color: var(--sage-500); line-height: 1; }
        .wa-season-band { background: var(--sage-50); border-radius: 12px; padding: 12px 16px; font-size: 15px; color: var(--sage-800); }
    </style>
    @php
        $L = fn (string $key, array $replace = []) => __('weather_analysis.'.$key, $replace);
        $fmt = fn ($v, int $d = 1, string $unit = '') => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, $d), '0'), '.').$unit;
        $monthNames = $L('month_names');
        $shortMonths = array_slice($L('month_short'), 1, 12);
        $sage700 = config('palette.sage.700', '#2d6a4f');
        $sageMuted = '#6b7f74';
        $yearBtnLabel = match ($yearMode) {
            'latest_full' => $L('range_latest_full', ['year' => $focusYear]),
            'so_far' => $L('range_so_far', ['year' => $focusYear]),
            default => $L('range_this_year'),
        };
        $yearSeriesLabel = $range === 'last_3_years' ? $L('series_last_3_years') : match ($yearMode) {
            'latest_full' => $L('series_latest_full', ['year' => $focusYear]),
            'so_far' => $L('series_so_far', ['year' => $focusYear]),
            default => $L('series_this_year', ['year' => $focusYear]),
        };
        $yearCardTitle = $range === 'last_3_years' ? $L('series_last_3_years') : match ($yearMode) {
            'latest_full' => $L('card_title_year', ['year' => $focusYear]),
            'so_far' => $L('card_title_so_far', ['year' => $focusYear]),
            default => $L('card_title_this_year'),
        };
    @endphp

    @php $rdMao = auth()->user()?->role === \App\Models\User::ROLE_MAO; @endphp
    @unless ($isFarmer)
    <div class="mfd itd itp">
        @if ($rdMao)
            {{-- 2026-11 Figma "Dashboard Redesign": the Forecast module hero (chips + "Now in Lian"). --}}
            @include('partials.staff.forecast-hero', ['title' => __('redesign.staff.weather.title'), 'lede' => __('redesign.staff.weather.lede')])
        @else
        <x-shared.page-header :kicker="$L('kicker')" :title="$L('title')" :lede="$L('intro')" />
        @endif
    @endunless
    <div class="fad wpx" data-weather-analysis>
        @include('partials.manuscript-tabs', ['group' => 'analysis', 'label' => 'Predictions and analysis'])
        @if ($isFarmer)
            <header class="fad-hero">
                <div class="fad-hero-text">
                    <span class="fad-kicker">{{ $L('kicker') }}</span>
                    <h1>{{ $L('title') }}</h1>
                    <p>{{ $L('intro') }}</p>
                </div>
            </header>
        @endif

        <div @class(['d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3', 'rd-wa-range' => $rdMao])>
            @if ($rdMao)
                {{-- 2026-11 Figma "Dashboard Redesign": the range toggle sits in a "Historical climate record" panel. --}}
                <div class="rd-wa-range-text">
                    <p class="rd-sh-eyebrow">{{ __('redesign.staff.weather.record') }}</p>
                    <strong>{{ $range === 'this_year' ? __('redesign.staff.weather.compared', ['period' => $yearSeriesLabel]) : ($range === 'last_3_years' ? $L('range_last_3_years') : $L('range_all_years')) }}</strong>
                </div>
            @endif
            <div @class(['btn-group btn-group-sm', 'rd-seg rd-seg-solid' => $rdMao]) role="group" aria-label="{{ $L('filters') }}" data-wa-range-toggle>
                @foreach (['this_year' => $yearBtnLabel, 'last_3_years' => $L('range_last_3_years'), 'all_years' => $L('range_all_years')] as $rKey => $rText)
                    <a href="{{ route('analysis.weather', array_filter(['range' => $rKey, 'season' => $filters['season'], 'month' => $filters['month']])) }}"
                       @class(['btn', 'btn-success' => $range === $rKey, 'btn-outline-secondary' => $range !== $rKey])
                       @if ($range === $rKey) aria-current="page" @endif>{{ $rText }}</a>
                @endforeach
            </div>
        </div>

        @if ($range === 'all_years')
            <form class="fad-card mb-3" method="GET" action="{{ route('analysis.weather') }}" data-weather-analysis-filters>
                <input type="hidden" name="range" value="all_years">
                <div class="row g-2 align-items-end">
                    <div class="col-sm-4">
                        <label class="form-label fw-semibold" for="waYear">{{ $L('year') }}</label>
                        <select class="form-select" id="waYear" name="year">
                            <option value="">{{ $L('all_years', ['from' => $fromYear, 'to' => $toYear]) }}</option>
                            @foreach ($years as $y)<option value="{{ $y }}" @selected($filters['year'] === $y)>{{ $y }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label fw-semibold" for="waSeason">{{ $L('season') }}</label>
                        <select class="form-select" id="waSeason" name="season">
                            <option value="">{{ $L('all') }}</option>
                            <option value="Wet" @selected($filters['season'] === 'Wet')>{{ $L('wet') }}</option>
                            <option value="Dry" @selected($filters['season'] === 'Dry')>{{ $L('dry') }}</option>
                        </select>
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label fw-semibold" for="waMonth">{{ $L('month') }}</label>
                        <select class="form-select" id="waMonth" name="month">
                            <option value="">{{ $L('all') }}</option>
                            @foreach (range(1, 12) as $m)<option value="{{ $m }}" @selected($filters['month'] === $m)>{{ $monthNames[$m] }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-1 d-grid"><button class="btn btn-primary" type="submit">{{ $L('apply') }}</button></div>
                </div>
            </form>
        @endif

        {{-- data-live-region: new weather or climate records redraw the figures and charts while open (live-page.js). --}}
        <div data-live-region="weather-analysis" data-live-areas="weather,climate,rice">
        @if ($count === 0)
            <div class="fad-card"><p class="mb-0">{{ $L('no_data') }}</p></div>
        @else
            <div class="row g-3">
                @foreach ([
                    'rainfall' => ['waRainfallChart', 'bar', 'mm', 'rainfall', 'meaning_rainfall'],
                    'temperature' => ['waTemperatureChart', 'line', '°C', 'temperature', 'meaning_temperature'],
                    'humidity' => ['waHumidityChart', 'line', '%', 'humidity', 'meaning_humidity'],
                ] as $series => [$canvasId, $type, $unit, $titleKey, $meaningKey])
                    <div class="col-12 col-lg-6">
                        <section @class(['fad-card h-100', 'rd-wa-chart' => $rdMao]) aria-labelledby="{{ $canvasId }}Title">
                            @if ($rdMao)<p class="rd-sh-eyebrow">{{ __('redesign.staff.weather.'.['rainfall' => 'precipitation', 'temperature' => 'air_temperature', 'humidity' => 'moisture'][$series]) }}</p>@endif
                            <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 mb-1">
                                <h2 class="mb-0 fw-bold" id="{{ $canvasId }}Title" style="font-size: 22px; color: var(--sage-800);">
                                    {{ $L($titleKey) }} <span class="fw-normal text-muted" style="font-size: 16px;">· {{ $unit }}</span>
                                </h2>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" data-bs-toggle="collapse" data-bs-target="#{{ $canvasId }}Meaning" aria-expanded="false">{{ $L('meaning_link') }}</button>
                            </div>
                            <p class="small mb-2" style="color: var(--sage-700);" data-wa-summary="{{ $series }}">{{ $summaries[$series] }}</p>
                            <div class="collapse mb-2" id="{{ $canvasId }}Meaning">
                                <p class="small text-muted mb-0 p-2 rounded" style="background: var(--sage-50);">{{ $L($meaningKey) }}</p>
                            </div>
                            <div style="position: relative; height: 260px;">
                                <canvas id="{{ $canvasId }}" data-series="{{ $series }}" data-type="{{ $type }}" data-unit="{{ $unit }}" data-ic-info-bound="true" role="img" aria-label="{{ $L($titleKey) }}"></canvas>
                            </div>
                        </section>
                    </div>
                @endforeach

                @if ($rdMao)
                    @php
                        // 2026-11 Figma "Dashboard Redesign" notes card, worked out from the same monthly series as the
                        // charts above (Jan–Dec of the range shown). Shown only when 10 or more months have a value.
                        $rdRain = array_values($comparison['rainfall']['current'] ?? []);
                        $rdTemp = array_values($comparison['temperature']['current'] ?? []);
                        $rdName = fn (int $i) => $monthNames[$i % 12 + 1] ?? '';
                        $rdWet = null; $rdWarm = null;
                        if (count(array_filter($rdRain, fn ($v) => $v !== null)) >= 10) {
                            $rdTotal = array_sum(array_map('floatval', array_filter($rdRain, fn ($v) => $v !== null)));
                            foreach (range(0, 11) as $i) {
                                $sum = 0.0; foreach (range(0, 5) as $k) { $sum += (float) ($rdRain[($i + $k) % 12] ?? 0); }
                                if ($rdWet === null || $sum > $rdWet['sum']) { $rdWet = ['start' => $i, 'sum' => $sum]; }
                            }
                            $rdWet = $rdTotal > 0 ? $rdWet + ['pct' => (int) round($rdWet['sum'] / $rdTotal * 100)] : null;
                        }
                        if (count(array_filter($rdTemp, fn ($v) => $v !== null)) >= 10) {
                            foreach (range(0, 11) as $i) {
                                $a = $rdTemp[$i] ?? null; $b = $rdTemp[($i + 1) % 12] ?? null;
                                if ($a === null || $b === null) { continue; }
                                $avg = ((float) $a + (float) $b) / 2;
                                if ($rdWarm === null || $avg > $rdWarm['avg']) { $rdWarm = ['start' => $i, 'avg' => $avg]; }
                            }
                        }
                    @endphp
                    <div class="col-12 col-lg-6">
                        <section class="fad-card h-100 rd-wa-notes" aria-label="{{ __('redesign.staff.weather.record') }}" data-wa-notes>
                            @if ($rdWet)
                                <div>@include('dashboards.mao.icon', ['name' => 'rain'])<span><small>{{ __('redesign.staff.weather.wettest') }}</small><strong>{{ $rdName($rdWet['start']) }}–{{ $rdName($rdWet['start'] + 5) }}</strong><p>{{ __('redesign.staff.weather.wettest_text', ['pct' => $rdWet['pct']]) }}</p></span></div>
                            @endif
                            @if ($rdWarm)
                                <div>@include('dashboards.mao.icon', ['name' => 'sun'])<span><small>{{ __('redesign.staff.weather.warmest') }}</small><strong>{{ $rdName($rdWarm['start']) }}–{{ $rdName($rdWarm['start'] + 1) }}</strong><p>{{ __('redesign.staff.weather.warmest_text', ['value' => number_format($rdWarm['avg'], 1)]) }}</p></span></div>
                            @endif
                            <div>@include('dashboards.mao.icon', ['name' => 'sprout'])<span><small>{{ __('redesign.staff.weather.planning') }}</small><strong>{{ __('redesign.staff.weather.planning_title') }}</strong><p>{{ __('redesign.staff.weather.planning_text') }}</p></span></div>
                        </section>
                    </div>
                @endif

                @if ($isFarmer)
                    <div class="col-12 col-lg-6">
                        <section class="fad-card h-100 d-flex flex-column" aria-labelledby="waYearSummaryTitle" data-wa-year-summary>
                            <h2 class="mb-3 fw-bold" id="waYearSummaryTitle" style="font-size: 22px; color: var(--sage-800);">{{ $yearCardTitle }}</h2>
                            <div class="wa-stat-grid">
                                <div class="wa-stat-tile">
                                    <div class="wa-stat-label">{{ $L('tile_total_rain') }}</div>
                                    <div class="wa-stat-big">{{ $yearSummary['total_rain'] !== null ? number_format($yearSummary['total_rain']).' mm' : '—' }}</div>
                                    @if ($yearSummary['usual_rain'] !== null)
                                        @php
                                            $diffPct = $yearSummary['rain_diff_pct'];
                                            $pctKey = $diffPct === null || abs($diffPct) < 2 ? 'tile_rain_vs_usual_same' : ($diffPct > 0 ? 'tile_rain_vs_usual_more' : 'tile_rain_vs_usual_less');
                                        @endphp
                                        <div class="wa-stat-muted">{{ $L($pctKey, ['usual' => number_format($yearSummary['usual_rain']), 'pct' => abs((int) $diffPct)]) }}</div>
                                        <div class="wa-rain-bars" aria-hidden="true">
                                            <div class="wa-rain-bar-track"><span class="wa-rain-bar-fill is-current" style="width: {{ $yearSummary['rain_bar_pct'] }}%;"></span></div>
                                            <div class="wa-rain-bar-track"><span class="wa-rain-bar-fill is-usual" style="width: {{ $yearSummary['usual_bar_pct'] }}%;"></span></div>
                                        </div>
                                    @endif
                                </div>

                                <div class="wa-stat-tile">
                                    <div class="wa-stat-label">{{ $L('tile_rainiest_driest') }}</div>
                                    <div class="wa-stat-pair">{{ ($yearSummary['rainiest_month'] ?? '—').' / '.($yearSummary['driest_month'] ?? '—') }}</div>
                                    <div class="wa-stat-muted">{{ $fmt($yearSummary['rainiest_mm'], 1, ' mm').' · '.$fmt($yearSummary['driest_mm'], 1, ' mm') }}</div>
                                </div>

                                <div class="wa-stat-tile">
                                    <div class="wa-stat-label">{{ $L('tile_hottest_coolest') }}</div>
                                    <div class="wa-stat-pair">{{ ($yearSummary['hottest_month'] ?? '—').' / '.($yearSummary['coolest_month'] ?? '—') }}</div>
                                    <div class="wa-stat-muted">{{ $fmt($yearSummary['hottest_c'], 1, ' °C').' · '.$fmt($yearSummary['coolest_c'], 1, ' °C') }}</div>
                                </div>

                                <div class="wa-stat-tile">
                                    <div class="wa-stat-label">{{ $L('tile_rainy_months') }}</div>
                                    <div class="wa-stat-pair">{{ $L('of_12', ['count' => $yearSummary['rainy_months_count']]) }}</div>
                                    <div class="wa-dots-row" aria-hidden="true">
                                        @foreach ($L('month_initials') as $mIdx => $mInit)
                                            <span class="wa-dot-col">
                                                <span @class(['wa-dot', 'is-filled' => $yearSummary['rainy_mask'][$mIdx] ?? false])></span>
                                                <span class="wa-dot-lbl">{{ $mInit }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <p class="wa-season-band mt-3 mb-0" data-wa-wet-note>{{ $yearSummary['wet_season_note'] }}</p>
                        </section>
                    </div>
                @endif
            </div>

            <section @class(['fad-card mt-3', 'rd-wa-table' => $rdMao]) aria-labelledby="waCompareTitle" data-season-comparison>
                @if ($rdMao)<p class="rd-sh-eyebrow">{{ __('redesign.staff.weather.season_comparison') }}</p>@endif
                <h2 class="h5 fw-bold" id="waCompareTitle">{{ $L('compare_title') }}</h2>
                <p class="small text-muted">{{ $L('compare_note') }}</p>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th></th><th>{{ $L('months') }}</th><th>{{ $L('rainfall') }} ({{ $L('per_month') }})</th><th>{{ $L('temperature') }}</th><th>{{ $L('humidity') }}</th></tr></thead>
                        <tbody>
                            @foreach ($seasons as $season => $s)
                                <tr><th>{{ $L(strtolower($season)) }}</th><td>{{ $s['months'] }}</td><td>{{ $fmt($s['rainfall'], 1, ' mm') }}</td><td>{{ $fmt($s['temperature'], 1, ' °C') }}</td><td>{{ $fmt($s['humidity'], 1, '%') }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section @class(['fad-card mt-3', 'rd-wa-table' => $rdMao]) aria-labelledby="waYearlyTitle">
                @if ($rdMao)<p class="rd-sh-eyebrow">{{ __('redesign.staff.weather.annual') }}</p>@endif
                <h2 class="h5 fw-bold" id="waYearlyTitle">{{ $L('yearly_title') }}</h2>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ $L('year') }}</th><th>{{ $L('months') }}</th><th>{{ $L('rain_total') }}</th><th>{{ $L('avg_temp') }}</th><th>{{ $L('avg_humidity') }}</th></tr></thead>
                        <tbody>
                            @foreach ($yearly as $y)<tr><td>{{ $y['year'] }}</td><td>{{ $y['months'] }}</td><td>{{ $fmt($y['rain_total'], 1, ' mm') }}</td><td>{{ $fmt($y['temperature'], 1, ' °C') }}</td><td>{{ $fmt($y['humidity'], 1, '%') }}</td></tr>@endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="mt-3 d-flex flex-wrap justify-content-between gap-2 small text-muted">
                <span data-months-shown>{{ trans_choice('weather_analysis.months_shown', $count, ['count' => $count]) }}</span>
                <span data-analysis-source>{{ $L('source', ['source' => $source]) }}</span>
            </div>
            @php
                $chartPayload = [
                    'range' => $range,
                    'focusYear' => $focusYear,
                    'shortMonths' => $shortMonths,
                    'comparison' => $comparison,
                    'timeline' => $chart,
                    'labels' => [
                        'current' => $yearSeriesLabel,
                        'usual' => $L('series_usual'),
                        'usualShort' => $L('usual_short'),
                    ],
                ];
            @endphp
            <script type="application/json" data-weather-analysis-chart>@json($chartPayload)</script>
        @endif
        </div>
    </div>
    @unless ($isFarmer)
    </div>
    @endunless

    <script @nonce>
        const drawWeatherAnalysisCharts = (charts) => {
            charts.splice(0).forEach((chart) => chart.destroy());
            const payload = JSON.parse(document.querySelector('[data-weather-analysis-chart]')?.textContent || '{}');
            const isAllYears = payload.range === 'all_years';
            const sage700 = @json($sage700);
            const sageMuted = @json($sageMuted);

            const yAxisLabels = {
                rainfall: @json($L('axis.rainfall')),
                temperature: @json($L('axis.temperature')),
                humidity: @json($L('axis.humidity')),
            };

            document.querySelectorAll('[data-weather-analysis] canvas[data-series]').forEach((canvas) => {
                const series = canvas.dataset.series;
                const type = canvas.dataset.type;
                const unit = canvas.dataset.unit;
                const yTitle = { display: true, text: yAxisLabels[series] || unit, color: '#4a5c52', font: { size: 11, weight: '600' } };

                if (isAllYears) {
                    const timeline = payload.timeline || {};
                    charts.push(new window.Chart(canvas, {
                        type,
                        data: {
                            labels: timeline.labels || [],
                            datasets: [{
                                label: canvas.getAttribute('aria-label'),
                                data: timeline[series] || [],
                                backgroundColor: sage700 + '99',
                                borderColor: sage700,
                                borderWidth: 2,
                                pointRadius: 2,
                                spanGaps: true,
                                tension: .25,
                            }],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: true, position: 'bottom', align: 'center', labels: { usePointStyle: true, boxWidth: 16, boxHeight: 10 } } },
                            scales: {
                                x: {
                                    title: { display: true, text: @json($L('axis.month_year')), color: '#4a5c52', font: { size: 11, weight: '600' } },
                                    ticks: { maxTicksLimit: 12, autoSkip: true, maxRotation: 0 },
                                },
                                y: { title: yTitle },
                            },
                        },
                    }));
                    return;
                }

                const comp = payload.comparison?.[series] || { current: [], usual: [] };
                const currentDataset = type === 'bar'
                    ? { label: payload.labels.current, type: 'bar', data: comp.current, backgroundColor: sage700, borderColor: sage700, borderRadius: 3, order: 2 }
                    : { label: payload.labels.current, type: 'line', data: comp.current, borderColor: sage700, backgroundColor: sage700, borderWidth: 2.5, pointRadius: 3, spanGaps: true, tension: .25, order: 2 };

                const usualDataset = {
                    label: payload.labels.usual,
                    type: 'line',
                    data: comp.usual,
                    borderColor: sageMuted,
                    backgroundColor: sageMuted,
                    borderWidth: 2,
                    borderDash: [5, 5],
                    pointRadius: 0,
                    spanGaps: true,
                    tension: .25,
                    order: 1,
                };

                charts.push(new window.Chart(canvas, {
                    type: type === 'bar' ? 'bar' : 'line',
                    data: {
                        labels: payload.shortMonths || [],
                        datasets: [currentDataset, usualDataset],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: {
                                display: true,
                                position: 'bottom',
                                align: 'center',
                                labels: {
                                    usePointStyle: true,
                                    boxWidth: 20,
                                    boxHeight: 10,
                                    generateLabels: (chart) => [
                                        {
                                            text: payload.labels.current,
                                            fillStyle: sage700,
                                            strokeStyle: sage700,
                                            lineWidth: type === 'bar' ? 0 : 2.5,
                                            lineDash: [],
                                            pointStyle: type === 'bar' ? 'rect' : 'line',
                                            hidden: !chart.isDatasetVisible(0),
                                            datasetIndex: 0,
                                        },
                                        {
                                            text: payload.labels.usual,
                                            fillStyle: 'transparent',
                                            strokeStyle: sageMuted,
                                            lineWidth: 2,
                                            lineDash: [5, 3],
                                            pointStyle: 'line',
                                            hidden: !chart.isDatasetVisible(1),
                                            datasetIndex: 1,
                                        },
                                    ],
                                },
                            },
                            tooltip: {
                                callbacks: {
                                    title: (items) => items[0] ? `${items[0].label} ${payload.focusYear}` : '',
                                    label: (ctx) => {
                                        if (ctx.datasetIndex !== 0) return null;
                                        const cur = ctx.parsed.y;
                                        const usu = comp.usual?.[ctx.dataIndex];
                                        const uStr = unit === '°C' ? ' °C' : (unit === '%' ? '%' : ` ${unit}`);
                                        const curTxt = cur === null ? '—' : `${cur}${uStr}`;
                                        const usuTxt = usu === null || usu === undefined ? '' : ` (${payload.labels.usualShort} ${usu}${uStr})`;
                                        return `${ctx.label} ${payload.focusYear}: ${curTxt}${usuTxt}`;
                                    },
                                },
                            },
                        },
                        scales: {
                            x: {
                                title: { display: true, text: @json($L('axis.month')), color: '#4a5c52', font: { size: 11, weight: '600' } },
                                ticks: { autoSkip: false, maxRotation: 0, minRotation: 0, font: { size: 10 } },
                            },
                            y: { title: yTitle },
                        },
                    },
                }));
            });
        };
        document.addEventListener('DOMContentLoaded', async () => {
            try { await window.iClimateVisualsReady; } catch (e) { return; }
            if (!window.Chart) return;
            const charts = [];
            drawWeatherAnalysisCharts(charts);
            document.querySelector('[data-weather-analysis]')?.addEventListener('iclimate:live-region-updated', () => drawWeatherAnalysisCharts(charts));
        });
    </script>
</x-app-layout>
