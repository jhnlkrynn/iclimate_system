@php
    // Metrics are a result only when the evidence checks pass (App\Support\EvaluationEvidence). Otherwise, if the
    // municipal modeling benchmark report is available (ModelManagementService::lastReport), show that benchmark.
    $evidence = $evidence ?? \App\Support\EvaluationEvidence::assess((array) $evaluation);
    $verified = (bool) $evidence['verified'];
    $historicalRows = collect($evaluation['rows'] ?? []);
    $benchmark = is_array($benchmarkReport ?? null) && ! empty($benchmarkReport['results']) ? $benchmarkReport : null;
    $hasBenchmark = ! $verified && $benchmark !== null;
    $showComparison = $verified || $hasBenchmark;

    if ($verified) {
        $best = $evaluation['best_algorithm'] ?? 'Not available';
        $rows = $historicalRows->map(fn (array $row): array => $row + ['status' => ($row['algorithm'] ?? null) === $best ? 'Selected Model' : 'Compared', 'details' => []]);
        $source = $evaluation['source'] ?? [];
    } elseif ($hasBenchmark) {
        $bestKey = $benchmark['best'] ?? 'rf';
        $bestItem = collect($benchmark['results'])->firstWhere('key', $bestKey);
        $best = $bestItem['name'] ?? 'Random Forest';
        $holdoutYear = $benchmark['results'][0]['holdout_year'] ?? 2025;
        $algoSummaries = [
            'mlr' => [
                'summary' => 'Fits a linear equation relating seasonal and weather features to monthly rice yield.',
                'reason' => 'Included as the baseline linear benchmark for comparison against tree-based models.',
            ],
            'rf' => [
                'summary' => 'Ensemble of decision trees trained on bootstrapped subsets to capture non-linear weather-yield interactions.',
                'reason' => 'Selected as the best performing algorithm with the lowest Leave-One-Year-Out RMSE and MAE.',
            ],
            'gb' => [
                'summary' => 'Sequential boosting ensemble that builds trees to correct prior residual errors.',
                'reason' => 'Evaluated as a non-linear ensemble alternative; slightly higher LOYO error than Random Forest.',
            ],
        ];
        $rows = collect($benchmark['results'])->map(function (array $item) use ($bestKey, $holdoutYear, $algoSummaries): array {
            $key = (string) ($item['key'] ?? '');
            $loyo = (array) ($item['leave_one_year_out'] ?? []);
            $holdout = (array) ($item['holdout'] ?? []);
            $isBest = $key === $bestKey;
            $note = $algoSummaries[$key] ?? ['summary' => 'Evaluated on the iClimate municipal dataset.', 'reason' => 'Compared using identical splits.'];

            return [
                'algorithm' => $item['name'] ?? strtoupper($key),
                'rmse' => $loyo['rmse'] ?? null,
                'mae' => $loyo['mae'] ?? null,
                'r2' => $loyo['r2'] ?? null,
                'status' => $isBest ? 'Selected Model' : 'Compared',
                'details' => [
                    'summary' => $note['summary'],
                    'interpretation' => sprintf(
                        'LOYO (2020–2025): RMSE %s, MAE %s, R² %s · %d Holdout: RMSE %s, MAE %s.',
                        isset($loyo['rmse']) ? number_format((float) $loyo['rmse'], 4) : 'N/A',
                        isset($loyo['mae']) ? number_format((float) $loyo['mae'], 4) : 'N/A',
                        isset($loyo['r2']) ? number_format((float) $loyo['r2'], 4) : 'N/A',
                        (int) $holdoutYear,
                        isset($holdout['rmse']) ? number_format((float) $holdout['rmse'], 4) : 'N/A',
                        isset($holdout['mae']) ? number_format((float) $holdout['mae'], 4) : 'N/A'
                    ),
                    'reason' => $note['reason'],
                ],
            ];
        })->values();
        $source = [
            'computed_live' => true,
            'name' => 'iClimate ML Benchmark ('.($benchmark['dataset'] ?? 'iClimate_Modeling_Ready_TimeAware.csv').')',
            'type' => 'Leave-One-Year-Out & '.$holdoutYear.' Holdout',
            'dataset_path' => 'storage/datasets/'.($benchmark['dataset'] ?? 'iClimate_Modeling_Ready_TimeAware.csv'),
        ];
    } else {
        $best = 'Not available';
        $rows = collect();
        $source = $evaluation['source'] ?? [];
    }
@endphp

<x-app-layout>
    @if (($analyticsRun ?? null) && in_array($analyticsRun->status, ['pending', 'processing'], true))
        <div class="alert alert-info border" data-analytics-run="{{ route('analytics-runs.show', $analyticsRun) }}" data-prediction-realtime data-prediction-labels='{"requested":"Dataset requested","processing":"Dataset processing","completed":"Dataset completed","failed":"Dataset failed"}'>
            <strong data-prediction-status-text>Python is processing the dataset and model metrics.</strong> <span data-prediction-status-detail>This page will update automatically.</span>
        </div>
    @elseif (($analyticsRun ?? null)?->status === 'failed')
        <div class="alert alert-danger border"><strong>Dataset processing failed.</strong> {{ $analyticsRun->error }}</div>
    @endif
    <style>
        .me-hero {
            border-radius: 8px;
            padding: 1.35rem;
            margin-bottom: 1rem;
            color: var(--palette-ink);
            background: linear-gradient(135deg, #f6f9f7 0%, var(--sage-50) 60%, var(--sage-100) 100%);
            border: 1px solid var(--sage-100);
            box-shadow: 0 1rem 2.2rem rgb(var(--sage-900-rgb) / .08);
        }
        .me-hero .text-white-50 { color: #4a5c52 !important; }
        .me-panel {
            border: 1px solid var(--sage-100);
            border-radius: 8px;
            background: rgba(255,255,255,.96);
            box-shadow: 0 .8rem 1.8rem rgb(var(--sage-950-rgb) / .07);
            overflow: hidden;
        }
        .me-panel-header {
            padding: 1rem;
            border-bottom: 1px solid var(--sage-100);
            background: #f7fbf8;
        }
        .me-panel-body { padding: 1rem; }
        .me-eyebrow {
            color: var(--sage-300);
            font-size: .72rem;
            font-weight: 900;
            letter-spacing: .12em;
            text-transform: uppercase;
        }
        .me-stat {
            border: 1px solid var(--sage-100);
            border-radius: 8px;
            padding: .9rem;
            background: #fff;
            min-height: 110px;
        }
        .me-label {
            color: var(--sage-700);
            font-size: .72rem;
            font-weight: 900;
            letter-spacing: .06em;
            text-transform: uppercase;
        }
        .me-value {
            color: var(--palette-ink);
            font-size: 1.65rem;
            font-weight: 900;
            line-height: 1.1;
            margin-top: .35rem;
        }
        .me-table th {
            color: var(--sage-700);
            font-size: .72rem;
            letter-spacing: .07em;
            text-transform: uppercase;
        }
        .me-model-row { cursor: pointer; }
        .me-model-row:hover { background: #f7fbf8; }
        .me-detail-row { display: none; }
        .me-detail-row.open { display: table-row; }
        .me-detail-card {
            border: 1px solid var(--sage-100);
            border-left: 5px solid var(--sage-500);
            border-radius: 8px;
            padding: 1rem;
            background: #f7fbf8;
        }
        .me-detail-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .85rem;
        }
        .me-comparison-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .85rem;
            margin-top: .85rem;
        }
        .me-detail-block {
            border: 1px solid var(--sage-100);
            border-radius: 8px;
            background: #fff;
            padding: .85rem;
        }
        .me-details-btn {
            border: 1px solid var(--sage-200);
            border-radius: 999px;
            background: #fff;
            color: var(--sage-700);
            padding: .28rem .62rem;
            font-size: .76rem;
            font-weight: 900;
        }
        .me-compare-top {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            align-items: end;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }
        .me-compare-count { width: min(220px, 100%); }
        .me-compare-card {
            border: 1px solid var(--sage-100);
            border-radius: 8px;
            background: #fff;
            padding: 1rem;
            min-height: 100%;
        }
        .me-model-brand {
            display: flex;
            align-items: center;
            gap: .75rem;
        }
        .me-model-logo {
            width: 64px;
            height: 64px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            color: var(--sage-800);
            background: #f7fbf8;
            border: 1px solid var(--sage-100);
            box-shadow: 0 .45rem .9rem rgb(var(--sage-950-rgb) / .1);
            flex: 0 0 auto;
        }
        .me-model-logo svg {
            width: 48px;
            height: 48px;
        }
        .me-model-logo.linear { background: linear-gradient(180deg, #f8fcff, #e8f4fa); }
        .me-model-logo.forest { background: linear-gradient(180deg, #f4fff7, var(--sage-100)); }
        .me-model-logo.boosting { background: linear-gradient(180deg, #fffaf0, #fbebcf); }
        .me-compare-select {
            border: 1px solid var(--sage-200);
            border-radius: 8px;
            padding: 1rem;
            background: #fff;
            min-height: 90px;
        }
        .me-compare-metrics {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .5rem;
            margin-top: .8rem;
        }
        .me-compare-metric {
            border-radius: 8px;
            background: #f7fbf8;
            padding: .65rem;
        }
        .me-plain-note {
            border: 1px solid var(--sage-100);
            border-radius: 8px;
            background: #fff;
            padding: .85rem;
            margin-top: .85rem;
            color: var(--sage-700);
        }
        .me-selected {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: .32rem .62rem;
            color: var(--sage-700);
            background: var(--sage-100);
            font-size: .76rem;
            font-weight: 900;
        }
        .me-compared {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: .32rem .62rem;
            color: #6b5b17;
            background: #fff4cf;
            font-size: .76rem;
            font-weight: 900;
        }
        .me-feature {
            display: inline-flex;
            border-radius: 999px;
            padding: .36rem .65rem;
            margin: .16rem;
            background: var(--sage-50);
            color: var(--sage-700);
            font-size: .78rem;
            font-weight: 800;
        }
        @media (max-width: 991.98px) {
            .me-detail-grid, .me-comparison-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 767.98px) {
            .me-hero { padding: 1rem; margin-bottom: .85rem; }
            .me-panel-header, .me-panel-body { padding: .75rem; }
            .me-stat { padding: .75rem; min-height: auto; }
            .me-value { font-size: 1.4rem; }
            .row.g-3.mb-4 { margin-bottom: 1rem !important; }
            .me-panel.mb-4 { margin-bottom: 1rem !important; }
            .me-compare-top { margin-bottom: .75rem; }
            .me-compare-select { padding: .75rem; min-height: auto; }
            .me-detail-card { padding: .75rem; }
            .me-detail-block { padding: .65rem; }
            .ic-table-card details.ic-collapse { margin-bottom: 0; }
            .ic-table-card details.ic-collapse > summary { padding: .55rem .75rem; margin-bottom: .5rem; font-size: .82rem; }
        }
            .me-lede { color: #4a5c52; }
    </style>

    {{-- 2026-11 Figma "Dashboard Redesign": the Forecast module hero, then the report card (title moved to an h2). --}}
    <div class="rd-me">
    @include('partials.staff.forecast-hero', ['title' => __('redesign.staff.model.title'), 'lede' => __('redesign.staff.model.lede')])
    @include('partials.manuscript-tabs', ['group' => 'analysis', 'label' => 'Predictions and analysis'])
    <section class="me-hero">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-end">
            <div>
                <div class="me-eyebrow mb-2">Model Evaluation Report</div>
                <h2 class="h2 fw-bold mb-2">Rice Yield Algorithm Comparison</h2>
        <p class="mb-0 me-lede" style="max-width: 820px;">
                    @if ($verified)
                        Metrics on this page are computed by the iClimate ML service from validated rice and climate records, testing each season separately.
                    @elseif ($hasBenchmark)
                        Metrics on this page are computed by the iClimate ML service from {{ (int) ($benchmark['rows'] ?? 60) }} monthly municipal modeling records (2020–2025), using Leave-One-Year-Out cross-validation and a {{ $benchmark['results'][0]['holdout_year'] ?? 2025 }} holdout test.
                    @else
                        Model accuracy is shown here only when enough verified records exist to test it fairly. Until then this page lists the records on file and what is missing.
                    @endif
                </p>
            </div>
            <span class="badge text-bg-light border px-3 py-2 rd-me-badge">@if ($hasBenchmark)Benchmark ({{ (int) ($benchmark['rows'] ?? 60) }} records) · @elseif (! $verified)@include('dashboards.mao.icon', ['name' => 'alert'])Evaluation unavailable · @endif Selected: {{ $best }}</span>
        </div>
    </section>

    @unless ($showComparison)
        @php
            $rdHave = (int) ($evidence['rice']['verified'] ?? 0);
            $rdNeed = max(1, (int) ($evidence['minimum'] ?? 1));
        @endphp
        <div class="alert alert-warning rd-me-warn" role="status" data-insufficient-evidence>
            <span class="rd-me-warn-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => 'alert'])</span>
            <div class="rd-me-warn-text">
                <strong>{{ $evidence['headline'] }}.</strong> Model accuracy cannot be evaluated yet.
                <ul class="mb-0 mt-2">
                    @foreach ($evidence['reasons'] as $reason)
                        <li>{{ $reason }}</li>
                    @endforeach
                </ul>
            </div>
            {{-- Validation readiness: verified records against the minimum the evidence check needs. --}}
            <div class="rd-me-ready">
                <p><span>Validation readiness</span><strong>{{ $rdHave }} of {{ $rdNeed }}</strong></p>
                <i aria-hidden="true"><b style="width: {{ min(100, round($rdHave / $rdNeed * 100)) }}%"></b></i>
                <small>{{ max(0, $rdNeed - $rdHave) === 0 ? 'Enough verified records' : max(0, $rdNeed - $rdHave).' verified records still needed' }}</small>
            </div>
        </div>
    @endunless

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="me-stat rd-me-stat">
                <span class="rd-me-stat-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => 'report'])</span>
                @if ($hasBenchmark)
                    <div class="me-label">Modeling Observations</div>
                    <div class="me-value" data-verified-observations>{{ (int) ($benchmark['rows'] ?? 60) }}</div>
                    <div class="small text-muted mt-2">Municipal monthly records (2020–2025). Barangay-level verified: {{ $evidence['rice']['verified'] }} of {{ $evidence['minimum'] }}.</div>
                @else
                    <div class="me-label">Verified Observations</div>
                    <div class="me-value" data-verified-observations>{{ $evidence['rice']['verified'] }}</div>
                    <div class="small text-muted mt-2">Validated, separately measured rice records. At least {{ $evidence['minimum'] }} are needed.</div>
                @endif
            </div>
        </div>
        <div class="col-md-4">
            <div class="me-stat rd-me-stat">
                <span class="rd-me-stat-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => 'chart'])</span>
                <div class="me-label">Metric Source</div>
                <div class="me-value" style="font-size: 1.15rem;">{{ $showComparison && ($source['computed_live'] ?? false) ? ($verified ? 'Live Evaluation' : 'ML Benchmark') : 'Unavailable' }}</div>
                <div class="small text-muted mt-2">{{ $source['name'] ?? 'iClimate ML service' }}</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="me-stat rd-me-stat">
                <span class="rd-me-stat-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => 'sprout'])</span>
                <div class="me-label">Best Performing Algorithm</div>
                <div class="me-value" style="font-size: 1.15rem;">{{ $best }}</div>
                <div class="small text-muted mt-2">Active yield model is deployed for predictions.</div>
            </div>
        </div>
    </div>

    <div class="me-panel mb-4" data-record-provenance>
        <div class="me-panel-header">
            <h2 class="h5 fw-bold mb-1">Rice Records by Source</h2>
            <div class="small text-muted">Only verified observations count as evidence of model accuracy. {{ $evidence['rice']['seasons'] }} {{ $evidence['rice']['seasons'] === 1 ? 'season is' : 'seasons are' }} covered by the records that are not sample data.</div>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0 me-table">
                <thead><tr><th>Source</th><th class="text-end">Records</th><th>Evaluation use</th><th>Meaning</th></tr></thead>
                <tbody>
                    @foreach (\App\Support\RecordProvenance::LABELS as $class => $label)
                        {{-- Only verified observations are evidence (App\Support\EvaluationEvidence); the rest are excluded. --}}
                        <tr data-provenance="{{ $class }}"><td class="fw-bold">{{ $label }}</td><td class="text-end">{{ $evidence['rice'][$class] }}</td><td><span @class(['rd-me-use', 'is-counted' => $class === \App\Support\RecordProvenance::VERIFIED])>{{ $class === \App\Support\RecordProvenance::VERIFIED ? 'Counts when available' : 'Excluded' }}</span></td><td class="small text-muted">{{ \App\Support\RecordProvenance::NOTES[$class] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($showComparison)
    <div class="me-panel mb-4">
        <div class="me-panel-header">
            <h2 class="h5 fw-bold mb-1">Algorithm Metrics</h2>
            <div class="small text-muted">{{ $evaluation['message'] ?? ($hasBenchmark ? 'Leave-One-Year-Out cross-validation across 2020–2025 ('.(int) ($benchmark['rows'] ?? 60).' monthly records) and '.($benchmark['results'][0]['holdout_year'] ?? 2025).' holdout test.' : 'Model evaluation summary.') }}</div>
        </div>
        <div class="table-responsive ic-table-hide-mobile">
            <table class="table table-hover align-middle mb-0 me-table">
                <thead>
                    <tr>
                        <th>Algorithm</th>
                        <th class="text-end">RMSE</th>
                        <th class="text-end">MAE</th>
                        <th class="text-end">R²</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $index => $row)
                        <tr class="me-model-row" data-model-row="{{ $index }}" tabindex="0" aria-expanded="false" aria-controls="modelDetails{{ $index }}">
                            <td class="fw-bold">{{ $row['algorithm'] }}</td>
                            <td class="text-end">{{ is_null($row['rmse']) ? 'N/A' : number_format((float) $row['rmse'], 6) }}</td>
                            <td class="text-end">{{ is_null($row['mae']) ? 'N/A' : number_format((float) $row['mae'], 6) }}</td>
                            <td class="text-end">{{ is_null($row['r2']) ? 'N/A' : number_format((float) $row['r2'], 6) }}</td>
                            <td>
                                <span class="{{ $row['status'] === 'Selected Model' ? 'me-selected' : 'me-compared' }}">
                                    {{ $row['status'] }}
                                </span>
                                <button class="me-details-btn ms-2" type="button" data-details-button="{{ $index }}">Details</button>
                            </td>
                        </tr>
                        <tr id="modelDetails{{ $index }}" class="me-detail-row" data-model-details="{{ $index }}">
                            <td colspan="5">
                                <div class="me-detail-card">
                                    <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
                                        <div>
                                            <div class="me-label">Model Details</div>
                                            <div class="h5 fw-bold mb-0">{{ $row['algorithm'] }}</div>
                                        </div>
                                        <div class="small text-muted">Metric source: live cross-validated evaluation</div>
                                    </div>
                                    <div class="me-detail-grid">
                                        <div class="me-detail-block">
                                            <div class="me-label mb-2">What It Is</div>
                                            <div>{{ $row['details']['summary'] ?? 'No model details available.' }}</div>
                                        </div>
                                        <div class="me-detail-block">
                                            <div class="me-label mb-2">Metric Meaning</div>
                                            <div>{{ $row['details']['interpretation'] ?? 'No interpretation available.' }}</div>
                                        </div>
                                        <div class="me-detail-block">
                                            <div class="me-label mb-2">Why We Chose This</div>
                                            <div>{{ $row['details']['reason'] ?? 'No defense note available.' }}</div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="me-panel-body ic-table-cards">
            @foreach($rows as $index => $row)
                <div class="ic-table-card">
                    <div class="ic-table-card-row"><div class="ic-table-card-label">Algorithm</div><div class="ic-table-card-value fw-bold">{{ $row['algorithm'] }}</div></div>
                    <div class="ic-table-card-row"><div class="ic-table-card-label">RMSE</div><div class="ic-table-card-value">{{ is_null($row['rmse']) ? 'N/A' : number_format((float) $row['rmse'], 6) }}</div></div>
                    <div class="ic-table-card-row"><div class="ic-table-card-label">MAE</div><div class="ic-table-card-value">{{ is_null($row['mae']) ? 'N/A' : number_format((float) $row['mae'], 6) }}</div></div>
                    <div class="ic-table-card-row"><div class="ic-table-card-label">R&sup2;</div><div class="ic-table-card-value">{{ is_null($row['r2']) ? 'N/A' : number_format((float) $row['r2'], 6) }}</div></div>
                    <div class="ic-table-card-row"><div class="ic-table-card-label">Status</div><div class="ic-table-card-value"><span class="{{ $row['status'] === 'Selected Model' ? 'me-selected' : 'me-compared' }}">{{ $row['status'] }}</span></div></div>
                    <details class="ic-collapse">
                        <summary><span class="ic-collapse-title">Model Details</span></summary>
                        <div class="me-detail-card">
                            <div class="me-detail-block mb-2">
                                <div class="me-label mb-2">What It Is</div>
                                <div>{{ $row['details']['summary'] ?? 'No model details available.' }}</div>
                            </div>
                            <div class="me-detail-block mb-2">
                                <div class="me-label mb-2">Metric Meaning</div>
                                <div>{{ $row['details']['interpretation'] ?? 'No interpretation available.' }}</div>
                            </div>
                            <div class="me-detail-block">
                                <div class="me-label mb-2">Why We Chose This</div>
                                <div>{{ $row['details']['reason'] ?? 'No defense note available.' }}</div>
                            </div>
                        </div>
                    </details>
                </div>
            @endforeach
        </div>
    </div>

    <details class="ic-collapse">
        <summary><span class="ic-collapse-title">Side-by-Side Model Comparison</span></summary>
    <div class="me-panel mb-4">
        <div class="me-panel-header">
            <h2 class="h5 fw-bold mb-1">Side-by-Side Model Comparison</h2>
            <div class="small text-muted">Choose two or three different models. Already selected models are removed from the other dropdowns.</div>
        </div>
        <div class="me-panel-body">
            <div class="me-plain-note mb-3">
                <strong>Simple guide:</strong> Lower RMSE and MAE means fewer prediction mistakes. Higher R² means the model understands more of the rice-yield pattern. The best model is the one with the smallest errors and strongest pattern score.
            </div>
            <div class="me-compare-top">
                <div class="me-compare-count">
                    <label class="me-label mb-2 d-block" for="comparisonCount">Compare</label>
                    <select id="comparisonCount" class="form-select">
                        <option value="2">Two models</option>
                        <option value="3" selected>Three models</option>
                    </select>
                </div>
            </div>
            <div id="comparisonSelectors" class="me-comparison-grid mb-3">
                @for($i = 0; $i < 3; $i++)
                    <div class="model-select-wrap me-compare-select" data-select-wrap="{{ $i }}">
                        <label class="me-label mb-2 d-block" for="modelSelect{{ $i }}">Model {{ $i + 1 }}</label>
                        <select id="modelSelect{{ $i }}" class="form-select" data-model-select="{{ $i }}">
                            @foreach($rows as $row)
                                <option value="{{ $row['algorithm'] }}" @selected($loop->index === $i)>{{ $row['algorithm'] }}</option>
                            @endforeach
                        </select>
                    </div>
                @endfor
            </div>
            <div id="comparisonOutput" class="me-comparison-grid"></div>
        </div>
    </div>
    </details>

    @elseif ($evidence['historical'])
    {{-- A run that did compute figures stays readable as a record of what was run, never as a result. --}}
    <details class="ic-collapse" data-historical-evaluation>
        <summary><span class="ic-collapse-title">Earlier evaluation run (unverified)</span></summary>
        <div class="me-panel mb-4">
            <div class="me-panel-header">
                <h2 class="h5 fw-bold mb-1">Earlier evaluation run (unverified)</h2>
                <div class="small text-muted">
                    Historical record{{ ($analyticsRun ?? null)?->completed_at ? ' of '.$analyticsRun->completed_at->timezone('Asia/Manila')->format('M j, Y') : '' }},
                    {{ (int) ($evaluation['sample_count'] ?? 0) }} rows used. These figures are not a measure of model accuracy.
                </div>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 me-table">
                    <thead><tr><th>Algorithm</th><th class="text-end">RMSE</th><th class="text-end">MAE</th><th class="text-end">R²</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($historicalRows as $row)
                            <tr>
                                <td>{{ $row['algorithm'] ?? '' }}</td>
                                @foreach (['rmse', 'mae', 'r2'] as $metric)
                                    <td class="text-end">{{ is_numeric($row[$metric] ?? null) ? number_format((float) $row[$metric], 4) : 'N/A' }}</td>
                                @endforeach
                                <td><span class="me-compared">Unverified</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </details>
    @endif

    @include('model-evaluation._breakdown')

    <details class="ic-collapse">
        <summary><span class="ic-collapse-title">Methodology &amp; Sources</span></summary>
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="me-panel h-100">
                <div class="me-panel-header">
                    <h2 class="h5 fw-bold mb-1">Evaluation Method</h2>
                    <div class="small text-muted">{{ $showComparison ? 'How the metrics above were computed.' : 'How an evaluation is run. No validated result is available yet.' }}</div>
                </div>
                <div class="me-panel-body">
                    <p class="mb-2">
                        This page shows a candidate-schema comparison of Multiple Linear Regression, Random Forest, and Gradient Boosting on the current exported training data, using MAE, RMSE, and R². The strongest candidate result is highlighted for comparison only; it does not establish the accuracy of the separately deployed <strong>Active yield model</strong>.
                    </p>
                    <p class="mb-0 text-muted">
                        Lower RMSE and MAE indicate smaller prediction error. Higher R² indicates better explanation of yield variation. The deployed system uses the saved trained model artifact for rice yield prediction.
                    </p>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="me-panel h-100">
                <div class="me-panel-header">
                    <h2 class="h5 fw-bold mb-1">Input Features</h2>
                    <div class="small text-muted">Variables used for the comparison, and what each one means.</div>
                </div>
                <div class="me-panel-body" style="display: flex; flex-direction: column; gap: .6rem;">
                    @forelse((! empty($evaluation['features']) ? $evaluation['features'] : ($benchmark['features'] ?? [])) as $feature)
                        <div class="me-detail-block">
                            <span class="me-feature">{{ $feature['label'] ?? $feature }}@if(! empty($feature['unit'])) ({{ $feature['unit'] }})@endif</span>
                            @if(! empty($feature['description']))
                                <div class="small mt-2">{{ $feature['description'] }}</div>
                            @endif
                            @if(! empty($feature['behavior']))
                                <div class="small text-muted mt-1">{{ $feature['behavior'] }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="small text-muted">No feature list available.</div>
                    @endforelse
                </div>
            </div>
        </div>
        @if($evaluation['ready'] ?? false)
            @if(! empty($evaluation['schema_caveat']))
                <div class="col-12">
                    <div class="alert alert-warning mb-0">
                        <strong>Schema notice:</strong> {{ $evaluation['schema_caveat'] }}
                    </div>
                </div>
            @endif
        @endif
        @include('model-evaluation._deployed')
        {{-- Hidden for now (config iclimate.model_evaluation_candidate_ui): the candidate model and the season
             retraining report. The partial, the report file and the retrain script are kept. --}}
        @if (config('iclimate.model_evaluation_candidate_ui'))
            @include('model-evaluation._candidate')
        @endif
        <div class="col-12">
            <div class="me-panel">
                <div class="me-panel-header">
                    <h2 class="h5 fw-bold mb-1">Source Evidence</h2>
                    <div class="small text-muted">Where the displayed model comparison values come from.</div>
                </div>
                <div class="me-panel-body">
                    <div class="row g-3">
                        <div class="col-lg-4">
                            <div class="me-label">Evaluation Service</div>
                            <div class="fw-bold">{{ $source['name'] ?? 'iClimate ML service' }}</div>
                            <div class="small text-muted">{{ $source['type'] ?? 'Live cross-validated evaluation' }}</div>
                        </div>
                        <div class="col-lg-4">
                            <div class="me-label">Training Data Export</div>
                            <div class="small">
                                <code>{{ $source['dataset_path'] ?? 'Not available — run php artisan iclimate:export-yield-data' }}</code>
                            </div>
                        </div>
                        <div class="col-lg-4">
                            <div class="me-label">Deployed Model Artifact</div>
                            <div class="small"><strong>Active yield model</strong></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </details>

    {{-- MAO/IT – Kaye: predicted against actual yield from farmers' harvest records. Shown only; nothing retrains by itself. --}}
    @php $retraining = $retraining ?? ['count' => 0, 'rows' => collect()]; @endphp
    <section class="card border-0 shadow-sm mt-4" aria-labelledby="meRetrainTitle" data-retraining-data>
        <div class="card-body">
            <h2 class="h5 fw-bold mb-1" id="meRetrainTitle">Data for Future Retraining</h2>
            <p class="text-muted mb-3">Harvests where a farmer recorded the actual yield, beside the yield the model predicted. This data is only listed here. The model is not retrained automatically.</p>
            @if ($evidence['harvests']['demo'] > 0)
                <p class="small text-muted mb-3" data-demo-harvests-excluded>Sample records are not counted here ({{ number_format($evidence['harvests']['demo']) }} left out). The figures below are farmer-reported and not validated by MAO.</p>
            @endif
            <p class="h4 fw-bold mb-3" data-retraining-count>{{ $retraining['count'] }} <span class="fs-6 fw-normal text-muted">{{ $retraining['count'] === 1 ? 'correction on record' : 'corrections on record' }}@if ($retraining['count'] > 0) · average miss {{ number_format($retraining['error'], 2) }} t/ha @endif</span></p>
            @if ($retraining['count'] === 0)
                <x-no-data note="No farmer has recorded a harvest with a predicted yield yet." />
            @else
                <div class="table-responsive" style="max-height: 420px;">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Harvested</th><th>Barangay</th><th>Season</th><th>Farm type</th><th class="text-end">Predicted (t/ha)</th><th class="text-end">Actual (t/ha)</th><th class="text-end">Difference</th></tr></thead>
                        <tbody>
                            @foreach ($retraining['rows']->take(100) as $row)
                                <tr><td class="text-nowrap">{{ $row['date'] }}</td><td>{{ $row['barangay'] }}</td><td>{{ $row['season'] }}</td><td>{{ $row['farm_type'] }}</td>
                                    <td class="text-end">{{ number_format($row['predicted'], 2) }}</td><td class="text-end">{{ number_format($row['actual'], 2) }}</td>
                                    <td class="text-end">{{ $row['difference'] > 0 ? '+' : '' }}{{ number_format($row['difference'], 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    <script @nonce>
        document.addEventListener('DOMContentLoaded', () => {
            const modelRows = @json($rows->values());
            const closeOthers = (current) => {
                document.querySelectorAll('[data-model-details]').forEach((row) => {
                    if (row.dataset.modelDetails !== current) row.classList.remove('open');
                });
                document.querySelectorAll('[data-model-row]').forEach((row) => {
                    if (row.dataset.modelRow !== current) row.setAttribute('aria-expanded', 'false');
                });
            };

            const toggleDetails = (id) => {
                const detail = document.querySelector(`[data-model-details="${id}"]`);
                const row = document.querySelector(`[data-model-row="${id}"]`);
                if (!detail || !row) return;
                const shouldOpen = !detail.classList.contains('open');
                closeOthers(id);
                detail.classList.toggle('open', shouldOpen);
                row.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
            };

            document.querySelectorAll('[data-model-row]').forEach((row) => {
                row.addEventListener('click', () => toggleDetails(row.dataset.modelRow));
                row.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        toggleDetails(row.dataset.modelRow);
                    }
                });
            });

            document.querySelectorAll('[data-details-button]').forEach((button) => {
                button.addEventListener('click', (event) => {
                    event.stopPropagation();
                    toggleDetails(button.dataset.detailsButton);
                });
            });

            const comparisonCount = document.getElementById('comparisonCount');
            const comparisonOutput = document.getElementById('comparisonOutput');
            const comparisonSelectors = document.getElementById('comparisonSelectors');
            const selects = [...document.querySelectorAll('[data-model-select]')];
            const wraps = [...document.querySelectorAll('[data-select-wrap]')];
            const findModel = (name) => modelRows.find((row) => row.algorithm === name) || modelRows[0];
            const formatMetric = (value) => Number(value).toFixed(6);
            const escapeHtml = (value) => String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
            const logoClass = (name) => {
                if (name.includes('Linear')) return 'linear';
                if (name.includes('Random Forest')) return 'forest';
                return 'boosting';
            };
            const logoSvg = (name) => {
                if (name.includes('Linear')) {
                    return `<svg viewBox="0 0 64 64" fill="none" aria-hidden="true">
                        <rect x="10" y="8" width="44" height="48" rx="4" fill="#ffffff" stroke="#9cc8dc" stroke-width="2"/>
                        <path d="M18 48h30M18 18v30" stroke="#7ea9ba" stroke-width="2" stroke-linecap="round"/>
                        <path d="M19 42 27 35l7-5 13-13" stroke="#2f6f8f" stroke-width="3" stroke-linecap="round"/>
                        <circle cx="22" cy="41" r="2.4" fill="#6fb8e0"/>
                        <circle cx="30" cy="33" r="2.4" fill="#6fb8e0"/>
                        <circle cx="40" cy="25" r="2.4" fill="#6fb8e0"/>
                        <path d="M21 22h7M21 27h5" stroke="#c0d8e3" stroke-width="2" stroke-linecap="round"/>
                    </svg>`;
                }
                if (name.includes('Random Forest')) {
                    return `<svg viewBox="0 0 64 64" fill="none" aria-hidden="true">
                        <path d="M8 51h48" stroke="{{ config('palette.sage.300') }}" stroke-width="3" stroke-linecap="round"/>
                        <path d="M20 50V31M32 50V24M45 50V34" stroke="#8a5a2b" stroke-width="4" stroke-linecap="round"/>
                        <circle cx="20" cy="27" r="11" fill="{{ config('palette.sage.500') }}"/>
                        <circle cx="32" cy="20" r="13" fill="{{ config('palette.sage.700') }}"/>
                        <circle cx="45" cy="30" r="10" fill="{{ config('palette.sage.400') }}"/>
                        <path d="M15 28c3-4 7-5 11-3M27 20c5-5 11-5 16 0M40 31c3-3 7-3 10 0" stroke="{{ config('palette.sage.100') }}" stroke-width="2" stroke-linecap="round" opacity=".75"/>
                    </svg>`;
                }
                return `<svg viewBox="0 0 64 64" fill="none" aria-hidden="true">
                    <rect x="11" y="11" width="42" height="42" rx="4" fill="#fffdf7" stroke="#e3c078" stroke-width="2"/>
                    <path d="M18 47h29M18 20v27" stroke="#b68a36" stroke-width="2" stroke-linecap="round"/>
                    <rect x="22" y="39" width="6" height="8" rx="1.5" fill="{{ config('palette.sage.300') }}"/>
                    <rect x="31" y="32" width="6" height="15" rx="1.5" fill="#4B7185"/>
                    <rect x="40" y="23" width="6" height="24" rx="1.5" fill="{{ config('palette.sage.700') }}"/>
                    <path d="M21 36c7-1 13-5 21-14" stroke="{{ config('palette.sage.800') }}" stroke-width="3" stroke-linecap="round"/>
                    <path d="M39 21h7v7" stroke="{{ config('palette.sage.800') }}" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>`;
            };

            const renderComparison = () => {
                if (!comparisonCount || !comparisonOutput) return;
                const count = Number(comparisonCount.value);
                wraps.forEach((wrap, index) => wrap.style.display = index < count ? '' : 'none');
                const selected = selects.slice(0, count).map((select) => findModel(select.value)).filter(Boolean);
                if (!selected.length) {
                    comparisonOutput.innerHTML = '<div class="small text-muted">No model metrics yet. Comparison appears once the ML service returns evaluation results.</div>';
                    return;
                }

                if (comparisonSelectors) comparisonSelectors.style.gridTemplateColumns = `repeat(${count}, minmax(0, 1fr))`;
                comparisonOutput.style.gridTemplateColumns = `repeat(${count}, minmax(0, 1fr))`;
                comparisonOutput.innerHTML = selected.map((model) => `
                    <div class="me-compare-card">
                        <div class="d-flex justify-content-between gap-2 align-items-start">
                            <div class="me-model-brand">
                                <div class="me-model-logo ${logoClass(model.algorithm)}">${logoSvg(model.algorithm)}</div>
                                <div>
                                    <div class="me-label">Algorithm</div>
                                    <div class="h5 fw-bold mb-0">${escapeHtml(model.algorithm)}</div>
                                </div>
                            </div>
                            <span class="${model.status === 'Selected Model' ? 'me-selected' : 'me-compared'}">${escapeHtml(model.status)}</span>
                        </div>
                        <div class="me-compare-metrics">
                            <div class="me-compare-metric"><div class="me-label">RMSE</div><div class="fw-bold">${formatMetric(model.rmse)}</div><div class="small text-muted">Lower is better</div></div>
                            <div class="me-compare-metric"><div class="me-label">MAE</div><div class="fw-bold">${formatMetric(model.mae)}</div><div class="small text-muted">Lower is better</div></div>
                            <div class="me-compare-metric"><div class="me-label">R²</div><div class="fw-bold">${formatMetric(model.r2)}</div><div class="small text-muted">Higher is better</div></div>
                        </div>
                        <div class="small text-muted mt-3">${escapeHtml(model.details?.interpretation || '')}</div>
                    </div>
                `).join('');
            };

            const syncAvailableOptions = () => {
                if (!comparisonCount) return;
                const count = Number(comparisonCount.value);
                const selectedValues = selects.slice(0, count).map((select) => select.value);

                selects.forEach((select, index) => {
                    const current = select.value;

                    [...select.options].forEach((option) => {
                        option.hidden = index < count
                            && option.value !== current
                            && selectedValues.includes(option.value);
                    });

                    if (index >= count) {
                        [...select.options].forEach((option) => option.hidden = false);
                        return;
                    }

                    if (selectedValues.indexOf(current) !== index) {
                        const replacement = [...select.options].find((option) => ! selectedValues.includes(option.value));
                        if (replacement) select.value = replacement.value;
                    }
                });
            };

            comparisonCount?.addEventListener('change', renderComparison);
            selects.forEach((select) => select.addEventListener('change', () => {
                syncAvailableOptions();
                renderComparison();
            }));
            comparisonCount?.addEventListener('change', syncAvailableOptions);
            syncAvailableOptions();
            renderComparison();
        });
    </script>
    @if (($analyticsRun ?? null) && in_array($analyticsRun->status, ['pending', 'processing'], true))
        <script @nonce>
            (() => {
                const banner = document.querySelector('[data-analytics-run]');
                if (!banner) return;
                window.setInterval(async () => {
                    try {
                        const response = await fetch(banner.dataset.analyticsRun, { headers: { Accept: 'application/json' }, loader: false });
                        const run = await response.json();
                        window.iClimatePredictionApply?.(banner, run);
                        banner.dispatchEvent(new CustomEvent('iclimate:prediction-poll', { detail: { element: banner, run } }));
                    } catch (_) {}
                }, 2500);
            })();
        </script>
    @endif
    </div>{{-- .rd-me --}}
</x-app-layout>
