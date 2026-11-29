{{-- Read-only Announcements for farmers: the MAO's community posts, newest first. No reactions, comments or posting
     (the full Community Feed stays with MAO and IT). Worded in the farmer's own language. --}}
@php
    $lang = \App\Support\FarmerLanguage::resolve(request());
    $tz = config('app.timezone', 'Asia/Manila');
    $todayStart = now($tz)->startOfDay();
    $isFarmerUser = auth()->user()?->role === \App\Models\User::ROLE_FARMER;

    $upcomingPosts = $announcements->filter(function ($post) use ($tz, $todayStart) {
        if (! $post->event_date) {
            return true;
        }
        return $post->event_date->copy()->timezone($tz)->startOfDay()->greaterThanOrEqualTo($todayStart);
    });
    $pastPosts = $announcements->filter(function ($post) use ($tz, $todayStart) {
        return $post->event_date
            && $post->event_date->copy()->timezone($tz)->startOfDay()->lessThan($todayStart);
    });
    $groups = collect([
        ['key' => 'upcoming', 'label' => __('redesign.advisories.upcoming', [], $lang), 'items' => $upcomingPosts],
        ['key' => 'past', 'label' => __('redesign.advisories.past', [], $lang), 'items' => $pastPosts],
    ])->filter(fn ($g) => $g['items']->isNotEmpty());
@endphp
{{-- Farmer – Naicel (2026-10): with no announcements the section is left out (no "none yet" box). --}}
@if ($announcements->isNotEmpty())
<section class="fad-list fad-announcements" id="announcements" aria-labelledby="fadAnnouncementsTitle">
    <div class="fad-list-head rd-ann-head">
        <div class="rd-ann-head-main">
            <span class="rd-mao-seal" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 22h18"/><path d="M6 18v-7"/><path d="M10 18v-7"/><path d="M14 18v-7"/><path d="M18 18v-7"/><path d="m12 2 9 5H3l9-5Z"/></svg>
            </span>
            <div>
                <p class="rd-eyebrow">{{ __('redesign.advisories.office_eyebrow', [], $lang) }}</p>
                <div class="rd-ann-title-row">
                    <h2 id="fadAnnouncementsTitle">{{ __('farmer.announcements.title', [], $lang) }}</h2>
                    <span class="rd-ann-count">{{ trans_choice('redesign.advisories.announcements_count', $announcements->count(), ['count' => $announcements->count()], $lang) }}</span>
                </div>
            </div>
        </div>
        <p class="fad-support">{{ __('farmer.announcements.intro', [], $lang) }}</p>
    </div>

    @foreach ($groups as $group)
        <div class="rd-ann-group" data-ann-group="{{ $group['key'] }}">
            <h3 class="rd-ann-group-label">{{ $group['label'] }}</h3>
            <div class="rd-adv-grid">
                @foreach ($group['items'] as $post)
                    @php
                        $hay = mb_strtolower($post->title.' '.$post->category);
                        $kind = match (true) {
                            str_contains($hay, 'flood') || str_contains($hay, 'baha') => 'flood',
                            str_contains($hay, 'typhoon') || str_contains($hay, 'bagyo') => 'typhoon',
                            str_contains($hay, 'rainfall') || str_contains($hay, 'rain') || str_contains($hay, 'ulan') => 'rain',
                            str_contains($hay, 'training') || str_contains($hay, 'seminar') || str_contains($hay, 'briefing') => 'people',
                            str_contains($hay, 'distribution') || str_contains($hay, 'ayuda') || str_contains($hay, 'aid') || str_contains($hay, 'seed') => 'package',
                            default => 'megaphone',
                        };
                        $tone = match ($kind) {
                            'flood', 'rain' => 'sky',
                            'typhoon' => 'red',
                            default => 'moss',
                        };
                        $isNew = $post->created_at && $post->created_at->greaterThanOrEqualTo(now()->subDays(3));
                        $eventLocal = $post->event_date?->copy()->timezone($tz);
                        $eventState = null;
                        if ($eventLocal) {
                            $eventDay = $eventLocal->copy()->startOfDay();
                            if ($eventDay->equalTo($todayStart)) {
                                $eventState = 'today';
                            } elseif ($eventDay->greaterThan($todayStart)) {
                                $eventState = 'upcoming';
                            } else {
                                $eventState = 'past';
                            }
                        }
                        $tileDate = $eventLocal ?? $post->created_at?->copy()->timezone($tz);
                        $fullBody = trim((string) $post->body);
                        $needsExpand = mb_strlen($fullBody) > 125;
                    @endphp
                    <article class="fad-card fad-announcement rd-ann-card is-{{ $tone }}">
                        <span class="rd-ann-corner is-{{ $tone }}" aria-hidden="true">
                            @if ($kind === 'flood')
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/></svg>
                            @elseif ($kind === 'typhoon')
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M17.7 7.7a2.5 2.5 0 1 1 1.8 4.3H2"/><path d="M9.6 4.6A2 2 0 1 1 11 8H2"/><path d="M12.6 19.4A2 2 0 1 0 14 16H2"/></svg>
                            @elseif ($kind === 'rain')
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/><path d="M16 14v6M8 14v6M12 16v6"/></svg>
                            @elseif ($kind === 'people')
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            @elseif ($kind === 'package')
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16.5 9.4 7.55 4.24"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.29 7 8.71 5 8.71-5"/><path d="M12 22V12"/></svg>
                            @else
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m3 11 18-5v12L3 14v-3Z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                            @endif
                        </span>

                        <div class="rd-ann-row">
                            @if ($tileDate)
                                <div class="rd-ann-date-tile is-{{ $eventState ?? 'upcoming' }}" aria-hidden="true">
                                    <span class="rd-ann-day">{{ $tileDate->format('j') }}</span>
                                    <span class="rd-ann-mon">{{ $tileDate->locale($lang)->translatedFormat('M') }}</span>
                                </div>
                            @endif

                            <div class="rd-ann-content">
                                <div class="rd-ann-badges">
                                    @if ($isNew)
                                        <span class="rd-ann-badge is-new">{{ __('redesign.advisories.new_badge', [], $lang) }}</span>
                                    @endif
                                    @if ($eventState === 'today')
                                        <span class="rd-ann-badge is-today">{{ __('redesign.advisories.today', [], $lang) }}</span>
                                    @elseif ($eventState === 'upcoming')
                                        <span class="rd-ann-badge is-upcoming">{{ __('redesign.advisories.upcoming', [], $lang) }}</span>
                                    @elseif ($eventState === 'past')
                                        <span class="rd-ann-badge is-past">{{ __('redesign.advisories.past', [], $lang) }}</span>
                                    @endif
                                </div>

                                <h4 class="fad-lead rd-ann-title">{{ $post->title }}</h4>

                                <p class="fad-meta rd-ann-meta">
                                    <span>{{ __('farmer.announcements.by', [], $lang) }}</span>
                                    <span>{{ __('redesign.advisories.posted_prefix', [], $lang) }} {{ $post->created_at?->copy()->timezone($tz)->format('M j, Y') }}</span>
                                    @if ($post->event_date)
                                        <span>{{ __('farmer.announcements.event', ['date' => $post->event_date->copy()->timezone($tz)->format('M j, Y')], $lang) }}</span>
                                    @endif
                                </p>

                                <p class="fad-body rd-ann-body is-clamped" data-ann-body>{{ $fullBody }}</p>
                                @if ($needsExpand)
                                    <button type="button" class="rd-ann-more-btn" data-ann-toggle data-more="{{ __('redesign.advisories.read_more', [], $lang) }}" data-less="{{ __('redesign.advisories.read_less', [], $lang) }}" aria-expanded="false">{{ __('redesign.advisories.read_more', [], $lang) }}</button>
                                @endif

                                @if ($post->media->isNotEmpty())
                                    <div class="fad-announcement-media" aria-label="Attachments">
                                        @foreach ($post->media as $media)
                                            @php $mediaUrl = $media->url(); @endphp
                                            @if ($mediaUrl && $media->media_type === 'image')
                                                <img src="{{ $mediaUrl }}" alt="{{ $media->original_name }}" loading="lazy">
                                            @elseif ($mediaUrl && $media->media_type === 'video')
                                                <video controls src="{{ $mediaUrl }}"></video>
                                            @elseif ($mediaUrl)
                                                <a class="rd-file-chip" href="{{ $mediaUrl }}" target="_blank" rel="noopener">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                                                    <span>{{ $media->original_name }}</span>
                                                </a>
                                            @elseif (! $isFarmerUser)
                                                <span class="fad-support" role="status">Attachment unavailable: {{ $media->original_name }}</span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    @endforeach
</section>
<script @nonce>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-ann-toggle]');
    if (!btn) return;
    var body = btn.parentElement.querySelector('[data-ann-body]');
    if (!body) return;
    var expanded = btn.getAttribute('aria-expanded') === 'true';
    body.classList.toggle('is-clamped', expanded);
    btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
    btn.textContent = expanded ? btn.dataset.more : btn.dataset.less;
});
</script>
@endif
