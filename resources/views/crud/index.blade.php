<x-app-layout>
    @if ($routeName === 'farmer-profiles')
        <style>
            .farmer-org-chart-shell { position: relative; overflow-x: auto; overflow-y: hidden; padding: .25rem; }
            .farmer-org-chart-inner { min-width: 320px; width: 100%; height: 380px; }
            .farmer-org-chart-inner canvas { width: 100% !important; height: 100% !important; }
            .farmer-org-chart-state { color: #64748B; font-size: .85rem; font-weight: 600; }
            .farmer-org-legend { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: .4rem .5rem; margin-top: .65rem; padding-top: .6rem; border-top: 1px solid rgb(var(--sage-700-rgb) / .2); max-height: 180px; overflow-y: auto; }
            .farmer-org-legend-item { appearance: none; width: 100%; display: grid; grid-template-columns: 12px minmax(0, 1fr) auto; align-items: center; gap: .45rem; min-width: 0; padding: .35rem .5rem; border: 1px solid rgba(0,0,0,.08); border-radius: 6px; background: #fff; color: #1F2937; font-family: 'Inter', system-ui, sans-serif; font-size: .78rem; line-height: 1.3; text-align: left; cursor: pointer; transition: background .15s, border-color .15s; }
            .farmer-org-legend-item:hover { border-color: rgb(var(--sage-800-rgb) / .4); background: rgba(247,251,248,.9); }
            .farmer-org-legend-item:focus-visible { outline: 2px solid rgb(var(--sage-700-rgb) / .28); outline-offset: 2px; border-color: var(--sage-700); }
            .farmer-org-legend-swatch { width: 12px; height: 12px; border-radius: 3px; border: 1px solid rgb(var(--sage-950-rgb) / .2); flex-shrink: 0; }
            .farmer-org-legend-name { min-width: 0; overflow-wrap: anywhere; line-height: 1.3; }
            .farmer-org-legend-count { color: #1F2937; font-size: .8rem; font-weight: 800; white-space: nowrap; }
            .farmer-org-chart-status { margin-top: .5rem; color: #1F2937; font-size: .82rem; font-weight: 600; }
            @media (max-width: 575.98px) { .farmer-org-legend { grid-template-columns: 1fr; } }
        </style>
    @endif

    @php
        /** @var \Illuminate\Pagination\LengthAwarePaginator $records */
        // 2026-11 Figma "Dashboard Redesign" (MAO): Climate records / Rice production get the records hero, summary cards,
        // an open filter card and a "Database" heading. Other lists on this view are unchanged.
        $rdRec = in_array($routeName, ['climate-records', 'rice-productions', 'farmer-profiles'], true) && auth()->user()?->role === \App\Models\User::ROLE_MAO;
        $rdCopy = [
            'farmer-profiles' => ['Farmer profiles', 'Find, review, and maintain registered farmer and farm records.', 'Municipal farmer registry', 'registered'],
            'climate-records' => ['Climate records', 'Review monthly rainfall, temperature, and humidity observations.'],
            'rice-productions' => ['Harvest records', 'Manage municipal yield, planted area, and harvest totals.'],
        ][$routeName] ?? null;
    @endphp
    <section @class(['page-hero', 'rd-rec-hero' => $rdRec])>
        <div class="d-flex flex-column flex-xl-row justify-content-between gap-3 align-items-xl-end">
            <div>
                <div class="eyebrow mb-2">{{ $rdRec ? ($rdCopy[2] ?? 'Municipal records') : 'Records' }}</div>
                <h1 class="h2 fw-bold mb-2">{{ $rdRec ? $rdCopy[0] : $title.'s' }}</h1>
                <p class="mb-0" style="color: var(--ic-ink-mid);">{{ $rdRec ? $rdCopy[1] : 'Find, view, and update records here.' }}</p>
                @if ($rdRec)
                    <div class="rd-staff-chips"><span class="rd-staff-chip">@include('dashboards.mao.icon', ['name' => $routeName === 'farmer-profiles' ? 'farmers' : 'report']){{ number_format(isset($allRows) ? count($allRows) : $records->total()) }} {{ $rdCopy[3] ?? 'records' }}</span></div>
                @endif
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 align-self-start align-self-xl-end action-cluster">
                @if ($routeName === 'notifications')
                    <form method="POST" action="{{ route('notifications.mark-all-read') }}" data-loading="true">
                        @csrf
                        <button class="btn btn-outline-primary" type="submit" data-loading-text="Updating...">Mark All Read</button>
                    </form>
                @endif
                @if ($printable ?? false)
                    {{-- Opens the print page with every row that matches the current search and filters. --}}
                    <a class="btn btn-outline-light" href="{{ route($routeName.'.index', array_merge(request()->except(['page', 'print']), ['print' => 1])) }}" target="_blank" rel="noopener" data-print-list data-fast-nav-bound="true">Print</a>
                @endif
                {{-- Manuscript – Naicel (2026-10-08): CSV import for climate and production records. --}}
                @if ($canManage && isset(\App\Http\Controllers\RecordValidationController::TYPES[$routeName]))
                    <a class="btn btn-outline-light" href="{{ route('records.import', $routeName) }}" data-record-import>Import CSV</a>
                @endif
                @if ($canManage)
                    <a class="btn btn-light" href="{{ route($routeName.'.create') }}">Create {{ $title }}</a>
                @endif
            </div>
        </div>
    </section>

    @if (in_array($routeName, ['climate-records', 'rice-productions'], true))
        {{-- Records (2026-10): Climate Records and Harvest Records (named Rice Production until 2026-12-30, panel wording) are two tabs of one sidebar item. --}}
        <nav class="ic-tabs mb-4" aria-label="Records" data-records-tabs>
            @foreach (['climate-records' => 'Climate Records', 'rice-productions' => 'Harvest Records'] as $tabRoute => $tabLabel)
                <a href="{{ route($tabRoute.'.index') }}" @class(['ic-tab', 'is-active' => $routeName === $tabRoute]) @if ($routeName === $tabRoute) aria-current="page" @endif>{{ $tabLabel }}</a>
            @endforeach
            {{-- Manuscript – Naicel (2026-10-08): Barangays (location, rice area, risk classification) is a third tab for the MAO. --}}
            @if (auth()->user()?->role === \App\Models\User::ROLE_MAO && \Illuminate\Support\Facades\Route::has('mao.barangays.index'))
                <a href="{{ route('mao.barangays.index') }}" class="ic-tab">Barangays</a>
            @endif
            @if (auth()->user()?->role === \App\Models\User::ROLE_MAO && \Illuminate\Support\Facades\Route::has('reports.index'))
                <a href="{{ route('reports.index') }}" class="ic-tab">Reports</a>
            @endif
        </nav>
    @endif
    @if ($rdRec && $routeName !== 'farmer-profiles')
        @php
            // Summary cards from every row of this list (all sources), not only the current page.
            $rdRows = collect($allRows ?? []);
            $rdNum = fn ($v) => is_string($v) ? (float) str_replace(',', '', $v) : (float) $v;
            if ($routeName === 'climate-records') {
                $rdYears = $rdRows->pluck('year')->filter()->map(fn ($y) => (int) $y);
                $rdSource = $rdRows->pluck('source')->filter()->countBy()->sortDesc()->keys()->first();
                $rdCards = [
                    ['Total records', number_format($rdRows->count())],
                    ['Months covered', number_format($rdRows->map(fn ($r) => ($r->year ?? '').'-'.($r->month ?? ''))->unique()->count())],
                    ['Date range', $rdYears->isEmpty() ? '—' : ($rdYears->min() === $rdYears->max() ? (string) $rdYears->min() : $rdYears->min().'–'.$rdYears->max())],
                    ['Primary source', $rdSource ? \App\Services\Climate\ClimateRecordHistory::displaySource($rdSource) : '—'],
                ];
            } else {
                $rdLatest = $rdRows->pluck('year')->filter()->map(fn ($y) => (int) $y)->max();
                // The published dataset and the MAO's entered rows describe the same harvests: total one of them, never
                // both (the dataset when it has totals for the year, else the entered rows). Area = planted area.
                $rdYearAll = $rdRows->filter(fn ($r) => (int) ($r->year ?? 0) === $rdLatest);
                $rdDataset = $rdYearAll->filter(fn ($r) => ($r->is_source_dataset ?? false) && $rdNum($r->total_production ?? 0) > 0);
                $rdYearRows = $rdDataset->isNotEmpty() ? $rdDataset : $rdYearAll->reject(fn ($r) => $r->is_source_dataset ?? false);
                $rdTons = $rdYearRows->sum(fn ($r) => $rdNum($r->total_production ?? 0));
                $rdArea = $rdYearRows->sum(fn ($r) => $rdNum($r->area_hectares ?? 0));
                $rdFmt = fn (float $v, int $d = 1) => rtrim(rtrim(number_format($v, $d), '0'), '.');
                $rdCards = [
                    ['Production records', number_format($rdRows->count())],
                    [$rdLatest ? $rdLatest.' harvest' : 'Latest harvest', $rdTons > 0 ? $rdFmt($rdTons).' t' : '—'],
                    [$rdLatest ? $rdLatest.' area planted' : 'Area planted', $rdArea > 0 ? $rdFmt($rdArea).' ha' : '—'],
                    [$rdLatest ? $rdLatest.' average yield' : 'Average yield', $rdTons > 0 && $rdArea > 0 ? number_format($rdTons / $rdArea, 2).' t/ha' : '—'],
                ];
            }
        @endphp
        <section class="rd-rec-kpis" aria-label="Summary">
            @foreach ($rdCards as $i => [$rdLabel, $rdValue])
                <article @class(['rd-rec-kpi', 'is-primary' => $i === 0])><small>{{ $rdLabel }}</small><strong>{{ $rdValue }}</strong></article>
            @endforeach
        </section>
    @endif
    {{-- Manuscript – Naicel (2026-10-08): Farmers and Farmer Approvals are two tabs of one sidebar item. --}}
    @if ($routeName === 'farmer-profiles')
        @include('partials.manuscript-tabs', ['group' => 'farmers', 'label' => 'Farmers'])
    @endif
    @if ($routeName === 'field-reports')
        {{-- Unresolved field issues (moved here from the former Operations page): everything not yet Resolved. --}}
        @php $unresolvedOnly = request()->boolean('unresolved'); @endphp
        <nav class="ic-tabs mb-4" aria-label="Show field reports" data-field-report-tabs>
            <a href="{{ route('field-reports.index') }}" @class(['ic-tab', 'is-active' => ! $unresolvedOnly]) @if (! $unresolvedOnly) aria-current="page" @endif>All</a>
            <a href="{{ route('field-reports.index', ['unresolved' => 1]) }}" @class(['ic-tab', 'is-active' => $unresolvedOnly]) @if ($unresolvedOnly) aria-current="page" @endif>
                Unresolved<span class="ic-tab-count">{{ number_format($unresolvedCount ?? 0) }}</span>
            </a>
        </nav>
    @endif

    @if ($routeName === 'farmer-profiles' && isset($farmerOrganizationSummary))
        @php
            $orgLabels = (array) ($farmerOrganizationChart['labels'] ?? []);
            $orgCounts = (array) ($farmerOrganizationChart['counts'] ?? []);
            $orgEntries = collect($orgLabels)->map(function ($label, $index) use ($orgCounts): array {
                $name = $label === 'None' ? 'No Organization' : (string) $label;

                return ['name' => $name, 'count' => (int) ($orgCounts[$index] ?? 0)];
            });
            $noOrgCount = (int) ($farmerOrganizationSummary['farmersWithoutOrganization']
                ?? $orgEntries->firstWhere('name', 'No Organization')['count']
                ?? 0);
            $namedOrgs = $orgEntries
                ->reject(fn (array $entry): bool => $entry['name'] === 'No Organization')
                ->sortByDesc('count')
                ->values();
            $orgCount = (int) ($farmerOrganizationSummary['totalOrganizations'] ?? $namedOrgs->count());
            $topOrg = $namedOrgs->first();
            $maxOrgCount = max(1, (int) ($topOrg['count'] ?? 1));
        @endphp
        <details @class(['ic-collapse mb-4', 'rd-rec-filters rd-fp-org' => $rdRec]) open>
            <summary>
                <span class="ic-collapse-title">
                    Farmers by Organization
                    <span class="ic-collapse-count">{{ number_format((int) ($farmerOrganizationSummary['totalFarmers'] ?? 0)) }}</span>
                </span>
            </summary>
            <div class="card no-lift" data-association-kpis>
                <div class="card-body p-4">
                    @if ($rdRec)
                        <x-rd.sec-head eyebrow="Registry structure" title="Farmers by association" sub="Registered farmers grouped by their Farmer's Association.">
                            {{ number_format(max(0, (int) ($farmerOrganizationSummary['totalFarmers'] ?? 0) - $noOrgCount)) }} affiliated · {{ number_format($noOrgCount) }} unaffiliated
                        </x-rd.sec-head>
                    @else
                    <p class="text-muted small mb-3">Registered farmers grouped by their Farmer's Association.</p>
                    @endif
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-lg-3">
                            <div class="border rounded-3 p-3 h-100 bg-white">
                                <div class="text-uppercase text-muted fw-semibold" style="font-size: .72rem; letter-spacing: .05em;">Total Farmers</div>
                                <div class="fw-bold text-dark mt-2 lh-1" style="font-size: 1.75rem; color: #111827;">{{ number_format((int) ($farmerOrganizationSummary['totalFarmers'] ?? 0)) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="border rounded-3 p-3 h-100 bg-white">
                                <div class="text-uppercase text-muted fw-semibold" style="font-size: .72rem; letter-spacing: .05em;">Associations</div>
                                <div class="fw-bold text-dark mt-2 lh-1" style="font-size: 1.75rem; color: #111827;">{{ number_format($orgCount) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="border rounded-3 p-3 h-100 bg-white">
                                <div class="text-uppercase text-muted fw-semibold" style="font-size: .72rem; letter-spacing: .05em;">Top Association</div>
                                <div class="fw-bold text-dark mt-2" style="font-size: .92rem; line-height: 1.35; color: #111827;">{{ $topOrg['name'] ?? '—' }}</div>
                                @if (! empty($topOrg))
                                    <div class="small fw-semibold mt-1" style="color: #111827;">{{ number_format((int) ($topOrg['count'] ?? 0)) }} farmers</div>
                                @endif
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="border rounded-3 p-3 h-100 bg-white">
                                <div class="text-uppercase text-muted fw-semibold" style="font-size: .72rem; letter-spacing: .05em;">No Organization</div>
                                <div class="fw-bold text-dark mt-2 lh-1" style="font-size: 1.75rem; color: #111827;">{{ number_format($noOrgCount) }}</div>
                            </div>
                        </div>
                    </div>
                    @if ($namedOrgs->isNotEmpty())
                        <style>
                            .ic-org-kpi-grid { display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); gap: 10px; }
                            @media (min-width: 576px) { .ic-org-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
                            @media (min-width: 1200px) { .ic-org-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
                        </style>
                        <div class="ic-org-kpi-grid">
                            @foreach ($namedOrgs as $orgEntry)
                                <div class="border rounded-3 px-3 py-2 bg-white d-flex flex-column justify-content-between gap-2" style="min-width: 0;">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <span class="small fw-semibold text-dark" style="line-height: 1.35; color: #111827;">{{ $orgEntry['name'] }}</span>
                                        <span class="rounded-pill flex-shrink-0 fw-bold" style="background: #f1f5f9; color: #111827; font-size: .8rem; white-space: nowrap; padding: 3px 10px;">{{ number_format($orgEntry['count']) }}</span>
                                    </div>
                                    <div style="height: 4px; border-radius: 999px; background: #e5e7eb; overflow: hidden;">
                                        <div style="height: 100%; width: {{ round(($orgEntry['count'] / $maxOrgCount) * 100) }}%; background: #111827; border-radius: 999px;"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </details>
    @endif

    {{-- Panel revision 4.4 B: a list limited to the MAO user's barangays says so. --}}
    @if (! empty($coverageBarangays))
        <p class="coverage-note" data-coverage-note>Showing records for your barangays: <strong>{{ implode(', ', $coverageBarangays) }}</strong>. Switch to the municipal view in the bar above to see all of Lian (read-only).</p>
    @endif
    {{-- Panel revision 1.4: find a farmer as you type (name, farmer ID, barangay or organization). --}}
    @if ($routeName === 'farmer-profiles' && $canManage && \Illuminate\Support\Facades\Route::has('farmers.search'))
        @include('partials.live-search', ['url' => route('farmers.search'), 'id' => 'farmerFinder', 'label' => 'Find a farmer', 'placeholder' => 'Type a name, farmer ID, barangay or organization', 'class' => 'mb-4'])
    @endif

    @php
        $activeFilterCount = (($search ?? '') !== '' ? 1 : 0)
            + collect(array_keys($filterable))->filter(fn ($field) => request()->filled($field))->count();
        $showRecordActions = ! in_array($routeName, ['climate-records', 'rice-productions'], true);
    @endphp
    <details @class(['ic-collapse', 'rd-rec-filters' => $rdRec]) @if($activeFilterCount || $rdRec) data-force-open="true" @endif @if ($rdRec) open @endif>
        <summary>
            <span class="ic-collapse-title">
                Filters
                @if($activeFilterCount)
                    <span class="ic-collapse-count">{{ $activeFilterCount }}</span>
                @endif
            </span>
        </summary>
        <div class="card filter-panel no-lift mb-4">
            <div class="card-body">
                {{-- Panel revision 1.4: results update as you type (resources/js/panel-revisions.js, data-live-filter). --}}
                <form class="row g-3 align-items-end" method="GET" action="{{ route($routeName.'.index') }}" data-live-filter data-text-none="No results found">
                    <div class="col-lg-{{ $filterable ? (empty($sortOptions) ? '4' : '3') : '8' }}">
                        <label class="form-label fw-semibold" for="crudSearch">Search</label>
                        <input class="form-control form-control-lg" id="crudSearch" type="search" name="search" value="{{ $search }}" autocomplete="off" placeholder="{{ $routeName === 'farmer-profiles' ? 'Name, farmer ID, barangay or organization' : 'Search '.strtolower($title).' records' }}">
                    </div>
                    @foreach ($filterable as $field => $options)
                        <div class="col-sm-6 col-lg-3">
                            <label class="form-label fw-semibold">{{ \Illuminate\Support\Str::headline($field) }}</label>
                            <select class="form-select form-select-lg" name="{{ $field }}">
                                <option value="">All</option>
                                @foreach ($options as $value => $label)
                                    @php $actual = is_int($value) ? $value : $value; @endphp
                                    <option value="{{ $actual }}" @selected(is_string(request($field)) && (string) request($field) === (string) $actual)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    @if (! empty($sortOptions))
                        <div class="col-sm-6 col-lg-3">
                            <label class="form-label fw-semibold" for="crudSort">Sort</label>
                            <select class="form-select form-select-lg" id="crudSort" name="sort">
                                @foreach ($sortOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-lg-auto d-flex gap-2">
                        <button class="btn btn-outline-primary btn-lg" type="submit" data-loading-text="Filtering...">Apply</button>
                        <a class="btn btn-outline-secondary btn-lg" href="{{ route($routeName.'.index') }}">Reset</a>
                    </div>
                </form>
            </div>
        </div>
    </details>

    {{-- data-live-region: rows others add or change appear without reloading (resources/js/live-page.js). --}}
    <div @class(['card no-lift', 'rd-rec-table' => $rdRec]) @if (! empty($liveAreas)) data-live-region="records" data-live-areas="{{ $liveAreas }}" @endif>
        <div @class(['card-header border-0 d-flex flex-column flex-md-row justify-content-between gap-2 py-3', 'rd-rec-head' => $rdRec])>
            <div class="fw-semibold">@if ($rdRec)<span class="rd-sh-eyebrow">{{ match ($routeName) { 'farmer-profiles' => 'Farmer registry', 'rice-productions' => 'Harvest records', default => 'Climate records' } }}</span>@endif Records</div>
            <div class="small text-muted">Showing {{ $records->firstItem() ?? 0 }}-{{ $records->lastItem() ?? 0 }} of {{ $records->total() }}</div>
        </div>
        @if ($records->count())
            <div class="table-responsive ic-table-hide-mobile">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            @foreach ($columns as $label)
                                <th>{{ $label }}</th>
                            @endforeach
                            @if ($showRecordActions)<th class="text-end">Actions</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($records as $record)
                            @php $recordKey = $record instanceof \Illuminate\Database\Eloquent\Model ? $record : data_get($record, 'id'); @endphp
                            <tr>
                                @foreach ($columns as $field => $label)
                                    <td>
                                        @if ($field === 'is_read')
                                            <span class="badge text-bg-{{ $record->is_read ? 'success' : 'warning' }}">{{ $record->is_read ? 'Read' : 'Unread' }}</span>
                                        {{-- Manuscript – Naicel (2026-10-08): Validated badge, with Validate / Undo for the MAO. --}}
                                        @elseif ($field === 'verification' && isset(\App\Http\Controllers\RecordValidationController::TYPES[$routeName]))
                                            @php $state = (string) data_get($record, $field); @endphp
                                            <span @class(['badge', 'text-bg-success' => $state === 'Validated', 'text-bg-warning' => $state === 'Not validated', 'text-bg-light' => $state === 'Published dataset'])>{{ $state }}</span>
                                            @if ($canManage && data_get($record, 'id') && $state !== 'Published dataset')
                                                <form class="d-inline" method="POST" action="{{ route($state === 'Validated' ? 'records.unvalidate' : 'records.validate', ['type' => $routeName, 'id' => data_get($record, 'id')]) }}" data-loading="true">
                                                    @csrf
                                                    <button class="btn btn-link btn-sm p-0 ms-1" type="submit" data-loading-text="Saving...">{{ $state === 'Validated' ? 'Undo' : 'Validate' }}</button>
                                                </form>
                                            @endif
                                        {{-- End Manuscript – Naicel --}}
                                        @elseif ($field === 'farm_type' && data_get($record, $field))
                                            <span class="badge text-bg-{{ data_get($record, $field) === 'Irrigated' ? 'info' : 'secondary' }}">{{ data_get($record, $field) }}</span>
                                        @else
                                            @php $value = data_get($record, $field); @endphp
                                            @if ($routeName === 'climate-records' && $field === 'source') @php $value = \App\Services\Climate\ClimateRecordHistory::displaySource($value); @endphp @endif
                                            @if ($field === 'role' && filled($value)){{ \App\Models\User::labelForRole((string) $value) }}@else{{ filled($value) ? $value : ($routeName === 'farmer-profiles' ? '' : (data_get($record, 'is_source_dataset') ? 'Not available' : 'Not set')) }}@endif
                                        @endif
                                    </td>
                                @endforeach
                                @if ($showRecordActions)<td class="text-end text-nowrap">
                                    @if (data_get($record, 'is_source_dataset'))
                                        {{-- A row read from a source dataset: read-only, so no View / Edit / Delete. --}}
                                        <span class="small text-muted" title="{{ data_get($record, 'source_note') }}">Dataset · read-only</span>
                                    @else
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route($routeName.'.show', $recordKey) }}" data-ic-view data-ic-size="normal" @if ($routeName === 'notifications') data-ic-notif-item @endif aria-haspopup="dialog">View</a>
                                    @if ($routeName === 'notifications' && ! $record->is_read)
                                        <form class="d-inline" method="POST" action="{{ route('notifications.mark-read', $record) }}" data-loading="true">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn btn-sm btn-outline-success" type="submit" data-loading-text="Updating...">Mark Read</button>
                                        </form>
                                    @endif
                                    @if ($canManage && $routeName === 'users')
                                        {{-- Users: Delete opens the Delete account dialog (a reason is required); a deleted row offers Restore. --}}
                                        @include('users._row-actions', ['user' => $record])
                                    @elseif ($canManage)
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route($routeName.'.edit', $recordKey) }}">Edit</a>
                                        <form class="d-inline" method="POST" action="{{ route($routeName.'.destroy', $recordKey) }}" data-loading="true" data-ic-confirm="Delete this record? This action cannot be undone.">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit" data-loading-text="Deleting...">Delete</button>
                                        </form>
                                    @endif
                                    @endif
                                </td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body ic-table-cards">
                @foreach ($records as $record)
                    @php $recordKey = $record instanceof \Illuminate\Database\Eloquent\Model ? $record : data_get($record, 'id'); @endphp
                    <div class="ic-table-card" data-crud-row-card>
                        @foreach ($columns as $field => $label)
                            <div class="ic-table-card-row">
                                <div class="ic-table-card-label">{{ $label }}</div>
                                <div class="ic-table-card-value {{ in_array($field, ['name', 'full_name', 'farmer_name', 'title', 'subject'], true) ? 'is-primary' : '' }} {{ $field === 'email' ? 'is-email' : '' }}" @if ($field === 'email') title="{{ data_get($record, $field) }}" @endif>
                                    @if ($field === 'is_read')
                                        <span class="badge text-bg-{{ $record->is_read ? 'success' : 'warning' }}">{{ $record->is_read ? 'Read' : 'Unread' }}</span>
                                    @elseif ($field === 'farm_type' && data_get($record, $field))
                                        <span class="badge text-bg-{{ data_get($record, $field) === 'Irrigated' ? 'info' : 'secondary' }}">{{ data_get($record, $field) }}</span>
                                    @else
                                        @php $value = data_get($record, $field); @endphp
                                        @if ($routeName === 'climate-records' && $field === 'source') @php $value = \App\Services\Climate\ClimateRecordHistory::displaySource($value); @endphp @endif
                                        @if ($field === 'role' && filled($value)){{ \App\Models\User::labelForRole((string) $value) }}@else{{ filled($value) ? $value : ($routeName === 'farmer-profiles' ? '' : (data_get($record, 'is_source_dataset') ? 'Not available' : 'Not set')) }}@endif
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        @if ($showRecordActions)<details class="ic-table-card-menu">
                            <summary aria-label="Actions">⋯</summary>
                            <div class="ic-table-card-actions">
                            @if (data_get($record, 'is_source_dataset'))
                                <span class="small text-muted" title="{{ data_get($record, 'source_note') }}">Dataset · read-only</span>
                            @else
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route($routeName.'.show', $recordKey) }}" data-ic-view data-ic-size="normal" @if ($routeName === 'notifications') data-ic-notif-item @endif aria-haspopup="dialog">View</a>
                            @if ($routeName === 'notifications' && ! $record->is_read)
                                <form method="POST" action="{{ route('notifications.mark-read', $record) }}" data-loading="true">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-sm btn-outline-success" type="submit" data-loading-text="Updating...">Mark Read</button>
                                </form>
                            @endif
                            @if ($canManage && $routeName === 'users')
                                @include('users._row-actions', ['user' => $record])
                            @elseif ($canManage)
                                <a class="btn btn-sm btn-outline-primary" href="{{ route($routeName.'.edit', $recordKey) }}">Edit</a>
                                <form method="POST" action="{{ route($routeName.'.destroy', $recordKey) }}" data-loading="true" data-ic-confirm="Delete this record? This action cannot be undone.">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" type="submit" data-loading-text="Deleting...">Delete</button>
                                </form>
                            @endif
                            @endif
                            </div>
                        </details>@endif
                    </div>
                @endforeach
            </div>
            <div class="card-body border-top d-flex justify-content-center justify-content-md-end">
                {{ $records->links() }}
            </div>
        @else
            <div class="card-body">
                <div class="empty-state text-center p-5">
                    <div class="h5 mb-2">{{ $activeFilterCount ? 'No results found' : 'No records found' }}</div>
                    <p class="text-muted mb-3">Try a different search or filter.</p>
                    <a class="btn btn-outline-primary" href="{{ route($routeName.'.index') }}">Clear Filters</a>
                </div>
            </div>
        @endif
    </div>
    @if ($routeName === 'farmer-profiles')
        {{-- [Mensahe] in the farmer pop-up: opens (or starts) the conversation through the existing Messages routes and
             shows that conversation page inside the pop-up. ponytail: an iframe of the Messages page (?embed=1 hides the
             menus), so sending, attachments and live updates are the real feature; build a native thread only if the
             frame proves too slow on phones. --}}
        <script @nonce>
            document.addEventListener('click', async (event) => {
                const button = event.target.closest('[data-mensahe]');
                if (!button || button.disabled) return;
                const modal = window.iClimateModal;
                const name = button.dataset.mensaheName || 'Farmer';
                button.disabled = true;
                try {
                    const response = await fetch(@json(route('messages.open')), {
                        method: 'POST', credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                        body: JSON.stringify({ recipient_id: button.dataset.mensahe }),
                    });
                    const data = await response.json();
                    if (!response.ok || !data.redirect) throw new Error('open');
                    const frame = document.createElement('iframe');
                    frame.src = data.redirect + '?embed=1';
                    frame.title = 'Messages with ' + name;
                    frame.className = 'fp-mensahe-frame';
                    modal.open({ title: 'Mensahe: ' + name, description: 'Private conversation with this farmer.', icon: 'info', size: 'wide', body: frame });
                } catch (error) {
                    button.disabled = false;
                    modal.open({ title: 'Mensahe', icon: 'danger', tone: 'danger', size: 'compact', body: '<p class="fad-m-body">The conversation could not be opened. Please try again.</p>' });
                }
            });
        </script>
        <style>
            .fp-farms { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
            .fp-farms li { display: grid; gap: 2px; padding: 10px 14px; border: 1px solid var(--line, #e3e8e5); border-radius: 6px; }
            .fp-farms span { font-size: .9375rem; color: var(--muted, #5b6660); }
            .fp-mensahe-frame { display: block; width: 100%; height: 100%; min-height: 60vh; border: 0; }
            .ic-modal .fad-m-scroll:has(> .fp-mensahe-frame) { padding: 0; display: block; }
        </style>
    @endif
    @if ($routeName === 'users' && $canManage)
        @include('users._delete-modal')
    @endif
</x-app-layout>
