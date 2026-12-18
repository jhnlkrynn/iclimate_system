<x-app-layout>
    <x-slot:title>{{ __('yield_request.title') }}</x-slot:title>
    @vite('resources/css/pages/weather-predictions.css')
    @php
        $Y = fn (string $key, array $replace = []) => __('yield_request.'.$key, $replace);
        $isFil = app()->getLocale() === 'fil';
        $friendlyError = function (?string $raw) use ($Y): string {
            $msg = (string) ($raw ?? '');
            if ($msg === '' || str_contains($msg, 'missing:') || preg_match('/\b(rainfall_6m|temp_6m|seasonal_rainfall|seasonal_temp|temp_range|temp_3m|previous_)\b/', $msg) === 1) {
                return $Y('preparing_weather');
            }
            // TC-LOC-001 (2026-12-07): a reason the system saved (in whatever language it was then) in the reader's language.
            foreach (['unavailable_retry', 'model_unreachable', 'gate_reason'] as $savedReason) {
                if (in_array($msg, [trans('yield_request.'.$savedReason, [], 'en'), trans('yield_request.'.$savedReason, [], 'fil')], true)) {
                    return $Y($savedReason);
                }
            }

            return $msg;
        };
        $num = fn ($v, int $dec = 2) => rtrim(rtrim(number_format((float) $v, $dec), '0'), '.');
        $areaFmt = fn ($v) => number_format((float) $v, 2);
        $pending = $requests->contains(fn ($r) => $r->status === \App\Models\YieldPredictionRequest::QUEUED && $r->created_at?->gt(now()->subMinutes(3)));
        $levels = __('yield_request.impact_levels');
        $predictionLabels = ['requested' => $Y('status_queued'), 'processing' => $Y('status_running'), 'completed' => $Y('status_done'), 'failed' => $Y('failed')];   // TC-MYP-005
        $stageText = fn (string $status): string => $status === \App\Models\YieldPredictionRequest::PROCESSING ? $Y('status_running') : $Y('status_queued');
        $tz = \App\Support\BusinessClock::timezone();

        $farmData = $farms->values()->map(function ($f, $idx) use ($Y, $areaFmt) {
            $name = $f->farm_name ?: ('Farm '.($idx + 1));
            $brgy = \App\Services\Risk\HeatMapPanel::displayName((string) $f->barangay);
            $type = in_array($f->farm_type, ['Irrigated', 'Rainfed'], true) ? $f->farm_type : 'Irrigated';
            $area = $f->modelArea();

            return [
                'id' => $f->id,
                'label' => $name.' · '.$brgy,
                'summary' => $brgy.' · '.$Y(strtolower($type)).' · '.($area !== null ? $areaFmt($area).' ha' : $Y('size_missing')),
                'has_size' => $area !== null,
                'edit_url' => route('farmer.farms.edit', $f),
            ];
        })->values();

        $activeFarmData = $farmData->firstWhere('id', $selectedFarm?->id) ?? $farmData->first();
        $latest = $requests->first();
        $seasonHeading = function ($r) use ($Y) {
            $year = $r->target_month?->year ?? (int) now(\App\Support\BusinessClock::timezone())->year;
            $seasonLabel = $r->season === \App\Support\RiceSeason::DRY
                ? $Y('season_short_dry').' '.($year - 1).'–'.$year
                : $Y('season_short_wet').' '.$year;
            $farmName = $r->farm?->farm_name ?: 'Farm';
            $brgy = \App\Services\Risk\HeatMapPanel::displayName((string) ($r->farm?->barangay ?? $r->barangay));

            return $seasonLabel.' · '.$farmName.' ('.$brgy.')';
        };
    @endphp
    <div class="fad wpx is-farmer" data-yield-prediction data-prediction-realtime data-prediction-labels='@json($predictionLabels)' @if ($pending) data-yield-pending @endif>
        @include('partials.manuscript-tabs', ['group' => 'analysis', 'label' => 'Predictions and analysis'])
        {{-- 2026-11 redesign: title block (eyebrow, title, one line, "Updated" chip from the latest estimate). --}}
        @php $R = fn (string $key) => __('redesign.yield.'.$key); @endphp
        <header class="rd-title rd-yp-title">
            <div>
                <p class="rd-eyebrow">{{ $Y('kicker') }}</p>
                <h1>{{ $Y('title') }}</h1>
                <p class="rd-title-sub">{{ $Y('intro') }}</p>
            </div>
            @if ($latest?->updated_at)
                <span class="rd-updated"><span class="rd-live-dot" aria-hidden="true"></span><x-updated-at :at="$latest->updated_at" :label="__('farmer.home.updated')" /></span>
            @endif
        </header>

        <form class="fad-card mb-3 rd-yp-request" method="POST" action="{{ route('analysis.yield.store') }}" data-loading="true" data-yield-form data-farms='@json($farmData->keyBy("id"))'>
            @csrf
            <div class="rd-yp-request-head">
                <span class="rd-icon-tile is-sm" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22V12M12 15C7 15 4 12 4 7c5 0 8 3 8 8ZM12 12c0-5 3-8 8-8 0 5-3 8-8 8Z"/></svg></span>
                <div>
                    <h2 class="h5 fw-bold mb-0">{{ $Y('form_title') }}</h2>
                    <p class="rd-yp-request-sub">{{ $R('request_sub') }}</p>
                </div>
            </div>

            @if ($farms->isEmpty())
                <p class="mb-2">{{ $Y('no_farm') }}</p>
                <a class="btn btn-primary" href="{{ route('farmer.farms.create') }}">{{ $Y('add_farm') }}</a>
            @else
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" @if ($farms->count() >= 2) for="ypFarm" @endif>{{ $Y('farm') }}</label>
                        @if ($farms->count() === 1)
                            <div class="yp-farm-plain" data-single-farm>{{ $activeFarmData['label'] }}</div>
                            <input type="hidden" name="farm_id" value="{{ $activeFarmData['id'] }}">
                        @else
                            <select class="form-select" id="ypFarm" name="farm_id" data-yield-farm-select>
                                @foreach ($farmData as $fd)
                                    <option value="{{ $fd['id'] }}" @selected((int) old('farm_id', $activeFarmData['id']) === (int) $fd['id'])>{{ $fd['label'] }}</option>
                                @endforeach
                            </select>
                        @endif
                        <div class="yp-farm-meta mt-2">
                            <span class="text-muted small" data-farm-summary>{{ $activeFarmData['summary'] }}</span>
                            <a class="small fw-semibold ms-2" href="{{ $activeFarmData['edit_url'] }}" data-farm-edit-link>{{ $Y('edit_farm') }}</a>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="ypSeason">{{ $Y('season') }}</label>
                        <select class="form-select" id="ypSeason" name="season">
                            @foreach (['Wet' => 'wet', 'Dry' => 'dry'] as $value => $key)
                                @php $monthsSpan = $value === 'Wet' ? ($isFil ? 'Mayo–Okt' : 'May–Oct') : ($isFil ? 'Nob–Abr' : 'Nov–Apr'); @endphp
                                <option value="{{ $value }}" @selected(old('season', $defaults['season']) === $value)>{{ $Y($key) }} ({{ $monthsSpan }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12" data-missing-size-wrap @if ($activeFarmData['has_size']) hidden @endif>
                        <div class="yp-missing-size">
                            {{-- UAT Form A item 16: say why the size is asked before an estimate is made. --}}
                            <p class="yp-size-reminder" role="note" data-size-reminder>{{ __('farms.yield.needs_size') }}</p>
                            <label class="form-label fw-semibold" for="ypArea">{{ $Y('area') }}</label>
                            <input class="form-control yp-area-input" id="ypArea" name="area_hectares" type="number" step="0.01" min="0.01" max="1000" value="{{ old('area_hectares') }}" @if (! $activeFarmData['has_size']) required @else disabled @endif>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="ypSaveSize" name="save_size_to_farm" value="1" @checked(old('save_size_to_farm', '1')) @if ($activeFarmData['has_size']) disabled @endif>
                                <label class="form-check-label small" for="ypSaveSize">{{ $Y('save_to_farm') }}</label>
                            </div>
                        </div>
                    </div>
                </div>

                @if ($errors->any())<div class="text-danger small mt-2">{{ $errors->first() }}</div>@endif
                <button class="btn btn-primary mt-3 rd-yp-submit" type="submit" data-loading-text="...">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/></svg>
                    {{ $Y('submit') }}
                </button>
            @endif
        </form>

        @if ($latest)
            {{-- 2026-11 redesign: the latest estimate as the deep green result hero. Left: status, big t/ha, the plain
                 sentence and a scale against Lian's usual yield. Right: the whole farm, how it compares, what it is
                 based on. Footer: "Was this useful?". The scale's widths are only drawing (the numbers are the stored ones). --}}
            @php
                $yieldUiLabels = [
                    'verdict_lower' => $Y('verdict_lower'),
                    'verdict_normal' => $Y('verdict_normal'),
                    'verdict_higher' => $Y('verdict_higher'),
                    'why_lower' => $Y('why_lower'),
                    'why_higher' => $Y('why_higher'),
                    'why_close_to_usual' => $Y('why_close_to_usual'),
                    'big_sacks_per_ha' => $Y('big_sacks_per_ha'),
                    'usual_diff_lower' => $Y('usual_diff_lower'),
                    'usual_diff_higher' => $Y('usual_diff_higher'),
                    'usual_diff_normal' => $Y('usual_diff_normal'),
                    'whole_farm_sacks' => $Y('whole_farm_sacks'),
                    'footnote_sacks_range' => $Y('footnote_sacks_range'),
                    'updated_label' => $Y('updated_label'),
                ];
                $latestUpdatedText = $latest->status === 'done'
                    ? $Y('updated_label', ['time' => \App\Support\YieldExplanation::formatTimestamp($latest->completed_at ?? $latest->updated_at) ?? ''])
                    : null;
            @endphp
            <section @class(['fad-card mb-3 yp-result-card', 'rd-yp-result' => $latest->showsResult() && ! $latest->isBaseline()]) aria-labelledby="ypLatest" data-yield-latest data-yield-farm-id="{{ $latest->farm_id }}" data-yield-ui-labels='@json($yieldUiLabels)' data-request-status="{{ $latest->status }}" data-prediction-reference="{{ $latest->id }}" data-prediction-status="{{ $latest->status }}" data-prediction-status-url="{{ route('analysis.yield.status', $latest->id) }}">
                <div class="rd-yp-result-head">
                    <h2 class="h5 fw-bold mb-0" id="ypLatest">{{ $seasonHeading($latest) }}</h2>
                    @if ($latest->status === 'done' && $latestUpdatedText)
                        <span class="rd-yp-updated-time" data-yield-updated>{{ $latestUpdatedText }}</span>
                    @elseif ($latest->status !== 'done')
                        <span class="badge text-bg-secondary" data-prediction-live-status>{{ $latest->status === 'failed' ? $Y('failed') : $Y('preparing') }}</span>
                    @endif
                </div>

                @if ($latest->status === 'done' && ! $latest->showsResult())
                    <p class="mb-1" data-ml-status="withheld">{{ __('farmer.home.harvest.unvalidated') }}</p>
                    <p class="small text-muted mb-0">{{ $Y('preliminary_weather_note') }}</p>
                @elseif ($latest->status === 'done' && $latest->isBaseline())
                    {{-- No model passes the accuracy gate: the labelled average of past seasons (adviser-approved). --}}
                    @include('analysis.partials.yield-baseline', ['baseline' => (array) data_get($latest->details, 'baseline'), 'area' => $latest->area_hectares, 'totalTons' => $latest->total_tons])
                @elseif ($latest->status === 'done')
                    @php
                        $perHa = (float) $latest->predicted_yield;
                        $yieldRange = \App\Support\YieldRangeFormatter::range($perHa, data_get($latest->details, 'low'), data_get($latest->details, 'high'), $isFil ? 'fil' : 'en');
                        [$rangeLow, $rangeHigh] = \App\Support\YieldRangeFormatter::bounds($perHa, data_get($latest->details, 'low'), data_get($latest->details, 'high'));
                        $usualHa = is_numeric($comparison['usual'] ?? null)
                            ? (float) $comparison['usual']
                            : ($latest->historical_average !== null ? (float) $latest->historical_average : null);
                        $perHa1d = round($perHa, 1);
                        $usual1d = $usualHa !== null ? round($usualHa, 1) : null;
                        $perHaSacksNum = (int) round($perHa1d * 20);
                        $usualSacksNum = $usual1d !== null ? (int) round($usual1d * 20) : null;
                        $perHaSacks = number_format($perHaSacksNum);
                        $usualSacks = $usualSacksNum !== null ? number_format($usualSacksNum) : null;
                        $lowSacks = number_format((int) round($rangeLow * 20));
                        $highSacks = number_format((int) round($rangeHigh * 20));
                        $wholeTons = $latest->total_tons !== null ? (int) round((float) $latest->total_tons) : null;
                        $wholeSacks = $latest->total_tons !== null ? number_format((int) round((float) $latest->total_tons * 20)) : null;

                        $diffPct = ($usualHa !== null && $usualHa > 0) ? (($perHa - $usualHa) / $usualHa) * 100.0 : null;
                        $verdict = match (true) {
                            $diffPct !== null && $diffPct < -10.0 => 'lower',
                            $diffPct !== null && $diffPct > 10.0 => 'higher',
                            default => 'normal',
                        };
                        $verdictIcon = match ($verdict) {
                            'lower' => '↓',
                            'higher' => '↑',
                            default => '✓',
                        };
                        $verdictLabel = $Y('verdict_'.$verdict);
                        $diffSacks = $usualSacksNum !== null ? number_format(abs($perHaSacksNum - $usualSacksNum)) : null;
                        $diffPctAbs = $diffPct !== null ? (int) round(abs($diffPct)) : null;
                        $smallCompareLine = match (true) {
                            $usualSacks === null => null,
                            $verdict === 'lower' => $Y('usual_diff_lower', ['usual' => $usualSacks, 'diff' => $diffSacks, 'pct' => $diffPctAbs]),
                            $verdict === 'higher' => $Y('usual_diff_higher', ['usual' => $usualSacks, 'diff' => $diffSacks, 'pct' => $diffPctAbs]),
                            default => $Y('usual_diff_normal', ['usual' => $usualSacks]),
                        };

                        $barMax = max($perHaSacksNum, $usualSacksNum ?? 0, 1);
                        $thisSeasonBarPct = round(($perHaSacksNum / $barMax) * 100, 1);
                        $usualBarPct = $usualSacksNum !== null ? round(($usualSacksNum / $barMax) * 100, 1) : 0;

                        $locale = app()->getLocale() === 'fil' ? 'fil' : 'en';
                        $ruleInput = match ($verdict) {
                            'lower' => [($latest->season === 'Wet' ? 'heavy rain flood' : 'dry spell water shortage'), 'high'],
                            default => ['fair weather favorable', 'low'],
                        };
                        $actions = app(\App\Services\Advisories\AdvisoryActionRules::class)->forAttributes($ruleInput[0], $ruleInput[1], $locale);
                        $whatToDo = $actions[0] ?? '';
                        $displayReasons = \App\Support\YieldExplanation::displayReasons(
                            data_get($latest->details, 'reasons'),
                            data_get($latest->details, 'shap_contributions'),
                            $verdict,
                        );
                    @endphp
                    <div class="rd-yp-primary">
                        <div class="rd-yp-verdict-badge is-{{ $verdict }}" data-yield-verdict="{{ $verdict }}">
                            <span class="rd-yp-verdict-icon" aria-hidden="true" data-yield-verdict-icon>{{ $verdictIcon }}</span>
                            <span data-yield-verdict-label>{{ $verdictLabel }}</span>
                        </div>

                        <div class="rd-yp-why" data-yield-why @if ($verdict === 'normal') hidden @endif>
                            <p class="rd-yp-why-title" data-yield-why-title>{{ $verdict === 'lower' ? $Y('why_lower') : $Y('why_higher') }}</p>
                            <ul class="rd-yp-why-list" data-yield-why-list>
                                @foreach ($displayReasons as $reason)
                                    <li class="rd-yp-why-item" data-reason-feature="{{ $reason['feature'] }}">
                                        <span class="rd-yp-why-icon" aria-hidden="true">
                                            @if ($reason['icon'] === 'heat')
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 14.76V3.5a2.5 2.5 0 0 0-5 0v11.26a4.5 4.5 0 1 0 5 0Z"/></svg>
                                            @elseif ($reason['icon'] === 'rain')
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/><path d="M8 19v2m4-4v2m4-2v2"/></svg>
                                            @elseif ($reason['icon'] === 'humidity')
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                                            @else
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                                            @endif
                                        </span>
                                        <span>{{ $reason['text'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <p class="rd-yp-big-sacks">
                            <strong data-yield-big-sacks>{{ $Y('big_sacks_per_ha', ['sacks' => $perHaSacks]) }}</strong>
                            <span class="rd-yp-tons-muted" data-yield-tons>({{ number_format($perHa1d, 1) }} t/ha)</span>
                            @include('components.unvalidated-estimate', ['compact' => true])
                        </p>

                        @if ($smallCompareLine !== null)
                            <p class="rd-yp-verdict-line" data-yield-usual-diff>{{ $smallCompareLine }}</p>
                        @endif

                        @if ($usualSacksNum !== null)
                            <div class="rd-yp-bars" aria-label="{{ $Y('bar_this_season') }} vs {{ $Y('bar_usual') }}">
                                <div class="rd-yp-bar-row">
                                    <span class="rd-yp-bar-label">{{ $Y('bar_this_season') }}</span>
                                    <div class="rd-yp-bar-track"><span class="rd-yp-bar-fill is-{{ $verdict }}" data-yield-bar-this style="width: {{ $thisSeasonBarPct }}%"></span></div>
                                    <strong class="rd-yp-bar-val" data-yield-bar-this-val>{{ $perHaSacks }}</strong>
                                </div>
                                <div class="rd-yp-bar-row">
                                    <span class="rd-yp-bar-label">{{ $Y('bar_usual') }}</span>
                                    <div class="rd-yp-bar-track"><span class="rd-yp-bar-fill is-usual" data-yield-bar-usual style="width: {{ $usualBarPct }}%"></span></div>
                                    <strong class="rd-yp-bar-val" data-yield-bar-usual-val>{{ $usualSacks }}</strong>
                                </div>
                            </div>
                        @endif

                        <p class="rd-yp-range-small" data-yield-range>{{ $Y('footnote_sacks_range', ['low' => $lowSacks, 'high' => $highSacks]) }} · {{ $yieldRange }} t/ha ({{ __('80% range, preliminary') }})</p>
                    </div>

                    <div class="rd-yp-secondary">
                        @if ($wholeTons !== null)
                            <p class="rd-yp-whole-sacks" data-yield-whole-sacks>
                                {{ $Y('whole_farm_sacks', ['area' => $areaFmt($latest->area_hectares), 'sacks' => $wholeSacks]) }}
                                <span class="rd-yp-tons-muted">({{ number_format($wholeTons) }} t)</span>
                            </p>
                        @endif

                        @if ($whatToDo !== '')
                            <p class="rd-yp-what-to-do"><strong>{{ $Y('what_to_do') }}:</strong> {{ $whatToDo }}</p>
                        @endif
                    </div>

                    <div class="yp-useful rd-yp-footer">
                        <span class="small fw-semibold">{{ $Y('useful_question') }}</span>
                        <form method="POST" action="{{ route('analysis.yield.useful', $latest->id) }}" class="d-inline">
                            @csrf
                            <input type="hidden" name="useful" value="1">
                            <button type="submit" @class(['btn btn-sm', 'btn-success' => $latest->useful === true, 'btn-outline-secondary' => $latest->useful !== true])>{{ $Y('yes') }}</button>
                        </form>
                        <form method="POST" action="{{ route('analysis.yield.useful', $latest->id) }}" class="d-inline">
                            @csrf
                            <input type="hidden" name="useful" value="0">
                            <button type="submit" @class(['btn btn-sm', 'btn-secondary' => $latest->useful === false, 'btn-outline-secondary' => $latest->useful !== false])>{{ $Y('no') }}</button>
                        </form>
                    </div>
                @elseif (in_array($latest->status, ['queued', 'processing'], true))
                    <p class="text-muted mb-0" data-prediction-status-text data-yield-stage>{{ $stageText($latest->status) }}</p>
                @else
                    <p class="text-muted mb-3">{{ $friendlyError($latest->error) }}</p>
                    @if ($latest->farm_id)
                        <form method="POST" action="{{ route('analysis.yield.store') }}" class="d-inline" data-loading="true">
                            @csrf
                            <input type="hidden" name="farm_id" value="{{ $latest->farm_id }}">
                            <input type="hidden" name="season" value="{{ $latest->season }}">
                            @if ($latest->area_hectares !== null)
                                <input type="hidden" name="area_hectares" value="{{ $latest->area_hectares }}">
                            @endif
                            <button type="submit" class="btn btn-primary btn-sm">{{ $Y('try_again') }}</button>
                        </form>
                    @endif
                @endif
            </section>
        @endif

        <div data-yield-comparison-slot data-comparison-url="{{ route('analysis.yield.comparison') }}">
            @include('analysis.partials.yield-comparison', ['comparison' => $comparison ?? null])
        </div>

        @php
            $calcArea = (float) ($latest?->area_hectares ?? $selectedFarm?->modelArea() ?? 1.0);
            $calcYield = ($latest && $latest->status === 'done' && $latest->predicted_yield !== null)
                ? (float) $latest->predicted_yield
                : (float) ($comparison['usual'] ?? 4.0);
            $calcSeason = $latest?->season ?? ($defaults['season'] ?? 'Dry');
            $calcFarmType = $latest?->farm_type ?? ($selectedFarm?->farm_type ?? 'Irrigated');

            $calcVarieties = rescue(function () {
                if (! \App\Support\SchemaCache::hasTable('rice_varieties')) {
                    return [];
                }
                $pick = fn (string $type, string $farmCol) => \App\Models\RiceVariety::query()
                    ->where('is_active', true)
                    ->where('variety_type', $type)
                    ->where($farmCol, true)
                    ->whereNotNull('variety_name')
                    ->orderByDesc('yield_typical')
                    ->limit(2)
                    ->get(['variety_name', 'nsic_reg_no', 'variety_type', 'maturity_typical', 'yield_typical', 'farm_irrigated', 'farm_rainfed'])
                    ->map(fn ($v) => [
                        'name' => $v->variety_name,
                        'nsic' => $v->nsic_reg_no,
                        'type' => $v->variety_type,
                        'maturity' => $v->maturity_typical,
                        'irrigated' => (bool) $v->farm_irrigated,
                        'rainfed' => (bool) $v->farm_rainfed,
                    ])->all();

                return [
                    'hybrid_irrigated' => $pick('Hybrid', 'farm_irrigated'),
                    'inbred_irrigated' => $pick('Inbred', 'farm_irrigated'),
                    'inbred_rainfed' => $pick('Inbred', 'farm_rainfed'),
                ];
            }, [], false);
        @endphp
        <details class="fad-card mb-3" id="yield-calculator" data-yield-calculator open>
            <summary class="d-flex flex-wrap align-items-center justify-content-between gap-2 fw-bold" style="cursor: pointer; list-style: none;">
                <div>
                    <span class="rd-eyebrow d-block mb-0">{{ $isFil ? 'Matalinong desisyon (ML-based)' : 'Intelligent Decision (ML-Based)' }}</span>
                    <span class="h5 fw-bold mb-0">{{ $isFil ? 'Kalkulador ng Ani at Kailangang Puhunan (Inputs)' : 'Yield & Input Decision Calculator' }}</span>
                </div>
                <span class="btn btn-outline-primary btn-sm">{{ $isFil ? 'Buksan / Isara' : 'Expand / Collapse' }}</span>
            </summary>

            <div class="mt-3 pt-3 border-top">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="ycArea">{{ $isFil ? 'Sukat ng bukid (ektarya / ha)' : 'Farm size (hectares / ha)' }}</label>
                        <input id="ycArea" class="form-control form-control-sm" type="number" step="0.01" min="0.1" max="500" value="{{ number_format($calcArea, 2, '.', '') }}" data-yc-area>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="ycSeason">{{ $isFil ? 'Panahon (Season)' : 'Season' }}</label>
                        <select id="ycSeason" class="form-select form-select-sm" data-yc-season>
                            <option value="Dry" @selected($calcSeason === 'Dry')>{{ $isFil ? 'Tag-araw (Nob–Abr)' : 'Dry season (Nov–Apr)' }}</option>
                            <option value="Wet" @selected($calcSeason === 'Wet')>{{ $isFil ? 'Tag-ulan (May–Okt)' : 'Wet season (May–Oct)' }}</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="ycFarmType">{{ $isFil ? 'Uri ng sakahan' : 'Water source' }}</label>
                        <select id="ycFarmType" class="form-select form-select-sm" data-yc-farm-type>
                            <option value="Irrigated" @selected($calcFarmType === 'Irrigated')>{{ $isFil ? 'May patubig (Irrigated)' : 'Irrigated' }}</option>
                            <option value="Rainfed" @selected($calcFarmType === 'Rainfed')>{{ $isFil ? 'Sahod-ulan (Rainfed)' : 'Rainfed' }}</option>
                        </select>
                    </div>
                </div>

                <div class="alert alert-success py-2 px-3 small mb-3" data-yc-recommendation role="status"></div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" data-yc-table>
                        <thead>
                            <tr>
                                <th>{{ $isFil ? 'Espesipikong Variety' : 'Recommended Variety' }}</th>
                                <th>{{ $isFil ? 'Pinakamainam para sa' : 'Best Fit' }}</th>
                                <th>{{ $isFil ? 'Kailangang Binhi' : 'Seeds Needed' }}</th>
                                <th>{{ $isFil ? 'Pataba (50 kg bags)' : 'Fertilizer (50 kg bags)' }}</th>
                                <th>{{ $isFil ? 'Inaasahang Ani' : 'Expected Harvest' }}</th>
                                <th>{{ $isFil ? 'Rekomendasyon' : 'Decision' }}</th>
                            </tr>
                        </thead>
                        <tbody data-yc-body></tbody>
                    </table>
                </div>
                <p class="small text-muted mt-2 mb-0">{{ $isFil ? 'Batay sa ML yield prediction (' . number_format($calcYield, 2) . ' t/ha), katalogo ng NSIC rice varieties, at karaniwang sukat ng binhi at pataba bawat ektarya.' : 'Based on the ML yield estimate (' . number_format($calcYield, 2) . ' t/ha), NSIC-registered varieties, scaled by farm size (ha) and standard PhilRice input rates.' }}</p>
            </div>
        </details>
        <script @nonce>
            (() => {
                const box = document.querySelector('[data-yield-calculator]');
                if (!box) return;
                const baseYield = @json($calcYield);
                const isFil = @json($isFil);
                const dbVarieties = @json($calcVarieties);
                const areaEl = box.querySelector('[data-yc-area]');
                const seasonEl = box.querySelector('[data-yc-season]');
                const typeEl = box.querySelector('[data-yc-farm-type]');
                const recEl = box.querySelector('[data-yc-recommendation]');
                const bodyEl = box.querySelector('[data-yc-body]');

                const fallbackVarieties = {
                    hybrid_irrigated: [
                        { name: 'Mestiso 20', nsic: 'NSIC 2009 Rc 204H', type: 'Hybrid', maturity: 111 },
                        { name: 'Mestiso 29', nsic: 'NSIC 2011 Rc 244H', type: 'Hybrid', maturity: 112 },
                    ],
                    inbred_irrigated: [
                        { name: 'Tubigan 22', nsic: 'NSIC 2011 Rc 238', type: 'Inbred', maturity: 110 },
                        { name: 'Tubigan 18', nsic: 'NSIC 2010 Rc 222', type: 'Inbred', maturity: 114 },
                    ],
                    inbred_rainfed: [
                        { name: 'Sahod Ulan 1', nsic: 'NSIC 2008 Rc 192', type: 'Inbred', maturity: 106 },
                        { name: 'Sahod Ulan 12', nsic: 'NSIC 2014 Rc 348', type: 'Inbred', maturity: 104 },
                    ],
                };

                const render = () => {
                    const area = Math.max(0.1, parseFloat(areaEl?.value || '1') || 1);
                    const season = seasonEl?.value || 'Dry';
                    const farmType = typeEl?.value || 'Irrigated';
                    const preferHybrid = season === 'Dry' && farmType === 'Irrigated';

                    const hybrids = (dbVarieties.hybrid_irrigated?.length ? dbVarieties.hybrid_irrigated : fallbackVarieties.hybrid_irrigated);
                    const inbredIrr = (dbVarieties.inbred_irrigated?.length ? dbVarieties.inbred_irrigated : fallbackVarieties.inbred_irrigated);
                    const inbredRain = (dbVarieties.inbred_rainfed?.length ? dbVarieties.inbred_rainfed : fallbackVarieties.inbred_rainfed);
                    const inbredList = farmType === 'Rainfed' ? inbredRain : inbredIrr;

                    const rows = [
                        ...hybrids.slice(0, 2).map((v, idx) => ({
                            name: v.name,
                            sub: [v.nsic, v.type, v.maturity ? `${v.maturity} ${isFil ? 'araw' : 'days'}` : null].filter(Boolean).join(' · '),
                            fit: isFil ? 'Tag-araw (Nob–Abr) · May patubig' : 'Dry season (Nov–Apr) · Irrigated',
                            seedsKg: Math.round(area * 18),
                            fertBags: Math.round(area * 7),
                            yieldHa: Number((baseYield * (preferHybrid ? (idx === 0 ? 1.12 : 1.09) : 1.02)).toFixed(2)),
                            recommended: preferHybrid && idx === 0,
                        })),
                        ...inbredList.slice(0, 2).map((v, idx) => ({
                            name: v.name,
                            sub: [v.nsic, v.type, v.maturity ? `${v.maturity} ${isFil ? 'araw' : 'days'}` : null].filter(Boolean).join(' · '),
                            fit: farmType === 'Rainfed'
                                ? (isFil ? 'Sahod-ulan · Matibay sa tagtuyot' : 'Rainfed · Drought-resilient')
                                : (isFil ? 'Tag-ulan (May–Okt) · Matibay sa ulan' : 'Wet season (May–Oct) · Resilient'),
                            seedsKg: Math.round(area * 40),
                            fertBags: Math.round(area * 5.5),
                            yieldHa: Number((baseYield * (!preferHybrid ? (idx === 0 ? 1.05 : 1.02) : 0.98)).toFixed(2)),
                            recommended: !preferHybrid && idx === 0,
                        })),
                    ];

                    const best = rows.find((r) => r.recommended) || rows[0];
                    const bestTons = (best.yieldHa * area).toFixed(2);
                    const bestSacks = Math.round(best.yieldHa * area * 20);
                    if (recEl) {
                        recEl.innerHTML = isFil
                            ? `<strong>Pinakamainam itanim:</strong> ${best.name} (${best.sub}) para sa <strong>${area.toFixed(2)} ha</strong> (${season === 'Dry' ? 'Tag-araw Nob–Abr' : 'Tag-ulan May–Okt'}, ${farmType}). Inaasahang ani: <strong>${bestSacks.toLocaleString()} sako (${bestTons} t)</strong>; kailangan ng <strong>${best.seedsKg} kg binhi</strong> at <strong>${best.fertBags} bag ng pataba</strong>.`
                            : `<strong>Better to plant:</strong> ${best.name} (${best.sub}) for <strong>${area.toFixed(2)} ha</strong> (${season === 'Dry' ? 'Dry Nov–Apr' : 'Wet May–Oct'}, ${farmType}). Expected harvest: <strong>${bestSacks.toLocaleString()} sacks (${bestTons} t)</strong> using <strong>${best.seedsKg} kg seeds</strong> and <strong>${best.fertBags} fertilizer bags</strong>.`;
                    }

                    if (bodyEl) {
                        bodyEl.innerHTML = rows.map((r) => {
                            const tons = (r.yieldHa * area).toFixed(2);
                            const sacks = Math.round(r.yieldHa * area * 20);
                            const badge = r.recommended
                                ? `<span class="badge text-bg-success">${isFil ? 'Inirerekomenda' : 'Recommended'}</span>`
                                : `<span class="badge text-bg-light text-dark border">${isFil ? 'Alternatibo' : 'Alternative'}</span>`;
                            return `<tr>
                                <td><strong>${r.name}</strong><div class="small text-muted">${r.sub}</div></td>
                                <td class="small text-muted">${r.fit}</td>
                                <td>${r.seedsKg} kg</td>
                                <td>${r.fertBags} ${isFil ? 'bag' : 'bags'}</td>
                                <td><strong>${sacks.toLocaleString()} ${isFil ? 'sako' : 'sacks'}</strong> <span class="small text-muted">(${tons} t)</span></td>
                                <td>${badge}</td>
                            </tr>`;
                        }).join('');
                    }
                };

                [areaEl, seasonEl, typeEl].forEach((el) => el?.addEventListener('input', render));
                [seasonEl, typeEl].forEach((el) => el?.addEventListener('change', render));
                render();
            })();
        </script>

        <section class="fad-card rd-yp-history" aria-labelledby="ypHistory" data-yield-history>
            <p class="rd-eyebrow">{{ __('redesign.yield.history_eyebrow') }}</p>
            <h2 class="h5 fw-bold mb-3" id="ypHistory">{{ $Y('history') }}</h2>
            @if ($requests->isEmpty())
                <p class="mb-0">{{ $Y('none') }}</p>
            @else
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>{{ $Y('season_farm') }}</th>
                                <th>{{ $Y('per_ha') }}</th>
                                <th>{{ $Y('total') }}</th>
                                <th>{{ $Y('impact') }}</th>
                                <th>{{ $Y('date') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $r)
                                <tr data-request-status="{{ $r->status }}" data-prediction-reference="{{ $r->id }}" data-prediction-status="{{ $r->status }}" data-prediction-status-url="{{ route('analysis.yield.status', $r->id) }}">
                                    <td>
                                        <strong>{{ $seasonHeading($r) }}</strong>
                                        <div class="small text-muted">{{ $Y(strtolower($r->farm_type)) }} · {{ $areaFmt($r->area_hectares) }} ha</div>
                                    </td>
                                    @if ($r->status === 'done' && ! $r->showsResult())
                                        <td colspan="2" data-ml-status="withheld">{{ __('farmer.home.harvest.unvalidated') }}</td>
                                        <td>—</td>
                                    @elseif ($r->status === 'done')
                                        <td>{{ $Y('t_ha', ['value' => $num($r->predicted_yield)]) }}@if ($r->isBaseline())<div class="small text-muted" data-baseline-label>{{ \App\Support\YieldBaselineDisplay::label((array) data_get($r->details, 'baseline')) }}</div>@endif</td>
                                        <td>{{ $r->total_tons !== null ? $Y('tons', ['value' => number_format((int) round((float) $r->total_tons))]) : '—' }}</td>
                                        <td>@if ($r->impact_level)<span @class(['badge', 'text-bg-success' => $r->impact_level === 'Favorable', 'text-bg-secondary' => $r->impact_level === 'Normal', 'text-bg-danger' => $r->impact_level === 'At Risk'])>{{ $levels[$r->impact_level] ?? $r->impact_level }}</span>@else — @endif</td>
                                    @elseif (in_array($r->status, ['queued', 'processing'], true))
                                        <td colspan="3" class="text-muted" data-prediction-live-status data-yield-stage>{{ $stageText($r->status) }}</td>
                                    @else
                                        <td colspan="3" class="text-muted">{{ $Y('failed') }}<div class="small">{{ $friendlyError($r->error) }}</div></td>
                                    @endif
                                    <td class="small text-muted text-nowrap">{{ $r->created_at?->timezone($tz)->localFormat('M j, Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-md-none yp-mobile-list">
                    @foreach ($requests as $r)
                        <article class="yp-mobile-card" data-request-status="{{ $r->status }}">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <strong class="small">{{ $seasonHeading($r) }}</strong>
                                <span class="small text-muted text-nowrap">{{ $r->created_at?->timezone($tz)->localFormat('M j, Y') }}</span>
                            </div>
                            <div class="small text-muted mb-2">{{ $Y(strtolower($r->farm_type)) }} · {{ $areaFmt($r->area_hectares) }} ha</div>
                            @if ($r->status === 'done' && ! $r->showsResult())
                                <div class="small" data-ml-status="withheld">{{ __('farmer.home.harvest.unvalidated') }}</div>
                            @elseif ($r->status === 'done')
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                                    <span>{{ $Y('per_ha') }}: <strong>{{ $Y('t_ha', ['value' => $num($r->predicted_yield)]) }}</strong></span>
                                    <span>{{ $Y('total') }}: <strong>{{ $r->total_tons !== null ? $Y('tons', ['value' => number_format((int) round((float) $r->total_tons))]) : '—' }}</strong></span>
                                    @if ($r->impact_level)<span @class(['badge', 'text-bg-success' => $r->impact_level === 'Favorable', 'text-bg-secondary' => $r->impact_level === 'Normal', 'text-bg-danger' => $r->impact_level === 'At Risk'])>{{ $levels[$r->impact_level] ?? $r->impact_level }}</span>@endif
                                </div>
                                @if ($r->isBaseline())<div class="small text-muted" data-baseline-label>{{ \App\Support\YieldBaselineDisplay::label((array) data_get($r->details, 'baseline')) }}</div>@endif
                            @elseif (in_array($r->status, ['queued', 'processing'], true))
                                <div class="small text-muted" data-yield-stage>{{ $stageText($r->status) }}</div>
                            @else
                                <div class="small text-muted">{{ $Y('failed') }} — {{ $friendlyError($r->error) }}</div>
                            @endif
                        </article>
                    @endforeach
                </div>
                <p class="small text-muted mt-3 mb-0">{{ $Y('note') }}</p>
            @endif
        </section>
    </div>
</x-app-layout>
