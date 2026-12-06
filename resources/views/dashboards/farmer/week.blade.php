{{-- 5. Weather outlook (2026-11 redesign, second design version): the next 7 days as day cards, then the latest planting
     advice for the farmer's area in the row the design gives its "best field-work window" (no such calculation exists;
     see docs/design/redesign-gaps.md D6). The same days are in the Rainy days pop-up. --}}
@php
    $week = $f['week'];
    $a = $f['advisory'];
    $weekLocale = $f['locale'] ?? app()->getLocale();
@endphp
<section class="fh-card fh-week rd-dash-week" aria-labelledby="fhWeekTitle" data-fh-week>
    <div class="rd-dash-section-head">
        <div>
            <p class="rd-eyebrow">{{ __('redesign.dashboard.outlook_eyebrow', [], $weekLocale) }}</p>
            <h2 id="fhWeekTitle" class="rd-dash-section-title">{{ __('redesign.dashboard.outlook_title', [], $weekLocale) }}</h2>
        </div>
    </div>
    @if ($week['state'] === 'ok')
        <ol class="fh-days" aria-label="{{ __('farmer.home.week.title') }}">
            @foreach ($week['days'] as $day)
                @php
                    $dayDate = ! empty($day['date'])
                        ? ($day['date'] instanceof \Carbon\CarbonInterface
                            ? $day['date']
                            : \Carbon\CarbonImmutable::parse($day['date'], \App\Services\Analytics\FarmerDashboardService::TIMEZONE))
                        : null;
                    $dayDateLabel = $dayDate?->locale($weekLocale)->translatedFormat('M j');
                @endphp
                <li @class(['fh-day', 'is-today' => $day['is_today']]) @if ($day['is_today']) aria-current="date" @endif>
                    <span class="fh-day-when"><span class="fh-day-name">{{ $day['label'] }}</span>@if ($dayDateLabel)<span class="fh-day-date">{{ $dayDateLabel }}</span>@endif</span>
                    <span class="fh-day-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => ($day['icon'] === 'rain' && ($day['rain_key'] ?? null) === 'none') ? 'sun' : $day['icon']])</span>
                    <span class="fh-day-words">{{ $day['condition'] }}</span>
                    @if (isset($day['temp_min'], $day['temp_max']))
                        <span class="fh-day-temp" data-fh-day-temp aria-label="{{ __('farmer.home.week.temp_range_label', ['min' => round($day['temp_min']), 'max' => round($day['temp_max'])], $weekLocale) }}">{{ __('farmer.home.week.temp_range', ['min' => round($day['temp_min']), 'max' => round($day['temp_max'])], $weekLocale) }}</span>
                    @endif
                    @if ($day['rain'])<span class="fh-day-rain">{{ $day['rain'] }}</span>@endif
                    @if (($day['rain_chance'] ?? null) !== null)
                        <span class="fh-day-chance" data-fh-day-chance>{{ __('farmer.home.week.rain_chance', ['percent' => (int) round($day['rain_chance'])], $weekLocale) }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
        {{-- UAT Form A item 1: the forecast-only note under the day cards. --}}
        @include('partials.forecast-prediction-note', ['updatedAt' => $f['weather']['updated_at'] ?? null, 'locale' => $weekLocale])
    @else
        <x-no-data :label="__('farmer.home.no_data')" :note="__('farmer.home.no_data_note')" />
    @endif

    {{-- UAT Form A item 7: the plain weekly summary ("Rain most days this week. Good for planting."). --}}
    @if (! empty($f['weekly']))
        <div class="rd-week-summary is-{{ $f['weekly']['tone'] }}" data-fh-weekly="{{ $f['weekly']['key'] }}">
            <span class="rd-week-summary-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => $f['weekly']['icon']])</span>
            <div>
                <p class="rd-eyebrow">{{ __('redesign.dashboard.week_summary', [], $weekLocale) }}</p>
                <p class="rd-week-summary-head">{{ $f['weekly']['headline'] }}</p>
                <p class="rd-week-summary-action">{{ $f['weekly']['action'] }}</p>
            </div>
        </div>
    @endif

    <div class="fh-advice rd-dash-advice" data-fh-advice>
        <span class="rd-dash-advice-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg></span>
        <div class="rd-dash-advice-text">
            <h3 class="fh-kicker">{{ __('farmer.home.advisory.title') }}</h3>
            @if ($a)
                <p class="fh-advice-title">{{ $a['title'] }}</p>
                <p class="fh-words">{{ $a['line'] }}</p>
            @else
                <p class="fh-words">{{ __('farmer.home.advisory.none') }}</p>
            @endif
        </div>
        <a class="fh-link rd-advice-see-all" href="{{ route('planting-advisories.index') }}">{{ __('farmer.home.advisory.see_all') }}</a>
    </div>
</section>
