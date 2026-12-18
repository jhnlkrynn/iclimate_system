<x-app-layout>
    {{-- "Aking Bukid" (FarmerMyFarmController): the farmer's own farm, planting schedule, harvest records (printable)
         and upcoming dates. Same look as the other farmer pages (.fad / .frec). --}}
    @php
        $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale(app()->getLocale())->translatedFormat('M j, Y') : '—';
    @endphp

    <div class="fad frec fmf" data-my-farm data-farm-realtime-user-id="{{ auth()->id() }}" data-farm-realtime-farm-id="{{ $current?->getKey() ?? '' }}">
        {{-- Printed on paper only (Print button): the office name and the print date. --}}
        <div class="fmf-print-head">
            <strong>{{ __('farmer.my_farm_page.print_header') }}</strong>
            <span>{{ __('farmer.my_farm_page.title') }} · {{ auth()->user()->name }}</span>
            <span>{{ __('farmer.my_farm_page.printed', ['date' => $printedAt->localFormat('M j, Y g:i A')]) }}</span>
        </div>

        {{-- 2026-11 redesign: title block with the Print / My Reports actions, then underline tabs. --}}
        @php $M = fn (string $key) => __('redesign.my_farm.'.$key); @endphp
        <header class="rd-title rd-mf-title">
            <div>
                <p class="rd-eyebrow">{{ $M('eyebrow') }}</p>
                <h1>{{ __('farmer.my_farm_page.title') }}</h1>
                <p class="rd-title-sub">{{ __('farmer.my_farm_page.intro') }}</p>
            </div>
            <div class="rd-title-actions fmf-no-print">
                {{-- Manuscript – Naicel (2026-10-08): My Reports (prediction and advisory summaries, PDF). --}}
                @if (\Illuminate\Support\Facades\Route::has('farmer.reports.index'))
                    <a class="rd-btn-secondary" href="{{ route('farmer.reports.index') }}" data-my-reports-link>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>
                        {{ __('my_reports.title') }}
                    </a>
                @endif
                <button type="button" class="rd-btn-secondary" data-print>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7"/></svg>
                    {{ __('farmer.my_farm_page.print') }}
                </button>
            </div>
        </header>
        {{-- Tabs (visual only: show one group of sections at a time). Without scripts, and on paper, every section shows. --}}
        <div class="rd-tabs fmf-no-print" role="tablist" aria-label="{{ $M('tabs_label') }}" data-rd-tabs hidden>
            <button type="button" role="tab" id="rdMfTab-overview" aria-controls="rdMfPanel-overview" aria-selected="true" data-rd-tab="overview">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21V10l9-6 9 6v11"/><path d="M7 21v-7h10v7"/></svg>{{ $M('overview') }}
            </button>
            <button type="button" role="tab" id="rdMfTab-schedule" aria-controls="rdMfPanel-schedule" aria-selected="false" tabindex="-1" data-rd-tab="schedule">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>{{ $M('schedule') }}<span class="rd-tab-count">{{ count($schedules ?? []) }}</span>
            </button>
            <button type="button" role="tab" id="rdMfTab-records" aria-controls="rdMfPanel-records" aria-selected="false" tabindex="-1" data-rd-tab="records">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>{{ $M('records') }}<span class="rd-tab-count">{{ count($harvests ?? []) }}</span>
            </button>
        </div>

        @if (\App\Support\FarmerProfileCompletion::isIncomplete(auth()->user()))
            @include('partials.complete-profile-banner', ['dismissible' => false])
        @endif

        <div class="rd-tab-panel" id="rdMfPanel-overview" role="tabpanel" aria-labelledby="rdMfTab-overview" data-rd-panel="overview">
        @if ($available)
            {{-- My Farms: every farm of this farmer, each with its own location and size. --}}
            <section class="frec-panel fmf-no-print" aria-labelledby="ffmListTitle" data-my-farms>
                <div class="frec-panel-head is-row">
                    <div>
                        <p class="rd-eyebrow">{{ $M('fields_eyebrow') }}</p>
                        <h2 id="ffmListTitle">{{ __('farms.title') }}</h2>
                    </div>
                    <a class="fad-btn is-compact" href="{{ route('farmer.farms.create') }}">+ {{ $farms ? __('farms.add_another') : __('farms.add') }}</a>
                </div>
                @if ($farms)
                    <p class="fad-m-small mb-0">{{ __('farms.intro') }}</p>
                    <ul class="ffm-cards">
                        @foreach ($farms as $f)
                            @php
                                $fStatus = $f['verification_status'] ?? 'approved';
                                $fFil = app()->getLocale() === 'fil';
                            @endphp
                            {{-- 2026-11 redesign: icon tile + tags, eyebrow, name, place, facts row, actions under a line. --}}
                            <li class="ffm-card @if ($f['current']) is-current @endif is-{{ $fStatus }}" data-farm-card="{{ $f['id'] }}">
                                <div class="rd-ffm-top">
                                    <span class="rd-ffm-icon" aria-hidden="true">
                                        @if ($f['current'])
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22V12M12 15C7 15 4 12 4 7c5 0 8 3 8 8ZM12 12c0-5 3-8 8-8 0 5-3 8-8 8Z"/></svg>
                                        @else
                                            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21V10l9-6 9 6v11"/><path d="M7 21v-7h10v7M7 10h.01M17 10h.01"/></svg>
                                        @endif
                                    </span>
                                    <div class="ffm-badges">
                                        @if ($f['primary'])<span class="fad-badge is-good">{{ __('farms.primary') }}</span>@endif
                                        @if ($f['current'])<span class="fad-badge is-info">{{ __('farms.current') }}</span>@endif
                                        @if ($fStatus === 'pending')
                                            <span class="fad-badge is-watch" data-farm-verification-badge="pending">{{ $fFil ? 'Naghihintay ng pagsusuri ng MAO' : 'Pending MAO review' }}</span>
                                        @elseif ($fStatus === 'rejected')
                                            <span class="fad-badge is-danger" data-farm-verification-badge="rejected">{{ $fFil ? 'Tinanggihan' : 'Rejected' }}</span>
                                        @else
                                            <span class="fad-badge is-good" data-farm-verification-badge="approved">{{ $fFil ? 'Aprubado' : 'Approved' }}</span>
                                        @endif
                                    </div>
                                </div>
                                <p class="rd-eyebrow rd-ffm-eyebrow">{{ __('redesign.my_farm.farm_'.$fStatus) }}</p>
                                <h3>{{ $f['name'] }}</h3>
                                <p class="ffm-card-place">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 16v-5M12 16V7M17 16v-8"/></svg>
                                    <span>{{ $f['barangay'] ? __('farms.location_line', ['barangay' => $f['barangay']]) : __('farms.no_barangay') }}@if ($f['location']) · {{ $f['location'] }}@endif</span>
                                </p>
                                @if ($fStatus === 'rejected' && ! empty($f['rejection_reason']))
                                    <p class="small text-danger mb-1" data-farm-rejection-reason>{{ $fFil ? 'Dahilan:' : 'Reason:' }} {{ $f['rejection_reason'] }}</p>
                                @endif
                                <dl class="rd-ffm-facts">
                                    <div class="ffm-card-size">
                                        <dt>{{ __('redesign.my_farm.farm_size') }}</dt>
                                        <dd>{{ $f['size']['text'] }}@if ($f['size']['note'])<small>{{ $f['size']['note'] }}</small>@endif</dd>
                                    </div>
                                    @if ($f['current'] && ! empty($farm['type']))
                                        <div>
                                            <dt>{{ __('farmer.my_farm_page.type') }}</dt>
                                            <dd>{{ $farm['type'] }}</dd>
                                        </div>
                                    @endif
                                    @if ($f['association'])
                                        <div>
                                            <dt>{{ __('redesign.my_farm.association') }}</dt>
                                            <dd class="ffm-card-assoc" data-farm-association="{{ $f['association']['state'] }}">{{ __('farms.association.card.'.$f['association']['state'], ['name' => $f['association']['name']]) }}@if ($f['association']['note'] && $f['association']['state'] === 'not_member')<small class="d-block fad-m-small">{{ __('farms.association.card.note', ['note' => $f['association']['note']]) }}</small>@endif @if ($f['association']['set_by_mao'] ?? false)<small class="d-block fad-m-small" data-association-set-by-mao>{{ __('farms.association.card.set_by_mao') }}</small>@endif</dd>
                                        </div>
                                    @endif
                                </dl>
                                @if ($fStatus === 'pending')
                                    <div class="rd-ffm-review">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
                                        <p><strong>{{ __('redesign.my_farm.review_title') }}</strong><span>{{ __('redesign.my_farm.review_note') }}</span></p>
                                    </div>
                                @endif
                                <div class="ffm-card-actions">
                                    <a class="fad-btn is-quiet is-compact" href="{{ route('farmer.farms.edit', $f['id']) }}">
                                        {{ $fStatus === 'rejected' ? ($fFil ? 'Ayusin at ipasa muli' : 'Fix and resubmit') : __('farms.edit') }}
                                    </a>
                                    <form method="POST" action="{{ route('farmer.farms.destroy', $f['id']) }}"
                                        data-ic-confirm="{{ count($farms) === 1 ? __('farms.remove_only_confirm', ['name' => $f['name']]) : __('farms.remove_confirm', ['name' => $f['name']]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="fad-btn is-quiet is-compact ffm-remove">
                                            {{ $fStatus === 'pending' ? ($fFil ? 'Kanselahin' : 'Cancel submission') : __('farms.remove') }}
                                        </button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="ffm-empty">
                        <strong>{{ __('farms.add_first') }}</strong>
                        <p class="fad-m-small mb-0">{{ __('farms.add_first_note') }}</p>
                        <a class="fad-btn" href="{{ route('farmer.farms.create') }}">+ {{ __('farms.add') }}</a>
                    </div>
                @endif
            </section>
            {{-- 2026-11 redesign: the association question and Archived farms side by side (each only when it applies). --}}
            <div class="rd-mf-lower">
            {{-- A farm without an association answer: asked here, under the farm list, one farm at a time
                 (it used to sit at the top of the Farmer Dashboard). --}}
            @if (! empty($associationPrompt))
                @include('dashboards.farmer.association-prompt', ['prompt' => $associationPrompt])
            @endif
            {{-- Archived farms (removed, or archived when the account was closed): Restore brings one back, plans and map included. --}}
            @if (($archivedFarms ?? collect())->isNotEmpty())
                <section class="frec-panel fmf-no-print" aria-labelledby="ffmArchivedTitle" data-archived-farms>
                    <div class="frec-panel-head"><div><p class="rd-eyebrow">{{ $M('archive_eyebrow') }}</p><h2 id="ffmArchivedTitle">{{ __('farms.archived_title') }}</h2></div></div>
                    <p class="fad-m-small mb-0">{{ __('farms.archived_intro') }}</p>
                    <ul class="ffm-list">
                        @foreach ($archivedFarms as $archived)
                            <li class="ffm-card" data-archived-farm="{{ $archived->id }}">
                                <div class="ffm-card-head"><strong class="ffm-card-name">{{ $archived->farm_name }}</strong></div>
                                <p class="ffm-card-place">{{ $archived->barangay ? __('farms.location_line', ['barangay' => \App\Services\Risk\HeatMapPanel::displayName($archived->barangay)]) : __('farms.no_barangay') }}</p>
                                <div class="ffm-card-actions">
                                    <form method="POST" action="{{ route('farmer.farms.restore', $archived->id) }}">
                                        @csrf
                                        <button type="submit" class="fad-btn is-quiet is-compact">{{ __('farms.restore') }}</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            </div>
        @endif

        {{-- Without the farms feature this panel is the farm's only summary; with it, the current farm card shows the
             same facts (2026-11 redesign: the design has no separate details panel). --}}
        @if (! $available)
            <section class="frec-panel" aria-labelledby="fmfInfoTitle">
                <div class="frec-panel-head is-row">
                    <h2 id="fmfInfoTitle">{{ $current ? $farm['name'] : __('farmer.my_farm_page.info') }}</h2>
                    @if ($current)
                        <a class="fad-btn is-quiet is-compact fmf-no-print" href="{{ route('farmer.farms.edit', $current) }}">{{ __('farms.edit') }}</a>
                    @else
                        <a class="fad-btn is-quiet is-compact fmf-no-print" href="{{ route('profile.edit') }}">{{ __('farmer.my_farm_page.edit_profile') }}</a>
                    @endif
                </div>
                <dl class="fmf-facts">
                    <div><dt>{{ __('farmer.my_farm_page.barangay') }}</dt><dd>{{ $farm['barangay'] ?: __('farmer.home.no_data') }}</dd></div>
                    @if ($farm['size'])
                        <div><dt>{{ __('farmer.my_farm_page.size') }}</dt><dd>{{ $farm['size']['text'] }}@if ($farm['size']['note'])<small class="d-block fad-m-small">{{ $farm['size']['note'] }}</small>@endif</dd></div>
                    @else
                        <div><dt>{{ __('farmer.my_farm_page.size') }}</dt><dd>{{ $farm['area'] ? __('farmer.my_farm_page.hectares', ['value' => number_format($farm['area'], 2)]) : __('farmer.home.no_data') }}</dd></div>
                    @endif
                    <div><dt>{{ __('farmer.my_farm_page.type') }}</dt><dd>{{ $farm['type'] ?: __('farmer.home.no_data') }}</dd></div>
                </dl>
            </section>
        @endif

        </div>

        <div class="rd-tab-panel" id="rdMfPanel-schedule" role="tabpanel" aria-labelledby="rdMfTab-schedule" data-rd-panel="schedule">
        {{-- Farmer – Naicel: the Activity Calendar and "Ano ang tunay mong ani?". --}}
        @include('farmer-records._activity')

        <section class="frec-panel" aria-labelledby="fmfScheduleTitle">
            <div class="frec-panel-head is-row">
                <h2 id="fmfScheduleTitle">{{ __('farmer.my_farm_page.schedule') }}</h2>
                <a class="fad-btn is-quiet is-compact fmf-no-print" href="{{ route('farmer.planting-schedules.create', $current ? ['farm' => $current->getKey()] : []) }}">{{ __('farmer.my_farm_page.add_schedule') }}</a>
            </div>
            @if ($schedules)
                <div class="frec-table-wrap">
                    <table class="frec-table">
                        <thead><tr>
                            <th scope="col">{{ __('farmer.my_farm_page.planted') }}</th>
                            <th scope="col">{{ app()->getLocale() === 'fil' ? 'Binhi' : 'Variety' }}</th>
                            <th scope="col">{{ __('farmer.my_farm_page.harvest_due') }}</th>
                            <th scope="col">{{ __('farmer.my_farm_page.season') }}</th>
                            <th scope="col">{{ __('farmer.my_farm_page.status') }}</th>
                            <th scope="col" class="is-end fmf-no-print"><span class="visually-hidden">{{ __('farmer.my_farm_page.edit') }}</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($schedules as $row)
                                <tr>
                                    <th scope="row">{{ $date($row['planting_date']) }}</th>
                                    <td data-harvest-variety>{{ $row['variety'] ?: (app()->getLocale() === 'fil' ? 'Hindi alam' : "I don't know") }}</td>
                                    <td>
                                        {{ $date($row['harvest_date']) }}
                                        @if (($row['days_left'] ?? null) !== null && $row['days_left'] >= 0)
                                            <small class="fmf-variety d-block">
                                                {{ app()->getLocale() === 'fil' ? "{$row['days_left']} araw pa" : "{$row['days_left']} days left" }}
                                            </small>
                                        @endif
                                    </td>
                                    <td>{{ $row['season'] ?? '—' }}</td>
                                    <td><span class="rd-pill">{{ $row['status'] }}</span></td>
                                    <td class="is-end fmf-no-print"><a class="fad-btn is-quiet is-compact" href="{{ route('farmer.planting-schedules.edit', $row['id']) }}">{{ __('farmer.my_farm_page.edit') }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-no-data :label="__('farmer.my_farm_page.no_schedule')" />
            @endif
        </section>

        <section class="frec-panel fmf-no-print" aria-labelledby="fmfEventsTitle">
            <div class="frec-panel-head is-row">
                <h2 id="fmfEventsTitle">{{ __('farmer.my_farm_page.events') }}</h2>
                <a class="fad-btn is-quiet is-compact" href="{{ route('calendar.index') }}">{{ __('farmer.my_farm_page.open_calendar') }}</a>
            </div>
            @if ($events)
                <ul class="fmf-events">
                    @foreach ($events as $event)
                        <li><strong>{{ $date($event['date']) }}</strong><span>{{ $event['label'] }}</span></li>
                    @endforeach
                </ul>
            @else
                <x-no-data :label="__('farmer.my_farm_page.no_events')" />
            @endif
        </section>
        </div>

        <div class="rd-tab-panel" id="rdMfPanel-records" role="tabpanel" aria-labelledby="rdMfTab-records" data-rd-panel="records">
        <section class="frec-panel fmf-harvests" id="harvests" aria-labelledby="fmfHarvestTitle">
            <div class="frec-panel-head is-row">
                <h2 id="fmfHarvestTitle">{{ __('farmer.my_farm_page.harvests') }}</h2>
            </div>
            @if ($harvests)
                <div class="frec-table-wrap">
                    {{-- Panel revision 4.3: stacks into one card per harvest on a phone (.is-stack, data-label). --}}
                    <table class="frec-table is-stack">
                        <thead><tr>
                            <th scope="col">{{ __('farmer.my_farm_page.harvested_on') }}</th>
                            <th scope="col">{{ __('farmer.my_farm_page.planted') }}</th>
                            <th scope="col">{{ __('farmer.my_farm_page.season') }}</th>
                            <th scope="col" class="is-num">{{ app()->getLocale() === 'fil' ? 'Inaasahan (t/ha)' : 'Expected (t/ha)' }}</th>
                            <th scope="col" class="is-num">{{ __('farmer.my_farm_page.yield') }} (t/ha)</th>
                            <th scope="col" class="is-num">{{ app()->getLocale() === 'fil' ? 'Lugi / Diprensya' : 'Loss / Diff' }}</th>
                            <th scope="col">{{ __('farmer.harvest_timing.label') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($harvests as $row)
                                @php
                                    $seasonStr = (string) ($row['season'] ?? '');
                                    $seasonMonths = stripos($seasonStr, 'Wet') !== false || stripos($seasonStr, 'Tag-ulan') !== false
                                        ? (app()->getLocale() === 'fil' ? 'May–Okt' : 'May–Oct')
                                        : (stripos($seasonStr, 'Dry') !== false || stripos($seasonStr, 'Tag-araw') !== false
                                            ? (app()->getLocale() === 'fil' ? 'Nob–Abr' : 'Nov–Apr')
                                            : null);
                                    $exp = $row['expected_yield'] ?? null;
                                    $act = $row['yield'];
                                    $lossDiff = $exp !== null ? $act - $exp : null;
                                @endphp
                                <tr>
                                    <th scope="row" data-label="{{ __('farmer.my_farm_page.harvested_on') }}">{{ $date($row['harvested_on']) }}</th>
                                    <td data-label="{{ __('farmer.my_farm_page.planted') }}">{{ $date($row['planting_date']) }}</td>
                                    <td data-label="{{ __('farmer.my_farm_page.season') }}">{{ $row['season'] ?? '—' }}@if ($seasonMonths) <small class="text-muted">({{ $seasonMonths }})</small>@endif</td>
                                    <td class="is-num" data-label="{{ app()->getLocale() === 'fil' ? 'Inaasahan (t/ha)' : 'Expected (t/ha)' }}">{{ $exp !== null ? number_format($exp, 2) : '—' }}</td>
                                    <td class="is-num" data-label="{{ __('farmer.my_farm_page.yield') }} (t/ha)">{{ number_format($act, 2) }}</td>
                                    <td class="is-num" data-label="{{ app()->getLocale() === 'fil' ? 'Lugi / Diprensya' : 'Loss / Diff' }}">@if ($lossDiff !== null)<span @class(['fw-semibold', 'text-danger' => $lossDiff < 0, 'text-success' => $lossDiff >= 0])>{{ sprintf('%+.2f', $lossDiff) }}</span>@else — @endif</td>
                                    {{-- Panel revision 1.3 --}}
                                    <td data-label="{{ __('farmer.harvest_timing.label') }}">
                                        @if (! empty($row['timing']))
                                            <span class="timing-line is-{{ \Illuminate\Support\Str::slug($row['timing']) }}">{{ $row['timing_text'] }}</span>
                                        @else — @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-no-data :label="__('farmer.my_farm_page.no_harvests')" />
            @endif
        </section>
        </div>

    </div>
    <script @nonce>
        // 2026-11 redesign: My Farm tabs (visual only). Shows one group of sections; a link to #harvests, #activity or
        // #yield-survey opens the tab that holds it. Printing shows every section (resources/css/redesign.css).
        (function () {
            var root = document.querySelector('[data-my-farm]');
            var bar = root && root.querySelector('[data-rd-tabs]');
            if (!bar) return;
            var tabs = Array.prototype.slice.call(bar.querySelectorAll('[data-rd-tab]'));
            var panels = Array.prototype.slice.call(root.querySelectorAll('[data-rd-panel]'));
            function show(name, focus) {
                tabs.forEach(function (t) {
                    var on = t.dataset.rdTab === name;
                    t.setAttribute('aria-selected', on ? 'true' : 'false');
                    t.tabIndex = on ? 0 : -1;
                    if (on && focus) t.focus();
                });
                panels.forEach(function (p) { p.hidden = p.dataset.rdPanel !== name; });
            }
            bar.hidden = false;
            root.classList.add('has-rd-tabs');
            function openHash() {
                var target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
                var panel = target && target.closest('[data-rd-panel]');
                if (panel) { show(panel.dataset.rdPanel, false); target.scrollIntoView(); }
                return !!panel;
            }
            if (!openHash()) show('overview', false);
            window.addEventListener('hashchange', openHash);
            bar.addEventListener('click', function (e) {
                var t = e.target.closest('[data-rd-tab]');
                if (t) show(t.dataset.rdTab, false);
            });
            bar.addEventListener('keydown', function (e) {
                var i = tabs.indexOf(document.activeElement);
                if (i < 0) return;
                var next = e.key === 'ArrowRight' ? (i + 1) % tabs.length : e.key === 'ArrowLeft' ? (i - 1 + tabs.length) % tabs.length : e.key === 'Home' ? 0 : e.key === 'End' ? tabs.length - 1 : -1;
                if (next < 0) return;
                e.preventDefault();
                show(tabs[next].dataset.rdTab, true);
            });
        })();
    </script>
</x-app-layout>
