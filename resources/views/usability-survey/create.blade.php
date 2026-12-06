<x-app-layout>
    {{-- System Usability Scale (restored 2026-12-06, SQA TC-SRV-010): ten standard SUS items, 1–5 each; the score is
         worked out by UsabilitySurveyResponse::score(). Farmers read it in their language (farmer.sus). --}}
    @php $s = fn (string $key, array $replace = []) => trans('farmer.sus.'.$key, $replace, $locale); @endphp
    <style>
        .sus-page { display: grid; gap: 1rem; }
        .sus-item-card { border: 1px solid var(--ic-border); border-radius: 14px; background: var(--ic-panel); padding: 1.1rem; }
        .sus-item-number { display: inline-flex; align-items: center; justify-content: center; width: 1.9rem; height: 1.9rem; border-radius: 999px; background: var(--ic-green-100); color: var(--ic-green-700); font-weight: 900; font-size: .85rem; flex: 0 0 auto; }
        .sus-item-text { color: var(--ic-ink); font-weight: 700; line-height: 1.4; }
        .sus-scale { display: flex; gap: .4rem; margin-top: .85rem; flex-wrap: wrap; border: 0; padding: 0; }
        .sus-scale-option { flex: 1 1 0; min-width: 84px; position: relative; }
        .sus-scale-option input[type="radio"] { position: absolute; opacity: 0; pointer-events: none; }
        .sus-scale-option label { display: flex; flex-direction: column; align-items: center; gap: .15rem; width: 100%; border: 1.5px solid var(--ic-border); border-radius: 10px; padding: .55rem .4rem; cursor: pointer; font-weight: 700; color: var(--ic-ink-mid); font-size: .8rem; text-align: center; transition: all .15s ease; }
        .sus-scale-option input[type="radio"]:checked + label { border-color: var(--ic-green-500); background: var(--ic-green-50); color: var(--ic-green-700); }
        .sus-scale-option input[type="radio"]:focus-visible + label { outline: 2px solid var(--ic-green-500); outline-offset: 2px; }
        .sus-scale-option label .sus-scale-value { font-size: 1.05rem; font-weight: 900; color: var(--ic-ink); }
        .sus-scale-caption { display: flex; justify-content: space-between; font-size: .72rem; color: var(--ic-muted); margin-top: .4rem; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; }
        .sus-note { border: 1px solid var(--ic-green-300); background: var(--ic-green-50); border-radius: 14px; padding: .9rem 1.1rem; color: var(--ic-ink); }
        .sus-actions { display: flex; justify-content: flex-end; gap: .5rem; flex-wrap: wrap; }
        .sus-error { color: #b42318; font-size: .85rem; margin-top: .35rem; }
        .sus-comments { width: 100%; border: 1px solid var(--ic-border); border-radius: 10px; padding: .6rem; margin-top: .4rem; }
        @media (max-width: 575.98px) {
            .sus-scale { gap: .3rem; }
            .sus-scale-option { min-width: 56px; }
            .sus-scale-option label { padding: .5rem .2rem; font-size: .68rem; }
        }
    </style>

    <div class="sus-page" lang="{{ $locale }}">
        <section class="page-hero">
            <div>
                <div class="eyebrow mb-2">{{ $s('kicker') }}</div>
                <h1 class="h2 fw-bold mb-2">{{ $s('title') }}</h1>
                <p class="mb-0" style="color: var(--ic-ink-mid); max-width: 760px;">{{ $s('intro') }}</p>
            </div>
        </section>

        @if (session('success'))
            <div class="sus-note" role="status" data-sus-saved>{{ session('success') }}</div>
        @endif

        @if ($existing)
            <div class="sus-note" data-sus-score="{{ $existing->score() }}">
                {{ $s('your_score', ['score' => rtrim(rtrim(number_format($existing->score(), 1), '0'), '.'), 'rating' => $s('rating.'.\Illuminate\Support\Str::slug(\App\Models\UsabilitySurveyResponse::adjectiveRating($existing->score()), '_'))]) }}
                {{ $s('already', ['date' => $existing->updated_at?->locale($locale)->translatedFormat('M j, Y')]) }}
            </div>
        @endif

        @if ($canViewResults)
            <div class="sus-actions">
                <a href="{{ route('usability-survey.results') }}" class="btn btn-outline-success btn-sm fw-bold">{{ $s('view_results') }} &rarr;</a>
            </div>
        @endif

        <form method="POST" action="{{ route('usability-survey.store') }}" class="sus-page">
            @csrf

            @foreach ($items as $number => $item)
                <div class="sus-item-card">
                    <div class="d-flex align-items-start gap-3">
                        <span class="sus-item-number" aria-hidden="true">{{ $number }}</span>
                        <fieldset class="flex-grow-1" style="border: 0; margin: 0; padding: 0; min-width: 0;">
                            <legend class="sus-item-text">{{ $s('items.'.$number) }}</legend>
                            <div class="sus-scale">
                                @foreach ([1, 2, 3, 4, 5] as $value)
                                    @php
                                        $inputId = "item_{$number}_{$value}";
                                        $checked = (string) old("item_{$number}", $existing?->{"item_{$number}"}) === (string) $value;
                                    @endphp
                                    <div class="sus-scale-option">
                                        <input type="radio" id="{{ $inputId }}" name="item_{{ $number }}" value="{{ $value }}" @checked($checked) required>
                                        <label for="{{ $inputId }}"><span class="sus-scale-value">{{ $value }}</span><span class="visually-hidden">{{ $s('scale.'.$value) }}</span></label>
                                    </div>
                                @endforeach
                            </div>
                            <div class="sus-scale-caption" aria-hidden="true">
                                <span>{{ $s('scale.1') }}</span>
                                <span>{{ $s('scale.5') }}</span>
                            </div>
                            @error("item_{$number}")
                                <div class="sus-error">{{ $s('answer_required') }}</div>
                            @enderror
                        </fieldset>
                    </div>
                </div>
            @endforeach

            <div class="sus-item-card">
                <label class="form-label fw-semibold" for="comments">{{ $s('comments') }}</label>
                <textarea class="sus-comments" id="comments" name="comments" rows="3" maxlength="2000">{{ old('comments', $existing?->comments) }}</textarea>
                @error('comments')
                    <div class="sus-error">{{ $message }}</div>
                @enderror
            </div>

            <div class="sus-actions">
                <button type="submit" class="btn btn-primary fw-bold px-4">{{ $existing ? $s('update') : $s('submit') }}</button>
            </div>
        </form>
    </div>
</x-app-layout>
