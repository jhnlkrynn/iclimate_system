{{-- 1. "Today's message" (FarmerDashboardService::message), shown as the deep green "Planting outlook" hero (2026-11
     redesign). The hero's big number is the farmer's own crop figure (days to harvest) or, without a planting, the days
     left in the season: the same tile the KPI row then leaves out (dashboards/farmer/kpis.blade.php picks it the same
     way). The sentence under it is today's advice (shared partial: dashboards/farmer/_hero). On a warning day (heavy
     rain, strong wind, high risk) this slot is empty: the red weather alert pop-up says it, and kpis.blade.php shows
     the hero without the advice. --}}
@php
    $m = $f['message'];
    $mood = $m['tone'] === 'good' ? 'good' : (in_array($m['tone'], ['watch', 'danger'], true) ? 'bad' : 'info');
@endphp
@if ($mood !== 'bad')
    @include('dashboards.farmer._hero', ['f' => $f, 'withMessage' => true])
@endif
