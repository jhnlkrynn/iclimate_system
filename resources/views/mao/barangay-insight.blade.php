<x-app-layout>
    <x-slot:title>{{ $displayName }} insight</x-slot:title>
    {{-- SQA 2026-12-05 (TC-BRG-001): BarangayInsightController::show. One barangay: registered farmers and farm area, the
         current weekly risk (the Heat Map's rating, BarangayWeekRiskService) and the yield history from Rice Production
         records. Stored data only. --}}
    @php
        $levelWords = ['low' => 'Low', 'moderate' => 'Moderate', 'high' => 'High', 'severe' => 'Severe', 'nodata' => 'No rating yet'];
        $level = (string) ($risk['level'] ?? 'nodata');
        $ha = fn (?float $v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 2), '0'), '.').' ha';
    @endphp
    <div class="mfd itd itp" data-barangay-insight="{{ $barangay }}">
        <x-rd.staff-hero kicker="Barangay insight" :title="$displayName" lede="Farmers, farm area, this week's risk and past harvests for this barangay.">
            <x-slot:chips>
                <a class="rd-staff-chip" href="{{ route('mao.barangays.index').'#b-'.str($barangay)->slug() }}">&larr; All barangays</a>
                <a class="rd-staff-chip" href="{{ route('heat-map.index') }}">Heat Map</a>
            </x-slot:chips>
        </x-rd.staff-hero>

        <div class="rd-brgy-kpis">
            <div class="rd-brgy-kpi" data-insight-farmers>@include('dashboards.mao.icon', ['name' => 'farmers'])<span><small>Registered farmers</small><strong>{{ number_format($farmers) }}</strong></span></div>
            <div class="rd-brgy-kpi" data-insight-area>@include('dashboards.mao.icon', ['name' => 'map'])<span><small>Registered farm area</small><strong>{{ $ha($farmArea) }}</strong>
                <small>{{ $farmCount }} {{ \Illuminate\Support\Str::plural('farm', $farmCount) }}@if ($unmeasuredFarms > 0) · {{ $unmeasuredFarms }} without a measured size @endif</small></span></div>
            <div class="rd-brgy-kpi" data-insight-rice-area>@include('dashboards.mao.icon', ['name' => 'sprout'])<span><small>Rice area (MAO records)</small><strong>{{ $ha($profile?->farm_area_hectares !== null ? (float) $profile->farm_area_hectares : null) }}</strong></span></div>
            <div class="rd-brgy-kpi" data-insight-risk="{{ $level }}">@include('dashboards.mao.icon', ['name' => 'alert'])<span><small>Current risk (this week)</small><strong>{{ $levelWords[$level] ?? ucfirst($level) }}</strong>
                @if ($riskUpdated)<small><x-updated-at :at="$riskUpdated" /></small>@endif</span></div>
        </div>

        @if ($profile && ($profile->flood_prone || $profile->drought_prone || $profile->risk_classification))
            <p class="small mt-2" data-insight-classification>MAO classification: {{ collect([$profile->risk_classification ? $profile->risk_classification.' risk' : null, $profile->flood_prone ? 'Flood-prone' : null, $profile->drought_prone ? 'Drought-prone' : null])->filter()->implode(' · ') }}</p>
        @endif

        <section class="itp-section" aria-labelledby="insightHistoryTitle">
            <div class="mfd-card">
                <x-rd.sec-head id="insightHistoryTitle" eyebrow="Rice Production records" title="Yield history" :sub="'Average yield per season (weighted by harvested area when every record has one).'" />
                @if ($history->isEmpty())
                    <x-no-data label="No harvest records for this barangay yet" note="Add them in Records → Rice Production." />
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0" data-insight-history>
                            <thead><tr><th>Season</th><th class="text-end">Yield</th><th class="text-end">Area harvested</th><th class="text-end">Records</th></tr></thead>
                            <tbody>
                                @foreach ($history as $row)
                                    <tr>
                                        <td>{{ $row['season'] }} {{ $row['year'] }}</td>
                                        <td class="text-end"><strong>{{ number_format($row['yield'], 2) }}</strong> t/ha</td>
                                        <td class="text-end">{{ $ha($row['area']) }}</td>
                                        <td class="text-end">{{ $row['records'] }}@if ($row['validated'] < $row['records']) <small class="text-muted">({{ $row['validated'] }} validated)</small>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
    </div>
</x-app-layout>
