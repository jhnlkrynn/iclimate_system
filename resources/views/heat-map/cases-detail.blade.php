{{-- One barangay on the Cases layer. $b['by_type'] and $records exist for MAO only; a farmer reads the total. --}}
<section class="hmx-view" data-heat-map-detail="cases:{{ $b['barangay'] }}">
    <button type="button" class="hmx-back" data-heat-map-pick="">&larr; {{ $t('back') }}</button>
    <h2 class="hmx-title">{{ $b['name'] }}</h2>
    <p class="hmx-badge hmx-case-badge" data-heat-map-level><span class="hmx-dot" style="--hmx-color: {{ \App\Services\Risk\HeatMapCases::colors()[$b['level']] }}"></span> {{ $b['text'] }}</p>
    <p class="hmx-when">{{ $r['title'] }} · {{ $r['period_label'] }}</p>
    @isset($b['by_type'])
        <h3 class="hmx-sub">{{ $t('cases.by_type') }}</h3>
        @include('heat-map.cases-types', ['byType' => $b['by_type']])
    @endisset
    @if ($records)
        <h3 class="hmx-sub">{{ $t('cases.farmers') }}</h3>
        <ul class="hmx-case-list" data-heat-map-case-records>
            @foreach ($records as $record)
                <li>
                    <strong>{{ $record['farmer'] }}</strong>
                    <span>{{ $record['type'] === \App\Services\Risk\HeatMapCases::HARVEST
                        ? $t('cases.harvest_line', ['actual' => number_format($record['actual'], 2), 'predicted' => number_format($record['predicted'], 2)])
                        : $t('cases.help_line', ['event' => $record['event']]) }}</span>
                    @if ($record['date'])<small>{{ \Carbon\CarbonImmutable::parse($record['date'])->locale($locale)->translatedFormat('M j, Y') }}</small>@endif
                </li>
            @endforeach
        </ul>
    @endif
    <p class="hmx-hint">{{ $t('cases.what') }}</p>
    <p class="hmx-source">{{ $r['source'] }}</p>
</section>
