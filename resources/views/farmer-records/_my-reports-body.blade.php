{{-- Manuscript – Naicel (2026-10-08), Phase 7: the body of My Reports, shared by the page and the PDF. --}}
@php
    $R = fn (string $key, array $replace = []) => __('my_reports.'.$key, $replace);
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $tz = \App\Support\BusinessClock::timezone();
    $levels = __('yield_request.impact_levels');
@endphp
<section class="mr-section" data-prediction-summary>
    <h2>{{ $R('prediction_title') }}</h2>

    <h3>{{ $R('estimate_title') }}</h3>
    @if ($estimates->filter(fn ($e) => $e['yield'] !== null)->isEmpty())
        <p>{{ $R('none_estimate') }}</p>
    @else
        <table class="mr-table">
            <thead><tr><th>{{ $R('farm') }}</th><th>Barangay</th><th>{{ $R('estimate') }}</th></tr></thead>
            <tbody>@foreach ($estimates as $e)<tr><td>{{ $e['farm'] }}</td><td>{{ $e['barangay'] ?? '—' }}</td><td>{{ $e['yield'] !== null ? $R('t_ha', ['value' => $num($e['yield'])]) : '—' }}</td></tr>@endforeach</tbody>
        </table>
    @endif

    <h3>{{ $R('requests_title') }}</h3>
    @unless ($showStoredEstimates ?? false)<p data-ml-status="withheld">{{ __('farmer.home.harvest.unvalidated') }}</p>@endunless
    @if ($requests->isEmpty())
        <p>{{ $R('none_requests') }}</p>
    @else
        <table class="mr-table">
            <thead><tr><th>{{ $R('season') }}</th><th>Barangay</th><th>{{ $R('per_ha') }}</th><th>{{ $R('total') }}</th><th>{{ $R('outlook') }}</th></tr></thead>
            <tbody>
                @foreach ($requests as $r)
                    <tr><td>{{ __('yield_request.'.strtolower($r->season)) }}</td><td>{{ $r->barangay }}</td><td>@if ($showStoredEstimates ?? false){{ $R('t_ha', ['value' => $num($r->predicted_yield)]) }} @include('components.unvalidated-estimate', ['compact' => true])@else — @endif</td><td>{{ ($showStoredEstimates ?? false) && $r->total_tons !== null ? $R('tons', ['value' => $num($r->total_tons)]) : '—' }}</td><td>{{ ($showStoredEstimates ?? false) ? ($levels[$r->impact_level] ?? '—') : '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h3>{{ $R('harvests_title') }}</h3>
    @if ($harvests->isEmpty())
        <p>{{ $R('none_harvests') }}</p>
    @else
        <table class="mr-table">
            <thead><tr><th>{{ $R('harvested') }}</th><th>{{ $R('season') }}</th><th>{{ $R('predicted') }}</th><th>{{ $R('actual') }}</th><th>{{ app()->getLocale() === 'fil' ? 'Lugi / Diprensya' : 'Loss / Diff' }}</th><th>{{ $R('historical') }}</th><th>{{ $R('total') }}</th></tr></thead>
            <tbody>@foreach ($harvests as $h)@php
                $hDiff = (($showStoredEstimates ?? false) && $h->predicted_yield !== null && $h->actual_yield !== null) ? ((float) $h->actual_yield - (float) $h->predicted_yield) : null;
            @endphp<tr><td>{{ $h->harvested_on?->localFormat('M j, Y') ?? '—' }}</td><td>{{ $h->season ? \App\Support\RiceSeason::label($h->season) : '—' }}</td><td>@if ($showStoredEstimates ?? false){{ $R('t_ha', ['value' => $num($h->predicted_yield)]) }} @include('components.unvalidated-estimate', ['compact' => true])@else — @endif</td><td>{{ $R('t_ha', ['value' => $num($h->actual_yield)]) }}</td><td>{{ $hDiff !== null ? sprintf('%+.2f', $hDiff).' t/ha' : '—' }}</td><td>{{ $h->historical_yield !== null ? $R('t_ha', ['value' => $num($h->historical_yield)]) : '—' }}</td><td>{{ $h->actual_total_tons !== null ? $R('tons', ['value' => $num($h->actual_total_tons)]) : '—' }}</td></tr>@endforeach</tbody>
        </table>
    @endif
</section>

{{-- Panel revision (losses with expected and actual yield): the farmer's own harvests only. --}}
@if ($showStoredEstimates ?? false)
<section class="mr-section" id="my-losses" data-my-losses>
    <h2>{{ $R('losses_title') }}</h2>
    <p>{{ $R('losses_note') }}</p>
    @if ($losses->isEmpty())
        <p>{{ $R('none_losses') }}</p>
    @else
        @php $lossTons = $losses->whereNotNull('tons'); @endphp
        <p><strong>{{ $R('losses_total', ['count' => $losses->count()]) }}</strong>@if ($lossTons->isNotEmpty()) {{ $R('losses_tons', ['value' => number_format($lossTons->sum('tons'), 2)]) }}@endif</p>
        <table class="mr-table">
            <thead><tr><th>{{ $R('harvested') }}</th><th>{{ $R('season') }}</th><th>{{ $R('estimate') }}</th><th>{{ $R('actual') }}</th><th>{{ $R('loss') }}</th><th>{{ $R('loss_tons') }}</th></tr></thead>
            <tbody>@foreach ($losses as $l)<tr><td>{{ $l['date'] ? \Carbon\CarbonImmutable::parse($l['date'])->localFormat('M j, Y') : '—' }}</td><td>{{ $l['start_year'] === null ? '—' : \App\Support\RiceSeason::label($l['season_key'], $l['start_year']) }}</td><td>{{ $R('t_ha', ['value' => $num($l['expected'])]) }}</td><td>{{ $R('t_ha', ['value' => $num($l['actual'])]) }}</td><td>{{ $R('t_ha', ['value' => $num($l['loss'])]) }} ({{ number_format($l['percent'], 1) }}%)</td><td>{{ $l['tons'] === null ? '—' : $R('tons', ['value' => $num($l['tons'])]) }}</td></tr>@endforeach</tbody>
        </table>
        <p class="mr-swipe"><small>{{ $R('swipe') }}</small></p>
        @if ($losses->contains('demo', true))<p><small>{{ __('farmer.heat_map.cases.samples') }}</small></p>@endif
    @endif
</section>
@endif

<section class="mr-section" data-advisory-summary>
    <h2>{{ $R('advisory_title') }}</h2>
    <p>{{ $barangay ? $R('advisory_note', ['barangay' => $barangay]) : $R('advisory_note_lian') }} {{ $R('alerts', ['count' => $alerts['count'], 'read' => $alerts['read']]) }}</p>
    @if ($advisories->isEmpty())
        <p>{{ $R('none_advisories') }}</p>
    @else
        <table class="mr-table">
            <thead><tr><th>{{ $R('published') }}</th><th>{{ $R('advisory') }}</th><th>{{ $R('severity') }}</th><th>{{ $R('action') }}</th></tr></thead>
            <tbody>
                @foreach ($advisories as $a)
                    <tr><td>{{ $a->published_at?->copy()->timezone($tz)->localFormat('M j, Y') }}</td><td>{{ $a->title }}@if ($a->target_barangay) ({{ $a->target_barangay }})@endif</td><td>{{ ucfirst((string) $a->severity) }}</td><td>{{ $a->recommended_action }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
