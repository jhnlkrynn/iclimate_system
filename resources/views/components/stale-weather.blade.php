{{-- SQA 2026-12-05 (TC-WTH-007): a saved weather reading older than the refresh window
     (farmer_dashboard.weather.stale_after_minutes) is never shown as current: this line says when it is from. Nothing is
     shown for a fresh reading or when the time is unknown (the card then shows no "Updated" time either).
     2026-12-07 (TC-WTH-007, Heat Map): variant "banner" = the same rule as a clear "Data is out of date" warning at the
     top of a page; `message` is the lang key of its sentence (default farmer.home.weather_stale). --}}
@props(['at', 'locale' => null, 'variant' => 'line', 'message' => 'farmer.home.weather_stale'])
@php
    $staleTime = $at instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($at) : (filled($at) ? rescue(fn () => \Illuminate\Support\Carbon::parse($at), null, false) : null);
    $staleTime = $staleTime?->copy()->timezone('Asia/Manila');
    $staleLocale = $locale ?? app()->getLocale();
    $isStale = \App\Support\WeatherFreshness::isStale($staleTime);
    $staleText = $isStale ? __($message, [
        'time' => $staleTime->locale($staleLocale)->translatedFormat($staleTime->isSameDay(now('Asia/Manila')) ? 'g:i A' : 'M j, g:i A'),
    ], $staleLocale) : '';
@endphp
@if ($isStale && $variant === 'banner')
    <div {{ $attributes->merge(['class' => 'ic-stale-banner', 'role' => 'alert', 'data-weather-stale' => 'true', 'data-stale-banner' => 'true']) }}>
        <svg class="ic-stale-banner-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3 2 21h20L12 3Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M12 10v5M12 18v.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        <span><strong>{{ __('farmer.home.data_out_of_date', [], $staleLocale) }}.</strong> {{ $staleText }}</span>
    </div>
@elseif ($isStale)
    <span {{ $attributes->merge(['class' => 'ic-stale-weather', 'role' => 'status', 'data-weather-stale' => 'true']) }}>{{ $staleText }}</span>
@endif
