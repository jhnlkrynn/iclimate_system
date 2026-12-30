{{-- Cases layer, before a barangay is picked. Types and notes about left-out records are in $r for MAO only. --}}
@php $caseColors = \App\Services\Risk\HeatMapCases::colors(); @endphp
<h2 class="hmx-title">{{ $r['title'] }}</h2>
<div class="hmx-summary">
    <p class="hmx-text" data-heat-map-case-when>{{ $r['period_label'] }}</p>
    <p class="hmx-text" data-heat-map-case-total><strong>{{ $r['total'] === 0 ? $t('cases.none') : trans_choice('farmer.heat_map.cases.total', $r['total'], ['count' => $r['total']], $locale) }}</strong></p>
    @isset($r['by_type'])
        @include('heat-map.cases-types', ['byType' => $r['by_type']])
        @if ($r['demo'] > 0)<p class="hmx-source" data-heat-map-case-demo>{{ trans_choice('farmer.heat_map.cases.demo', $r['demo'], ['count' => $r['demo']], $locale) }}</p>@endif
        @if ($r['unplaced'] > 0)<p class="hmx-source" data-heat-map-case-unplaced>{{ trans_choice('farmer.heat_map.cases.unplaced', $r['unplaced'], ['count' => $r['unplaced']], $locale) }}</p>@endif
    @endisset
    <p class="hmx-hint">{{ $t('cases.what') }}</p>
</div>
<ul class="hmx-list">
    @foreach (collect($r['barangays'])->sortBy([['total', 'desc'], ['name', 'asc']]) as $b)
        <li><button type="button" class="hmx-row" data-heat-map-pick="{{ $b['barangay'] }}">
            <span class="hmx-dot" style="--hmx-color: {{ $caseColors[$b['level']] }}"></span>
            <span class="hmx-row-name">{{ $b['name'] }}</span>
            <span class="hmx-row-level">{{ $b['text'] }}</span>
        </button></li>
    @endforeach
</ul>
<p class="hmx-source">{{ $r['source'] }}</p>
