<x-app-layout>
    <style>
        .advisory-hero-actions {
            background: transparent;
            border: 0;
            padding: 0;
        }
        .advisory-back-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .45rem;
            min-width: 112px;
            white-space: nowrap;
            /* sits on the dark green page header: white outline button */
            border-color: rgba(255,255,255,.6) !important;
            background: transparent !important;
            color: #fff !important;
            box-shadow: none;
        }
        .advisory-back-btn:hover,
        .advisory-back-btn:focus {
            background: rgba(255,255,255,.12) !important;
            border-color: #fff !important;
            color: #fff !important;
        }
    </style>
    @php
        $farmerView = $canManage ? null : new \App\Support\FarmerAdvisoryView($advisory);
    @endphp
    <section class="page-hero">
        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-end">
            <div>
                <div class="eyebrow mb-2">{{ __('advisory_modal.details') }}</div>
                <h1 class="h2 fw-bold mb-2">{{ $farmerView?->farmerTitle() ?? $advisory->localTitle() }}</h1>
                <p class="mb-0" style="color: var(--ic-ink-mid);">{{ $farmerView?->farmerEffect() ?? $advisory->localSummary() }}</p>
            </div>
            <div class="d-flex flex-wrap gap-2 advisory-hero-actions">
                <a class="btn btn-outline-light advisory-back-btn" href="{{ url()->previous() }}">
                    <span aria-hidden="true">&larr;</span>
                    <span>{{ __('advisory_modal.back') }}</span>
                </a>
                @if($canManage)
                    <a class="btn btn-light" href="{{ route('planting-advisories.edit', $advisory) }}">Edit</a>
                @endif
            </div>
        </div>
    </section>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card no-lift mb-4">
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @php
                            // UAT Form A item 20: the advisory's fixed labels (type, status, area …), in Filipino when the page is.
                            $tl = fn (?string $text): ?string => $text === null || app()->getLocale() !== 'fil' ? $text : ((array) trans('advisory_modal.labels'))[$text] ?? $text;
    // Dates in the page's language ("Nobyembre 30, 2026 5:49 PM"); English output is unchanged.
    $dt = fn ($d, string $format): ?string => $d ? trim($d->locale(app()->getLocale())->translatedFormat($format).' '.$d->shortTime()) : null;
    // The verification line has numbers in it ("75% of 4 farmer(s) marked this advisory helpful.").
    $tvPatterns = [
        '/^(\d+)% of (\d+) farmer\(s\) marked this advisory helpful\.$/u' => '$1% ng $2 magsasaka ang nagsabing nakatulong ang abisong ito.',
        '/^Only (\d+)% of (\d+) farmer\(s\) found this advisory helpful — MAO should review it\.$/u' => '$1% lang ng $2 magsasaka ang natulungan ng abisong ito — dapat itong suriin ng MAO.',
        '/^(\d+) farmer\(s\) have responded so far \((\d+)% helpful\) — not yet enough feedback for a confident verification\.?$/u' => '$1 magsasaka pa lang ang sumagot ($2% nakatulong) — kulang pa para matiyak.',
    ];
    $tv = function (?string $text) use ($tl, $tvPatterns): ?string {
        if ($text === null || app()->getLocale() !== 'fil') {
            return $text;
        }
        $out = preg_replace(array_keys($tvPatterns), array_values($tvPatterns), $text);

        return $out !== $text ? $out : $tl($text);
    };
                        @endphp
                        <span class="badge {{ $advisory->typeBadgeClass() }}">{{ $tl($advisory->typeLabel()) }}</span>
                        <span class="badge text-bg-light">{{ $tl($advisory->horizonLabel()) }}</span>
                        <span class="badge {{ $advisory->severityBadgeClass() }}">{{ $tl($advisory->severityLabel()) }}</span>
                        <span class="badge {{ $advisory->statusBadgeClass() }}">{{ $tl($advisory->statusLabel()) }}</span>
                        <span class="badge text-bg-{{ $verification['tone'] }}" title="{{ $tv($verification['detail']) }}">{{ $tl($verification['badge']) }}</span>
                    </div>
                    <div class="small text-muted mb-3">{{ $tv($verification['detail']) }}</div>
                    @if ($modelDisclaimer = (new \App\Support\FarmerAdvisoryView($advisory))->modelDisclaimer())
                        <div class="alert alert-warning py-2 px-3 small mb-3" role="note" data-advisory-model-disclaimer>{{ $modelDisclaimer }}</div>
                    @endif
                    <h2 class="h5">{{ __('advisory_modal.happening') }}</h2>
                    <div class="advisory-full-text mb-4" style="white-space: pre-line; line-height: 1.65; font-size: .95rem; color: var(--ic-ink);">{{ $advisory->localMessage() }}</div>
                    @if (\App\Services\Advisories\AdvisoryTranslation::isTranslatedFromEnglish($advisory))
                        {{-- A translated official text keeps the original one tap away. --}}
                        <details class="ic-collapse mb-4">
                            <summary><span class="ic-collapse-title">{{ __('advisory_view.show_original') }}</span></summary>
                            <div class="mt-2" lang="en" style="white-space: pre-line; line-height: 1.6; font-size: .9rem; color: var(--ic-ink-mid);"><strong>{{ $advisory->title }}</strong>
{{ $advisory->displaySummary() }}

{{ $advisory->displayMessage() }}</div>
                        </details>
                    @endif
                    <h2 class="h5 mt-4">{{ __('advisory_modal.what_to_do') }}</h2>
                    <p style="white-space: pre-line; line-height: 1.6; font-size: .95rem; color: var(--ic-ink);">{{ (new \App\Support\FarmerAdvisoryView($advisory))->whileRainIsNear($rainIsNear ?? false)->farmerAction() ?: __('advisory_modal.default_action') }}</p>
                </div>
            </div>

            <details class="ic-collapse" open data-advisory-weather="{{ $advisoryWeather['status'] }}">
                <summary><span class="ic-collapse-title">{{ __('advisory_modal.weather_behind') }}</span></summary>
            <div class="card no-lift">
                <div class="card-body">
                    @php
                        $wx = $advisoryWeather;
                        // UAT Form A item 20: the weather service's fixed English phrases, in Filipino when the page is.
                        $tx = fn (?string $text): ?string => $text === null || app()->getLocale() !== 'fil'
                            ? $text
                            : strtr($text, (array) trans('advisory_modal.phrases'));
                        $wxTime = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(\App\Services\Advisories\AdvisoryWeatherService::TIMEZONE)->localFormat('M j, Y g:i A') : null;
                    @endphp

                    @if ($wx['status'] === 'unavailable')
                        <div class="alert alert-warning mb-3" role="status">
                            <strong>{{ __('advisory_modal.weather_unavailable') }}</strong>
                            <div class="small mt-1">{{ $tx(implode(' ', $wx['messages'])) }}</div>
                        </div>
                        <dl class="row mb-0 details-list g-3">
                            <dt class="col-sm-4">{{ __('advisory_modal.forecast_period') }}</dt><dd class="col-sm-8">{{ $tx($wx['period']) }}</dd>
                            <dt class="col-sm-4">{{ __('advisory_modal.location') }}</dt><dd class="col-sm-8">{{ $wx['location'] }}</dd>
                        </dl>
                    @else
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <span class="badge text-bg-info">{{ $tx($wx['kind']) }}</span>
                            <span class="small text-muted">{{ __('advisory_modal.for_place', ['place' => $wx['location']]) }}</span>
                        </div>
                        <dl class="row mb-0 details-list g-3">
                            @foreach ($wx['rows'] as $row)
                                <dt class="col-sm-4">{{ ! empty($row['key']) && \Illuminate\Support\Facades\Lang::has('advisory_modal.rows.'.$row['key']) ? __('advisory_modal.rows.'.$row['key']) : $row['label'] }}</dt>
                                <dd class="col-sm-8">
                                    @if ($row['value'] !== null)
                                        <strong>{{ $row['value'] }}</strong>
                                        @if ($row['detail'])<span class="small text-muted ms-1">{{ $tx($row['detail']) }}</span>@endif
                                    @else
                                        <span class="text-muted">{{ __('advisory_modal.not_provided') }}</span>
                                    @endif
                                </dd>
                            @endforeach
                            <dt class="col-sm-4">{{ __('advisory_modal.forecast_period') }}</dt><dd class="col-sm-8"><strong>{{ $tx($wx['period']) }}</strong></dd>
                        </dl>
                        @foreach ($wx['messages'] as $message)
                            <p class="small text-muted mt-3 mb-0">{{ $tx($message) }}</p>
                        @endforeach
                    @endif

                    <div class="small text-muted border-top pt-2 mt-3" data-advisory-weather-source>
                        <div><strong>{{ __('advisory_modal.source') }}:</strong> {{ $tx($wx['source']) }}@if (! empty($wx['source_url'])) &middot; <a href="{{ $wx['source_url'] }}" target="_blank" rel="noopener">{{ parse_url($wx['source_url'], PHP_URL_HOST) }}</a>@endif</div>
                        <div><strong>{{ __('advisory_modal.forecast_issued') }}:</strong> {{ $tx($wx['issued']) }}</div>
                        <div><strong>{{ __('advisory_modal.last_updated') }}:</strong> {{ $tx($wx['updated'] ? $wxTime($wx['updated']).' (Philippine time)' : 'Not available — no forecast was retrieved') }}{{ $tx(! empty($wx['stale']) ? ' — the source could not be reached, so this is the last copy retrieved' : '') }}</div>
                        @if ($wx['window_note'])<div>{{ $tx($wx['window_note']) }}</div>@endif
                    </div>
                </div>
            </div>
            </details>

            @unless($feedbackFeatureReady ?? true)
                <div class="alert alert-warning mt-4" role="status">
                    <strong>{{ __('advisory_modal.feedback_paused') }}</strong>
                    You can still read this advisory while the database update is completed.
                </div>
            @endunless

            @if (($feedbackFeatureReady ?? true) && auth()->user()->role === \App\Models\User::ROLE_FARMER)
                <div class="card no-lift mt-4">
                    <div class="card-body">
                        <h2 class="h5">{{ __('advisory_modal.helpful_q') }}</h2>
                        <p class="text-muted small mb-3">{{ __('advisory_modal.helpful_note') }}</p>
                        <form method="POST" action="{{ route('planting-advisories.feedback', $advisory) }}" class="d-flex flex-column gap-3" data-loading="true">
                            @csrf
                            <div class="d-flex gap-2">
                                <button type="submit" name="is_helpful" value="1" class="btn {{ $myFeedback?->is_helpful === true ? 'btn-success' : 'btn-outline-success' }}">{{ __('advisory_modal.yes') }}</button>
                                <button type="submit" name="is_helpful" value="0" class="btn {{ $myFeedback && $myFeedback->is_helpful === false ? 'btn-danger' : 'btn-outline-danger' }}">{{ __('advisory_modal.no') }}</button>
                            </div>
                            <div>
                                <label class="form-label fw-semibold" for="advisoryFeedbackComment">{{ __('advisory_modal.comment') }}</label>
                                <textarea id="advisoryFeedbackComment" name="comment" class="form-control" rows="2" maxlength="2000" placeholder="{{ __('advisory_modal.comment_hint') }}">{{ old('comment', $myFeedback?->comment) }}</textarea>
                            </div>
                        </form>
                        @if ($myFeedback?->mao_response)
                            <div class="alert alert-success mt-3 mb-0">
                                <strong>{{ __('advisory_modal.reply') }}:</strong> {{ $myFeedback->mao_response }}
                            </div>
                        @endif
                        {{-- Farmer Survey – Naicel (2026-10-09): the three-question survey, saved with this advisory. --}}
                        @if ($advisory->status === \App\Models\PlantingAdvisory::STATUS_PUBLISHED && \Illuminate\Support\Facades\Route::has('farmer.survey.show'))
                            <p class="mt-3 mb-0"><a href="{{ route('farmer.survey.show', ['advisory' => $advisory->id]) }}" data-survey-link>{{ __('farmer.survey.rate_advisory', [], \App\Support\FarmerLanguage::resolve(request())) }}</a></p>
                        @endif
                    </div>
                </div>
            @endif

            @if (($feedbackFeatureReady ?? true) && $canManage)
                <div class="card no-lift mt-4">
                    <div class="card-body">
                        <h2 class="h5">Farmer Feedback ({{ $advisory->feedback->count() }})</h2>
                        @forelse ($advisory->feedback as $feedbackItem)
                            <div class="border rounded p-3 mb-2">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <span class="badge text-bg-{{ $feedbackItem->is_helpful ? 'success' : 'danger' }}">{{ $feedbackItem->is_helpful ? 'Helpful' : 'Not helpful' }}</span>
                                        <strong class="ms-2">{{ $feedbackItem->user?->name }}</strong>
                                    </div>
                                    <span class="small text-muted">{{ $dt($feedbackItem->created_at, 'M d, Y') }}</span>
                                </div>
                                @if ($feedbackItem->comment)
                                    <p class="mb-2 mt-2">{{ $feedbackItem->comment }}</p>
                                @endif
                                @if ($feedbackItem->mao_response)
                                    <div class="alert alert-light border small mb-0">
                                        <strong>Your response ({{ $feedbackItem->respondedBy?->name }}):</strong> {{ $feedbackItem->mao_response }}
                                    </div>
                                @else
                                    <form method="POST" action="{{ route('advisory-feedback.respond', $feedbackItem) }}" class="mt-2 d-flex gap-2" data-loading="true">
                                        @csrf
                                        <input type="text" name="mao_response" class="form-control form-control-sm" placeholder="Reply to this farmer..." required maxlength="2000">
                                        <button type="submit" class="btn btn-sm btn-primary">Send</button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <p class="text-muted mb-0">No farmer feedback yet for this advisory.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            <details class="ic-collapse">
                <summary><span class="ic-collapse-title">{{ __('advisory_modal.view_details') }}</span></summary>
            <div class="card no-lift mb-4">
                <div class="card-body">
                    <div class="details-list">
                        <dt>{{ __('advisory_modal.applies_to') }}</dt><dd>{{ $tl($advisory->targetLabel()) }}</dd>
                        <dt>{{ __('advisory_modal.source') }}</dt><dd>{{ $advisory->source && stripos($advisory->source, 'pagasa') !== false ? 'PAGASA' : $tl('Live weather and iClimate guidance') }}</dd>
                        <dt>{{ __('advisory_modal.period') }}</dt><dd>{{ $tl($advisory->horizonLabel()) }} - {{ $tl(data_get($advisory->metadata, 'advisory_horizon_description', 'Forecast outlook')) }}</dd>
                        <dt>{{ __('advisory_modal.issued') }}</dt><dd>{{ $dt($advisory->created_at?->timezone('Asia/Manila'), 'F d, Y') }} <span class="small text-muted">({{ __('advisory_modal.ph_time') }})</span></dd>
                        <dt>{{ __('advisory_modal.valid') }}</dt><dd>
                            @if ($advisory->valid_from || $advisory->valid_until)
                                {{ $dt($advisory->valid_from?->timezone('Asia/Manila'), 'M d, Y') }} {{ __('advisory_modal.to') }} {{ $dt($advisory->valid_until?->timezone('Asia/Manila'), 'M d, Y') ?? __('advisory_modal.until_notice') }} <span class="small text-muted">({{ __('advisory_modal.ph_time') }})</span>
                            @else
                                {{ __('advisory_modal.until_notice') }}
                            @endif
                        </dd>
                        <dt>{{ __('advisory_modal.review_status') }}</dt><dd>{{ $advisory->approved_at ? __('advisory_modal.approved_by', ['name' => $advisory->approvedBy?->name]) : $tl($advisory->statusLabel()) }}</dd>
                    </div>
                </div>
            </div>
            </details>
            <div class="alert alert-warning shadow-sm">
                <strong>{{ __('advisory_modal.disclaimer') }}.</strong>
                {{ app()->getLocale() === 'fil' ? __('advisory_modal.disclaimer_text') : ($advisory->metadata['disclaimer'] ?? __('advisory_modal.disclaimer_text')) }}
            </div>
            <div class="card no-lift">
                <div class="card-body">
                    <h2 class="h6 fw-bold">{{ __('advisory_modal.official') }}</h2>
                    <div class="d-grid gap-2">
                        <a class="btn btn-outline-primary btn-sm" href="https://www.pagasa.dost.gov.ph/" target="_blank" rel="noopener">{{ __('advisory_modal.pagasa_site') }}</a>
                        <a class="btn btn-outline-primary btn-sm" href="https://www.facebook.com/PAGASA.DOST.GOV.PH" target="_blank" rel="noopener">{{ __('advisory_modal.pagasa_updates') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
