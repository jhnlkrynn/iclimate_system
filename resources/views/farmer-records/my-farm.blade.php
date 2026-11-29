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
            <span>{{ __('farmer.my_farm_page.printed', ['date' => $printedAt->format('M j, Y g:i A')]) }}</span>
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
                            <li class="ffm-card @if ($f['current']) is-current @endif" data-farm-card="{{ $f['id'] }}">
                                <div class="ffm-card-head">
                                    <h3>{{ $f['name'] }}</h3>
                                    <div class="ffm-badges">
                                        @if ($f['primary'])<span class="fad-badge is-good">{{ __('farms.primary') }}</span>@endif
                                        @if ($f['current'])<span class="fad-badge is-info">{{ __('farms.current') }}</span>@endif
                                        @if (($f['verification_status'] ?? 'approved') === 'pending')
                                            <span class="fad-badge is-watch" data-farm-verification-badge="pending">{{ app()->getLocale() === 'fil' ? 'Naghihintay ng pagsusuri ng MAO' : 'Pending MAO review' }}</span>
                                        @elseif (($f['verification_status'] ?? 'approved') === 'rejected')
                                            <span class="fad-badge is-danger" data-farm-verification-badge="rejected">{{ app()->getLocale() === 'fil' ? 'Tinanggihan' : 'Rejected' }}</span>
                                        @else
                                            <span class="fad-badge is-good" data-farm-verification-badge="approved">{{ app()->getLocale() === 'fil' ? 'Aprubado' : 'Approved' }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if (($f['verification_status'] ?? 'approved') === 'rejected' && ! empty($f['rejection_reason']))
                                    <p class="small text-danger mb-1" data-farm-rejection-reason>{{ app()->getLocale() === 'fil' ? 'Dahilan:' : 'Reason:' }} {{ $f['rejection_reason'] }}</p>
                                @endif
                                <p class="ffm-card-place">{{ $f['barangay'] ? __('farms.location_line', ['barangay' => $f['barangay']]) : __('farms.no_barangay') }}@if ($f['location']) · {{ $f['location'] }}@endif</p>
                                <p class="ffm-card-size">{{ $f['size']['text'] }}@if ($f['size']['note'])<small>{{ $f['size']['note'] }}</small>@endif</p>
                                @if ($f['association'])
                                    <p class="ffm-card-assoc" data-farm-association="{{ $f['association']['state'] }}">
                                        {{ __('farms.association.card.'.$f['association']['state'], ['name' => $f['association']['name']]) }}
                                        @if ($f['association']['note'] && $f['association']['state'] === 'not_member')<small class="d-block fad-m-small">{{ __('farms.association.card.note', ['note' => $f['association']['note']]) }}</small>@endif
                                        @if ($f['association']['set_by_mao'] ?? false)<small class="d-block fad-m-small" data-association-set-by-mao>{{ __('farms.association.card.set_by_mao') }}</small>@endif
                                    </p>
                                @endif
                                <div class="ffm-card-actions">
                                    <a class="fad-btn is-quiet is-compact" href="{{ route('farmer.farms.edit', $f['id']) }}">
                                        {{ ($f['verification_status'] ?? 'approved') === 'rejected' ? (app()->getLocale() === 'fil' ? 'Ayusin at ipasa muli' : 'Fix and resubmit') : __('farms.edit') }}
                                    </a>
                                    <form method="POST" action="{{ route('farmer.farms.destroy', $f['id']) }}"
                                        data-ic-confirm="{{ count($farms) === 1 ? __('farms.remove_only_confirm', ['name' => $f['name']]) : __('farms.remove_confirm', ['name' => $f['name']]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="fad-btn is-quiet is-compact ffm-remove">
                                            {{ ($f['verification_status'] ?? 'approved') === 'pending' ? (app()->getLocale() === 'fil' ? 'Kanselahin' : 'Cancel submission') : __('farms.remove') }}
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
            {{-- A farm without an association answer: asked here, under the farm list, one farm at a time
                 (it used to sit at the top of the Farmer Dashboard). --}}
            @if (! empty($associationPrompt))
                @include('dashboards.farmer.association-prompt', ['prompt' => $associationPrompt])
            @endif
            {{-- Archived farms (removed, or archived when the account was closed): Restore brings one back, plans and map included. --}}
            @if (($archivedFarms ?? collect())->isNotEmpty())
                <section class="frec-panel fmf-no-print" aria-labelledby="ffmArchivedTitle" data-archived-farms>
                    <div class="frec-panel-head"><h2 id="ffmArchivedTitle">{{ __('farms.archived_title') }}</h2></div>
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
        @endif

        @if (! $available || $current)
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
                            <th scope="col">{{ app()->getLocale() === 'fil' ? 'Variety' : 'Variety' }}</th>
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
                            <th scope="col" class="is-num">{{ __('farmer.my_farm_page.yield') }} (t/ha)</th>
                            <th scope="col">{{ __('farmer.harvest_timing.label') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($harvests as $row)
                                <tr>
                                    <th scope="row" data-label="{{ __('farmer.my_farm_page.harvested_on') }}">{{ $date($row['harvested_on']) }}</th>
                                    <td data-label="{{ __('farmer.my_farm_page.planted') }}">{{ $date($row['planting_date']) }}</td>
                                    <td data-label="{{ __('farmer.my_farm_page.season') }}">{{ $row['season'] ?? '—' }}</td>
                                    <td class="is-num" data-label="{{ __('farmer.my_farm_page.yield') }} (t/ha)">{{ number_format($row['yield'], 2) }}</td>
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
