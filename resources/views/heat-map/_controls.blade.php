{{-- The map's period toggle and layer choice (heat-map.js finds them by their data-* hooks). 2026-11 redesign: in the
     map card's toolbar for farmers; for staff over the map, where they were. --}}
{{-- 2026-11 Figma redesign: 'part' => 'toggle' or 'layer' draws one of the two (staff: toggle in the toolbar, layer over
     the map); without it both are drawn, as before. --}}
@php $part = $part ?? 'all'; @endphp
@if ($part !== 'layer')
<div class="hmx-toggle" role="group" aria-label="{{ $t('range_label') }}" data-heat-map-weeks @if ($range === 'cases') hidden @endif>
    @foreach (['week' => 'this_week', '2weeks' => 'two_weeks'] as $key => $label)
        <button type="button" class="hmx-toggle-btn @if ($range === $key) is-active @endif"
            data-heat-map-range="{{ $key }}" aria-pressed="{{ $range === $key ? 'true' : 'false' }}">{{ $t($label) }}</button>
    @endforeach
</div>
{{-- Cases layer: a rice season instead of This Week / 2 Weeks. --}}
@if (isset($ranges['cases']))
    <label class="hmx-case-season" data-heat-map-case-season-wrap @if ($range !== 'cases') hidden @endif>
        <span>{{ $t('cases.period') }}</span>
        <select data-heat-map-case-season>
            @foreach (\App\Services\Risk\HeatMapCases::PERIODS as $season)<option value="{{ $season }}" @selected($ranges['cases']['period'] === $season)>{{ $t('cases.periods.'.$season) }}</option>@endforeach
        </select>
    </label>
@endif
@endif

{{-- Manuscript – Naicel (2026-10-08): map layer choice; a layer shows instead of the weekly risk. --}}
@if ($layerKeys !== [] && $part !== 'toggle')
    <label class="hmx-layer">
        <span>{{ $t('layers.label') }}</span>
        <select data-heat-map-layer>
            <option value="" @selected(! in_array($range, $layerKeys, true))>{{ $t('legend') }}</option>
            @foreach ($layerKeys as $layerKey)<option value="{{ $layerKey }}" @selected($range === $layerKey)>{{ $t('layers.'.$layerKey) }}</option>@endforeach
        </select>
    </label>
@endif
{{-- End Manuscript – Naicel --}}
