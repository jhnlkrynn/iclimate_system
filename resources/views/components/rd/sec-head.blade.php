@props(['title', 'eyebrow' => null, 'id' => null, 'sub' => null, 'unit' => null, 'level' => 2])

{{-- 2026-11 Figma "Dashboard Redesign" card heading: small uppercase eyebrow, the title (optional unit), one grey line,
     and a note or control on the right (slot). A line under it separates it from the card's content. --}}
<div {{ $attributes->class('rd-sh') }}>
    <div class="rd-sh-main">
        @if ($eyebrow)<p class="rd-sh-eyebrow">{{ $eyebrow }}</p>@endif
        <h{{ $level }} class="rd-sh-title" @if ($id) id="{{ $id }}" @endif>{{ $title }}@if ($unit) <span class="rd-sh-unit">{{ $unit }}</span>@endif</h{{ $level }}>
        @if ($sub)<p class="rd-sh-sub">{{ $sub }}</p>@endif
    </div>
    @if (trim($slot) !== '')<div class="rd-sh-aside">{{ $slot }}</div>@endif
</div>
