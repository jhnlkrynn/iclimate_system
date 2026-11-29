{{-- The map's period toggle and layer choice (heat-map.js finds them by their data-* hooks). 2026-11 redesign: in the
     map card's toolbar for farmers; for staff over the map, where they were. --}}
{{-- 2026-11 Figma redesign: 'part' => 'toggle' or 'layer' draws one of the two (staff: toggle in the toolbar, layer over
     the map); without it both are drawn, as before. --}}
@php $part = $part ?? 'all'; @endphp
@if ($part !== 'layer')
<div class="hmx-toggle" role="group" aria-label="{{ $t('range_label') }}">
    @foreach (['week' => 'this_week', '2weeks' => 'two_weeks'] as $key => $label)
        <button type="button" class="hmx-toggle-btn @if ($range === $key) is-active @endif"
            data-heat-map-range="{{ $key }}" aria-pressed="{{ $range === $key ? 'true' : 'false' }}">{{ $t($label) }}</button>
    @endforeach
</div>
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
