{{--
    The Yield comparison card (2026-11 Figma "Dashboard Redesign"): this season's estimate against Lian's usual yield and
    the farmer's last recorded harvest, as bars, and one line about the difference. A live slot (data-slot="harvest"):
    the timed refresh and the card's own check (?retry=harvest-check) re-render it from the stored estimate.

    States of the estimate ($f['harvest']['state'], FarmerDashboardService::harvest()):
      ok       the RF v2 model's 80% range (YieldRangeFormatter) with its point estimate, and the time it was made
      loading  being prepared in the background: "Your estimate is being prepared." and data-mfd-load="harvest", which
               makes resources/js/farmer-dashboard.js ask for this card again until the estimate is saved
      nodata   no estimate: the reason (no farm size, too few weather records, not validated, or a failed run that is
               tried again automatically) instead of a number
    Under the note, the estimate against the farmer's own same-season harvests (or the barangay's average), from
    $f['expected_yield']['season_comparison'] (restored 2026-12-01; it was on the earlier yield card).
    Shown when Lian's usual yield is known (2026-11-30 owner: "always shown") or when there is an estimate or a state
    to report. Only $f['harvest'] is required; the card's own check also passes the last harvest and season comparison.
--}}
@php
    $ycH = $f['harvest'] ?? [];
    $ycState = $ycH['state'] ?? 'nodata';
    $ycUsualKnown = is_numeric($ycH['usual'] ?? null) && (float) $ycH['usual'] > 0;
    $ycHasEstimate = $ycState === 'ok' && is_numeric($ycH['yield'] ?? null);
    $ycShow = $ycUsualKnown || $ycHasEstimate || $ycState === 'loading' || filled($ycH['reason'] ?? null);
    if ($ycShow) {
        $ycUsual = $ycUsualKnown ? (float) $ycH['usual'] : null;
        // UAT Form A items 2 and 8: the farmer's last recorded harvest as a third row.
        $ycLast = $f['expected_yield']['last_harvest'] ?? null;
        $ycLastYield = is_numeric($ycLast['yield'] ?? null) ? (float) $ycLast['yield'] : null;
        // A harvest saved without its area has t/ha and no total (today's farm size may not be the harvested area).
        $ycLastTons = is_numeric($ycLast['tons'] ?? null) && (float) $ycLast['tons'] > 0 ? (float) $ycLast['tons'] : null;
        $ycYield = $ycHasEstimate ? (float) $ycH['yield'] : null;
        $ycMax = max($ycYield ?? 0, $ycUsual ?? 0, $ycLastYield ?? 0, 0.01) * 1.1;
        $ycDiff = $ycHasEstimate && $ycUsual !== null ? $ycYield - $ycUsual : null;
        // UAT Form A item 16: with no farm size the card says so and links to the farm, instead of "no estimate yet".
        $ycNeedsSize = ! $ycHasEstimate && ! empty($ycH['needs_area']);
        $ycLine = match (true) {
            $ycNeedsSize => (string) ($ycH['reason'] ?? __('farms.yield.needs_size')),
            $ycState === 'loading' => __('farmer.home.harvest.preparing'),
            ! $ycHasEstimate => filled($ycH['reason'] ?? null) ? (string) $ycH['reason'] : __('redesign.dashboard.yc_none'),
            $ycDiff === null => __('redesign.dashboard.yc_note'),
            abs($ycDiff) < 0.05 => __('redesign.dashboard.yc_same'),
            default => __($ycDiff < 0 ? 'redesign.dashboard.yc_below' : 'redesign.dashboard.yc_above', ['diff' => number_format(abs($ycDiff), 2)]),
        };
    }
@endphp
@if ($ycShow)
<section class="fh-card rd-yc" aria-labelledby="fhYieldCompareTitle" data-fh-yield-compare data-yield-state="{{ $ycState }}" @if ($ycState === 'loading') data-mfd-load="harvest" aria-busy="true" @endif>
    <h2 id="fhYieldCompareTitle" class="fh-kicker">{{ __('redesign.dashboard.yc_title') }}</h2>
    <p class="fh-muted">{{ __('redesign.dashboard.yc_sub') }}</p>
    @if (\Illuminate\Support\Facades\Route::has('analysis.yield'))
        <a class="ic-info-btn rd-yc-more" href="{{ route('analysis.yield') }}">{{ __('redesign.dashboard.learn_more') }}<span class="visually-hidden"> {{ __('redesign.dashboard.yc_title') }}</span></a>
    @endif
    <div class="rd-yc-rows">
        <div @class(['rd-yc-row', 'is-empty' => ! $ycHasEstimate])><p><span>{{ __('redesign.dashboard.yc_expected') }}</span><strong>{{ $ycHasEstimate ? number_format($ycYield, 2).' t/ha' : '—' }}@if ($ycHasEstimate) <small data-yield-range>({{ \App\Support\YieldRangeFormatter::range($ycYield, $ycH['low'] ?? null, $ycH['high'] ?? null, ($f['locale'] ?? app()->getLocale()) === 'fil' ? 'fil' : 'en') }})</small>@endif</strong></p>
            <i aria-hidden="true"><b style="width: {{ $ycHasEstimate ? round($ycYield / $ycMax * 100) : 0 }}%"></b>@if ($ycUsual !== null)<em style="left: {{ round($ycUsual / $ycMax * 100) }}%"></em>@endif</i></div>
        @if ($ycUsual !== null)
        <div class="rd-yc-row is-usual"><p><span>{{ __('redesign.dashboard.yc_usual') }}</span><strong>{{ number_format($ycUsual, 2) }} t/ha</strong></p>
            <i aria-hidden="true"><b style="width: {{ round($ycUsual / $ycMax * 100) }}%"></b></i></div>
        @endif
        <div @class(['rd-yc-row', 'is-last', 'is-empty' => $ycLastYield === null && $ycLastTons === null]) data-fh-last-harvest-row>
            <p><span>{{ __('redesign.dashboard.yc_last') }}@if (! empty($ycLast['harvested_on'])) <small>· {{ \Carbon\CarbonImmutable::parse($ycLast['harvested_on'])->locale(app()->getLocale())->translatedFormat('M Y') }}</small>@endif</span>
                <strong>
                    @if ($ycLastYield !== null)
                        {{ number_format($ycLastYield, 2) }} t/ha
                        @if ($ycLastTons !== null)
                            <small>({{ number_format($ycLastTons, 2) }} {{ __('redesign.dashboard.tons') }}{{ is_numeric($ycLast['area'] ?? null) ? ' '.__('redesign.dashboard.yc_from_area', ['area' => rtrim(rtrim(number_format((float) $ycLast['area'], 2), '0'), '.')]) : '' }})</small>
                        @endif
                    @else
                        <a href="{{ route('farmer.my-farm') }}#harvests">{{ __('redesign.dashboard.yc_last_none') }}</a>
                    @endif
                </strong></p>
            <i aria-hidden="true"><b style="width: {{ $ycLastYield !== null ? round($ycLastYield / $ycMax * 100) : 0 }}%"></b></i></div>
    </div>
    <div class="rd-yc-summary">
        <div @class(['rd-yc-note', 'is-needs-size' => $ycNeedsSize]) @if ($ycNeedsSize) data-size-reminder @endif @if ($ycState === 'loading') role="status" @endif><strong>{{ $ycLine }}</strong>
            @if ($ycNeedsSize)
                <a class="rd-yc-size-link" href="{{ ! empty($ycH['farm_id']) && \Illuminate\Support\Facades\Route::has('farmer.farms.edit') ? route('farmer.farms.edit', $ycH['farm_id']) : route('farmer.my-farm') }}">{{ __('redesign.dashboard.add_size') }}</a>
            @elseif ($ycHasEstimate && $ycDiff !== null)
                <span>{{ __('redesign.dashboard.yc_note') }}</span>
            @elseif ($ycState !== 'loading' && ! filled($ycH['reason'] ?? null))
                <span>{{ __('redesign.dashboard.yc_none_note') }}</span>
            @endif
        </div>
        @php($ycSeason = $f['expected_yield']['season_comparison'] ?? [])
        @if (! empty($ycSeason['summary_line']) || ! empty($ycSeason['empty_message']))
            {{-- The estimate against the farmer's own same-season harvests (or the barangay's), SeasonYieldComparisonService. --}}
            <div class="rd-yc-season" data-season-comparison>
                @if (! empty($ycSeason['summary_line']))
                    <p class="rd-yc-season-line">{{ $ycSeason['summary_line'] }}
                        @if (! empty($ycSeason['status_label']))<span class="rd-yc-season-status is-{{ $ycSeason['status'] ?? 'same' }}" data-season-comparison-status>{{ $ycSeason['status_label'] }}</span>@endif
                    </p>
                    @if (! empty($ycSeason['comparison_insight']))<p class="fh-muted mb-0">{{ $ycSeason['comparison_insight'] }}</p>@endif
                @else
                    <p class="fh-muted mb-0" data-season-comparison-empty>{{ $ycSeason['empty_message'] }}</p>
                @endif
            </div>
        @endif
        @if ($ycHasEstimate)
            @if (! empty($ycH['size_note']))<p class="fh-muted mt-2 mb-0">{{ $ycH['size_note'] }}</p>@endif
            <x-updated-at :at="$ycH['ran_at'] ?? null" :label="__('farmer.home.updated')" class="rd-yc-updated" />
        @endif
    </div>
</section>
@endif
