{{-- 3. Barangay risk: the Heat Map's rating (Mababa / Katamtaman / Mataas) as a coloured ring, with what it means.
     2026-11-22: the card is a button that opens the "risk" section of the summary panel (dashboards/farmer.blade.php);
     its own "View heat map" link stays. 2026-11 redesign: the link sits top right, the rating is a ring. --}}
@php $r = $f['risk']; @endphp
{{-- A missing or unconfirmed barangay is asked for in the notification bell (FarmerMissingInfoNotifier), not with a card here. --}}
@unless (in_array($r['state'], ['nobarangay', 'unverified'], true))
<section @class(['fh-card', 'fh-card-opens' => $r['state'] === 'ok', 'rd-dash-risk']) aria-labelledby="fhRiskTitle" data-fh-risk>
    <div class="rd-dash-card-head">
        <h2 id="fhRiskTitle" class="fh-kicker">{{ __('farmer.home.risk.title') }}</h2>
        @if ($r['state'] === 'ok' && ! empty($r['updated_at']))
            <span class="rd-updated-chip">
                <x-updated-at :at="$r['updated_at']" :label="__('farmer.home.updated')" data-weather-fetched="barangays" />
            </span>
        @endif
    </div>
    @if ($r['state'] === 'ok')
        <div class="rd-dash-risk-body">
            <p class="fh-risk-badge is-{{ $r['tone'] }}">{{ $r['label'] }}</p>
            <div class="rd-risk-info">
                <p class="fh-words rd-risk-headline">{{ $r['meaning'] }}</p>
                <div class="rd-risk-chips">
                    @if (! empty($r['flood']))<span class="rd-risk-chip">{{ __('Flood') }}: {{ $r['flood'] }}</span>@endif
                    @if (! empty($r['drought']))<span class="rd-risk-chip">{{ __('Drought') }}: {{ $r['drought'] }}</span>@endif
                    <span class="rd-risk-chip is-{{ $r['tone'] }}">{{ __('redesign.dashboard.overall') }}: {{ $r['label'] }}</span>
                </div>
                <a class="fh-link rd-risk-map-btn" href="{{ route('heat-map.index') }}">{{ __('farmer.home.risk.view') }} →</a>
            </div>
        </div>
        <button type="button" class="fh-card-open" data-panel="risk" aria-haspopup="dialog" aria-controls="fhDrawer"><span class="mfd-sr-only">{{ __('farmer.kpis.detail.open', ['card' => __('farmer.home.risk.title')]) }}</span></button>
    @else
        <x-no-data :label="__('farmer.home.no_data')" :note="__('farmer.home.no_data_note')" />
    @endif
</section>
@endunless
