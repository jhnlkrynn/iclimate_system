{{-- 2. Weather today: icon, words and °C; rain and wind in words (never millimetres). The saved reading with its time.
     2026-11-22: the whole card is a button that opens the "weather" section of the summary panel
     (dashboards/farmer.blade.php). 2026-11 redesign: the "Weather now" card of the hero row (time top right, big
     temperature, a row of facts underneath). --}}
@php
    $w = $f['weather'];
    $wTime = ($w['state'] === 'ok' && ! empty($w['updated_at']))
        ? ($w['updated_at'] instanceof \DateTimeInterface
            ? \Illuminate\Support\Carbon::instance($w['updated_at'])
            : rescue(fn () => \Illuminate\Support\Carbon::parse($w['updated_at']), null, false))
        : null;
    $isWeatherOver6h = $wTime ? $wTime->diffInHours(now('Asia/Manila')) >= 6 : false;
    $hasStats = $w['state'] === 'ok' && (! empty($w['rain']) || ! empty($w['wind']) || is_numeric($w['rain_chance'] ?? null));
@endphp
<section @class(['fh-card', 'fh-card-opens' => $w['state'] === 'ok', 'rd-dash-weather']) aria-labelledby="fhWeatherTitle" data-fh-weather>
    <div class="rd-dash-card-head">
        <h2 id="fhWeatherTitle" class="fh-kicker">{{ __('farmer.home.weather.title') }}</h2>
        @if ($w['state'] === 'ok' && ! empty($w['updated_at']))
            <span @class(['rd-updated-chip', 'is-amber' => $isWeatherOver6h])>
                <x-updated-at :at="$w['updated_at']" :label="__('farmer.home.updated')" data-weather-fetched="current" />
            </span>
        @endif
    </div>
    @if ($w['state'] === 'ok')
        <div class="fh-weather-now rd-weather-now">
            <div class="rd-weather-main">
                <p class="fh-big">{{ number_format($w['temperature'], 0) }}°C</p>
                <p class="fh-words"><span class="fh-when">{{ __('farmer.home.weather.now') }}:</span> {{ $w['condition'] }}</p>
            </div>
            <span class="fh-weather-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => $w['icon']])</span>
        </div>
        @if ($hasStats)
            <ul class="fh-tags rd-weather-stats">
                @if (! empty($w['rain']))
                    <li>
                        <span class="rd-wstat-label">{{ __('redesign.dashboard.rain_today') }}</span>
                        <span class="rd-wstat-val">@include('dashboards.mao.icon', ['name' => 'rain']){{ $w['rain'] }}</span>
                    </li>
                @endif
                @if (is_numeric($w['rain_chance'] ?? null))
                    <li>
                        <span class="rd-wstat-label">{{ __('redesign.dashboard.rain_chance') }}</span>
                        <span class="rd-wstat-val">{{ number_format((float) $w['rain_chance'], 0) }}%</span>
                    </li>
                @endif
                @if (! empty($w['wind']))
                    <li>
                        <span class="rd-wstat-label">{{ __('redesign.dashboard.wind') }}</span>
                        <span class="rd-wstat-val">@include('dashboards.mao.icon', ['name' => 'wind']){{ $w['wind'] }}</span>
                    </li>
                @endif
            </ul>
        @endif
        <button type="button" class="fh-card-open" data-panel="weather" aria-haspopup="dialog" aria-controls="fhDrawer"><span class="mfd-sr-only">{{ __('farmer.kpis.detail.open', ['card' => __('farmer.home.weather.title')]) }}</span></button>
    @else
        <x-no-data :label="__('farmer.home.no_data')" :note="__('farmer.home.no_data_note')" />
    @endif
</section>
