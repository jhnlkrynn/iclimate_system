{{-- Farmer – Naicel (2026-10): the small forecast survey. Asked once for yesterday, can be skipped, never blocks the
     page. $survey = ['date' => 'Y-m-d', 'condition' => the forecast in the survey's words].
     $rd (Farmer dashboard, 2026-11-30 Figma): longer answer words, the forecast in the question, icons on "What really
     happened?" and a short time note. The Forecast page keeps the plain version. --}}
@php
    $rd = (bool) ($rd ?? false);
    $day = \Illuminate\Support\Carbon::parse($survey['date'])->locale(app()->getLocale())->translatedFormat($rd ? 'F j' : 'M j');
    $observedIcons = ['Sunny' => 'sun', 'Cloudy' => 'weather', 'Light Rain' => 'rain', 'Heavy Rain' => 'storm', 'Strong Wind' => 'wind'];
    $word = fn (string $condition) => \Illuminate\Support\Facades\Lang::has('farmer.forecast_survey.conditions.'.$condition) ? __('farmer.forecast_survey.conditions.'.$condition) : $condition;
@endphp
<form @class(['fad-card', 'wpx-survey', 'rd-fs' => $rd]) method="POST" action="{{ route('farmer.forecast-survey.store') }}" data-forecast-survey="{{ $survey['date'] }}"
    data-text-failed="{{ __('farmer.forecast_survey.failed') }}" aria-labelledby="wpxSurveyTitle">
    @csrf
    <input type="hidden" name="forecast_date" value="{{ $survey['date'] }}">
    <div class="wpx-survey-head">
        <div>
            @if ($rd)
                <p class="rd-eyebrow">{{ __('redesign.dashboard.feedback_eyebrow') }}</p>
                <h2 id="wpxSurveyTitle">{{ __('redesign.dashboard.feedback.title', ['condition' => mb_strtolower($word($survey['condition']))]) }}</h2>
                <p class="fad-support">{{ __('redesign.dashboard.feedback.forecast_for', ['date' => $day, 'condition' => $word($survey['condition'])]) }}</p>
            @else
                <h2 id="wpxSurveyTitle">{{ __('farmer.forecast_survey.question') }}</h2>
                <p class="fad-support">{{ __('farmer.forecast_survey.forecast_was', ['date' => $day, 'condition' => $word($survey['condition'])]) }}</p>
            @endif
        </div>
        <button type="button" class="fad-btn is-quiet is-compact" data-forecast-survey-skip>{{ $rd ? __('redesign.dashboard.feedback.skip') : __('farmer.forecast_survey.skip') }}</button>
    </div>
    <fieldset class="wpx-survey-choices">
        <legend class="visually-hidden">{{ __('farmer.forecast_survey.question') }}</legend>
        @foreach (\App\Models\WeatherForecastFeedback::ACCURACY_VALUES as $value)
            <label class="wpx-survey-choice"><input type="radio" name="accuracy" value="{{ $value }}" required><span>{{ $rd ? __('redesign.dashboard.feedback.answers.'.$value) : __('farmer.forecast_survey.answers.'.$value) }}</span></label>
        @endforeach
    </fieldset>
    {{-- Asked when the forecast was not right (with scripts it appears after "Medyo" or "Mali"). --}}
    <fieldset class="wpx-survey-choices" data-forecast-survey-observed>
        <legend>{{ __('farmer.forecast_survey.observed') }}</legend>
        @if ($rd)<p class="rd-fs-hint">{{ __('redesign.dashboard.feedback.observed_hint') }}</p>@endif
        @foreach (\App\Http\Controllers\FarmerForecastSurveyController::OBSERVED as $value)
            <label class="wpx-survey-choice"><input type="radio" name="observed_condition" value="{{ $value }}">@if ($rd)<span class="rd-fs-icon" aria-hidden="true">@include('dashboards.mao.icon', ['name' => $observedIcons[$value] ?? 'weather'])</span>@endif<span>{{ $word($value) }}</span></label>
        @endforeach
    </fieldset>
    <div class="wpx-survey-actions">
        <button type="submit" class="fad-btn is-primary">{{ $rd ? __('redesign.dashboard.feedback.send') : __('farmer.forecast_survey.send') }}</button>
        @if ($rd)<span class="rd-fs-time">{{ __('redesign.dashboard.feedback.time') }}</span>@endif
        <span class="fad-support" role="status" aria-live="polite" data-forecast-survey-status></span>
    </div>
</form>
