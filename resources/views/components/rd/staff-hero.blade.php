@props(['title', 'kicker' => null, 'lede' => null])

{{-- 2026-11 Figma "Dashboard Redesign" staff hero (MAO): the same .mfd-header band as x-shared.page-header (so the staff
     hero styles apply), plus a chip row under the line ($chips) and a right-hand column ($aside), e.g. "Now in Lian" or
     the page's buttons. --}}
<header class="mfd-header rd-staff-hero">
    <div class="mfd-header-main">
        @if ($kicker)<span class="mfd-kicker">{{ $kicker }}</span>@endif
        <h1>{{ $title }}</h1>
        @if ($lede)<p class="itd-lede">{{ $lede }}</p>@endif
        @isset($chips)
            @if (trim($chips) !== '')<div class="rd-staff-chips">{{ $chips }}</div>@endif
        @endisset
    </div>
    @isset($aside)
        @if (trim($aside) !== '')<div class="rd-staff-aside">{{ $aside }}</div>@endif
    @endisset
</header>
