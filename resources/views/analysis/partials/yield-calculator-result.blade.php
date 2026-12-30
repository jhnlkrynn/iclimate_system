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
            <div class="ycx-result">
                <div>
                    <span class="ycx-label" aria-hidden="true">{{ $C('col_harvest') }}</span>
                    {{-- Screen readers get the whole sentence; the large figures repeat it for the eye. --}}
                    <span class="visually-hidden" data-yc-expected>{{ $C('expected', ['sacks' => number_format($table['sacks']), 'tons' => number_format($table['tons'], 2), 'area' => $n($area, 2)]) }}</span>
                    <span class="ycx-big" aria-hidden="true">{{ $C('sacks', ['count' => number_format($table['sacks'])]) }}</span>
                </div>
                <dl class="ycx-facts">
                    <div aria-hidden="true"><dt>{{ $C('total') }}</dt><dd>{{ number_format($table['tons'], 2) }} t</dd></div>
                    <div><dt>{{ $C('per_hectare') }}</dt><dd data-yc-per-ha="{{ $estimate['t_ha'] }}">{{ $C('per_ha', ['value' => number_format($estimate['t_ha'], 2)]) }}</dd></div>
                    <div aria-hidden="true"><dt>{{ $C('col_area') }}</dt><dd>{{ $n($area, 2) }} ha</dd></div>
                </dl>
                <p class="ycx-method">
                    <span>{{ $C($isModel ? 'by_model' : 'by_past') }}</span>
                    @if ($isModel) @include('components.unvalidated-estimate', ['compact' => true]) @endif
                </p>
            </div>
            @if (! empty($estimate['farm_type_basis']))<p class="small text-muted mb-2">{{ $estimate['farm_type_basis'] }}</p>@endif
        @else
            <p class="mb-2" data-yc-none><strong>{{ $C('none') }}</strong><br><span class="small text-muted">{{ $C('none_help') }}</span></p>
        @endif

        @if ($best === null)
            <p class="mb-0">{{ $C('no_varieties') }}</p>
        @else
            <p class="ycx-better" data-yc-better>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21v-9M12 12c0-4 2.5-6.5 7.5-7 .3 5-2.5 7.5-7.5 7ZM12 15c0-3-2-5-6.5-5.3-.2 4 2 6 6.5 5.3Z"/></svg>
                <span>{{ $C('better', ['name' => $best['name'], 'nsic' => $best['nsic']]) }}</span>
            </p>
            @php $topTrial = max(array_map(fn (array $r): float => (float) $r['trial_t_ha'], $table['rows'])) ?: 1; @endphp
            <div class="ycx-scroll">
                {{-- Phones show each row as a card (data-label = the column name), so the roles are written out. --}}
                <table class="ycx-table" role="table" data-yc-table>
                    <thead role="rowgroup"><tr role="row">
                        @foreach (['variety', 'trial', 'area', 'seeds', 'fertilizer', 'harvest', 'decision'] as $col)<th scope="col" role="columnheader">{{ $C('col_'.$col) }}</th>@endforeach
                    </tr></thead>
                    <tbody role="rowgroup">
                        @foreach ($table['rows'] as $row)
                            <tr role="row" data-yc-row="{{ $row['type'] }}" @class(['is-best' => $row['recommended']])>
                                <td role="cell" class="ycx-variety"><strong>{{ $row['name'] }}</strong><small>{{ implode(' · ', array_filter([$row['nsic'], $C('types.'.$row['type']), $row['maturity'] ? $C('days', ['days' => $row['maturity']]) : null])) }}</small></td>
                                <td role="cell" data-label="{{ $C('col_trial') }}"><span class="ycx-trial">{{ $n($row['trial_t_ha']) }} t/ha<progress max="{{ $topTrial }}" value="{{ (float) $row['trial_t_ha'] }}" aria-hidden="true"></progress></span></td>
                                <td role="cell" class="text-nowrap" data-label="{{ $C('col_area') }}">{{ $n($area, 2) }} ha</td>
                                <td role="cell" class="text-nowrap" data-label="{{ $C('col_seeds') }}">{{ $row['seeds'] ? $C('kg', ['min' => $n($row['seeds']['min']), 'max' => $n($row['seeds']['max'])]) : $C('ask_mao') }}</td>
                                <td role="cell" data-label="{{ $C('col_fertilizer') }}">
                                    @if ($table['fertilizer'])
                                        <span class="ycx-inputs-list">@foreach (['complete', 'urea', 'organic'] as $kind)<span class="is-{{ $kind }}">{{ trans_choice('yield_request.calculator.'.$kind, (float) $table['fertilizer'][$kind], ['bags' => $n($table['fertilizer'][$kind])]) }}</span>@endforeach</span>
                                    @else {{ $C('ask_mao') }} @endif
                                </td>
                                <td role="cell" class="ycx-harvest text-nowrap" data-label="{{ $C('col_harvest') }}">@if ($table['sacks'] !== null)<span><strong>{{ $C('sacks', ['count' => number_format($table['sacks'])]) }}</strong><small>{{ number_format($table['tons'], 2) }} t</small></span>@else{{ $C('none') }}@endif</td>
                                <td role="cell" class="ycx-decision"><span @class(['ycx-pill', 'is-best' => $row['recommended']])>{{ $C($row['recommended'] ? 'recommended' : 'option') }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <ul class="ycx-notes">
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
