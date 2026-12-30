{{-- Yield & Input Calculator (farmer: Yield Prediction; MAO: Yield Forecast). The table is worked out on the server
     (YieldPredictionController::calculator); resources/js/yield-calculator.js only loads it. --}}
@php $C = fn (string $key, array $r = []) => __('yield_request.calculator.'.$key, $r); @endphp
<details class="fad-card mb-3 ycx" id="yield-calculator" data-yield-calculator data-url="{{ $url }}"
    data-error="{{ $C('error') }}" data-invalid="{{ $C('invalid') }}" data-none="{{ $C('none') }}" data-loading="{{ $C('loading') }}" open>
    <summary class="ycx-head">
        <span class="ycx-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="3" width="14" height="18" rx="2.5"/><path d="M8.5 7.5h7M8.5 12h.01M12 12h.01M15.5 12h.01M8.5 16.5h.01M12 16.5h.01M15.5 16.5h.01"/></svg></span>
        <span class="ycx-title">
            <span class="rd-eyebrow d-block mb-0">{{ $C('eyebrow') }}</span>
            <span class="h5 fw-bold mb-0">{{ $C('title') }}</span>
        </span>
        <span class="btn btn-outline-primary btn-sm ycx-toggle">{{ $C('toggle') }}</span>
    </summary>

    <div class="ycx-body">
        <div class="row g-3 ycx-inputs" data-yc-inputs>
            @if (! empty($calcBarangays))
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small fw-semibold" for="ycBarangay">{{ $C('barangay') }}</label>
                    <select id="ycBarangay" class="form-select" name="barangay">
                        <option value="">{{ $C('all_lian') }}</option>
                        @foreach ($calcBarangays as $b)<option value="{{ $b }}">{{ $b }}</option>@endforeach
                    </select>
                </div>
            @else
                <input type="hidden" name="barangay" value="{{ $calcBarangay ?? '' }}">
            @endif
            <div class="col-sm-6 col-lg-3">
                <label class="form-label small fw-semibold" for="ycSeason">{{ $C('season') }}</label>
                <select id="ycSeason" class="form-select" name="season">
                    <option value="Wet" @selected($calcSeason === 'Wet')>{{ $C('season_wet') }}</option>
                    <option value="Dry" @selected($calcSeason === 'Dry')>{{ $C('season_dry') }}</option>
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label class="form-label small fw-semibold" for="ycFarmType">{{ $C('water') }}</label>
                <select id="ycFarmType" class="form-select" name="farm_type">
                    @foreach (['Irrigated', 'Rainfed'] as $type)
                        <option value="{{ $type }}" @selected($calcFarmType === $type)>{{ __('yield_request.'.strtolower($type)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label class="form-label small fw-semibold" for="ycArea">{{ $C('area') }}</label>
                <input id="ycArea" class="form-control" type="number" name="area" step="0.01" min="0.01" inputmode="decimal"
                    value="{{ number_format((float) $calcArea, 2, '.', '') }}" aria-describedby="ycAreaHint">
                <span class="small text-muted" id="ycAreaHint">{{ __('farms.hectare_hint') }}</span>
            </div>
        </div>
        <div data-yc-result aria-live="polite"><p class="mb-0 text-muted">{{ $C('loading') }}</p></div>
    </div>
</details>
