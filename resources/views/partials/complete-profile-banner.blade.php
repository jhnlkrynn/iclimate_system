@props(['dismissible' => true])
@php
    $bannerUser = auth()->user();
    $missingLabels = $bannerUser ? \App\Support\FarmerProfileCompletion::missingLabels($bannerUser) : [];
    $hasFarms = $bannerUser && \App\Support\ActiveFarm::available() && \App\Support\ActiveFarm::farms($bannerUser)->isNotEmpty();
@endphp
{{-- 2026-11 redesign: the amber profile alert (icon tile, title, one-line detail, Complete profile / Dismiss). --}}
@if ($missingLabels !== [])
<div class="rd-alert rd-profile-alert" role="region" aria-label="{{ __('farmer.complete_profile.banner_title') }}" data-complete-profile-banner>
    <span class="rd-icon-tile" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
    <div class="rd-alert-text">
        <p class="rd-alert-title">{{ __('farmer.complete_profile.banner_title') }}</p>
        <p class="rd-alert-detail">{{ $hasFarms ? implode(' · ', $missingLabels) : __('farmer.complete_profile.banner_text') }}</p>
    </div>
    <div class="rd-alert-actions">
        <a href="{{ route('farmer.complete-profile.show') }}" class="rd-btn">{{ __('farmer.complete_profile.banner_button') }}</a>
        @if ($dismissible)
            <form method="POST" action="{{ route('farmer.complete-profile.dismiss') }}" class="m-0">
                @csrf
                <button type="submit" class="rd-btn-text" data-dismiss-complete-profile>{{ __('farmer.complete_profile.dismiss') }}</button>
            </form>
        @endif
    </div>
</div>
@endif
