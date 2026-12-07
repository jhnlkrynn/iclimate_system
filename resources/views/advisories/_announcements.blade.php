{{-- Announcements for farmers: the MAO's community posts, newest first. Farmers may comment (TC-FED-013, 2026-12-07);
     no reactions or posting (the full Community Feed stays with MAO and IT). Worded in the farmer's own language. --}}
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
@endphp
{{-- Farmer – Naicel (2026-10): with no announcements the section is left out (no "none yet" box). --}}
@if ($announcements->isNotEmpty())
<section class="fad-list fad-announcements" id="announcements" aria-labelledby="fadAnnouncementsTitle">
    {{-- 2026-11 redesign (second design version): eyebrow + title on the left, the intro on the right, then one grid of
         cards. Each card: icon + category + date, title, text, and a footer with the office and the posting date. --}}
    <div class="fad-list-head rd-ann-head">
        <div>
            <p class="rd-eyebrow">{{ __('redesign.advisories.office_eyebrow', [], $lang) }}</p>
            <h2 id="fadAnnouncementsTitle">{{ __('farmer.announcements.title', [], $lang) }}</h2>
        </div>
        <p class="fad-support">{{ __('farmer.announcements.intro', [], $lang) }}</p>
    </div>

    <div class="rd-adv-grid rd-ann-grid">
        @foreach ($announcements->sortBy(fn ($post) => $pastPosts->contains($post) ? 1 : 0) as $post)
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
                $eventLocal = $post->event_date?->copy()->timezone($tz);
                $postedLocal = $post->created_at?->copy()->timezone($tz);
                $cardDate = $eventLocal ?? $postedLocal;
                $fullBody = trim((string) $post->body);
                $needsExpand = mb_strlen($fullBody) > 125;
            @endphp
            <article class="fad-card fad-announcement rd-ann-card is-{{ $tone }}" id="announcement-{{ $post->id }}">
                <div class="rd-ann-top">
                    <span class="rd-ann-icon is-{{ $tone }}" aria-hidden="true">
                        @if ($kind === 'flood')
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/></svg>
                        @elseif ($kind === 'typhoon')
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 2.9 1.8 17a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 2.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/></svg>
                        @elseif ($kind === 'rain')
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 13a4 4 0 1 0-1-7.87A6 6 0 1 0 6 13"/><path d="m8 17-1 2M12 17l-1 2M16 17l-1 2"/></svg>
                        @elseif ($kind === 'people')
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        @elseif ($kind === 'package')
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.29 7 8.71 5 8.71-5"/><path d="M12 22V12"/></svg>
                        @else
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4Z"/><path d="M8 9h8M8 13h5"/></svg>
                        @endif
                    </span>
                    @if (filled($post->category))<strong class="rd-ann-category">{{ $post->category }}</strong>@endif
                    @if ($cardDate)
                        <time class="rd-ann-date" datetime="{{ $cardDate->toDateString() }}">
                            @if ($eventLocal){{ __('farmer.announcements.event', ['date' => $eventLocal->locale($lang)->translatedFormat('M j, Y')], $lang) }}@else{{ $postedLocal->locale($lang)->translatedFormat('M j, Y') }}@endif
                        </time>
                    @endif
                </div>

                <h3 class="fad-lead rd-ann-title">{{ $post->title }}</h3>
                <p class="fad-body rd-ann-body is-clamped" data-ann-body>{{ $fullBody }}</p>

                @if ($post->media->isNotEmpty())
                    <div class="fad-announcement-media" aria-label="{{ __('farmer.announcements.attachments', [], $lang) }}">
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
                                {{-- Staff see the file name, so they know what to upload again. --}}
                                <span class="fad-support" role="status">Attachment unavailable: {{ $media->original_name }}</span>
                            @else
                                {{-- Farmers get a short notice in their language, never a broken image or a file name. --}}
                                <span class="fad-support" role="status" data-attachment-unavailable>{{ __('farmer.announcements.attachment_unavailable.'.(in_array($media->media_type, ['image', 'video'], true) ? $media->media_type : 'file'), [], $lang) }}</span>
                            @endif
                        @endforeach
                    </div>
                @endif

                <div class="rd-ann-footer">
                    <span class="fad-meta rd-ann-meta">{{ __('farmer.announcements.by', [], $lang) }} · {{ __('redesign.advisories.posted_prefix', [], $lang) }} {{ $postedLocal?->locale($lang)->translatedFormat('M j') }}</span>
                    @if ($needsExpand)
                        <button type="button" class="rd-ann-more-btn" data-ann-toggle data-more="{{ __('redesign.advisories.read_more', [], $lang) }}" data-less="{{ __('redesign.advisories.read_less', [], $lang) }}" aria-expanded="false">{{ __('redesign.advisories.read_more', [], $lang) }}<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
                    @endif
                </div>

                {{-- TC-FED-013: comments, oldest first, then the farmer's comment box. --}}
                @php
                    $comments = $post->relationLoaded('comments') ? $post->comments : collect();
                    $mine = (string) old('comment_post_id') === (string) $post->id;
                @endphp
                <div class="rd-ann-comments" data-ann-comments>
                    <p class="rd-ann-comments-head">{{ trans_choice('farmer.announcements.comment_count', $comments->count(), ['count' => $comments->count()], $lang) }}</p>
                    @if ($comments->isNotEmpty())
                        <ul class="rd-ann-comment-list">
                            @foreach ($comments as $comment)
                                <li class="rd-ann-comment" data-comment-id="{{ $comment->id }}">
                                    <span class="rd-ann-comment-name">{{ $comment->user?->name ?? '—' }}@if ($comment->user && $comment->user->role !== \App\Models\User::ROLE_FARMER) <span class="rd-ann-comment-badge">{{ __('farmer.announcements.office_badge', [], $lang) }}</span>@endif</span>
                                    <time class="rd-ann-comment-time" datetime="{{ $comment->created_at?->toIso8601String() }}">{{ $comment->created_at?->copy()->timezone($tz)->locale($lang)->translatedFormat('M j, g:i A') }}</time>
                                    <p class="rd-ann-comment-body">{{ $comment->body }}</p>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($isFarmerUser)
                        <form method="POST" action="{{ route('community-feed.comments.store', $post) }}" class="rd-ann-comment-form" data-ann-comment-form>
                            @csrf
                            <input type="hidden" name="comment_post_id" value="{{ $post->id }}">
                            <label class="visually-hidden" for="annComment{{ $post->id }}">{{ __('farmer.announcements.comment_label', [], $lang) }}</label>
                            <textarea id="annComment{{ $post->id }}" name="body" rows="2" maxlength="2000" required
                                      class="form-control{{ $mine && $errors->has('body') ? ' is-invalid' : '' }}"
                                      placeholder="{{ __('farmer.announcements.comment_placeholder', [], $lang) }}"
                                      aria-describedby="annCommentHint{{ $post->id }}">{{ $mine ? old('body') : '' }}</textarea>
                            @if ($mine && $errors->has('body'))
                                <div class="invalid-feedback d-block" role="alert">{{ $errors->first('body') }}</div>
                            @endif
                            <div class="rd-ann-comment-actions">
                                <small class="fad-support" id="annCommentHint{{ $post->id }}">{{ __('farmer.announcements.comment_hint', [], $lang) }}</small>
                                <button type="submit" class="btn btn-sm btn-success">{{ __('farmer.announcements.comment_submit', [], $lang) }}</button>
                            </div>
                        </form>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</section>
<script @nonce>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-ann-toggle]');
    if (!btn) return;
    var body = btn.closest('.rd-ann-card').querySelector('[data-ann-body]');
    if (!body) return;
    var expanded = btn.getAttribute('aria-expanded') === 'true';
    body.classList.toggle('is-clamped', expanded);
    btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
    btn.firstChild.nodeValue = expanded ? btn.dataset.more : btn.dataset.less;
});
</script>
@endif
