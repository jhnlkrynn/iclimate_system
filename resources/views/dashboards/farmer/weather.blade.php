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
    @if ($w['state'] === 'ok' && ! empty($w['updated_at']))
        <x-stale-weather :at="$w['updated_at']" class="rd-stale-weather" />
    @endif
    @if ($w['state'] === 'ok')
        {{-- 2026-11 Figma "Dashboard Redesign": icon tile, temperature with "Feels", the condition, then one row of
             rain chance / wind / humidity (numbers from the stored reading; words when a number is missing). --}}
        <div class="fh-weather-now rd-weather-now rd-wnow">
            <span class="fh-weather-icon rd-wnow-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => $w['icon']])</span>
            <div class="rd-weather-main">
                <p class="fh-big">{{ number_format($w['temperature'], 0) }}°C @if (is_numeric($w['feels_like'] ?? null))<small class="rd-wnow-feels">{{ app()->getLocale() === 'fil' ? 'Pakiramdam' : 'Feels' }} {{ number_format((float) $w['feels_like'], 0) }}°</small>@endif</p>
                <p class="fh-words"><span class="visually-hidden">{{ __('farmer.home.weather.now') }}:</span>{{ $w['condition'] }}</p>
            </div>
        </div>
        @if ($w['state'] === 'ok')
            <ul class="fh-tags rd-weather-stats rd-wnow-stats">
                <li>@include('dashboards.mao.icon', ['name' => 'rain'])<span>
                    @if (is_numeric($w['rain_chance'] ?? null))
                        <b>{{ number_format((float) $w['rain_chance'], 0) }}%</b> {{ app()->getLocale() === 'fil' ? 'ulan' : 'rain' }}
                    @else
                        {{ $w['rain'] ?? '—' }}
                    @endif
                </span></li>
                <li>@include('dashboards.mao.icon', ['name' => 'wind'])<span>
                    @if (is_numeric($w['wind_kmh'] ?? null))
                        <b>{{ number_format((float) $w['wind_kmh'], 0) }}</b> km/h
                    @else
                        {{ $w['wind'] ?? '—' }}
                    @endif
                </span></li>
                @if (is_numeric($w['humidity'] ?? null))
                    <li>@include('dashboards.mao.icon', ['name' => 'humidity'])<span><b>{{ number_format((float) $w['humidity'], 0) }}%</b> {{ app()->getLocale() === 'fil' ? 'halumigmig' : 'humidity' }}</span></li>
                @endif
            </ul>
        @endif
        <button type="button" class="fh-card-open" data-panel="weather" aria-haspopup="dialog" aria-controls="fhDrawer"><span class="mfd-sr-only">{{ __('farmer.kpis.detail.open', ['card' => __('farmer.home.weather.title')]) }}</span></button>
    @else
        <x-no-data :label="__('farmer.home.no_data')" :note="__('farmer.home.no_data_note')" />
    @endif
</section>
