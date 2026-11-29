{{-- The "Planting outlook" hero (2026-11 redesign). Rendered by message.blade.php with today's advice ($withMessage) on
     an ordinary day, and by kpis.blade.php without it on a warning day (the red weather alert pop-up says it then), so
     the hero is always on the page. Its big number is the farmer's crop figure (days to harvest) or, without a
     planting, the days left in the season: the tile the KPI row then leaves out. --}}
@php
    $m = $f['message'];
    $mood = $m['tone'] === 'good' ? 'good' : (in_array($m['tone'], ['watch', 'danger'], true) ? 'bad' : 'info');
    $heroTile = collect($f['kpis'] ?? [])->first(fn (array $t): bool => in_array($t['key'], ['crop', 'season'], true));
    $heroPanel = $heroTile && ! empty($heroTile['detail']) ? (['crop' => 'days-to-harvest'][$heroTile['key']] ?? $heroTile['key']) : null;
    $heroDays = array_slice(array_values($f['week']['days'] ?? []), 0, 7);
    $heroProvider = trim((string) ($f['weather']['provider'] ?? '')) ?: null;
    $badgeText = $mood === 'good' ? __('redesign.dashboard.good_weather') : ($m['headline'] ?? __('farmer.home.message.headline_'.$mood));
    $shortAdvice = trim((string) ($m['text'] ?? ''));
    if ($shortAdvice === '' && $mood !== 'good') {
        $shortAdvice = (string) ($m['headline'] ?? '');
    }
@endphp
@if ($withMessage)
<section class="fh-message is-{{ $m['tone'] }} fh-mood-{{ $mood }} rd-dash-hero" aria-labelledby="fhMessageTitle" data-fh-message="{{ $m['key'] }}">
@else
<section class="rd-dash-hero" aria-label="{{ __('redesign.dashboard.planting_outlook') }}" data-rd-hero>
@endif
    <div class="rd-hero-cols">
        <div class="rd-hero-left">
            <p class="rd-dash-hero-eyebrow">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg>
                {{ __('redesign.dashboard.planting_outlook') }}
            </p>
            @if ($heroTile)
                <p class="rd-dash-hero-number"><span>{{ $heroTile['value'] }}</span>@if (! empty($heroTile['unit'])) <small>{{ $heroTile['unit'] }}</small>@endif</p>
                @if (! empty($heroTile['note']))
                    <p class="rd-dash-hero-note">{{ $heroTile['note'] }}</p>
                @else
                    <p class="rd-dash-hero-lead">{{ $heroTile['label'] }}</p>
                @endif
            @endif
            @if ($withMessage)
                <div class="rd-hero-cond-pill">
                    <span aria-hidden="true">@include('dashboards.mao.icon', ['name' => ($f['weather']['icon'] ?? 'sun') === 'rain' ? 'rain' : 'cloud-sun'])</span>
                    <h2 id="fhMessageTitle" class="fh-message-head">{{ $badgeText }}</h2>
                </div>
                @if ($shortAdvice !== '')
                    <p class="fh-message-text">{{ $shortAdvice }}</p>
                @endif
            @endif
            <div class="rd-dash-hero-actions">
                <a class="rd-dash-hero-btn" href="{{ route('farmer.my-farm') }}">
                    {{ __('redesign.dashboard.view_plan') }}
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
                @if ($heroPanel)
                    <button type="button" class="rd-dash-hero-more" data-panel="{{ $heroPanel }}" aria-haspopup="dialog" aria-controls="fhDrawer">{{ __('redesign.dashboard.details') }}</button>
                @endif
            </div>
        </div>
        <section class="rd-hero-right" aria-label="{{ __('farmer.home.week.title') }}" data-rd-hero-week>
            @if (($f['week']['state'] ?? null) === 'ok' && $heroDays !== [])
                <p class="rd-hero-strip-label">{{ __('farmer.home.week.title') }}</p>
                <div class="rd-hero-strip">
                    @foreach ($heroDays as $hIdx => $hDay)
                        @php
                            $hIcon = $hDay['icon'] ?? 'weather';
                            if ($hIcon === 'rain' && ($hDay['rain_key'] ?? null) === 'none') {
                                $hIcon = 'sun';
                            }
                            $hLocale = $f['locale'] ?? app()->getLocale();
                            $hDate = ! empty($hDay['date'])
                                ? ($hDay['date'] instanceof \Carbon\CarbonInterface
                                    ? $hDay['date']
                                    : \Carbon\CarbonImmutable::parse($hDay['date'], \App\Services\Analytics\FarmerDashboardService::TIMEZONE))
                                : null;
                            $hLabel = $hDate ? $hDate->locale($hLocale)->translatedFormat('D') : ($hDay['label'] ?? '');
                            $hDateLabel = $hDate ? $hDate->locale($hLocale)->translatedFormat('M j') : '';
                            $hRain = $hDay['rain'] ?? ($hDay['rain_words'] ?? '');
                            $hStripSub = $hRain !== '' ? $hRain : ($hDay['condition'] ?? '');
                            $hWindNote = ! empty($hDay['strong_wind']) ? __('farmer.home.wind.strong') : '';
                        @endphp
                        <button type="button" class="rd-hero-day" data-hero-day-btn
                            data-day-title="{{ trim(($hDay['label'] ?? $hLabel).($hDateLabel ? ' · '.$hDateLabel : '')) }}"
                            data-day-condition="{{ $hDay['condition'] ?? '' }}"
                            data-day-rain="{{ $hRain }}"
                            data-day-wind="{{ $hWindNote }}"
                            aria-expanded="false">
                            <span class="rd-hero-day-name">{{ $hLabel }}</span>
                            @if ($hDateLabel)<span class="fh-day-date">{{ $hDateLabel }}</span>@endif
                            <span class="rd-hero-day-ico" aria-hidden="true">@include('dashboards.mao.icon', ['name' => $hIcon])</span>
                            <span class="rd-hero-day-rain">{{ $hStripSub }}</span>
                        </button>
                    @endforeach
                </div>
                <div class="rd-hero-day-popover" data-hero-day-popover hidden role="status">
                    <div class="rd-hero-day-popover-head">
                        <strong data-popover-title></strong>
                        <button type="button" class="rd-hero-day-popover-close" data-hero-day-close aria-label="{{ __('farmer.kpis.detail.close') }}">×</button>
                    </div>
                    <p class="rd-hero-day-popover-body">
                        <span data-popover-condition></span>
                        <span data-popover-rain></span>
                        <span data-popover-wind></span>
                    </p>
                </div>
                <p class="rd-hero-forecast-note">
                    <span>{{ __('farmer.predictions.prediction_note', [], $f['locale'] ?? app()->getLocale()) }}</span>
                    @if (! empty($f['weather']['updated_at']))
                        · <x-updated-at :at="$f['weather']['updated_at']" :label="__('farmer.home.updated')" />
                    @endif
                </p>
            @else
                <x-no-data :label="__('farmer.home.no_data')" :note="__('farmer.home.no_data_note')" />
            @endif
        </section>
    </div>
    @if ($heroProvider)
        <p class="fh-message-source rd-hero-footer">{{ __('redesign.dashboard.source') }}: {{ $heroProvider }}</p>
    @endif
</section>
<script @nonce>
document.addEventListener('click', function (e) {
    var closeBtn = e.target.closest('[data-hero-day-close]');
    if (closeBtn) {
        var pop = closeBtn.closest('[data-hero-day-popover]');
        if (pop) pop.hidden = true;
        var wrap = closeBtn.closest('[data-rd-hero-week]');
        if (wrap) wrap.querySelectorAll('[data-hero-day-btn]').forEach(function (b) {
            b.classList.remove('is-selected');
            b.setAttribute('aria-expanded', 'false');
        });
        return;
    }
    var btn = e.target.closest('[data-hero-day-btn]');
    if (!btn) return;
    var wrap = btn.closest('[data-rd-hero-week]');
    if (!wrap) return;
    var pop = wrap.querySelector('[data-hero-day-popover]');
    if (!pop) return;
    var wasOpen = btn.classList.contains('is-selected') && !pop.hidden;
    wrap.querySelectorAll('[data-hero-day-btn]').forEach(function (b) {
        b.classList.remove('is-selected');
        b.setAttribute('aria-expanded', 'false');
    });
    if (wasOpen) {
        pop.hidden = true;
        return;
    }
    btn.classList.add('is-selected');
    btn.setAttribute('aria-expanded', 'true');
    pop.querySelector('[data-popover-title]').textContent = btn.dataset.dayTitle || '';
    pop.querySelector('[data-popover-condition]').textContent = btn.dataset.dayCondition || '';
    var rainEl = pop.querySelector('[data-popover-rain]');
    rainEl.textContent = btn.dataset.dayRain ? ' · ' + btn.dataset.dayRain : '';
    var windEl = pop.querySelector('[data-popover-wind]');
    windEl.textContent = btn.dataset.dayWind ? ' · ' + btn.dataset.dayWind : '';
    pop.hidden = false;
});
</script>