<x-app-layout>
    <x-slot:title>Barangays</x-slot:title>
    {{-- Manuscript – Naicel (2026-10-08), Phase 3: BarangayProfileController. A tab of Records. The heat map's
         Flood-prone, Drought-prone and MAO classification layers read what is saved here. --}}
    <div class="mfd itd itp" data-barangays-page>
        {{-- 2026-11 Figma "Dashboard Redesign": records hero with a count chip. --}}
        <x-rd.staff-hero kicker="Municipal records" title="Barangay records" lede="Review locations, farmer coverage, rice area, and local classifications.">
            <x-slot:chips><span class="rd-staff-chip">@include('dashboards.mao.icon', ['name' => 'report']){{ $rows->count() }} barangays</span></x-slot:chips>
        </x-rd.staff-hero>

        @include('partials.manuscript-tabs', ['group' => 'records', 'label' => 'Records'])

        {{-- data-live-region: updates while open when this data changes (resources/js/live-page.js). --}}
        {{-- 2026-11 Figma "Dashboard Redesign": four icon cards (coverage, registered farmers, high-risk, rice area). --}}
        <div class="rd-brgy-kpis" data-live-region="barangay-summary" data-live-areas="barangays,farmers">
            <div class="rd-brgy-kpi">@include('dashboards.mao.icon', ['name' => 'chart'])<span><small>Municipal coverage</small><strong>{{ $rows->count() }} barangays</strong></span></div>
            <div class="rd-brgy-kpi">@include('dashboards.mao.icon', ['name' => 'farmers'])<span><small>Registered farmers</small><strong>{{ number_format($rows->sum('farmers')) }}</strong></span></div>
            <div class="rd-brgy-kpi">@include('dashboards.mao.icon', ['name' => 'alert'])<span><small>Classified High risk</small><strong>{{ $summary['high'] }}</strong></span></div>
            <div class="rd-brgy-kpi">@include('dashboards.mao.icon', ['name' => 'sprout'])<span><small>Rice area (MAO)</small><strong>{{ $summary['area'] > 0 ? rtrim(rtrim(number_format($summary['area'], 2), '0'), '.').' ha' : '—' }}</strong></span></div>
        </div>

        <section class="itp-section" aria-labelledby="brgyTitle" data-live-region="barangays" data-live-areas="barangays,farmers">
            <div class="mfd-card rd-brgy-dir">
            <x-rd.sec-head id="brgyTitle" eyebrow="Directory" title="All barangays"
                :sub="'Open a barangay to edit it. “Registered” figures come from farmers\' own farm details in iClimate.'">
                Flood-prone {{ $summary['flood'] }} · Drought-prone {{ $summary['drought'] }}
            </x-rd.sec-head>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr><th>Barangay</th><th>Location</th><th>Registered</th><th class="text-end">Edit</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php $p = $row->profile; $slug = str($row->barangay)->slug(); @endphp
                            <tr id="b-{{ $slug }}" data-barangay-row="{{ $row->barangay }}">
                                <td><span class="rd-brgy-name"><span class="rd-brgy-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => 'chart'])</span><span><strong>{{ \App\Services\Risk\HeatMapPanel::displayName($row->barangay) }}</strong>@php $brgyMeta = collect([$row->farm_type_summary['farm_system'] ?? null, $p->risk_classification ? $p->risk_classification.' risk' : null, $p->flood_prone ? 'Flood-prone' : null, $p->drought_prone ? 'Drought-prone' : null])->filter(); @endphp @if ($brgyMeta->isNotEmpty())<small>{{ $brgyMeta->implode(' · ') }}</small>@endif</span></span></td>
                                <td class="small">{{ $p->latitude !== null ? number_format((float) $p->latitude, 4).', '.number_format((float) $p->longitude, 4) : '—' }}</td>
                                <td class="small"><strong class="rd-brgy-count">{{ $row->farmers }} {{ \Illuminate\Support\Str::plural('farmer', $row->farmers) }}</strong>@if ($row->registered_area)<span class="rd-brgy-area">{{ rtrim(rtrim(number_format($row->registered_area, 2), '0'), '.') }} ha</span>@endif</td>
                                <td class="text-end">
                                    <div class="rd-brgy-actions">
                                        <a class="btn btn-sm rd-brgy-insight-btn" href="{{ route('mao.barangays.insight', $row->barangay) }}" data-barangay-insight-link>Insight</a>
                                        <details>
                                            <summary class="btn btn-sm rd-brgy-edit-btn">Edit</summary>
                                        <form method="POST" action="{{ route('mao.barangays.update', $row->barangay) }}" class="text-start mt-2" style="min-width: 260px;" data-loading="true">
                                            @csrf @method('PUT')
                                            <div class="row g-2">
                                                <div class="col-6"><label class="form-label small">Latitude</label><input class="form-control form-control-sm" name="latitude" type="number" step="0.0000001" value="{{ $p->latitude }}"></div>
                                                <div class="col-6"><label class="form-label small">Longitude</label><input class="form-control form-control-sm" name="longitude" type="number" step="0.0000001" value="{{ $p->longitude }}"></div>
                                                <div class="col-6"><label class="form-label small">Rice area (ha)</label><input class="form-control form-control-sm" name="farm_area_hectares" type="number" step="0.01" min="0" value="{{ $p-><x-hectare-hint />farm_area_hectares }}"></div>
                                                <div class="col-6"><label class="form-label small">Classification</label>
                                                    <select class="form-select form-select-sm" name="risk_classification">
                                                        <option value="">Not classified</option>
                                                        @foreach ($classifications as $c)<option value="{{ $c }}" @selected($p->risk_classification === $c)>{{ $c }}</option>@endforeach
                                                    </select>
                                                </div>
                                                <div class="col-6"><label class="form-check small"><input class="form-check-input" type="checkbox" name="flood_prone" value="1" @checked($p->flood_prone)> Flood-prone</label></div>
                                                <div class="col-6"><label class="form-check small"><input class="form-check-input" type="checkbox" name="drought_prone" value="1" @checked($p->drought_prone)> Drought-prone</label></div>
                                                <div class="col-12"><label class="form-label small">Notes</label><textarea class="form-control form-control-sm" name="notes" rows="2" maxlength="2000">{{ $p->notes }}</textarea></div>
                                            </div>
                                            <button class="btn btn-primary btn-sm mt-2" type="submit" data-loading-text="Saving...">Save</button>
                                        </form>
                                    </details>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            </div>
        </section>

        <section class="itp-section mt-4" aria-labelledby="riceBrgyTitle">
            <div class="mfd-card rd-brgy-dir">
                <x-rd.sec-head id="riceBrgyTitle" eyebrow="Lian Federation of Farmers Association" title="Rice-farming barangays (Irrigated &amp; Rainfed)"
                    :sub="'Barangays with recorded rice farms by water system and area.'">
                    Irrigated {{ number_format($federationTotals['irrigated_area_hectares'], 2) }} ha · Rainfed {{ number_format($federationTotals['rainfed_area_hectares'], 2) }} ha · Total {{ number_format($federationTotals['total_area_hectares'], 2) }} ha
                </x-rd.sec-head>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" data-rice-farm-types-table>
                        <thead>
                            <tr>
                                <th>Barangay</th>
                                <th>Farm Type</th>
                                <th>Farmers&rsquo; Association(s)</th>
                                <th class="text-end">Irrigated (ha)</th>
                                <th class="text-end">Rainfed (ha)</th>
                                <th class="text-end">Total (ha)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($riceBarangays as $rb)
                                <tr>
                                    <td><strong>{{ \App\Services\Risk\HeatMapPanel::displayName($rb->barangay) }}</strong></td>
                                    <td>
                                        @if ($rb->irrigated_area > 0)
                                            <span class="badge text-bg-primary-subtle border text-primary-emphasis">Irrigated</span>
                                        @endif
                                        @if ($rb->rainfed_area > 0)
                                            <span class="badge text-bg-warning-subtle border text-warning-emphasis">Rainfed</span>
                                        @endif
                                    </td>
                                    <td class="small">{{ implode('; ', $rb->associations) }}</td>
                                    <td class="text-end small">{{ $rb->irrigated_area > 0 ? number_format($rb->irrigated_area, 2) : '—' }}</td>
                                    <td class="text-end small">{{ $rb->rainfed_area > 0 ? number_format($rb->rainfed_area, 2) : '—' }}</td>
                                    <td class="text-end small"><strong>{{ number_format($rb->total_area, 2) }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="table-light">
                                <th colspan="3">Total ({{ $riceBarangays->count() }} rice-farming barangays)</th>
                                <th class="text-end">{{ number_format($federationTotals['irrigated_area_hectares'], 2) }}</th>
                                <th class="text-end">{{ number_format($federationTotals['rainfed_area_hectares'], 2) }}</th>
                                <th class="text-end">{{ number_format($federationTotals['total_area_hectares'], 2) }}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </section>
    </div>
</x-app-layout>
