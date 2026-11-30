{{-- 2026-11 Figma "Dashboard Redesign": the Forecast module's hero (MAO), the same on its five tabs. Chips: the coverage
     and when the stored weather was fetched; right side: the stored current reading for Lian ("Now in Lian").
     Read only: FarmerDashboardWeatherService::current() returns the stored reading on a page request and never calls the
     provider (iclimate:refresh-weather-cache keeps it current). Nothing shows when there is no reading.
     Expects: $title, $lede; optional $scopeLabel. --}}
@php
    $rdNow = rescue(fn () => app(\App\Services\Weather\FarmerDashboardWeatherService::class)->current(), null, false);
    $rdCur = is_array($rdNow) && ($rdNow['success'] ?? false) ? ($rdNow['current'] ?? []) : [];
    $rdTemp = is_numeric($rdCur['temperature'] ?? null) ? (float) $rdCur['temperature'] : null;
    $rdFetched = is_array($rdNow) ? (data_get($rdNow, 'timestamps.server_fetched_at') ?? ($rdNow['fetched_at'] ?? null)) : null;
    $rdFetchedAt = $rdFetched ? rescue(fn () => \Carbon\CarbonImmutable::parse($rdFetched)->timezone('Asia/Manila'), null, false) : null;
    $rdSw = fn (string $key, array $r = []) => __('redesign.staff.'.$key, $r);
    $rdNowLine = collect([
        $rdCur['condition'] ?? null,
        is_numeric($rdCur['feels_like'] ?? null) ? $rdSw('feels_like', ['value' => round((float) $rdCur['feels_like'])]) : (is_numeric($rdCur['humidity'] ?? null) ? $rdSw('humidity', ['value' => round((float) $rdCur['humidity'])]) : null),
    ])->filter()->implode(' · ');
    $rdScope = $scopeLabel ?? $rdSw('all_barangays');
@endphp
<x-rd.staff-hero :kicker="$rdSw('forecast_kicker')" :title="$title" :lede="$lede">
    <x-slot:chips>
        <span class="rd-staff-chip">@include('dashboards.mao.icon', ['name' => 'map']){{ $rdScope }}</span>
        @if ($rdFetchedAt)
            <span class="rd-staff-chip">@include('dashboards.mao.icon', ['name' => 'weather']){{ $rdSw('updated_at', ['time' => $rdFetchedAt->locale(app()->getLocale())->translatedFormat('M j · g:i A')]) }}</span>
        @endif
    </x-slot:chips>
    <x-slot:aside>
        @if ($rdTemp !== null)
            <div class="rd-staff-now" data-staff-now>
                <span class="rd-staff-now-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => 'weather'])</span>
                <span>
                    <small>{{ $rdSw('now_in_lian') }}</small>
                    <strong>{{ round($rdTemp) }}°C</strong>
                    @if ($rdNowLine !== '')<span class="rd-staff-now-line">{{ $rdNowLine }}</span>@endif
                </span>
            </div>
        @endif
    </x-slot:aside>
</x-rd.staff-hero>
