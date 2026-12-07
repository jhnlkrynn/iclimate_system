<x-app-layout>
    @php
        $tz = \App\Support\BusinessClock::timezone();
        $readFilter = request('is_read');
        // SQA 2026-12-05 (TC-LOC-001): in Filipino for a farmer who reads Filipino (lang/fil.json).
        $tabs = ['' => __('All'), '0' => __('Unread'), '1' => __('Read')];
        $tabUrl = fn ($value) => route('notifications.index', array_filter(request()->except(['is_read', 'page']) + ['is_read' => $value], fn ($v) => $v !== '' && $v !== null));
        $typeIcon = ['Advisory' => 'advisory', 'Warning' => 'alert', 'Announcement' => 'bell'];
        $typeTone = ['Advisory' => 'is-info', 'Warning' => 'is-watch', 'Announcement' => 'is-muted'];
    @endphp

    <div class="fad frec">
        <header class="fad-hero">
            <div class="fad-hero-text">
                <span class="fad-kicker">{{ __('Farmer Notifications') }}</span>
                <h1>{{ __('Notifications') }}</h1>
                <p>{{ __('Updates, advisories and warnings sent to you by the Municipal Agriculture Office.') }}</p>
            </div>
            @if($unreadCount > 0)
                <div class="fad-hero-actions">
                    <form method="POST" action="{{ route('notifications.mark-all-read') }}" data-loading="true">
                        @csrf
                        <button class="fad-btn is-light" type="submit" data-loading-text="{{ __('Updating...') }}">@include('dashboards.mao.icon', ['name' => 'check'])<span>{{ __('Mark All as Read') }}</span></button>
                    </form>
                </div>
            @endif
        </header>

        <nav class="frec-tabs" aria-label="{{ __('Show notifications') }}">
            @foreach($tabs as $value => $label)
                <a href="{{ $tabUrl($value) }}" @class(['frec-tab', 'is-active' => (string) $readFilter === (string) $value]) @if((string) $readFilter === (string) $value) aria-current="page" @endif>
                    {{ $label }}
                    @if($value === '0' && $unreadCount > 0)<span class="fad-count" aria-label="{{ __(':count unread', ['count' => $unreadCount]) }}">{{ $unreadCount }}</span>@endif
                    @if($value === '')<span class="frec-tab-count">{{ $totalCount }}</span>@endif
                </a>
            @endforeach
        </nav>

        @include('farmer-records._filters', ['placeholder' => __('Search titles and messages'), 'hidden' => ['is_read']])

        <section class="frec-panel" aria-labelledby="frecListTitle" @if (! empty($liveAreas)) data-live-region="records" data-live-areas="{{ $liveAreas }}" @endif>
            <div class="frec-panel-head is-row">
                <h2 id="frecListTitle">{{ __(':which Notifications', ['which' => $tabs[(string) $readFilter] ?? __('All')]) }}</h2>
                <p class="fad-support">{{ __('Showing :from–:to of :total', ['from' => $records->firstItem() ?? 0, 'to' => $records->lastItem() ?? 0, 'total' => $records->total()]) }}</p>
            </div>
            @if($records->count())
                <ul class="frec-notes">
                    @php
                        $noteLocale = \App\Support\NotificationWords::localeFor(auth()->user(), request());
                    @endphp
                    @foreach($records as $note)
                        {{-- TC-LOC-001: a system notification in the reader's language (shown only, never saved) --}}
                        @php
                            \App\Support\NotificationWords::translate($note, $noteLocale);
                        @endphp
                        @php $when = $note->created_at?->copy()->timezone($tz); @endphp
                        <li @class(['frec-noteitem', 'is-unread' => ! $note->is_read]) data-ic-notif-row>
                            <span class="frec-note-icon" data-type="{{ strtolower((string) $note->type) }}">@include('dashboards.mao.icon', ['name' => $typeIcon[$note->type] ?? 'bell'])</span>
                            <div class="frec-note-body">
                                <div class="frec-note-tags">
                                    @if(! $note->is_read)<span class="fad-badge is-good">@include('dashboards.mao.icon', ['name' => 'info'])<span>{{ __('New') }}</span></span>@else<span class="fad-badge is-muted">{{ __('Read') }}</span>@endif
                                    @if($note->type)<span class="fad-badge {{ $typeTone[$note->type] ?? 'is-muted' }}">{{ __((string) $note->type) }}</span>@endif
                                </div>
                                <h3 class="frec-note-title"><a href="{{ route('notifications.show', $note) }}" data-ic-view data-ic-size="normal" data-ic-notif-item aria-haspopup="dialog">{{ $note->title }}</a></h3>
                                @if($note->message)<p class="frec-note-text">{{ \Illuminate\Support\Str::limit($note->message, 180) }}</p>@endif
                                @if($when)<p class="fad-meta"><time datetime="{{ $note->created_at->toIso8601String() }}">{{ $when->localFormat('M j, Y · g:i A') }}</time> · <x-live-time :at="$note->created_at" /></p>@endif
                            </div>
                            <div class="frec-note-actions">
                                {{-- Farmer – Naicel: a missing-info notification opens the page where it is added. --}}
                                @if($setupLink = \App\Services\Farmer\FarmerMissingInfoNotifier::linkFor($note->category, \App\Support\FarmerLanguage::resolve(request()), auth()->user()))
                                    <a class="fad-btn is-primary is-compact" href="{{ $setupLink['url'] }}" data-notif-setup>{{ $setupLink['label'] }}</a>
                                @endif
                                @if($note->type === 'Advisory')
                                    {{-- An advisory alert only points to the Advisories page, where the advice itself is read. --}}
                                    <a class="fad-btn is-primary is-compact" href="{{ route('planting-advisories.index') }}" data-notif-advisories>{{ __('farmer.advisories_page.open', [], \App\Support\FarmerLanguage::resolve(request())) }}</a>
                                @endif
                                <a class="fad-btn is-quiet is-compact" href="{{ route('notifications.show', $note) }}" data-ic-view data-ic-size="normal" data-ic-notif-item aria-haspopup="dialog">{{ __('Open') }}</a>
                                @if(! $note->is_read)
                                    <form method="POST" action="{{ route('notifications.mark-read', $note) }}" data-loading="true">
                                        @csrf @method('PATCH')
                                        <button class="fad-btn is-quiet is-compact" type="submit" data-loading-text="{{ __('Updating...') }}">{{ __('Mark as Read') }}</button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if($records->hasPages())<div class="fad-pages">{{ $records->links() }}</div>@endif
            @elseif(($search ?? '') !== '' || request()->filled('type') || request()->filled('is_read'))
                <div class="fad-empty">
                    <p class="fad-lead">{{ __('No notifications match.') }}</p>
                    <p class="fad-body">{{ __('Try another tab, type or search.') }}</p>
                    <a class="fad-btn is-quiet" href="{{ route('notifications.index') }}">{{ __('Show All Notifications') }}</a>
                </div>
            @else
                <div class="fad-empty">
                    <p class="fad-lead">{{ __('No notifications.') }}</p>
                    <p class="fad-body">{{ __('You have no farm notifications to review. Updates from the Municipal Agriculture Office will appear here.') }}</p>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
