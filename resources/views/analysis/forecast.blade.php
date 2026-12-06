<x-app-layout>
    <x-slot:title>Yield Forecast</x-slot:title>
    @vite('resources/css/pages/weather-predictions.css')
    {{-- Manuscript – Naicel (2026-10-08), Phase 5: YieldPredictionController::mao. A tab of Predictions. Run a forecast
         for a barangay or all of Lian; the model runs after the response and the row fills in. --}}
    @php
        $num = fn ($v, string $unit = '') => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.').$unit;
        // Re-read the page only for a forecast queued in the last 3 minutes (a stuck one never reloads the page forever).
        $pending = $requests->contains(fn ($r) => $r->status === \App\Models\YieldPredictionRequest::QUEUED && $r->created_at?->gt(now()->subMinutes(3)));
        $predictionLabels = ['requested' => 'Preparing…', 'processing' => 'Processing…', 'completed' => 'Completed', 'failed' => 'Failed'];
    @endphp
    <div class="mfd itd itp">
        @include('partials.staff.forecast-hero', ['title' => __('redesign.staff.yield.title'), 'lede' => __('redesign.staff.yield.lede')])
        <div class="fad wpx" data-yield-forecast data-prediction-realtime data-prediction-labels='@json($predictionLabels)' @if ($pending) data-yield-pending @endif>
            @include('partials.manuscript-tabs', ['group' => 'analysis', 'label' => 'Predictions and analysis'])

            <form class="fad-card mb-3 rd-yf-form" method="POST" action="{{ route('analysis.forecast.store') }}" data-loading="true">
                @csrf
                <x-rd.sec-head :eyebrow="__('redesign.staff.yield.new')" title="Run a forecast" sub="Choose the municipal area or a barangay and the growing conditions to estimate rice yield." />
                <div class="row g-2 align-items-end">
                    <div class="col-md-3"><label class="form-label fw-semibold" for="yfScope">For</label>
                        <select class="form-select" id="yfScope" name="scope">
                            <option value="municipal" @selected(old('scope') !== 'barangay')>All of Lian</option>
                            <option value="barangay" @selected(old('scope') === 'barangay')>One barangay</option>
                        </select>
                    </div>
                    <div class="col-md-3"><label class="form-label fw-semibold" for="yfBarangay">Barangay</label>
                        <select class="form-select" id="yfBarangay" name="barangay"><option value="">—</option>@foreach ($barangays as $b)<option value="{{ $b }}" @selected(old('barangay') === $b)>{{ $b }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-2"><label class="form-label fw-semibold" for="yfSeason">Season</label>
                        <select class="form-select" id="yfSeason" name="season"><option value="Wet" @selected(old('season', $season) === 'Wet')>Wet</option><option value="Dry" @selected(old('season', $season) === 'Dry')>Dry</option></select>
                    </div>
                    <div class="col-md-2"><label class="form-label fw-semibold" for="yfType">Irrigation</label>
                        <select class="form-select" id="yfType" name="farm_type"><option>Irrigated</option><option @selected(old('farm_type') === 'Rainfed')>Rainfed</option></select>
                    </div>
                    <div class="col-md-2"><label class="form-label fw-semibold" for="yfArea">Area (ha)</label>
                        <input class="form-control" id="yfArea" name="area_hectares" type="number" step="0.01" min="0.01" value="{{ old('area_hectares') }}" placeholder="From records">
                    </div>
                </div>
                @if ($errors->any())<div class="text-danger small mt-2">{{ $errors->first() }}</div>@endif
                <div class="rd-yf-footer">
                    <p class="small text-muted mb-0">@include('dashboards.mao.icon', ['name' => 'report'])<span>Leave the area empty to use the rice area on the Barangays page (or what farmers registered){{ $areas ? ': all of Lian '.$num(array_sum($areas), ' ha') : '' }}.</span></p>
                    <button class="btn btn-primary rd-st-btn" type="submit" data-loading-text="Queuing...">@include('dashboards.mao.icon', ['name' => 'report'])Run forecast</button>
                </div>
            </form>

            <section class="fad-card mb-3 rd-yf-card" aria-labelledby="yfHistory" data-forecast-history data-live-region="forecast-history" data-live-areas="yield-requests,rice">
                <x-rd.sec-head id="yfHistory" :eyebrow="__('redesign.staff.yield.recent')" title="Forecast history" />
                @if ($requests->isEmpty())
                    <div class="rd-st-empty">@include('dashboards.mao.icon', ['name' => 'report'])<p><strong>No forecast has been run yet.</strong><span>Municipal and barangay estimates will appear here.</span></p></div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>For</th><th>Season</th><th>Area</th><th>Predicted</th><th>Total</th><th>Usual</th><th>Outlook</th><th>Actual (records)</th><th>Run by</th></tr></thead>
                            <tbody>
                                @foreach ($requests as $r)
                                    <tr data-request-status="{{ $r->status }}" data-prediction-reference="{{ $r->id }}" data-prediction-status="{{ $r->status }}" data-prediction-status-url="{{ route('analysis.yield.status', $r->id) }}">
                                        <td>{{ $r->barangay ?? 'All of Lian' }} <span class="badge text-bg-secondary" data-prediction-live-status>{{ $r->status === 'done' ? 'Completed' : ($r->status === 'failed' ? 'Failed' : 'Preparing…') }}</span></td>
                                        <td>{{ $r->season }} {{ $r->target_month?->format('M Y') }} · {{ $r->farm_type }}</td>
                                        <td>{{ $num($r->area_hectares, ' ha') }}</td>
                                        @if ($r->status === 'done' && $r->isBaseline())
                                            {{-- No model passes the accuracy gate: the labelled average of past seasons (adviser-approved). --}}
                                            <td data-yield-method="baseline">{{ $num($r->predicted_yield, ' t/ha') }}
                                                @include('analysis.partials.yield-baseline', ['baseline' => (array) data_get($r->details, 'baseline'), 'compact' => true])
                                            </td>
                                            <td>{{ $num($r->total_tons, ' t') }}</td>
                                            <td>—</td>
                                            <td>—</td>
                                            @php $actual = $actuals[$r->id] ?? null; @endphp
                                            <td data-actual-provenance="{{ $actual['provenance'] ?? 'none' }}">
                                                @if (($actual['provenance'] ?? null) === \App\Support\RecordProvenance::VERIFIED)
                                                    {{ $num($actual['value'], ' t/ha') }}
                                                @else
                                                    No verified actual yield available
                                                @endif
                                            </td>
                                        @elseif ($r->status === 'done')
                                            <td>{{ $num($r->predicted_yield, ' t/ha') }} @include('components.unvalidated-estimate', ['compact' => true])</td>
                                            <td>{{ $num($r->total_tons, ' t') }}</td>
                                            <td>{{ $num($r->historical_average, ' t/ha') }}</td>
                                            <td>@if ($r->impact_level)<span @class(['badge', 'text-bg-success' => $r->impact_level === 'Favorable', 'text-bg-secondary' => $r->impact_level === 'Normal', 'text-bg-danger' => $r->impact_level === 'At Risk'])>{{ $r->impact_level }}</span>@else — @endif</td>
                                            {{-- Only a validated, separately measured record is an actual yield (App\Support\RecordProvenance). --}}
                                            @php $actual = $actuals[$r->id] ?? null; @endphp
                                            <td data-actual-provenance="{{ $actual['provenance'] ?? 'none' }}">
                                                @if (($actual['provenance'] ?? null) === \App\Support\RecordProvenance::VERIFIED)
                                                    {{ $num($actual['value'], ' t/ha') }}
                                                @else
                                                    No verified actual yield available
                                                    @if (($actual['provenance'] ?? null) === \App\Support\RecordProvenance::DERIVED)
                                                        <div class="small text-muted">Derived municipal allocation: {{ $num($actual['value'], ' t/ha') }}. A season total split across barangays, not a barangay measurement.</div>
                                                    @elseif ($actual)
                                                        <div class="small text-muted">Unverified MAO record: {{ $num($actual['value'], ' t/ha') }}. Not yet validated.</div>
                                                    @endif
                                                @endif
                                            </td>
                                        @elseif (in_array($r->status, ['queued', 'processing'], true))
                                            <td colspan="5" class="text-muted">Preparing…</td>
                                        @else
                                            <td colspan="5" class="text-muted small">{{ $r->error }}</td>
                                        @endif
                                        <td class="small">{{ $r->user?->name }}</td>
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
                                    <tr><td>{{ $row['date'] ?? '—' }}</td><td>{{ $row['barangay'] ?? '—' }}</td><td>{{ $row['season'] ?? '—' }}</td><td>{{ $num($row['predicted'], ' t/ha') }}</td><td>{{ $num($row['actual'], ' t/ha') }}</td><td>{{ ($row['difference'] > 0 ? '+' : '').$num($row['difference'], ' t/ha') }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
