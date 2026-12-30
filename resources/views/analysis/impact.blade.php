<x-app-layout>
    <x-slot:title>Weather Impact Analysis</x-slot:title>
    @vite('resources/css/pages/weather-predictions.css')
    {{-- Manuscript – Naicel (2026-10-08), Phase 4: WeatherAnalysisController::impact / show. Pearson correlation of each
         climate variable with the municipal rice yield (WeatherAnalysisService::impact), ranked, with an impact level. --}}
    @php
        $badge = fn (?string $level) => match ($level) { 'High' => 'text-bg-danger', 'Moderate' => 'text-bg-warning', 'Low' => 'text-bg-success', default => 'text-bg-light' };
        $strongest = $result['strongest'] ?? null;
        // 2026-11 Figma "Dashboard Redesign": impact pills and the r bar; colours meet 4.5:1 on their fills.
        $level = fn (?string $l) => match ($l) { 'High' => 'is-high', 'Moderate' => 'is-moderate', 'Low' => 'is-low', default => '' };
        $years = $result['years'] ?? [];
        $span = $years === [] ? '' : (count($years) > 1 ? reset($years).'–'.end($years) : (string) reset($years));
        $seasonText = match ($filters['season'] ?? null) { 'Wet' => 'the wet season (May–Oct)', 'Dry' => 'the dry season (Nov–Apr)', default => 'both seasons' };
    @endphp
    <div class="mfd itd itp">
        @include('partials.staff.forecast-hero', ['title' => __('redesign.staff.impact.title'), 'lede' => __('redesign.staff.impact.lede')])
        <div class="fad wpx" data-impact-analysis>
            @include('partials.manuscript-tabs', ['group' => 'analysis', 'label' => 'Predictions and analysis'])

            @if ($saved)
                <div class="alert alert-info" data-saved-analysis>
                    Saved analysis <strong>{{ $saved->title }}</strong> · {{ $saved->created_at?->timezone(\App\Support\BusinessClock::timezone())->format('M j, Y g:i A') }} by {{ $saved->author?->name ?? 'MAO' }}.
                    @if ($saved->notes)<div class="small mt-1">{{ $saved->notes }}</div>@endif
                    <a class="ms-2" href="{{ route('analysis.impact', array_filter($filters)) }}">Run again with today's data</a>
                </div>
            @else
                <form class="fad-card mb-3 rd-ia-filter" method="GET" action="{{ route('analysis.impact') }}">
                    <div class="row g-2 align-items-end">
                        <div class="col-sm-4"><label class="form-label fw-semibold" for="iaSeason">Season</label>
                            <select class="form-select" id="iaSeason" name="season">
                                <option value="">Both seasons</option>
                                <option value="Wet" @selected($filters['season'] === 'Wet')>Wet (May–Oct)</option>
                                <option value="Dry" @selected($filters['season'] === 'Dry')>Dry (Nov–Apr)</option>
                            </select>
                        </div>
                        <div class="col-sm-3"><label class="form-label fw-semibold" for="iaFrom">From year</label>
                            <select class="form-select" id="iaFrom" name="from_year"><option value="">First</option>@foreach ($years as $y)<option value="{{ $y }}" @selected($filters['from_year'] === $y)>{{ $y }}</option>@endforeach</select>
                        </div>
                        <div class="col-sm-3"><label class="form-label fw-semibold" for="iaTo">To year</label>
                            <select class="form-select" id="iaTo" name="to_year"><option value="">Latest</option>@foreach ($years as $y)<option value="{{ $y }}" @selected($filters['to_year'] === $y)>{{ $y }}</option>@endforeach</select>
                        </div>
                        <div class="col-sm-2 d-grid"><button class="btn btn-primary rd-st-btn" type="submit">@include('dashboards.mao.icon', ['name' => 'report'])Run analysis</button></div>
                    </div>
                </form>
            @endif

            <section class="fad-card mb-3 rd-ia-result" aria-labelledby="iaResultTitle" data-impact-result data-live-region="impact-result" data-live-areas="climate,rice,weather">
                @if (! $strongest)
                    <x-rd.sec-head id="iaResultTitle" :eyebrow="__('redesign.staff.impact.result')" title="Result" />
                    <p class="mb-0">Not enough months with both a yield record and weather readings ({{ $result['pairs'] }} found; at least {{ \App\Services\Climate\WeatherAnalysisService::MIN_PAIRS }} are needed). Choose more years or both seasons.</p>
                @else
                    {{-- 2026-11 Figma "Dashboard Redesign": headline, three summary tiles, the plain reading, then the ranked table. --}}
                    <x-rd.sec-head id="iaResultTitle" :eyebrow="__('redesign.staff.impact.result')" :title="$strongest['label'].' moved most with yield'"
                        :sub="'Based on '.$result['pairs'].' monthly yield records from '.$span.' across '.$seasonText.'.'">
                        <span class="rd-ia-level {{ $level($strongest['impact']) }}" data-strongest-impact><i aria-hidden="true"></i>{{ $strongest['impact'] }} impact</span>
                    </x-rd.sec-head>
                    <div class="rd-ia-summary">
                        <article class="is-dominant">
                            <span class="rd-ia-summary-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => match (true) { str_contains(strtolower($strongest['label']), 'rain') => 'rain', str_contains(strtolower($strongest['label']), 'wind') => 'wind', str_contains(strtolower($strongest['label']), 'humid') => 'humidity', default => 'sun' }])</span>
                            <span><small>Strongest relationship</small><strong>{{ $strongest['label'] }}</strong><p>{{ $strongest['basis_label'] }}</p></span>
                        </article>
                        <article><small>Correlation</small><strong>{{ number_format($strongest['r'], 2) }}</strong><p>Higher {{ strtolower($strongest['label']) }} moved with {{ $strongest['r'] < 0 ? 'lower' : 'higher' }} yield</p></article>
                        <article><small>Records analyzed</small><strong>{{ $result['pairs'] }} months</strong><p>{{ count($years) }} {{ count($years) === 1 ? 'municipal year' : 'municipal years' }}</p></article>
                    </div>
                    <p class="rd-ia-note">@include('dashboards.mao.icon', ['name' => 'alert'])<span><strong>What this means:</strong> {{ $strongest['sentence'] }}</span></p>
                    <div class="table-responsive rd-ia-table">
                        <table class="table table-sm align-middle mb-0" data-impact-table>
                            <thead><tr><th>Rank</th><th>Weather</th><th>Period</th><th>Months</th><th>Correlation (r)</th><th>Impact</th><th>Reading</th></tr></thead>
                            <tbody>
                                @foreach ($result['variables'] as $i => $v)
                                    <tr>
                                        <td>{{ $v['r'] === null ? '—' : $i + 1 }}</td>
                                        <td class="rd-ia-var">{{ $v['label'] }}</td>
                                        <td>{{ $v['basis_label'] }}</td>
                                        <td>{{ $v['pairs'] }}</td>
                                        <td>@if ($v['r'] === null) — @else<span class="rd-ia-r"><span>{{ number_format($v['r'], 2) }}</span><i aria-hidden="true" @class(['is-negative' => $v['r'] < 0]) style="--rd-r: {{ min(100, round(abs($v['r']) * 100)) }}%"></i></span>@endif</td>
                                        <td>@if ($v['impact'])<span class="rd-ia-pill {{ $level($v['impact']) }}">{{ $v['impact'] }}</span>@else — @endif</td>
                                        <td class="rd-ia-reading">{{ $v['sentence'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="rd-ia-method"><strong>How to read this:</strong> r runs from −1 to 1: the further from 0, the more the two moved together. Impact: High at |r| ≥ {{ \App\Services\Climate\WeatherAnalysisService::HIGH_IMPACT_R }}, Moderate at ≥ {{ \App\Services\Climate\WeatherAnalysisService::MODERATE_IMPACT_R }}, otherwise Low. Moving together does not prove one causes the other.</p>
                @endif
            </section>

            @if (! $saved && $strongest)
                <details class="ic-collapse mb-3 rd-ia-save">
                    <summary><span class="ic-collapse-title">@include('dashboards.mao.icon', ['name' => 'report'])Save this analysis</span></summary>
                    <form class="fad-card" method="POST" action="{{ route('analysis.impact.store') }}" data-loading="true">
                        @csrf
                        @foreach ($filters as $key => $value)@if ($value !== null)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                        <label class="form-label fw-semibold" for="iaTitle">Title</label>
                        <input class="form-control" id="iaTitle" name="title" maxlength="150" required value="{{ ($filters['season'] ?? 'Both seasons').' '.($filters['from_year'] ?? ($result['years'][0] ?? '')).'–'.($filters['to_year'] ?? (end($result['years']) ?: '')) }}">
                        <label class="form-label fw-semibold mt-2" for="iaNotes">Notes</label>
                        <textarea class="form-control" id="iaNotes" name="notes" rows="2" maxlength="2000"></textarea>
                        <button class="btn btn-primary mt-2" type="submit" data-loading-text="Saving...">Save</button>
                    </form>
                </details>
            @endif

            <section class="fad-card rd-ia-history" aria-labelledby="iaHistoryTitle" data-impact-history data-live-region="impact-history" data-live-areas="weather-analysis">
                <x-rd.sec-head id="iaHistoryTitle" :eyebrow="__('redesign.staff.impact.saved')" title="Analysis history" />
                @if ($history->isEmpty())
                    <div class="rd-st-empty">@include('dashboards.mao.icon', ['name' => 'report'])<p><strong>No saved analysis yet.</strong><span>Saved results will appear here.</span></p></div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Saved</th><th>Title</th><th>Months</th><th>Strongest</th><th>Impact</th><th>By</th></tr></thead>
                            <tbody>
                                @foreach ($history as $h)
                                    <tr @if ($saved?->is($h)) class="table-active" @endif>
                                        <td class="small">{{ $h->created_at?->timezone(\App\Support\BusinessClock::timezone())->format('M j, Y') }}</td>
                                        <td><a href="{{ route('analysis.impact.show', $h) }}">{{ $h->title }}</a></td>
                                        <td>{{ $h->sample_size }}</td>
                                        <td class="small">{{ $h->strongest_variable ?? '—' }}</td>
                                        <td>@if ($h->impact_level)<span class="badge {{ $badge($h->impact_level) }}">{{ $h->impact_level }}</span>@else — @endif</td>
                                        <td class="small">{{ $h->author?->name ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
