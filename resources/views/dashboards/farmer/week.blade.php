{{-- 5. Latest planting advice compact card (the 7-day strip now lives in the Planting Outlook hero and Rainy Days modal). --}}
@php $a = $f['advisory']; @endphp
<section class="fh-card rd-dash-advice-card" aria-labelledby="fhAdviceTitle" data-fh-advice>
    <span class="rd-dash-advice-icon" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg>
    </span>
    <div class="rd-dash-advice-text">
        <h2 id="fhAdviceTitle" class="fh-kicker">{{ __('farmer.home.advisory.title') }}</h2>
        @if ($a)
            <p class="fh-advice-title">{{ $a['title'] }}</p>
            <p class="fh-words">{{ $a['line'] }}</p>
        @else
            <p class="fh-words">{{ __('farmer.home.advisory.none') }}</p>
        @endif
    </div>
    <a class="fh-link rd-advice-see-all" href="{{ route('planting-advisories.index') }}">{{ __('farmer.home.advisory.see_all') }}</a>
</section>
