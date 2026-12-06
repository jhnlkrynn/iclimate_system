{{-- "Updated: 3:15 PM · 5 minutes ago" (today) or "Updated: Oct 5, 3:15 PM · 2 days ago", in Philippine time,
     beside any stored reading. The time is the stored database/source time; only the "ago" part moves (every
     second, see <x-live-time>). A page shows its last saved data with this label instead of an error when the
     provider or the scheduler is behind. --}}
@props(['at', 'label' => null])
{{-- SQA 2026-12-05 (TC-LOC-001/002): "Na-update" and Filipino month names for a farmer who reads Filipino (LocalDate). --}}
@php
    $time = $at instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($at) : (filled($at) ? rescue(fn () => \Illuminate\Support\Carbon::parse($at), null, false) : null);
    $time = $time?->copy()->timezone('Asia/Manila');
@endphp
@if ($time)
    <span {{ $attributes->merge(['class' => 'ic-updated']) }}>{{ $label ?? __('Updated') }}: <span data-updated-clock>{{ \App\Support\LocalDate::format($time, $time->isSameDay(now('Asia/Manila')) ? 'g:i A' : 'M j, g:i A') }}</span> · <x-live-time :at="$time" /></span>
@endif
