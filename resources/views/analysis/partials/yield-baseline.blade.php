{{-- Baseline estimate (adviser-approved fallback, 2026-12-06): an average of past seasons, labelled so, with its
     source lines. $baseline is the saved YieldBaselineEstimate result; $area / $totalTons the request's. --}}
@php
    $B = fn (string $key, array $r = []) => __('yield_request.baseline.'.$key, $r);
    $perHa = (float) $baseline['t_ha'];
    $perHaSacks = number_format((int) round(round($perHa, 1) * 20));
    $lines = \App\Support\YieldBaselineDisplay::provenance($baseline);
    $compact = $compact ?? false;
@endphp
<div class="yp-baseline" data-yield-method="baseline">
    <span class="badge text-bg-secondary mb-2" data-baseline-badge>{{ $B('badge') }}</span>
    @unless ($compact)
        <p class="rd-yp-big-sacks mb-1">
            <strong>{{ __('yield_request.big_sacks_per_ha', ['sacks' => $perHaSacks]) }}</strong>
            <span class="rd-yp-tons-muted">({{ number_format($perHa, 2) }} t/ha)</span>
        </p>
    @endunless
    <p class="fw-semibold mb-1" data-baseline-label>{{ \App\Support\YieldBaselineDisplay::label($baseline) }}</p>
    <p class="mb-1" data-baseline-range>{{ $lines['range'] }}</p>
    @if (! $compact && ($totalTons ?? null) !== null && ($area ?? null) !== null)
        <p class="mb-1" data-baseline-total>{{ $B('whole_farm', ['area' => number_format((float) $area, 2), 'tons' => number_format((float) $totalTons, 2)]) }}</p>
    @endif
    <ul class="small text-muted mb-0 ps-3" data-baseline-provenance>
        @foreach (['method', 'level', 'seasons', 'data', 'farm_type', 'held_out'] as $key)
            @if (isset($lines[$key]))
                <li data-baseline-line="{{ $key }}">{{ $lines[$key] }}</li>
            @endif
        @endforeach
    </ul>
</div>
