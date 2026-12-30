{{-- Records of Losses: every harvest below its expected yield (App\Services\Reports\HarvestLosses). No cause is stated,
     because the harvest record does not hold one. --}}
@php
    $losses = app(\App\Services\Reports\HarvestLosses::class)->build(auth()->user(), request()->query('loss_season'), request()->query('loss_barangay'));
    $lossTotals = $losses['totals'];
    $lossSamples = \App\Services\Risk\HeatMapCases::includesSamples();   // presentation copy: one line below the table instead of a mark per row
    $lossFiltered = $losses['season'] !== null || $losses['barangay'] !== null;
    $lossRows = new \Illuminate\Pagination\LengthAwarePaginator(
        $losses['rows']->forPage($lossPage = max(1, (int) request()->integer('loss_page', 1)), 25), $losses['rows']->count(), 25, $lossPage,
        ['path' => url()->current(), 'pageName' => 'loss_page', 'query' => request()->except('loss_page'), 'fragment' => 'records-of-losses']);
    $two = fn (?float $value): string => $value === null ? '—' : number_format($value, 2);
@endphp
<section class="card no-lift" id="records-of-losses" aria-labelledby="lossesTitle" data-report-losses>
    <div class="card-header py-3">
        <h2 class="h6 fw-bold mb-1" id="lossesTitle">Records of Losses</h2>
        <p class="small text-muted mb-0">Harvests where the actual yield was below the expected yield. Loss = expected yield − actual yield. Tons lost = loss × farm area. The cause of a loss is not recorded.</p>
    </div>
    @if ($losses['recorded'] === 0)
        <div class="card-body" data-losses-empty>
            <p class="fw-bold mb-1">No losses on record</p>
            <p class="text-muted mb-0">No recorded harvest is below its expected yield. A harvest is listed here when it has both an expected and an actual yield.</p>
        </div>
    @else
        <div class="card-body pb-2">
            <form method="GET" action="{{ url()->current() }}#records-of-losses" class="row g-2 align-items-end">
                @foreach (request()->except(['loss_season', 'loss_barangay', 'loss_page']) as $name => $value)
                    @if (is_scalar($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
                @endforeach
                <div class="col-sm-5 col-lg-3">
                    <label class="form-label fw-semibold" for="lossSeason">Harvest season</label>
                    <select class="form-select" id="lossSeason" name="loss_season">
                        <option value="">All seasons</option>
                        @foreach ($losses['seasons'] as $key => $label)<option value="{{ $key }}" @selected($losses['season'] === $key)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-5 col-lg-3">
                    <label class="form-label fw-semibold" for="lossBarangay">Barangay</label>
                    <select class="form-select" id="lossBarangay" name="loss_barangay">
                        <option value="">All barangays</option>
                        @foreach ($losses['barangays'] as $name)<option value="{{ $name }}" @selected($losses['barangay'] === $name)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-auto d-flex gap-2">
                    <button class="btn btn-primary text-nowrap" type="submit" style="min-width: 5rem">Show</button>
                    @if ($lossFiltered)<a class="btn report-white-action" href="{{ url()->current() }}?{{ http_build_query(request()->except(['loss_season', 'loss_barangay', 'loss_page'])) }}#records-of-losses">Clear</a>@endif
                </div>
            </form>
        </div>
        @if ($losses['rows']->isEmpty())
            <div class="card-body" data-losses-empty>
                <p class="fw-bold mb-1">No losses for this season and barangay</p>
                <p class="text-muted mb-0">Choose another season or barangay, or press Clear to see all records.</p>
            </div>
        @else
            <div class="card-body pt-2">
                <div class="report-summary-grid" data-losses-totals>
                    <div class="report-stat"><div class="report-stat-label">Harvests with a loss</div><div class="h5 fw-bold mb-0 mt-2">{{ number_format($lossTotals['harvests']) }}</div></div>
                    <div class="report-stat"><div class="report-stat-label">Average loss</div><div class="h5 fw-bold mb-0 mt-2">{{ $two($lossTotals['loss']) }} t/ha</div></div>
                    <div class="report-stat"><div class="report-stat-label">Total tons lost</div><div class="h5 fw-bold mb-0 mt-2">{{ $lossTotals['tons'] === null ? 'No farm area on file' : $two($lossTotals['tons']).' tons' }}</div></div>
                </div>
                @if ($lossTotals['without_area'] > 0 && $lossTotals['tons'] !== null)
                    <p class="small text-muted mb-0 mt-2">{{ $lossTotals['without_area'] }} {{ \Illuminate\Support\Str::plural('harvest', $lossTotals['without_area']) }} without a farm area {{ $lossTotals['without_area'] === 1 ? 'is' : 'are' }} not in the total tons.</p>
                @endif
                @if ($lossTotals['demo'] > 0 && ! $lossSamples)
                    <p class="small fw-semibold mb-0 mt-2" data-losses-demo>{{ number_format($lossTotals['demo']) }} of these {{ number_format($lossTotals['harvests']) }} harvests are demo records from test accounts, not real losses.</p>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Farmer</th><th>Barangay</th><th>Season</th><th>Harvest date</th><th class="text-end">Expected yield (t/ha)</th><th class="text-end">Actual yield (t/ha)</th><th class="text-end">Loss (t/ha)</th><th class="text-end">Loss (%)</th><th class="text-end">Tons lost</th></tr></thead>
                    <tbody>
                        @foreach ($lossRows as $row)
                            <tr>
                                <td>{{ $row['farmer'] }}@if ($row['demo'] && ! $lossSamples) <span class="badge text-bg-light border">Demo</span>@endif</td>
                                <td>{{ $row['barangay'] ?? 'Not on file' }}</td>
                                <td class="text-nowrap">{{ $row['season'] }}</td>
                                <td class="text-nowrap">{{ $row['date'] ? \Carbon\CarbonImmutable::parse($row['date'])->format('M j, Y') : 'Not on file' }}</td>
                                <td class="text-end">{{ $two($row['expected']) }}</td>
                                <td class="text-end">{{ $two($row['actual']) }}</td>
                                <td class="text-end fw-semibold text-danger">{{ $two($row['loss']) }}</td>
                                <td class="text-end">{{ number_format($row['percent'], 1) }}%</td>
                                <td class="text-end">{{ $row['tons'] === null ? 'No farm area' : $two($row['tons']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($lossTotals['demo'] > 0 && $lossSamples)<p class="small text-muted px-3 py-2 mb-0" data-losses-samples>Includes sample data</p>@endif
            @if ($lossRows->hasPages())<div class="card-body border-top d-flex justify-content-end">{{ $lossRows->links() }}</div>@endif
        @endif
    @endif
</section>
