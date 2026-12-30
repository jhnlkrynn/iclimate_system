{{-- One answer of the Yield & Input Calculator (App\Services\Prediction\YieldCalculator). $estimate null = still running. --}}
@php
    $C = fn (string $key, array $r = []) => __('yield_request.calculator.'.$key, $r);
    $n = fn ($v, int $d = 1) => rtrim(rtrim(number_format((float) $v, $d), '0'), '.');
@endphp
@if ($estimate === null)
    <p class="mb-0 text-muted" data-yc-state="preparing">{{ $C('loading') }}</p>
@else
    @php
        $isModel = $estimate['method'] === \App\Services\Prediction\YieldCalculator::MODEL;
        $best = $table['rows'][0] ?? null;
    @endphp
    <div data-yc-state="ready" data-yc-method="{{ $estimate['method'] }}">
        @if ($estimate['t_ha'] !== null)
            <p class="mb-2">
                <strong class="h5 fw-bold" data-yc-expected>{{ $C('expected', ['sacks' => number_format($table['sacks']), 'tons' => number_format($table['tons'], 2), 'area' => $n($area, 2)]) }}</strong><br>
                <span data-yc-per-ha="{{ $estimate['t_ha'] }}">{{ $C('per_ha', ['value' => number_format($estimate['t_ha'], 2)]) }}</span>
                · <span class="fw-semibold">{{ $C($isModel ? 'by_model' : 'by_past') }}</span>
                @if ($isModel) @include('components.unvalidated-estimate', ['compact' => true]) @endif
            </p>
            @if (! empty($estimate['farm_type_basis']))<p class="small text-muted mb-2">{{ $estimate['farm_type_basis'] }}</p>@endif
        @else
            <p class="mb-2" data-yc-none><strong>{{ $C('none') }}</strong><br><span class="small text-muted">{{ $C('none_help') }}</span></p>
        @endif

        @if ($best === null)
            <p class="mb-0">{{ $C('no_varieties') }}</p>
        @else
            <p class="alert alert-success py-2 px-3 mb-3" data-yc-better>{{ $C('better', ['name' => $best['name'], 'nsic' => $best['nsic']]) }}</p>
            <div class="table-responsive">
                <table class="table align-middle mb-2" data-yc-table>
                    <thead><tr>
                        @foreach (['variety', 'trial', 'area', 'seeds', 'fertilizer', 'harvest', 'decision'] as $col)<th scope="col">{{ $C('col_'.$col) }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($table['rows'] as $row)
                            <tr data-yc-row="{{ $row['type'] }}">
                                <td><strong>{{ $row['name'] }}</strong><div class="small text-muted">{{ implode(' · ', array_filter([$row['nsic'], $C('types.'.$row['type']), $row['maturity'] ? $C('days', ['days' => $row['maturity']]) : null])) }}</div></td>
                                <td class="text-nowrap">{{ $n($row['trial_t_ha']) }} t/ha</td>
                                <td class="text-nowrap">{{ $n($area, 2) }} ha</td>
                                <td class="text-nowrap">{{ $row['seeds'] ? $C('kg', ['min' => $n($row['seeds']['min']), 'max' => $n($row['seeds']['max'])]) : $C('ask_mao') }}</td>
                                <td>
                                    @if ($table['fertilizer'])
                                        @foreach (['complete', 'urea', 'organic'] as $kind)<div class="text-nowrap">{{ $C($kind, ['bags' => $n($table['fertilizer'][$kind])]) }}</div>@endforeach
                                    @else {{ $C('ask_mao') }} @endif
                                </td>
                                <td class="text-nowrap">@if ($table['sacks'] !== null)<strong>{{ $C('sacks', ['count' => number_format($table['sacks'])]) }}</strong><div class="small text-muted">{{ number_format($table['tons'], 2) }} t</div>@else{{ $C('none') }}@endif</td>
                                <td><span @class(['badge', 'text-bg-success' => $row['recommended'], 'text-bg-light border' => ! $row['recommended']])>{{ $C($row['recommended'] ? 'recommended' : 'option') }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <ul class="small text-muted mb-0 ps-3">
                <li>{{ $C('note_catalogue') }}</li>
                @if ($isModel)
                    <li>{{ $C('note_model') }}</li>
                    @if (empty($estimate['farm_type_basis']))<li>{{ $C('note_water') }}</li>@endif
                @endif
                <li>{{ $C($table['rates_approved'] ? 'note_rates' : 'note_pending') }}</li>
                @if ($table['sources'] !== [])
                    <li data-yc-sources>{{ $C('sources') }}:
                        @foreach ($table['sources'] as $source)<a href="{{ $source['url'] }}" target="_blank" rel="noopener">{{ $source['publisher'] }}, {{ $source['title'] }}</a>{{ $loop->last ? '.' : '; ' }}@endforeach
                    </li>
                @endif
            </ul>
        @endif
    </div>
@endif
