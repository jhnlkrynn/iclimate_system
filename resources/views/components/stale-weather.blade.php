{{-- SQA 2026-12-05 (TC-WTH-007): a saved weather reading older than the refresh window
     (farmer_dashboard.weather.stale_after_minutes) is never shown as current: this line says when it is from. Nothing is
     shown for a fresh reading or when the time is unknown (the card then shows no "Updated" time either). --}}
@props(['at', 'locale' => null])
@php
    $staleTime = $at instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($at) : (filled($at) ? rescue(fn () => \Illuminate\Support\Carbon::parse($at), null, false) : null);
    $staleTime = $staleTime?->copy()->timezone('Asia/Manila');
    $staleLocale = $locale ?? app()->getLocale();
    $isStale = $staleTime !== null && $staleTime->diffInMinutes(now('Asia/Manila')) > (int) config('farmer_dashboard.weather.stale_after_minutes', 60);
@endphp
@if ($isStale)
    <span {{ $attributes->merge(['class' => 'ic-stale-weather', 'role' => 'status', 'data-weather-stale' => 'true']) }}>{{ __('farmer.home.weather_stale', [
        'time' => $staleTime->locale($staleLocale)->translatedFormat($staleTime->isSameDay(now('Asia/Manila')) ? 'g:i A' : 'M j, g:i A'),
    ], $staleLocale) }}</span>
@endif
