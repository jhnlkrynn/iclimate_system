{{-- Advisory details as shown in the Advisories page popup (PlantingAdvisoryController@show with ?modal=1).
     Written for farmers: plain words, the advice first, details after. Same data as advisories/show.blade.php
     (the full page stays for direct links, notifications and MAO tools); App\Support\FarmerAdvisoryView only
     rewords it — every sentence comes from the advisory and every number from the weather service, unchanged. --}}
@php
    $tz = \App\Support\BusinessClock::timezone();
    $local = fn ($time) => $time?->copy()->timezone($tz);
    $view = (new \App\Support\FarmerAdvisoryView($advisory))->whileRainIsNear($rainIsNear ?? false);
    $wx = $advisoryWeather;
    $isFarmer = auth()->user()->role === \App\Models\User::ROLE_FARMER;
    $issued = $local($advisory->created_at);
    $validFrom = $local($advisory->valid_from);
    $validUntil = $local($advisory->valid_until);
    $alert = $view->alertLevel();
    $officialUrl = $view->officialUrl();
    $displayArea = $isFarmer ? $view->farmerArea() : $view->area();
    $summary = $view->quickSummary();
    $effects = $view->farmEffects();
    $actions = $view->actions();
    $weatherCards = \App\Support\FarmerAdvisoryView::weatherCards($wx['rows'] ?? []);
    $weatherNotes = \App\Support\FarmerAdvisoryView::weatherNotes($wx);
@endphp

<header class="fad-m-head">
    <div class="fad-m-head-text">
        <p class="fad-m-eyebrow">{{ $view->eyebrow() }}</p>
        <h2 id="fadModalTitle" tabindex="-1">{{ $isFarmer ? $view->farmerTitle() : $advisory->localTitle() }}</h2>
        <p class="fad-m-meta">
            @if ($issued)<span>{{ __('advisory_modal.issued') }}: {{ $issued->locale(app()->getLocale())->translatedFormat('F j, Y') }}</span>@endif
            <span>{{ __('advisory_modal.for', ['area' => $displayArea]) }}</span>
        </p>
        @if ($alert)
            <p class="fad-m-alert is-{{ $alert['tone'] }}">@include('dashboards.mao.icon', ['name' => 'alert'])<span>{{ $alert['label'] }}</span></p>
        @endif
    </div>
    <button type="button" class="fad-m-x" data-fad-close aria-label="{{ __('advisory_modal.shell_close', ['thing' => __('advisory_modal.shell_thing')]) }}">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>
    </button>
</header>

<div class="fad-m-scroll">
    @if ($modelDisclaimer = $view->modelDisclaimer())
        <p class="small text-muted mb-3" role="note" data-advisory-model-disclaimer>{{ $modelDisclaimer }}</p>
    @endif
    {{-- The three things a farmer needs first: what is happening, what it means, what to do. --}}
    <section class="fad-m-summary" aria-labelledby="fadSummaryTitle">
        <h3 id="fadSummaryTitle">{{ __('advisory_modal.summary') }}</h3>
        @foreach ($summary as $sentence)
            <p>{{ $sentence }}</p>
        @endforeach
    </section>

    @if ($effects !== [])
        <section class="fad-m-section" aria-labelledby="fadEffectsTitle">
            <h3 id="fadEffectsTitle">{{ __('advisory_modal.effects') }}</h3>
            <ul class="fad-m-list">
                @foreach ($effects as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="fad-m-section fad-m-todo" aria-labelledby="fadActionsTitle">
        <h3 id="fadActionsTitle">{{ __('advisory_modal.actions') }}</h3>
        <ul class="fad-m-list is-actions">
            @foreach ($actions as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
    </section>

    <section class="fad-m-section" aria-labelledby="fadWeatherTitle" data-advisory-weather="{{ $wx['status'] }}">
        <h3 id="fadWeatherTitle">{{ __('advisory_modal.weather') }}</h3>
        @if ($wx['status'] === 'unavailable' || $weatherCards === [])
            <p class="fad-m-empty">{{ __('advisory_modal.weather_none') }}</p>
        @else
            <dl class="fad-m-weather">
                @foreach ($weatherCards as $card)
                    <div data-weather="{{ $card['key'] }}">
                        <dt>{{ $card['label'] }}</dt>
                        @if ($card['value'] !== null)
                            <dd><strong>{{ $card['value'] }}</strong>@if ($card['note'])<span>{{ $card['note'] }}</span>@endif</dd>
                        @else
                            <dd><span class="is-missing">{{ __('advisory_modal.not_available') }}</span></dd>
                        @endif
                    </div>
                @endforeach
            </dl>
            <p class="fad-m-small">{{ __('advisory_modal.weather_for', ['place' => $wx['location'], 'period' => $wx['period']]) }}</p>
            @foreach ($weatherNotes as $note)
                <p class="fad-m-small">{{ $note }}</p>
            @endforeach
            <p class="fad-m-small">{{ __('advisory_modal.weather_source') }}</p>
            @if($isFarmer && $advisory->target_barangay)
                <p class="fad-m-small">{{ __('advisory_modal.weather_nearest') }}</p>
            @endif
        @endif
    </section>

    <section class="fad-m-section" aria-labelledby="fadDetailsTitle">
        <h3 id="fadDetailsTitle">{{ __('advisory_modal.details') }}</h3>
        <dl class="fad-m-details">
            <div><dt>{{ __('advisory_modal.area') }}</dt><dd>{{ $displayArea }}</dd></div>
            <div><dt>{{ __('advisory_modal.issued') }}</dt><dd>{{ $issued?->locale(app()->getLocale())->translatedFormat('F j, Y · g:i A') ?? __('advisory_modal.not_available') }}</dd></div>
            @if ($validFrom && $validFrom->isFuture())
                <div><dt>{{ __('advisory_modal.starts') }}</dt><dd>{{ $validFrom->locale(app()->getLocale())->translatedFormat('F j, Y · g:i A') }}</dd></div>
            @endif
            <div><dt>{{ __('advisory_modal.valid_until') }}</dt><dd>{{ $validUntil?->locale(app()->getLocale())->translatedFormat('F j, Y · g:i A') ?? __('advisory_modal.until_notice') }}</dd></div>
            <div><dt>{{ __('advisory_modal.source') }}</dt><dd>{{ $view->sourceName(auth()->user()) }}</dd></div>
            @if ($canManage)
                <div><dt>{{ __('advisory_modal.review_status') }}</dt><dd>{{ $advisory->approved_at ? __('advisory_modal.approved_by', ['name' => $advisory->approvedBy?->name]) : $advisory->statusLabel() }}</dd></div>
            @endif
        </dl>
    </section>

    <section class="fad-m-important" aria-labelledby="fadImportantTitle">
        <h3 id="fadImportantTitle">@include('dashboards.mao.icon', ['name' => 'alert'])<span>{{ __('advisory_modal.important') }}</span></h3>
        @foreach ($view->importantNote() as $line)
            <p>{{ $line }}</p>
        @endforeach
    </section>

    <section class="fad-m-section" aria-labelledby="fadSourceTitle">
        <h3 id="fadSourceTitle">{{ __('advisory_modal.official') }}</h3>
        <p class="fad-m-body">{{ $officialUrl ? __('advisory_modal.official_read') : __('advisory_modal.official_check') }}</p>
        <div class="fad-m-links">
            @if ($officialUrl)
                <a class="fad-btn is-primary" href="{{ $officialUrl }}" target="_blank" rel="noopener noreferrer">{{ __('advisory_modal.official_view') }}</a>
            @else
                <a class="fad-btn is-quiet" href="https://www.pagasa.dost.gov.ph/" target="_blank" rel="noopener noreferrer">{{ __('advisory_modal.official_updates') }}</a>
            @endif
        </div>
    </section>

    @unless($feedbackFeatureReady ?? true)
        <div class="fad-m-note is-watch" role="status">
            <strong>{{ __('advisory_modal.feedback_off') }}</strong>
            <span>{{ __('advisory_modal.feedback_off_note') }}</span>
        </div>
    @endunless

    @if (($feedbackFeatureReady ?? true) && $isFarmer)
        <section class="fad-m-section fad-m-feedback" aria-labelledby="fadFeedbackTitle">
            <h3 id="fadFeedbackTitle">{{ __('advisory_modal.helpful_q') }}</h3>
            <p class="fad-m-small">{{ __('advisory_modal.helpful_note') }}</p>
            <form method="POST" action="{{ route('planting-advisories.feedback', $advisory) }}" data-fad-feedback>
                @csrf
                <div class="fad-field">
                    <label class="fad-m-field-label" for="fadFeedbackComment">{{ __('advisory_modal.comment') }}</label>
                    <textarea id="fadFeedbackComment" name="comment" class="fad-input" rows="3" maxlength="2000" placeholder="{{ __('advisory_modal.comment_hint') }}">{{ $myFeedback?->comment }}</textarea>
                </div>
                <div class="fad-m-vote">
                    <button type="submit" name="is_helpful" value="1" class="fad-btn is-vote is-yes" aria-pressed="{{ $myFeedback?->is_helpful === true ? 'true' : 'false' }}">{{ __('advisory_modal.yes') }}</button>
                    <button type="submit" name="is_helpful" value="0" class="fad-btn is-vote is-no" aria-pressed="{{ $myFeedback && $myFeedback->is_helpful === false ? 'true' : 'false' }}">{{ __('advisory_modal.no') }}</button>
                </div>
                <p class="fad-m-saved" role="status" aria-live="polite" data-fad-feedback-status>@if($myFeedback){{ __('advisory_modal.answer_saved') }}@endif</p>
            </form>
            @if ($myFeedback?->mao_response)
                <div class="fad-m-note is-good"><strong>{{ __('advisory_modal.reply') }}:</strong> <span>{{ $myFeedback->mao_response }}</span></div>
            @endif
        </section>
    @endif
</div>

<footer class="fad-m-foot">
    @if ($canManage)
        <a class="fad-btn is-quiet" href="{{ route('planting-advisories.show', $advisory) }}">{{ __('advisory_modal.open_full') }}</a>
    @endif
    <button type="button" class="fad-btn is-primary" data-fad-close>{{ __('advisory_modal.close') }}</button>
</footer>
