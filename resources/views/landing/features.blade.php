@php($features = __('landing.features'))
@php($featureRoutes = ['analysis.weather', 'rice-productions.index', 'planting-advisories.index', 'climate-records.index', 'heat-map.index', 'reports.index'])
{{-- SQA 2026-12-04 (exploratory): Reports are MAO-only (ReportController), so a signed-in farmer got a 403 from
     "Open feature". The card stays; the link shows only to someone who can open the page. --}}
@php($staffOnlyRoutes = ['reports.index' => [\App\Models\User::ROLE_MAO]])
<section id="features" data-section aria-labelledby="features-title" class="lp-section lp-section-surface"><div class="lp-wrap"><div class="lp-section-heading"><h2 id="features-title" class="lp-h2 mt-0">{{ $features['title'] }}</h2><p class="lp-lead mx-auto">{{ $features['lead'] }}</p></div>
    <div class="features-layout mt-10">
        <figure class="features-photo" data-features-photo>
            <picture>
                <source type="image/webp" srcset="{{ asset('images/landing/lian-rice-field-960.webp') }} 960w, {{ asset('images/landing/lian-rice-field.webp') }} 1191w" sizes="(min-width: 1024px) 40vw, 100vw">
                <source type="image/jpeg" srcset="{{ asset('images/landing/lian-rice-field-960.jpg') }} 960w, {{ asset('images/landing/lian-rice-field.jpg') }} 1191w" sizes="(min-width: 1024px) 40vw, 100vw">
                <img src="{{ asset('images/landing/lian-rice-field.jpg') }}" alt="Green rice fields in Lian" width="1191" height="677" loading="lazy" class="h-full w-full rounded-xl object-cover">
            </picture>
        </figure>
        <div class="features-main">
        {{-- Six plain cards: each says what the feature does and links to it (or to the sign-in card). --}}
        <ul class="features-list" data-feature-grid aria-label="iClimate features">
            @foreach($features['items'] as $index => $feature)
                <li data-feature class="feature-item">
                    <h3 class="lp-card-title">{{ $feature['title'] }}</h3>
                    <p class="feature-description">{{ $feature['text'] }}</p>
                    @if (! auth()->check())
                        <a class="feature-open" href="#login">Log in to open</a>
                    @elseif (in_array(auth()->user()->role, $staffOnlyRoutes[$featureRoutes[$index]] ?? [auth()->user()->role], true))
                        <a class="feature-open" href="{{ route($featureRoutes[$index]) }}">Open feature</a>
                    @endif
                </li>
            @endforeach
        </ul>
        </div>
    </div>
</div></section>
