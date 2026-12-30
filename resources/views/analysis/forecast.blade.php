<x-app-layout>
    <x-slot:title>Yield Forecast</x-slot:title>
    @vite('resources/css/pages/weather-predictions.css')
    {{-- Manuscript – Naicel (2026-10-08), Phase 5: YieldPredictionController::mao. A tab of Predictions. The calculator,
         then the forecasts saved earlier; one still being worked out fills in by itself. --}}
    @php
        $num = fn ($v, string $unit = '') => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').$unit;
        // Re-read the page only for a forecast queued in the last 3 minutes (a stuck one never reloads the page forever).
        $pending = $requests->contains(fn ($r) => $r->status === \App\Models\YieldPredictionRequest::QUEUED && $r->created_at?->gt(now()->subMinutes(3)));
        $predictionLabels = ['requested' => 'Preparing…', 'processing' => 'Processing…', 'completed' => 'Completed', 'failed' => 'Failed'];
        $barangayOptions = is_iterable($barangays ?? null) ? $barangays : [];
    @endphp
    <div class="mfd itd itp">
        @include('partials.staff.forecast-hero', ['title' => __('redesign.staff.yield.title'), 'lede' => __('redesign.staff.yield.lede')])
        <div class="fad wpx" data-yield-forecast data-prediction-realtime data-prediction-labels='@json($predictionLabels)' @if ($pending) data-yield-pending @endif>
            @include('partials.manuscript-tabs', ['group' => 'analysis', 'label' => 'Predictions and analysis'])

            {{-- The "Run a forecast" form was removed 2026-12-30 (owner): the calculator gives the estimate. Forecasts already saved stay below. --}}
            @include('analysis.partials.yield-calculator', [
                'url' => route('analysis.forecast.calculator'),
                'calcSeason' => $season,
                'calcFarmType' => 'Irrigated',
                'calcArea' => 1.0,
                'calcBarangays' => $barangayOptions,
            ])

            <section class="fad-card mb-3 rd-yf-card" aria-labelledby="yfHistory" data-forecast-history data-live-region="forecast-history" data-live-areas="yield-requests,rice">
                <x-rd.sec-head id="yfHistory" :eyebrow="__('redesign.staff.yield.recent')" title="Forecast history" />
                @if ($requests->isEmpty())
                    <div class="rd-st-empty">@include('dashboards.mao.icon', ['name' => 'report'])<p><strong>No saved forecasts.</strong><span>Use the calculator above for an estimate.</span></p></div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>For</th><th>Season</th><th>Area</th><th>Predicted</th><th>Total</th><th>Usual</th><th>Outlook</th></tr></thead>
                            <tbody>
                                @foreach ($requests as $r)
                                    <tr data-request-status="{{ $r->status }}" data-prediction-reference="{{ $r->id }}" data-prediction-status="{{ $r->status }}" data-prediction-status-url="{{ route('analysis.yield.status', $r->id) }}">
                                        <td>{{ $r->barangay ?? 'All of Lian' }} <span class="badge text-bg-secondary" data-prediction-live-status>{{ $r->status === 'done' ? 'Completed' : ($r->status === 'failed' ? 'Failed' : 'Preparing…') }}</span></td>
                                        <td>{{ \App\Support\RiceSeason::label((string) $r->season, null, 'en') }} {{ $r->target_month?->format('M Y') }} · {{ $r->farm_type }}</td>
                                        <td>{{ $num($r->area_hectares, ' ha') }}</td>
                                        @if ($r->status === 'done' && $r->isBaseline())
                                            {{-- No model passes the accuracy gate: the labelled average of past seasons (adviser-approved). --}}
                                            <td data-yield-method="baseline">{{ $num($r->predicted_yield, ' t/ha') }}
                                                @include('analysis.partials.yield-baseline', ['baseline' => (array) data_get($r->details, 'baseline'), 'compact' => true])
                                            </td>
                                            <td>{{ $num($r->total_tons, ' t') }}</td>
                                            <td>—</td>
                                            <td>—</td>
                                        @elseif ($r->status === 'done')
                                            <td>{{ $num($r->predicted_yield, ' t/ha') }} @include('components.unvalidated-estimate', ['compact' => true])</td>
                                            <td>{{ $num($r->total_tons, ' t') }}</td>
                                            <td>{{ $num($r->historical_average, ' t/ha') }}</td>
                                            <td>@if ($r->impact_level)<span @class(['badge', 'text-bg-success' => $r->impact_level === 'Favorable', 'text-bg-secondary' => $r->impact_level === 'Normal', 'text-bg-danger' => $r->impact_level === 'At Risk'])>{{ $r->impact_level }}</span>@else — @endif</td>
                                        @elseif (in_array($r->status, ['queued', 'processing'], true))
                                            <td colspan="4" class="text-muted">Preparing…</td>
                                        @else
                                            <td colspan="4" class="text-muted small">{{ $r->error }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="fad-card rd-yf-card" aria-labelledby="yfActual" data-predicted-vs-actual data-live-region="forecast-actual" data-live-areas="model-feedback,rice,yield-requests">
                <x-rd.sec-head id="yfActual" :eyebrow="__('redesign.staff.yield.follow_up')" title="Predicted vs actual (farmers' harvests)" sub="Staff forecasts compared with harvests recorded by farmers.">
                    @if (($corrections['count'] ?? 0) === 0)<span class="rd-st-tag">Awaiting harvest data</span>@endif
                </x-rd.sec-head>
                @if (($corrections['count'] ?? 0) === 0)
                    <div class="rd-st-empty">@include('dashboards.mao.icon', ['name' => 'sprout'])<p><strong>No matched harvests yet.</strong><span>No farmer has recorded an actual harvest next to a prediction yet. Farmers answer "What was your real harvest?" on My Farm after harvest.</span></p></div>
                @else
                    <p>{{ $corrections['count'] }} harvests · average predicted {{ $num($corrections['predicted'], ' t/ha') }} · average actual {{ $num($corrections['actual'], ' t/ha') }} · average miss (MAE) <strong>{{ $num($corrections['error'], ' t/ha') }}</strong>.</p>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Harvested</th><th>Barangay</th><th>Season</th><th>Predicted</th><th>Actual</th><th>Difference</th></tr></thead>
                            <tbody>
                                @foreach ($corrections['rows']->take(15) as $row)
                                    <tr><td>{{ $row['date'] ?? '—' }}</td><td>{{ $row['barangay'] ?? '—' }}</td><td>{{ ! empty($row['season']) ? \App\Support\RiceSeason::label($row['season'], null, 'en') : '—' }}</td><td>{{ $num($row['predicted'], ' t/ha') }}</td><td>{{ $num($row['actual'], ' t/ha') }}</td><td>{{ ($row['difference'] > 0 ? '+' : '').$num($row['difference'], ' t/ha') }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
