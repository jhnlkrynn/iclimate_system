{{-- Panel revision 12: every month of the wet and the dry season, in full, on the MAO Dashboard and Farmer Home.
     The months come from the one season calendar (App\Support\RiceSeason). --}}
@php
    use App\Support\RiceSeason;
    $smMonth = \App\Support\BusinessClock::month();
    $smNow = RiceSeason::forMonth($smMonth);
    $smDry = array_values(array_diff([11, 12, 1, 2, 3, 4], RiceSeason::WET_MONTHS));
    $smName = fn (int $m): string => \Carbon\CarbonImmutable::create(2026, $m, 1)->locale(app()->getLocale())->translatedFormat('F');
@endphp
<section class="sm-card" aria-labelledby="seasonMonthsTitle" data-season-months>
    <h2 id="seasonMonthsTitle" class="sm-title">{{ __('redesign.season_months.title') }}</h2>
    <div class="sm-grid">
        @foreach ([RiceSeason::WET => RiceSeason::WET_MONTHS, RiceSeason::DRY => $smDry] as $season => $months)
            <div class="sm-season is-{{ strtolower($season) }}" data-season="{{ $season }}">
                <p class="sm-name">{{ __('redesign.season_months.'.strtolower($season)) }}
                    @if ($season === $smNow)<span class="sm-now">{{ __('redesign.season_months.now') }}</span>@endif
                </p>
                <ul class="sm-months">
                    @foreach ($months as $m)
                        <li @class(['is-current' => $m === $smMonth]) @if ($m === $smMonth) aria-current="date" @endif>{{ $smName($m) }}</li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</section>
<style>
    .sm-card { margin: 20px 0; padding: 20px 22px; border: 1px solid #dfe5dc; border-radius: 12px; background: #fff; color: #24332a; }
    .sm-card .sm-title { margin: 0 0 14px; font-size: 1.25rem !important; line-height: 1.3; font-weight: 700; color: inherit; }
    .sm-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
    .sm-season { padding: 14px 16px; border-radius: 10px; border-left: 5px solid; }
    .sm-season.is-wet { background: #eaf3fa; border-color: #2b6f9e; }
    .sm-season.is-dry { background: #fdf4e1; border-color: #b7791f; }
    .sm-card .sm-name { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 10px; font-size: 1.1rem; font-weight: 700; color: #24332a; }
    .sm-now { padding: 2px 10px; border-radius: 999px; background: #24532f; color: #fff; font-size: .85rem; font-weight: 600; }
    .sm-months { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
    .sm-months li { padding: 5px 12px; border: 1px solid rgb(36 51 42 / .18); border-radius: 8px; background: #fff; color: #24332a; font-size: 1rem; }
    .sm-months li.is-current { border-color: #24532f; box-shadow: inset 0 0 0 1px #24532f; font-weight: 700; }
    @media (max-width: 767.98px) { .sm-grid { grid-template-columns: minmax(0, 1fr); } .sm-card { padding: 16px; } }
</style>
