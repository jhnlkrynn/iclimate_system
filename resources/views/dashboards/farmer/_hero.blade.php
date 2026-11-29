{{-- The "Planting outlook" hero (2026-11 redesign). Rendered by message.blade.php with today's advice ($withMessage) on
     an ordinary day, and by kpis.blade.php without it on a warning day (the red weather alert pop-up says it then), so
     the hero is always on the page. Its big number is the farmer's crop figure (days to harvest) or, without a
     planting, the days left in the season: the tile the KPI row then leaves out. --}}
@php
    $m = $f['message'];
    $mood = $m['tone'] === 'good' ? 'good' : (in_array($m['tone'], ['watch', 'danger'], true) ? 'bad' : 'info');
    $heroTile = collect($f['kpis'] ?? [])->first(fn (array $t): bool => in_array($t['key'], ['crop', 'season'], true));
    $heroPanel = $heroTile && ! empty($heroTile['detail']) ? (['crop' => 'days-to-harvest'][$heroTile['key']] ?? $heroTile['key']) : null;
@endphp
@if ($withMessage)
<section class="fh-message is-{{ $m['tone'] }} fh-mood-{{ $mood }} rd-dash-hero" aria-labelledby="fhMessageTitle" data-fh-message="{{ $m['key'] }}">
@else
<section class="rd-dash-hero" aria-label="{{ __('redesign.dashboard.planting_outlook') }}" data-rd-hero>
@endif
    <p class="rd-dash-hero-eyebrow">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg>
        {{ __('redesign.dashboard.planting_outlook') }}
    </p>
    @if ($heroTile)
        <p class="rd-dash-hero-lead">{{ $heroTile['label'] }}</p>
        <p class="rd-dash-hero-number"><span>{{ $heroTile['value'] }}</span>@if (! empty($heroTile['unit'])) <small>{{ $heroTile['unit'] }}</small>@endif</p>
    @endif
    <div class="fh-message-body">
        @if ($withMessage)
        <h2 id="fhMessageTitle" class="fh-message-head">{{ $m['headline'] ?? __('farmer.home.message.headline_'.$mood) }}</h2>
        @unless ($m['key'] === 'plant_good')
            <p class="fh-message-text">{{ $m['text'] }}</p>
        @endunless
        @endif
        @if ($heroTile && ! empty($heroTile['note']))
            <p class="rd-dash-hero-note">{{ $heroTile['note'] }}</p>
        @endif
        @if ($mood === 'good' && ($f['weather']['state'] ?? null) === 'ok' && ($f['risk']['state'] ?? null) === 'ok' && ! in_array($f['risk']['key'] ?? null, ['high', 'severe'], true))
            @php
                $goodWeather = $f['weather'];
                $goodRisk = $f['risk'];
                $goodCondition = trim((string) ($goodWeather['rain'] ?? '')) ?: trim((string) ($goodWeather['condition'] ?? ''));
                $goodProvider = trim((string) ($goodWeather['provider'] ?? '')) ?: 'iClimate weather data';
            @endphp
            <p class="fh-message-reason">{{ __('farmer.home.message.good_reason', [
                'condition' => $goodCondition ?: __('farmer.weather.unknown'),
                'temperature' => number_format((float) ($goodWeather['temperature'] ?? 0), 1),
                'risk' => $goodRisk['label'],
            ]) }}</p>
            <p class="fh-message-source"><strong>{{ __('farmer.home.message.source_label') }}:</strong> {{ __('farmer.home.message.source_value', ['source' => $goodProvider]) }}</p>
        @endif
    </div>
    <div class="rd-dash-hero-actions">
        <a class="rd-dash-hero-btn" href="{{ route('farmer.my-farm') }}">
            {{ __('redesign.dashboard.view_plan') }}
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
        </a>
        @if ($heroPanel)
            <button type="button" class="rd-dash-hero-more" data-panel="{{ $heroPanel }}" aria-haspopup="dialog" aria-controls="fhDrawer">{{ __('redesign.dashboard.details') }}</button>
        @endif
    </div>
</section>