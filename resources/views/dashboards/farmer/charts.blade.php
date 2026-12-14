{{-- Farmer – Naicel (2026-10): two simple charts from saved data (FarmerHomeCharts), drawn by
     resources/js/farmer-home-charts.js with the Chart.js that app.js already loads. Plain words and big labels; with
     nothing to draw a card shows one short line instead of an empty chart. --}}
@php
    $charts = $f['charts'] ?? [];
    $harvest = $charts['harvest'] ?? ['state' => 'nodata'];
    $weather = $charts['weather'] ?? ['state' => 'nodata'];
    $harvestData = $harvest['state'] === 'ok' ? [
        'labels' => $harvest['labels'], 'mine' => $harvest['mine'], 'average' => $harvest['average'], 'has_average' => $harvest['has_average'],
        'text' => ['mine' => __('farmer.charts.harvest_mine'), 'average' => __('farmer.charts.harvest_barangay'), 'axis' => __('farmer.charts.harvest_axis')],
    ] : null;
    $weatherData = $weather['state'] === 'ok' ? [
        'labels' => $weather['labels'], 'temperature' => $weather['temperature'], 'rain' => $weather['rain'], 'has_rain' => $weather['has_rain'],
        'text' => ['temp' => __('farmer.charts.temp'), 'rain' => __('farmer.charts.rain_chance')],
    ] : null;
    // Farmer – Naicel (2026-10-08): the yield comparison (FarmerHomeKpis), shown only with at least two figures.
    $compare = $f['compare'] ?? ['state' => 'nodata'];
    $compareData = $compare['state'] === 'ok' ? [
        'keys' => $compare['keys'], 'labels' => $compare['labels'], 'values' => $compare['values'],
        'totals' => $compare['totals'] ?? [], 'deviations' => $compare['deviations'] ?? [], 'statuses' => $compare['statuses'] ?? [], 'benchmark' => $compare['benchmark'] ?? null,
        'text' => ['axis' => __('farmer.charts.harvest_axis')],
    ] : null;
    $compareWords = $compareData ? collect($compare['labels'])->map(fn ($label, $i) => $label.' '.number_format($compare['values'][$i], 2).' t/ha')->implode(', ') : '';
    // What the harvest chart shows, in words, for screen readers.
    $harvestWords = $harvestData ? collect($harvest['labels'])->map(fn ($label, $i) => $label.' '.number_format($harvest['mine'][$i], 2).' t/ha')->implode(', ') : '';
@endphp
@php
    // Dashboard redesign – Naicel (2026-10-09): two small analytics drawn without a chart library.
    // Rain this week: the chance of rain for the next 7 days, from the same saved forecast as the 14-day chart.
    $rainWeek = [];
    if ($weatherData && $weather['has_rain']) {
        foreach (array_slice($weather['labels'], 0, 7) as $i => $dayLabel) {
            if (($weather['rain'][$i] ?? null) !== null) {
                $rainWeek[] = ['label' => $dayLabel, 'chance' => (int) $weather['rain'][$i], 'today' => $i === 0];
            }
        }
    }
    // Crop progress: how much of the growing time has passed, from the "Days to harvest" figure.
    $cropTile = collect($f['kpis'] ?? [])->first(fn (array $tile): bool => $tile['key'] === 'crop' && ($tile['progress'] ?? null) !== null);
@endphp
<div class="fh-charts" data-fh-charts>
    {{-- 2026-11 redesign order: rain this week, my harvest per season, next 14 days, yield comparison, then crop progress. --}}
    @php
        // 2026-11-30 (owner asked for the Figma "Stable" chip). Rule: the average chance of rain of the last three days
        // against the first three days of the week. 15 points or more higher = "Getting wetter", 15 or more lower =
        // "Getting drier", otherwise "Stable".
        $rainTrend = null;
        if (count($rainWeek) >= 6) {
            $rwChances = array_column($rainWeek, 'chance');
            $rwShift = array_sum(array_slice($rwChances, -3)) / 3 - array_sum(array_slice($rwChances, 0, 3)) / 3;
            $rainTrend = $rwShift >= 15 ? 'wetter' : ($rwShift <= -15 ? 'drier' : 'stable');
        }
    @endphp
    @if (count($rainWeek) >= 3)
    <section class="fh-card" aria-labelledby="fhRainWeekTitle" data-fh-analytic="rain-week">
        <h2 id="fhRainWeekTitle" class="fh-kicker">{{ __('redesign.dashboard.ch_rain_title') }}</h2>
        <p class="fh-muted">{{ __('redesign.dashboard.ch_rain_sub', ['place' => $weather['location']]) }}</p>
        @if ($rainTrend)<span class="rd-ch-chip is-{{ $rainTrend }}" title="{{ __('redesign.dashboard.trend_help') }}">{{ __('redesign.dashboard.trend.'.$rainTrend) }}</span>@endif
        <div class="fh-pills-scroll" tabindex="0" role="group" aria-label="{{ __('farmer.kpis.rain_week.title') }}">
            <ol class="fh-pills" aria-label="{{ __('farmer.kpis.rain_week.title') }}">
                @foreach ($rainWeek as $day)
                    <li @class(['fh-pill', 'is-low' => $day['chance'] < 30, 'is-high' => $day['chance'] >= 70, 'is-today' => $day['today']])>
                        <span class="fh-pill-value">{{ $day['chance'] }}%</span>
                        <span class="fh-pill-track"><span class="fh-pill-fill" style="height: {{ max(8, $day['chance']) }}%"></span></span>
                        <span class="fh-pill-label">{{ $day['label'] }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
        <p class="fh-pill-legend"><span><i class="is-high"></i>{{ __('farmer.kpis.rain_week.high') }}</span><span><i class="is-mid"></i>{{ __('farmer.kpis.rain_week.mid') }}</span><span><i class="is-low"></i>{{ __('farmer.kpis.rain_week.low') }}</span></p>
    </section>
    @endif

    <section class="fh-card" aria-labelledby="fhHarvestChartTitle" data-fh-chart="harvest">
        <h2 id="fhHarvestChartTitle" class="fh-kicker">{{ __('redesign.dashboard.ch_harvest_title') }}</h2>
        <p class="fh-muted">{{ __('redesign.dashboard.ch_harvest_sub') }}</p>
        @unless ($harvestData)<span class="rd-ch-tag">{{ __('redesign.dashboard.ch_harvest_none') }}</span>@endunless
        @if ($harvestData)
            <div class="fh-chart-box">
                <canvas id="fhHarvestChart" data-chart-info-style="text" data-chart-info-label="{{ __('redesign.dashboard.learn_more') }}" role="img" aria-label="{{ __('farmer.charts.harvest_title') }}: {{ $harvestWords }}"></canvas>
            </div>
            <script type="application/json" data-fh-chart-data="harvest">@json($harvestData)</script>
        @else
            {{-- 2026-11 redesign: the empty chart visual, the line and a way to record a harvest (My Farm, Records). --}}
            <div class="rd-harvest-empty">
                <span class="rd-empty-chart" aria-hidden="true"><span style="height: 30%"></span><span style="height: 58%"></span><span style="height: 42%"></span><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg></span>
                <p class="rd-harvest-empty-title">{{ __('redesign.dashboard.harvest_empty_title') }}</p>
                <p class="fh-words fh-chart-none" data-fh-chart-none>{{ __('farmer.charts.harvest_none') }}</p>
                <a class="rd-btn-secondary" href="{{ route('farmer.my-farm') }}#harvests">{{ __('redesign.dashboard.record_harvest') }}</a>
            </div>
        @endif
    </section>

    <section class="fh-card" aria-labelledby="fhWeatherChartTitle" data-fh-chart="weather">
        <h2 id="fhWeatherChartTitle" class="fh-kicker">{{ __('redesign.dashboard.ch_weather_title') }}</h2>
        @if ($weatherData)
            <p class="fh-muted">{{ __('redesign.dashboard.ch_weather_sub', ['place' => $weather['location']]) }}</p>
            <div class="fh-chart-box">
                <canvas id="fhWeatherChart" data-chart-info-style="text" data-chart-info-label="{{ __('redesign.dashboard.learn_more') }}" role="img" aria-label="{{ __('farmer.charts.weather_title') }}: {{ __('farmer.charts.temp') }}, {{ __('farmer.charts.rain_chance') }}"></canvas>
            </div>
            <script type="application/json" data-fh-chart-data="weather">@json($weatherData)</script>
        @else
            <p class="fh-words fh-chart-none" data-fh-chart-none>{{ __('farmer.charts.weather_none') }}</p>
        @endif
    </section>

    {{-- 2026-11 redesign: the crop progress card pairs with Next 14 days when present so Yield comparison spans full width cleanly below. --}}
    @if ($cropTile)
    <section class="fh-card" aria-labelledby="fhCropProgressTitle" data-fh-analytic="crop-progress">
        <h2 id="fhCropProgressTitle" class="fh-kicker">{{ __('farmer.kpis.progress.title') }}</h2>
        <p class="fh-muted">{{ $cropTile['note'] }}</p>
        @include('partials.half-donut', ['segments' => [['value' => $cropTile['progress'], 'color' => 'var(--brand, var(--sage-700))', 'label' => __('farmer.kpis.progress.done')]], 'total' => 100,
            'big' => $cropTile['progress'].'%', 'small' => __('farmer.kpis.progress.center'),
            'label' => __('farmer.kpis.crop.progress', ['percent' => $cropTile['progress']])])
        <p class="fh-words fh-gauge-note">{{ $cropTile['label'] }}: {{ $cropTile['value'] }} {{ $cropTile['unit'] }}</p>
    </section>
    @endif

    {{-- The Yield comparison card is its own live slot (dashboards/farmer/harvest.blade.php): the timed refresh and the
         card's own check fill it in when the background estimate is saved. Without it, the comparison chart below. --}}
    @php($ycHtml = view('dashboards.farmer.harvest', ['f' => $f])->render())
    <div class="mfd-slot" data-slot="harvest" @if (trim($ycHtml) === '') hidden @endif>{!! $ycHtml !!}</div>
    @if (trim($ycHtml) === '' && $compareData)
    <section class="fh-card" aria-labelledby="fhCompareChartTitle" data-fh-chart="compare">
        <h2 id="fhCompareChartTitle" class="fh-kicker">{{ __('farmer.kpis.compare.title') }}</h2>
        <p class="fh-muted">{{ __('farmer.kpis.compare.sub') }}</p>
        <div class="fh-chart-box is-short">
            <canvas id="fhCompareChart" role="img" aria-label="{{ __('farmer.kpis.compare.title') }}: {{ $compareWords }}"></canvas>
        </div>
        <script type="application/json" data-fh-chart-data="compare">@json($compareData)</script>
        <div class="fh-words fh-compare-summary" aria-live="polite">
            @foreach ($compare['labels'] as $i => $label)
                <span>{{ $label }}: {{ number_format($compare['values'][$i], 2) }} t/ha
                    @if (($compare['totals'][$i] ?? null) !== null) · {{ __('farmer.kpis.compare.total', ['value' => number_format($compare['totals'][$i], 2)]) }} @endif
                    @if (($compare['statuses'][$i] ?? null) !== null && $compare['keys'][$i] !== 'historical') · {{ __('farmer.kpis.compare.'.($compare['statuses'][$i] ?? 'near')) }} · {{ __('farmer.kpis.compare.deviation', ['value' => number_format($compare['deviations'][$i], 1)]) }} @endif
                </span>
            @endforeach
        </div>
    </section>
    @endif
</div>
