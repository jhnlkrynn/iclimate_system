<x-app-layout>
    {{-- Rice Varieties for farmers and MAO (RiceVarietyController::index). Farmers: "My Planted Variety" and the catalog;
         MAO: the catalog and "Planted in my barangays" (read-only). The catalog is filtered on the server (links and a
         GET form), so it works without scripts; a card opens the Variety Details pop-up (_details-modal). --}}
    @include('rice-varieties._fonts')
    @php
        $day = fn ($date) => $date ? $date->locale(app()->getLocale())->translatedFormat('M j, Y') : '—';
    @endphp

    <div class="fad rv-page" data-rv-page>
        {{-- 2026-11 redesign: title block with the official source on the right. --}}
        <header class="rd-title rd-rv-title">
            <div>
                @php $rdMaoRv = auth()->user()->isMao(); @endphp
                <p class="rd-eyebrow">{{ $rdMaoRv ? 'Municipal seed reference' : __('redesign.varieties.eyebrow') }}</p>
                <h1>{{ __('rice_varieties.title') }}</h1>
                <p class="rd-title-sub">{{ $rdMaoRv ? 'Maintain the NSIC catalog used in farmer planting plans and municipal recommendations.' : __('rice_varieties.intro') }}</p>
            </div>
            <div class="rd-rv-source">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>
                <span><strong>{{ __('redesign.varieties.official_source') }}</strong>@include('rice-varieties._source')</span>
            </div>
        </header>
        @if (auth()->user()->isMao())
            {{-- 2026-11 Figma "Dashboard Redesign": the Catalog management banner and the catalog's type counts. --}}
            <section class="rd-rv-manage" aria-label="Catalog management">
                <div>
                    <p class="rd-rv-manage-eyebrow">Catalog management</p>
                    <h2>Keep local variety guidance current</h2>
                    <p>Review official records, add municipal notes, and control which varieties staff recommend to farmers.</p>
                </div>
                <div class="rd-rv-manage-actions">
                    <a class="rv-btn is-quiet" href="{{ route('rice-varieties.index', ['manage' => 1]) }}">{{ app()->getLocale() === 'fil' ? 'Pamahalaan ang mga binhi' : 'Manage varieties' }}</a>
                    @can('create', \App\Models\RiceVariety::class)<a class="rv-btn is-primary" href="{{ route('rice-varieties.create') }}">Add variety record</a>@endcan
                </div>
            </section>
            @if (is_array($typeCounts ?? null))
                @php
                    $rvTotal = array_sum($typeCounts);
                    $rvHybrid = (int) ($typeCounts['Hybrid'] ?? 0);
                    $rvInbred = (int) ($typeCounts['Inbred'] ?? 0) + (int) ($typeCounts['Inbred GM/Biotech'] ?? 0);
                    $rvPct = fn (int $n) => $rvTotal > 0 ? round($n / $rvTotal * 100).'% of catalog' : '';
                @endphp
                <section class="rd-rv-kpis" aria-label="Catalog summary">
                    <article><small>NSIC varieties</small><strong>{{ number_format($rvTotal) }}</strong><span>Active in the catalog</span></article>
                    <article><small>Hybrid records</small><strong>{{ number_format($rvHybrid) }}</strong><span>{{ $rvPct($rvHybrid) }}</span></article>
                    <article><small>Inbred records</small><strong>{{ number_format($rvInbred) }}</strong><span>{{ $rvPct($rvInbred) }}</span></article>
                    <article><small>Other types</small><strong>{{ number_format(max(0, $rvTotal - $rvHybrid - $rvInbred)) }}</strong><span>Traditional and unlisted types</span></article>
                </section>
            @endif
        @endif

        @if ($isFarmer && $myVariety)
            {{-- A. My Planted Variety --}}
            @if ($myVariety['variety'] && $myVariety['harvest'])
                <section class="rv-mine" aria-labelledby="rvMineTitle" data-rv-mine>
                    <div class="rv-mine-head">
                        <div>
                            <span class="rv-kicker" id="rvMineTitle">{{ __('rice_varieties.my_variety.title') }}</span>
                            <h2 class="rv-mine-name">
                                <button type="button" class="rv-linkish" data-rv-open="{{ $myVariety['variety']->id }}" data-rv-name="{{ $myVariety['variety']->variety_name }}">{{ $myVariety['variety']->variety_name }}</button>
                            </h2>
                            @if ($myVariety['variety']->nsic_reg_no)<span class="rv-pill-mono is-light">{{ $myVariety['variety']->nsicLabel() }}</span>@endif
                        </div>
                        <a class="rv-btn is-quiet" href="{{ $myVariety['change_url'] }}">{{ __('rice_varieties.my_variety.change') }}</a>
                    </div>

                    <div class="rv-mine-dates">
                        <div>
                            <span class="rv-muted">{{ __('rice_varieties.my_variety.planted_on', ['date' => $day($myVariety['planted'])]) }}</span>
                            <span class="rv-mine-label">{{ __('rice_varieties.my_variety.expected') }}</span>
                            <strong class="rv-mine-date" data-rv-mine-date>{{ $day($myVariety['harvest']) }}</strong>
                            @if ($myVariety['window'])<span class="rv-mine-window">{{ __('rice_varieties.my_variety.window', ['range' => $myVariety['window']]) }}</span>@endif
                        </div>
                        <div class="rv-countdown" data-rv-countdown>
                            @if ($myVariety['days_left'] > 0)
                                <strong>{{ $myVariety['days_left'] }}</strong>
                                <span>{{ trans_choice('rice_varieties.my_variety.to_go', $myVariety['days_left']) }}</span>
                            @elseif ($myVariety['days_left'] === 0)
                                <span>{{ __('rice_varieties.my_variety.due_today') }}</span>
                            @else
                                <span>{{ trans_choice('rice_varieties.my_variety.past', abs($myVariety['days_left'])) }}</span>
                            @endif
                        </div>
                    </div>

                    {{-- Planting → harvest with today marked; the last ~30 days ripening, the 30 before reproductive. --}}
                    <div class="rv-progress" role="img" aria-label="{{ trans_choice('rice_varieties.my_variety.days_to_go', max(0, $myVariety['days_left'])) }}">
                        <div class="rv-progress-track">
                            @foreach ($myVariety['stages'] as $stage)
                                <span class="rv-progress-stage is-{{ $stage['key'] }}" style="left: {{ $stage['from'] }}%; width: {{ max(0, $stage['to'] - $stage['from']) }}%"></span>
                            @endforeach
                            <span class="rv-progress-done" style="width: {{ $myVariety['progress'] }}%"></span>
                            <span class="rv-progress-today" style="left: {{ $myVariety['progress'] }}%"><span>{{ __('rice_varieties.my_variety.today') }}</span></span>
                        </div>
                        <div class="rv-progress-labels">
                            @foreach ($myVariety['stages'] as $stage)
                                @if ($stage['to'] - $stage['from'] > 0)
                                    <span class="is-{{ $stage['key'] }}" style="flex-grow: {{ max(1, $stage['to'] - $stage['from']) }}">{{ __('rice_varieties.my_variety.stages.'.$stage['key']) }}</span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    @if ($myVariety['basis'])<p class="rv-muted rv-basis" data-rv-basis-text>{{ $myVariety['basis'] }}</p>@endif
                </section>
            @else
                <section class="rv-prompt" aria-labelledby="rvPromptTitle" data-rv-prompt>
                    <svg class="rv-prompt-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21V11m0 0c0-3.5 2.5-6 6-6 0 3.5-2.5 6-6 6Zm0 0c0-3-2-5.5-5.5-5.5C6.5 9 9 11 12 11Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <div>
                        <p class="rd-eyebrow">{{ __('redesign.varieties.plan_eyebrow') }}</p>
                        <h2 id="rvPromptTitle">{{ __('rice_varieties.prompt.title') }}</h2>
                        <p>{{ __('rice_varieties.prompt.text') }}</p>
                    </div>
                    <a class="rv-btn is-primary" href="{{ route('farmer.planting-schedules.edit', $myVariety['plan']) }}">{{ __('rice_varieties.prompt.button') }}</a>
                    {{-- 2026-11 Figma "Dashboard Redesign": a plain tip beside the question. --}}
                    <aside class="rd-rv-tip">
                        <p class="rd-eyebrow">{{ app()->getLocale() === 'fil' ? 'Mabuting malaman' : 'Good to know' }}</p>
                        <p>{{ app()->getLocale() === 'fil' ? 'Ang mas maikling gulang ay nakababawas sa panganib ng panahon sa huling bahagi ng season.' : 'Shorter maturity can reduce exposure to late-season weather.' }}</p>
                    </aside>
                </section>
            @endif
        @endif

        {{-- B. Variety catalog --}}
        <section class="rv-catalog" aria-labelledby="rvCatalogTitle">
            <div class="rv-section-head">
                <p class="rd-eyebrow">{{ auth()->user()->isMao() ? 'Catalog records' : __('redesign.varieties.browse') }}</p>
                <h2 id="rvCatalogTitle">{{ __('rice_varieties.catalog.title') }}</h2>
                @if (auth()->user()->isMao() && $varieties)
                    <p class="rd-rv-showing">Showing {{ $varieties->count() }} of {{ number_format($varieties->total()) }} varieties</p>
                @endif
                {{-- 2026-11 Figma "Dashboard Redesign": the catalog count and a quick All / Hybrid / Inbred switch (the same
                     "type" filter as the Filters panel, so search and sort are kept). --}}
                @if ($varieties)
                    <span class="rd-rv-count"><strong>{{ number_format($varieties->total()) }}</strong> {{ app()->getLocale() === 'fil' ? 'barayti' : 'varieties' }}</span>
                    <nav class="rd-rv-type" aria-label="{{ app()->getLocale() === 'fil' ? 'Uri ng palay' : 'Variety type' }}">
                        @foreach (['' => app()->getLocale() === 'fil' ? 'Lahat' : 'All', 'Hybrid' => 'Hybrid', 'Inbred' => 'Inbred'] as $rvType => $rvLabel)
                            @php $rvOn = (string) ($filters['type'] ?? '') === $rvType; @endphp
                            <a href="{{ route('rice-varieties.index', array_filter(array_merge(request()->except(['type', 'page']), ['type' => $rvType]), fn ($v) => $v !== '' && $v !== null)) }}" @class(['is-active' => $rvOn]) @if ($rvOn) aria-current="true" @endif>{{ $rvLabel }}</a>
                        @endforeach
                    </nav>
                @endif
                <dl class="rd-rv-type-guide">
                    <div><dt><span class="rv-type-pill is-hybrid">{{ __('rice_varieties.types.Hybrid') }}</span></dt><dd>{{ __('rice_varieties.type_meanings.Hybrid') }}</dd></div>
                    <div><dt><span class="rv-type-pill is-inbred">{{ __('rice_varieties.types.Inbred') }}</span></dt><dd>{{ __('rice_varieties.type_meanings.Inbred') }}</dd></div>
                </dl>
            </div>

            {{-- Same toolbar as the IT list: search, sort, Filters (closed until opened), removable filter chips. --}}
            @include('rice-varieties._toolbar', ['filters' => $filters, 'total' => $varieties?->total() ?? 0])

            @if ($varieties && $varieties->isNotEmpty())
                <ul class="rv-cards" data-live-region="varieties" data-live-areas="varieties">
                    @foreach ($varieties as $variety)
                        <li>
                            <button type="button" class="rv-card" data-rv-open="{{ $variety->id }}" data-rv-name="{{ $variety->variety_name }}" aria-label="{{ __('rice_varieties.catalog.open', ['name' => $variety->displayName()]) }}">
                                <span class="rv-card-top">
                                    <span class="rd-rv-leaf" aria-hidden="true"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 6 18 2 18 2c1 6.3-1.7 11.2-7 12"/><path d="M2 21c0-3 1.85-5.36 5.08-6.94C9.47 12.9 12.5 12 16 12"/></svg></span>
                                    @php $rvNameParts = preg_match('/^(.+?)\s*(\([^()]+\))$/u', (string) $variety->variety_name, $rvM) ? [$rvM[1], $rvM[2]] : [$variety->variety_name, null]; @endphp
                                    <span class="rv-card-name">{{ $rvNameParts[0] }}@if ($rvNameParts[1]) <small>{{ $rvNameParts[1] }}</small>@endif</span>
                                    @if ($variety->typeKey())<span class="rv-type-pill is-{{ $variety->typeKey() }}">{{ __('rice_varieties.types.'.$variety->variety_type) }}</span>@endif
                                </span>
                                <span class="rv-card-meta"><span class="rv-mono">{{ $variety->nsicLabel() ?: '—' }}</span>@if ($variety->year_approved)<span>· {{ $variety->year_approved }}</span>@endif</span>
                                <span class="rv-card-figures">
                                    <span><small>{{ __('rice_varieties.catalog.avg_yield') }}</small><strong>{{ $variety->yield_typical ? number_format($variety->yield_typical / 1000, 1).' '.__('rice_varieties.units.t_ha') : __('rice_varieties.catalog.no_data') }}</strong></span>
                                    <span><small>{{ __('rice_varieties.catalog.maturity_days') }}</small><strong class="rv-card-maturity">@if ($variety->maturityClass())<span class="rv-dot is-{{ $variety->maturityClass() }}" title="{{ __('rice_varieties.maturity_bands.'.$variety->maturityClass()) }}"></span>@endif{{ $variety->maturity_typical ? $variety->maturity_typical.' '.__('rice_varieties.units.days') : __('rice_varieties.catalog.no_data') }}</strong></span>
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
                @include('rice-varieties._pager', ['page' => $varieties])
            @elseif ($notLoaded && ! $filtering)
                <div class="rv-empty" data-rv-not-loaded>
                    <p>{{ __('rice_varieties.catalog.unavailable') }}</p>
                </div>
            @else
                <div class="rv-empty" data-rv-no-match>
                    <p>{{ __('rice_varieties.catalog.empty') }}</p>
                    <a class="rv-btn is-quiet" href="{{ route('rice-varieties.index') }}">{{ __('rice_varieties.catalog.clear') }}</a>
                </div>
            @endif
        </section>

        @if ($planted !== null)
            @include('rice-varieties._planted', ['planted' => $planted, 'plantedSort' => $plantedSort, 'day' => $day])
        @endif

        @include('rice-varieties._details-modal')
    </div>
</x-app-layout>
