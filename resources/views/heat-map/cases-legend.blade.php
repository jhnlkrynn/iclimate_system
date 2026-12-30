{{-- Cases layer legend: the case ranges and the period they cover. --}}
<span class="hmx-legend-title">{{ $t('layers.cases') }} · <span data-heat-map-case-period-label>{{ $r['period_label'] }}</span></span>
@foreach ($r['labels'] as $level => $label)
    <span class="hmx-legend-item"><span class="hmx-dot" style="--hmx-color: {{ \App\Services\Risk\HeatMapCases::colors()[$level] }}"></span>{{ $label }}</span>
@endforeach
