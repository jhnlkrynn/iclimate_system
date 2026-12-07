{{-- Farmer – Naicel (2026-10-08): the farmer's key figures (FarmerHomeKpis), up to four: farm size, days to harvest,
     expected harvest in tons and rainy days ahead. A tile is here only when its figure exists, so there is never an
     empty one; with none the whole row is left out.
     2026-11-22: a tile is a button, not a link. It opens its section of the summary panel on this page
     (dashboards/farmer.blade.php, [data-fh-drawer]); the panel's "View full details" link goes to the other page. --}}
@php
    $tiles = $f['kpis'] ?? [];
    // The panel section each tile opens (dashboards/farmer.blade.php names the sections the same way).
    $panelFor = ['farm' => 'farm-size', 'crop' => 'days-to-harvest', 'expected' => 'expected-harvest'];
    // 2026-11 redesign: the tile the "Planting outlook" hero shows as its big number (dashboards/farmer/message.blade.php,
    // same choice) is left out of this row while the hero is on the page. It stays in the markup for the refresh.
    $heroTileKey = collect($tiles)->first(fn (array $t): bool => in_array($t['key'], ['crop', 'season'], true))['key'] ?? null;
    $heroWarningDay = in_array($f['message']['tone'] ?? null, ['watch', 'danger'], true);
    // 2026-11 Figma "Dashboard Redesign": Farm size, Expected harvest, Rainy days first, then the place figures.
    $hOut = $f['harvest'] ?? ['state' => 'nodata'];
    $hasYieldPct = ($hOut['state'] ?? null) === 'ok' && is_numeric($hOut['yield'] ?? null) && is_numeric($hOut['usual'] ?? null) && (float) $hOut['usual'] > 0;
    $hasUsualOnly = ! $hasYieldPct && is_numeric($hOut['usual'] ?? null);
    // UAT Form A item 10 (2026-11-30): five cards: farm size, rainy days, advisories in effect and hottest day come
    // first, then yield outlook; days to harvest is the hero's big number.
    $rank = ['farm' => 0, 'plantings' => 0, 'crop' => 1, 'stored-yield' => 2, 'expected' => 2, 'rain' => 3, 'advisories' => 4, 'hot' => 5, 'season' => 6, 'usual' => 7];
    $tiles = collect($tiles)->values()->sortBy(fn (array $t, int $i) => ($rank[$t['key']] ?? 10) * 100 + $i)->values()->all();
    // Live check (2026-11-30): advisories in effect and hottest day are always shown (the questionnaire names them);
    // Yield outlook only takes a slot that is left, since the Yield comparison card shows the same figures.
    $mustKeys = ['advisories', 'hot'];
    $fillerKeys = ['season', 'usual'];
    $shownCore = collect($tiles)->filter(fn (array $t) => ! in_array($t['key'], [...$fillerKeys, ...$mustKeys, 'risk'], true) && $t['key'] !== $heroTileKey)->count()
        + collect($tiles)->filter(fn (array $t) => in_array($t['key'], $mustKeys, true))->count();
    // TC-FDB-009 (2026-12-07): with the farm's own stored estimate ("Expected yield" tile) the monthly outlook is not shown.
    $hasStoredYield = collect($tiles)->contains(fn (array $t): bool => $t['key'] === 'stored-yield');
    $showYieldOutlook = ! $hasStoredYield && ($hasYieldPct || $hasUsualOnly) && $shownCore < 5;
    $fillersLeft = max(0, 5 - $shownCore - ($showYieldOutlook ? 1 : 0));
@endphp
{{-- On a warning day the message slot is empty, so the hero comes with the figures instead (dashboards/farmer/_hero).
     SQA 2026-12-04 (TC-FDB-012): also without a crop or season figure, as on an ordinary day: the hero then asks for a
     planting date ("Add planting") instead of leaving the farmer with no planting prompt at all. --}}
@if ($heroWarningDay)
    @include('dashboards.farmer._hero', ['f' => $f, 'withMessage' => false])
@endif
@if ($tiles !== [])
<section class="fh-kpis" aria-label="{{ __('farmer.kpis.title') }}" @if ($heroTileKey) data-rd-hero-tile="{{ $heroTileKey }}" @endif data-fh-kpis>
    @foreach ($tiles as $tile)
        @continue($tile['key'] === 'risk')
        @if (in_array($tile['key'], $fillerKeys, true))
            @continue($fillersLeft <= 0 || ($tile['key'] === 'usual' && ($hasYieldPct || $hasUsualOnly)))
            @php $fillersLeft--; @endphp
        @endif
        @php
            $rainRanges = $tile['key'] === 'rain' ? ($tile['ranges'] ?? null) : null;
            if ($rainRanges && isset($rainRanges['week'])) {
                $rainRanges['week']['label'] = __('farmer.kpis.rain.label', ['days' => 7]);
            }
            $tileLabel = $tile['key'] === 'rain' ? __('farmer.kpis.rain.label', ['days' => 7]) : $tile['label'];
            $hasTwoWeeks = (bool) ($rainRanges['2weeks']['available'] ?? false);
        @endphp
        <button type="button" class="fh-kpi" data-fh-kpi="{{ $tile['key'] }}" data-panel="{{ $panelFor[$tile['key']] ?? $tile['key'] }}" aria-haspopup="dialog" aria-controls="fhDrawer"@if ($rainRanges) data-rain-ranges='@json($rainRanges)'@endif>
            <span class="fh-kpi-label"><span class="rd-kpi-icon-tile" aria-hidden="true">@include('dashboards.mao.icon', ['name' => $tile['icon']])</span><span data-rain-card-label>{{ $tileLabel }}</span><i class="ic-go" aria-hidden="true"></i></span>
            <span class="fh-kpi-value"><span data-fh-kpi-value @if ($rainRanges) data-rain-card-value @endif>{{ $tile['value'] }}</span>@if (! empty($tile['unit'])) <small @if ($rainRanges) data-rain-card-unit @endif>{{ $tile['unit'] }}</small>@endif</span>
            @if ($rainRanges)
                <span class="rd-kpi-toggle-row">
                    <span class="fh-rain-range is-card" role="group" aria-label="{{ $tile['label'] }}" data-rain-toggle="card">
                        <span role="button" tabindex="0" class="fh-rain-range-btn is-active" data-rain-range-btn="week" aria-pressed="true">{{ __('farmer.kpis.rain.toggle_7') }}</span>
                        <span role="button" tabindex="{{ $hasTwoWeeks ? '0' : '-1' }}" @class(['fh-rain-range-btn', 'is-disabled' => ! $hasTwoWeeks]) data-rain-range-btn="2weeks" aria-pressed="false" @unless ($hasTwoWeeks) aria-disabled="true" data-disabled="true" title="{{ __('farmer.kpis.rain.not_available') }}" @endunless>{{ __('farmer.kpis.rain.toggle_14') }}</span>
                    </span>
                    @unless ($hasTwoWeeks)
                        <span class="fh-rain-unavail">{{ __('farmer.kpis.rain.not_available') }}</span>
                    @endunless
                </span>
            @endif
            @if (($tile['progress'] ?? null) !== null)
                <span class="fh-kpi-bar" role="img" aria-label="{{ __('farmer.kpis.crop.progress', ['percent' => $tile['progress']]) }}"><span style="width: {{ $tile['progress'] }}%"></span></span>
            @endif
            @if (! empty($tile['note']))<span class="fh-kpi-note" @if ($rainRanges) data-rain-card-note @endif>{{ $tile['note'] }}</span>@endif
        </button>
    @endforeach
    @if ($hasYieldPct && $showYieldOutlook)
        @php
            $yoPct = (int) round(((float) $hOut['yield'] / (float) $hOut['usual']) * 100);
            $yoDiff = (float) $hOut['yield'] - (float) $hOut['usual'];
            $yoNote = abs($yoDiff) < 0.05
                ? __('redesign.dashboard.same_as_average')
                : ($yoDiff > 0
                    ? __('redesign.dashboard.above_average', ['diff' => rtrim(rtrim(number_format($yoDiff, 2), '0'), '.')])
                    : __('redesign.dashboard.below_average', ['diff' => rtrim(rtrim(number_format(abs($yoDiff), 2), '0'), '.')]));
        @endphp
        <button type="button" class="fh-kpi" data-fh-kpi="yield-outlook" data-panel="expected-harvest" aria-haspopup="dialog" aria-controls="fhDrawer">
            <span class="fh-kpi-label"><span class="rd-kpi-icon-tile" aria-hidden="true">@include('dashboards.mao.icon', ['name' => 'yield'])</span><span>{{ __('redesign.dashboard.yield_outlook') }}</span><i class="ic-go" aria-hidden="true"></i></span>
            <span class="fh-kpi-value"><span>{{ $yoPct }}%</span> <small>{{ __('redesign.dashboard.of_usual') }}</small></span>
            <span class="fh-kpi-note">{{ $yoNote }}</span>
        </button>
    @elseif ($hasUsualOnly && $showYieldOutlook)
        <button type="button" class="fh-kpi" data-fh-kpi="yield-outlook" data-panel="expected-harvest" aria-haspopup="dialog" aria-controls="fhDrawer">
            <span class="fh-kpi-label"><span class="rd-kpi-icon-tile" aria-hidden="true">@include('dashboards.mao.icon', ['name' => 'yield'])</span><span>{{ __('redesign.dashboard.yield_outlook') }}</span><i class="ic-go" aria-hidden="true"></i></span>
            <span class="fh-kpi-value"><span>{{ number_format((float) $hOut['usual'], 2) }}</span> <small>t/ha</small></span>
            <span class="fh-kpi-note">{{ __('farmer.home.harvest.usual_title') }}</span>
        </button>
    @endif
</section>
@endif
