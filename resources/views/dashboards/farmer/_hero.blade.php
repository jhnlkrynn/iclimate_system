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
        @if ($heroDays !== [])
            <div class="rd-hero-right" aria-label="{{ __('farmer.home.week.title') }}">
                <div class="rd-hero-strip">
                    @foreach ($heroDays as $hDay)
                        @php
                            $hIcon = $hDay['icon'] ?? 'weather';
                            if ($hIcon === 'rain' && ($hDay['rain_key'] ?? null) === 'none') {
                                $hIcon = 'sun';
                            }
                            $hLabel = ! empty($hDay['date']) && $hDay['date'] instanceof \Carbon\CarbonInterface
                                ? $hDay['date']->locale($f['locale'] ?? app()->getLocale())->translatedFormat('D')
                                : ($hDay['label'] ?? '');
                        @endphp
                        <div class="rd-hero-day">
                            <span class="rd-hero-day-name">{{ $hLabel }}</span>
                            <span class="rd-hero-day-ico" aria-hidden="true">@include('dashboards.mao.icon', ['name' => $hIcon])</span>
                            <span class="rd-hero-day-rain">{{ $hDay['rain_words'] ?? '' }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
    @if ($heroProvider)
        <p class="fh-message-source rd-hero-footer">{{ __('redesign.dashboard.source') }}: {{ $heroProvider }}</p>
    @endif
</section>