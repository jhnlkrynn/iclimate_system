{{-- 5. The next 7 days as weather icons (rain in words), and the latest planting advisory for the farmer's area. --}}
@php
    $week = $f['week'];
    $a = $f['advisory'];
@endphp
<section class="fh-card fh-week rd-dash-week" aria-labelledby="fhWeekTitle" data-fh-week>
    {{-- 2026-11 redesign: eyebrow + plain title, then the seven day cards in one row. --}}
    <div class="rd-dash-section-head">
        <p class="fh-kicker">{{ __('farmer.home.week.title') }}</p>
        <h2 id="fhWeekTitle" class="rd-dash-section-title">{{ __('redesign.dashboard.outlook_title') }}</h2>
    </div>
    @include('partials.forecast-prediction-note', ['updatedAt' => $f['weather']['updated_at'] ?? null, 'locale' => $f['locale'] ?? app()->getLocale()])
    @if ($week['state'] === 'ok')
        <ol class="fh-days">
            @foreach ($week['days'] as $day)
                @php
                    $dayDate = ! empty($day['date'])
                        ? ($day['date'] instanceof \Carbon\CarbonInterface
                            ? $day['date']
                            : \Carbon\CarbonImmutable::parse($day['date'], \App\Services\Analytics\FarmerDashboardService::TIMEZONE))
                        : null;
                    $dayDateLabel = $dayDate?->locale($f['locale'] ?? app()->getLocale())->translatedFormat('M j');
                @endphp
                <li @class(['fh-day', 'is-today' => $day['is_today']])>
                    <span class="fh-day-name">{{ $day['label'] }}</span>
                    @if ($dayDateLabel)<span class="fh-day-date">{{ $dayDateLabel }}</span>@endif
                    <span class="fh-day-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => $day['icon']])</span>
                    <span class="fh-day-words">{{ $day['condition'] }}</span>
                    @if ($day['rain'])<span class="fh-day-rain">{{ $day['rain'] }}</span>@endif
                </li>
            @endforeach
        </ol>
    @else
        <x-no-data :label="__('farmer.home.no_data')" :note="__('farmer.home.no_data_note')" />
    @endif

    <div class="fh-advice" data-fh-advice>
        <span class="rd-dash-advice-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg></span>
        <div class="rd-dash-advice-text">
            <h3 class="fh-kicker">{{ __('farmer.home.advisory.title') }}</h3>
            @if ($a)
                <p class="fh-advice-title">{{ $a['title'] }}</p>
                <p class="fh-words">{{ $a['line'] }}</p>
            @else
                <p class="fh-words">{{ __('farmer.home.advisory.none') }}</p>
            @endif
        </div>
        <a class="fh-link" href="{{ route('planting-advisories.index') }}">{{ __('farmer.home.advisory.see_all') }}</a>
    </div>
</section>
