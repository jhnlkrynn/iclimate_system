<x-app-layout>
    @include('advisories._analytics-status')
    {{-- Advisories (2026-10, PlantingAdvisoryController::index): one list, not a calendar. Each item: a severity colour,
         the barangay, the valid dates, one sentence of recommendation and one "What to do". Planting is shown first;
         another type is a chip only when an advisory of that type exists. Farmers read their own barangay and
         Lian-wide advice in their language; MAO and IT also see what waits for approval. --}}
    @php
        $t = fn (string $key, array $replace = []) => trans('farmer.advisories_page.'.$key, $replace, $locale);
        $typeLabel = fn (string $key) => trans()->has('farmer.advisories_page.types.'.$key, $locale) ? $t('types.'.$key) : str($key)->headline();
        $url = fn (array $change) => route('planting-advisories.index', array_filter(array_merge(
            ['type' => $type === 'planting' ? null : $type, 'show' => $show === 'active' ? null : $show, 'target_barangay' => $isFarmer ? null : $barangay],
            $change,
        ), fn ($v) => $v !== null && $v !== ''));
        $views = ['active' => 'Active', 'pending' => 'To approve or publish', 'all' => 'All'];
        $statusTone = ['published' => 'good', 'pending_review' => 'watch', 'expired' => 'muted', 'rejected' => 'danger', 'archived' => 'muted', 'scheduled' => 'watch'];   // Manuscript – Naicel: + scheduled alerts
    @endphp

    {{-- data-adv-live: the list refreshes itself when an advisory, announcement or weather check changes (Reverb
         dashboard.changed on user.{id} / dashboard.{role}; a slow poll when the live connection is off). --}}
    <div class="fad adv" lang="{{ $locale }}" data-adv-live data-dashboard-user-id="{{ auth()->id() }}"
         data-dashboard-role="{{ ['farmer' => 'farmer', 'mao' => 'mao'][auth()->user()->role] ?? '' }}">
        @if ($isFarmer)
            {{-- 2026-11 redesign (farmers): title block, then the deep green hero about the first (most important)
                 advisory: its level, its advice and, on the right, what to do today. --}}
            @php
                $rdA = fn (string $key) => trans('redesign.advisories.'.$key, [], $locale);
                $lead = $items->first();
            @endphp
            <header class="rd-title rd-adv-title">
                <div>
                    <p class="rd-eyebrow">{{ $t('kicker') }}</p>
                    <h1>{{ $t('title') }}</h1>
                    <p class="rd-title-sub">{{ $t('intro') }}</p>
                </div>
                @if ($check['checked_at'])
                    <span class="rd-updated"><span class="rd-live-dot" aria-hidden="true"></span><x-updated-at :at="$check['checked_at']" :label="trans('farmer.home.updated', [], $locale)" /></span>
                @endif
            </header>
            <section class="rd-hero rd-adv-hero" aria-label="{{ $t('title') }}">
                <div class="rd-hero-main">
                    <span class="rd-adv-shield" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 13a4 4 0 1 0-1-7.87A6 6 0 1 0 6 13"/><path d="m8 17-1 2M12 17l-1 2M16 17l-1 2"/></svg></span>
                    <div>
                        @if ($lead)
                            <p class="rd-adv-badge is-{{ $lead['level'] }}"><span></span>{{ $lead['level_label'] }} · {{ $rdA('active') }}</p>
                            <h2>{{ $lead['recommendation'] }}</h2>
                            <p class="rd-adv-hero-sub">{{ $lead['area'] }}@if ($lead['valid']) · {{ $t('valid') }}: {{ $lead['valid'] }}@endif</p>
                        @else
                            <h2>{{ $rdA('none_title') }}</h2>
                            <p class="rd-adv-hero-sub">{{ $rdA('none_text') }}</p>
                        @endif
                    </div>
                </div>
                @if ($lead)
                    <div class="rd-adv-hero-action">
                        <p class="rd-eyebrow">{{ $rdA('recommended') }}</p>
                        <strong>{{ $lead['action'] }}</strong>
                        <span>{{ $lead['official'] ? $t('official') : $lead['source'] }}</span>
                    </div>
                @endif
            </section>
        @else
            <header class="fad-hero">
                <div class="fad-hero-text">
                    <span class="fad-kicker">{{ $t('kicker') }}</span>
                    <h1>{{ $t('title') }}</h1>
                    <p>{{ $isFarmer ? $t('intro') : 'Advice published to farmers, by barangay. Review the system\'s recommendation, then approve and publish.' }}</p>
                </div>
                @if ($canManage)
                    <div class="fad-hero-actions">
                        <a class="fad-btn is-light" href="{{ route('planting-advisories.create', array_filter(['barangay' => $barangay])) }}">@include('dashboards.mao.icon', ['name' => 'plus'])<span>New Advisory</span></a>
                        {{-- Manuscript – Naicel (2026-10-08): typhoon / flood / drought / heat alerts, now or scheduled, with read counts. --}}
                        @if (\Illuminate\Support\Facades\Route::has('mao.alerts.index'))
                            <a class="fad-btn is-light" href="{{ route('mao.alerts.index') }}" data-send-alert>@include('dashboards.mao.icon', ['name' => 'plus'])<span>Send Alert</span></a>
                        @endif
                    </div>
                @endif
            </header>
        @endif

        @include('partials.manuscript-tabs', ['group' => 'advisories-and-planner', 'label' => 'Advisories and planner'])

        @if (! $isFarmer)
            {{-- Staff: what farmers see now, what waits for approval, or everything; and one barangay. --}}
            <div class="adv-bar">
                <nav class="adv-chips" aria-label="Show advisories">
                    @foreach ($views as $key => $label)
                        <a href="{{ $url(['show' => $key === 'active' ? null : $key, 'type' => null]) }}" @class(['adv-chip', 'is-active' => $show === $key]) @if ($show === $key) aria-current="page" @endif data-adv-show="{{ $key }}">
                            {{ $label }}@if ($key === 'pending' && $pendingCount > 0)<span class="fad-count" aria-label="{{ $pendingCount }} to approve or publish">{{ $pendingCount }}</span>@endif
                        </a>
                    @endforeach
                </nav>
                <form class="adv-filter" method="GET" action="{{ route('planting-advisories.index') }}" data-adv-filter>
                    @if ($show !== 'active')<input type="hidden" name="show" value="{{ $show }}">@endif
                    @if ($type !== 'planting')<input type="hidden" name="type" value="{{ $type }}">@endif
                    <label class="fad-label" for="advBarangay">Barangay</label>
                    <select class="fad-input" id="advBarangay" name="target_barangay" data-autosubmit>
                        <option value="">All barangays</option>
                        @foreach ($barangays as $name)
                            <option value="{{ $name }}" @selected($barangay === $name)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <noscript><button class="fad-btn is-quiet is-compact" type="submit">Show</button></noscript>
                </form>
            </div>
        @elseif (! $farmerBarangay)
            <p class="fad-support" data-adv-no-barangay>{{ $t('no_barangay') }} <a class="fad-link" href="{{ route('profile.edit') }}">{{ __('farmer.my_farm_page.edit_profile', [], $locale) }}</a></p>
        @endif

        {{-- What the last scheduled check found. An unreachable source is said so, never shown as "no advisories". --}}
        {{-- Farmer – Naicel (2026-10): a farmer with no advisories sees only the page title: no "No data yet", no empty box. --}}
        @if ($check['state'] === 'unchecked' && $isFarmer)
        @elseif ($check['state'] === 'unchecked')
            {{-- Nothing has been checked yet: the same calm "no data yet" as every other page. --}}
            <x-no-data :label="$isFarmer ? trans('farmer.home.no_data', [], $locale) : 'Walang datos pa'" :note="$t('check.unchecked')" data-adv-check="unchecked" />
        @elseif ($check['state'] !== 'ok')
            <p class="fad-support adv-check" role="status" data-adv-check="{{ $check['state'] }}">{{ $t('check.'.$check['state']) }}</p>
        @endif

        {{-- Planting / Weather segmented control. --}}
        @if ($types->count() > 1)
            <nav class="adv-chips rd-adv-tabs" aria-label="{{ $t('types_label') }}" data-adv-types>
                @foreach ($types as $key => $count)
                    <a href="{{ $url(['type' => $key === 'planting' ? null : $key]) }}" @class(['adv-chip', 'is-active' => $type === $key]) @if ($type === $key) aria-current="page" @endif data-adv-type="{{ $key }}">
                        <span class="rd-tab-ico" aria-hidden="true">
                            @if ($key === 'planting')
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22V12M12 15C7 15 4 12 4 7c5 0 8 3 8 8ZM12 12c0-5 3-8 8-8 0 5-3 8-8 8Z"/></svg>
                            @else
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.5 19H9a7 7 0 1 1 6.7-9A5 5 0 1 1 17.5 19Z"/></svg>
                            @endif
                        </span>
                        <span>{{ $typeLabel($key) }}</span>
                        <span class="adv-chip-count">{{ $count }}</span>
                    </a>
                @endforeach
            </nav>
        @endif

        <section class="adv-section" aria-labelledby="advListTitle">
            <h2 id="advListTitle" class="visually-hidden">{{ $typeLabel($type) }}</h2>
            @if ($items->isNotEmpty())
                <ul class="adv-list" data-adv-list>
                    @foreach ($items as $item)
                        @php
                            $a = $item['advisory'];
                            $haystack = mb_strtolower($a->title.' '.$a->localTitle($locale).' '.$item['recommendation'].' '.$item['action']);
                            $hazard = match (true) {
                                str_contains($haystack, 'flood') || str_contains($haystack, 'baha') || str_contains($haystack, 'drain') => 'flood',
                                str_contains($haystack, 'typhoon') || str_contains($haystack, 'bagyo') || str_contains($haystack, 'wind') || str_contains($haystack, 'hangin') => 'wind',
                                str_contains($haystack, 'rain') || str_contains($haystack, 'ulan') || str_contains($haystack, 'monsoon') => 'rain',
                                str_contains($haystack, 'heat') || str_contains($haystack, 'warm') || str_contains($haystack, 'sun') || str_contains($haystack, 'drought') || str_contains($haystack, 'init') => 'sun',
                                default => 'cloud',
                            };
                            $tz = \App\Support\BusinessClock::timezone();   // the same days as the dates shown on the card
                            $daysLeft = null;
                            if ($a->valid_until) {
                                $diff = (int) now($tz)->startOfDay()->diffInDays($a->valid_until->copy()->timezone($tz)->startOfDay(), false);
                                if ($diff >= 0) {
                                    $daysLeft = $diff;
                                }
                            }
                            $steps = preg_split('/(?<=[.!?])\s+|\r?\n+/', trim((string) $item['action']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                            $updatedAt = $a->published_at ?? $a->updated_at ?? $a->created_at;
                            $updatedHuman = $updatedAt ? $updatedAt->copy()->locale($locale)->diffForHumans() : null;
                        @endphp
                        <li class="adv-item is-{{ $item['level'] }}" data-adv-item="{{ $a->id }}">
                            <div class="rd-adv-body">
                            <div class="adv-top">
                                <span class="adv-sev is-{{ $item['level'] }}">{{ $item['level_label'] }}</span>
                                <span class="adv-area rd-meta-chip">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <span>{{ $item['area'] }}</span>
                                </span>
                                @if ($item['valid'])
                                    <span class="adv-valid rd-meta-chip">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                                        <span>
                                            <span class="adv-valid-label">{{ $t('valid') }}:</span> {{ $item['valid'] }}@if ($daysLeft !== null) · <strong class="rd-ends-in">{{ $daysLeft === 0 ? trans('redesign.advisories.ends_today', [], $locale) : trans_choice('redesign.advisories.ends_in_days', $daysLeft, ['count' => $daysLeft], $locale) }}</strong>@endif
                                        </span>
                                    </span>
                                @endif
                                @if (! $isFarmer)<span class="fad-badge is-{{ $statusTone[$a->status] ?? 'muted' }} adv-status">{{ $a->statusLabel() }}</span>@endif
                            </div>
                            {{-- The title is for screen readers (one heading per item); the row itself stays the five facts. --}}
                            <h3 class="adv-title visually-hidden">{{ $isFarmer ? (new \App\Support\FarmerAdvisoryView($a, $locale))->farmerTitle() : $a->localTitle($locale) }}</h3>
                            <p class="adv-rec">{{ $item['recommendation'] }}</p>
                            <div class="adv-do">
                                <div class="rd-do-title">{{ $t('what_to_do') }}:</div>
                                <div class="rd-do-list" role="list">
                                    @foreach ($steps as $idx => $step)
                                        <div class="rd-do-step" role="listitem">
                                            <svg class="rd-do-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                                            <span class="rd-do-num" aria-hidden="true" data-num="{{ $idx + 1 }}."></span>
                                            <span class="rd-do-text">{{ $step }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @if (! empty($item['model_disclaimer']))
                                <p class="small text-muted mb-0 mt-2" data-advisory-model-disclaimer>{{ $item['model_disclaimer'] }}</p>
                            @endif
                            </div>
                            @if ($item['activity'])
                                <p class="adv-activity"><strong>{{ $t('activity') }}:</strong> {{ $item['activity'] }}@if ($item['activity_date']) · {{ $item['activity_date'] }}@endif</p>
                            @endif
                            <div class="adv-foot">
                                <span class="rd-foot-meta">
                                    <span class="adv-source rd-source-chip">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
                                        <span>{{ $item['official'] ? $t('official') : $item['source'] }}</span>
                                    </span>
                                    @if ($updatedHuman)
                                        <span class="rd-foot-updated">{{ trans('redesign.advisories.updated_prefix', [], $locale) }} {{ $updatedHuman }}</span>
                                    @endif
                                </span>
                                <span class="adv-actions">
                                    {{-- data-fast-nav-bound: the site's link prefetch skips this link; the pop-up handles it. --}}
                                    <a class="fad-btn is-secondary is-compact rd-details-btn" href="{{ route('planting-advisories.show', $a) }}" data-fad-view data-fast-nav-bound="true" aria-haspopup="dialog" aria-label="{{ $t('details_label', ['area' => $item['area']]) }}">
                                        <span>{{ $t('details') }}</span>
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                    </a>
                                    @if ($canManage)
                                        @if ($a->status === \App\Models\PlantingAdvisory::STATUS_PENDING_REVIEW)
                                            <a class="fad-btn is-primary is-compact" href="{{ route('planting-advisories.edit', $a) }}">Review and approve</a>
                                        @elseif ($a->status === \App\Models\PlantingAdvisory::STATUS_APPROVED)
                                            {{-- SQA 2026-12-05 (TC-PAD-008): an approved advisory is published as its own step. --}}
                                            <form method="POST" action="{{ route('management.advisories.publish', $a) }}" class="d-inline" data-loading="true" data-advisory-publish>
                                                @csrf
                                                <button type="submit" class="fad-btn is-primary is-compact" data-loading-text="Publishing...">Publish</button>
                                            </form>
                                            <a class="fad-btn is-quiet is-compact" href="{{ route('planting-advisories.edit', $a) }}">Edit</a>
                                        @else
                                            <a class="fad-btn is-quiet is-compact" href="{{ route('planting-advisories.edit', $a) }}">Edit</a>
                                        @endif
                                    @endif
                                </span>
                            </div>
                            @if (! empty($item['model_disclaimer']))
                                <p class="small text-muted mb-0 mt-2" data-advisory-model-disclaimer>{{ $item['model_disclaimer'] }}</p>
                            @endif
                            </div>
                            {{-- 2026-11 redesign: hazard-matched icon + type label on the left accent column. --}}
                            <div class="rd-adv-accent" aria-hidden="true">
                                @if ($hazard === 'flood')
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/></svg>
                                @elseif ($hazard === 'rain')
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/><path d="M16 14v6M8 14v6M12 16v6"/></svg>
                                @elseif ($hazard === 'wind')
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17.7 7.7a2.5 2.5 0 1 1 1.8 4.3H2"/><path d="M9.6 4.6A2 2 0 1 1 11 8H2"/><path d="M12.6 19.4A2 2 0 1 0 14 16H2"/></svg>
                                @elseif ($hazard === 'sun')
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                                @else
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17.5 19H9a7 7 0 1 1 6.7-9A5 5 0 1 1 17.5 19Z"/></svg>
                                @endif
                                <span>{{ $typeLabel($type) }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @elseif ($isFarmer && ! in_array($check['state'], ['unchecked', 'unavailable'], true))
                {{-- 2026-11 redesign: the farmer's empty state (only after a finished check, like the staff one). --}}
                <div class="rd-empty rd-adv-empty">
                    <span class="rd-icon-tile" aria-hidden="true">
                        @if ($type === 'planting')
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22V12M12 15C7 15 4 12 4 7c5 0 8 3 8 8ZM12 12c0-5 3-8 8-8 0 5-3 8-8 8Z"/></svg>
                        @else
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17.5 19H9a7 7 0 1 1 6.7-9A5 5 0 1 1 17.5 19Z"/></svg>
                        @endif
                    </span>
                    <h3>{{ $t($type === 'planting' ? 'empty.planting' : 'empty.other') }}</h3>
                    <p>{{ $t('empty_note') }}</p>
                </div>
            @elseif (! $isFarmer && ($show !== 'active' || ! in_array($check['state'], ['unchecked', 'unavailable'], true)))
                {{-- Only a finished check may say "none right now". --}}
                <div class="fad-empty" data-adv-empty>
                    <p class="fad-lead">{{ $show === 'pending' ? 'Nothing is waiting for approval.' : $t($type === 'planting' ? 'empty.planting' : 'empty.other') }}</p>
                    <p class="fad-body">{{ $isFarmer ? $t('empty_note') : 'Use New Advisory to review the system\'s recommendation for a barangay and publish it.' }}</p>
                </div>
            @endif
        </section>

        @if ($isFarmer)
            @include('advisories._announcements', ['announcements' => $announcements ?? collect()])
        @elseif ($checkIns !== null)
            @include('advisories._check-ins', ['checkIns' => $checkIns])
        @endif
    </div>

    {{-- One pop-up for every advisory; its content comes from the advisory page (?modal=1). --}}
    @include('partials.fad-modal-shell')
</x-app-layout>
