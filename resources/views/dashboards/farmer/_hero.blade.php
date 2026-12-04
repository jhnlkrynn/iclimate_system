{{-- The "Planting outlook" hero (2026-11 redesign). Rendered by message.blade.php with today's advice ($withMessage) on
     an ordinary day, and by kpis.blade.php without it on a warning day (the red weather alert pop-up says it then), so
     the hero is always on the page. Its big number is the farmer's crop figure (days to harvest) or, without a
     planting, the days left in the season: the tile the KPI row then leaves out. --}}
@php
    $m = $f['message'];
    $mood = $m['tone'] === 'good' ? 'good' : (in_array($m['tone'], ['watch', 'danger'], true) ? 'bad' : 'info');
    $heroTile = collect($f['kpis'] ?? [])->first(fn (array $t): bool => in_array($t['key'], ['crop', 'season'], true));
    $heroLocale = $f['locale'] ?? app()->getLocale();
    $hasWindow = $heroTile && is_numeric($heroTile['value'] ?? null);
    $windowDays = $hasWindow ? (int) $heroTile['value'] : null;
    // 2026-11-30 (UAT Form A item 10): the big number means different things; the words follow it. Tiles cached
    // before 'phase' existed are read as planting (the old wording).
    $phase = $heroTile['phase'] ?? ($heroTile && $heroTile['key'] === 'season' ? 'season' : 'planting');
    $heroNow = \Carbon\CarbonImmutable::now(\App\Services\Analytics\FarmerDashboardService::TIMEZONE);
    $targetDate = $hasWindow
        ? ($phase === 'passed' ? $heroNow->subDays($windowDays) : $heroNow->addDays($windowDays))
            ->locale($heroLocale)
            ->translatedFormat('F j, Y')
        : null;
    $condKey = match (true) {
        ($m['tone'] ?? null) === 'danger' => 'cond_bad',
        ($m['tone'] ?? null) === 'watch' || str_contains((string) ($m['key'] ?? ''), 'rain') || str_contains((string) ($m['key'] ?? ''), 'caution') => 'cond_caution',
        default => 'cond_good',
    };
    $condSentence = __('redesign.dashboard.'.($phase === 'planting' ? $condKey : 'field_'.$condKey), [], $heroLocale);
    $leadKey = ['planting' => 'window_begins', 'harvest' => 'harvest_in', 'passed' => 'harvest_passed', 'season' => 'season_left'][$phase] ?? 'window_begins';
    $dateKey = ['planting' => 'plan_to_plant', 'harvest' => 'harvest_around', 'passed' => 'harvest_was', 'season' => 'season_ends'][$phase] ?? 'plan_to_plant';
    $planHtml = $targetDate
        ? str_replace(e($targetDate), '<strong>'.e($targetDate).'</strong>', e(__('redesign.dashboard.'.$dateKey, ['date' => $targetDate], $heroLocale)))
        : '';
@endphp
@if ($withMessage)
<section class="fh-message is-{{ $m['tone'] }} fh-mood-{{ $mood }} rd-dash-hero" aria-labelledby="fhMessageTitle" data-fh-message="{{ $m['key'] }}">
@else
<section class="rd-dash-hero" aria-label="{{ __('redesign.dashboard.planting_outlook') }}" data-rd-hero>
@endif
    <div class="rd-hero-single">
        <p class="rd-dash-hero-eyebrow">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg>
            {{ in_array($phase, ['harvest', 'passed'], true) ? __('redesign.dashboard.harvest_outlook') : __('redesign.dashboard.planting_outlook') }}
        </p>
        @if ($hasWindow)
            <p class="rd-dash-hero-lead" @if ($withMessage) id="fhMessageTitle" @endif>{{ __('redesign.dashboard.'.$leadKey, [], $heroLocale) }}</p>
            <p class="rd-dash-hero-number"><span>{{ $windowDays }}</span>@if (! empty($heroTile['unit'])) <small>{{ $heroTile['unit'] }}</small>@endif</p>
            <p class="rd-hero-sentence">{{ $condSentence }} {!! $planHtml !!}</p>
            {{-- SQA 2026-12-04 (TC-FDB-012): no planting saved yet (the big number is the season's days left), so the
                 farmer is asked for a planting date instead of seeing only the season figures. --}}
            @if ($phase === 'season')
                <p class="rd-hero-sentence" data-rd-hero-add-planting>{{ __('farmer.today.planting_why', [], $heroLocale) }}</p>
                <div class="rd-dash-hero-actions">
                    <a class="rd-dash-hero-btn" href="{{ route('farmer.my-farm') }}">
                        {{ __('redesign.dashboard.add_planting', [], $heroLocale) }}
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                    </a>
                </div>
            @endif
        @else
            <p class="rd-hero-sentence" @if ($withMessage) id="fhMessageTitle" @endif>{{ __('redesign.dashboard.no_planting_window', [], $heroLocale) }}</p>
            <div class="rd-dash-hero-actions">
                <a class="rd-dash-hero-btn" href="{{ route('farmer.my-farm') }}">
                    {{ __('redesign.dashboard.add_planting', [], $heroLocale) }}
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            </div>
        @endif
        {{-- UAT Form A item 22: "Today's message" in words, on every day the hero carries the message. --}}
        @if (! empty($m['text']))
            <div class="rd-hero-message" data-fh-today-message>
                <p class="rd-hero-message-label">{{ __('farmer.home.message.title', [], $heroLocale) }}</p>
                <p class="rd-hero-message-text">{{ $m['text'] }}</p>
            </div>
        @endif
    </div>
</section>