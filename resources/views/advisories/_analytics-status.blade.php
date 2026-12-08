@if (($analyticsRun ?? null) && in_array($analyticsRun->status, ['pending', 'processing'], true))
    <div class="alert alert-info border" data-analytics-run="{{ route('analytics-runs.show', $analyticsRun) }}" data-prediction-realtime data-prediction-labels="{{ json_encode(['requested' => __('Advisories requested'), 'processing' => __('Preparing your advisories…'), 'completed' => __('Advisories ready'), 'failed' => __('Advisories failed')], JSON_UNESCAPED_UNICODE) }}">
        <strong data-prediction-status-text>{{ __('Preparing your advisories…') }}</strong> <span data-prediction-status-detail>{{ __('Your saved advisories are still available below.') }}</span>
    </div>
    <script @nonce>
        (() => {
            const banner = document.querySelector('[data-analytics-run]');
            if (!banner) return;
            window.setInterval(async () => {
                try {
                    const response = await fetch(banner.dataset.analyticsRun, { headers: { Accept: 'application/json' }, loader: false });
                    const run = await response.json();
                    window.iClimatePredictionApply?.(banner, run);
                    // SQA 2026-12-04 (TC-PAD-013): once finished, reload so the page shows the result and the new advisories.
                    if (run.status === 'completed' || run.status === 'failed') { window.setTimeout(() => window.location.reload(), 800); }
                    banner.dispatchEvent(new CustomEvent('iclimate:prediction-poll', { detail: { element: banner, run } }));
                } catch (_) {}
            }, 2500);
        })();
    </script>
@elseif (($analyticsRun ?? null)?->status === 'completed' && $analyticsRun->type === 'advisory_ai')
    {{-- SQA 2026-12-04 (TC-PAD-013): say what the regeneration did, also when the forecast needs no new advisory. --}}
    @php
        $runResult = is_array($analyticsRun->result) ? $analyticsRun->result : [];
        $created = (int) ($runResult['advisories_created'] ?? count((array) ($runResult['advisories'] ?? [])));
    @endphp
    <div class="alert alert-success border" role="status" data-advisory-run-result="{{ $created }}">
        <strong>{{ __('Advisories regenerated from the latest forecast.') }}</strong>
        @if ($created > 0)
            {{ $created === 1 ? __('1 new advisory is waiting for your review below.') : __(':count new advisories are waiting for your review below.', ['count' => $created]) }}
        @else
            {{ __('The current forecast needs no new advisory right now; the advisories below stay as they are.') }}
        @endif
    </div>
@elseif (($analyticsRun ?? null)?->status === 'failed')
    <div class="alert alert-danger border"><strong>{{ __('Advisories could not be prepared.') }}</strong> {{ __('Please try again later.') }}</div>
@endif
