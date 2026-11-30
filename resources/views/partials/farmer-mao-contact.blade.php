{{-- Panel revision 4.4 C: the farmer's assigned MAO personnel, from the farmer's barangay (and sitio, when the MAO
     covers only part of it). "Your Agricultural Technologist: Lodivico A. Cachuela". The Municipal Agriculturist is named
     too, as the office head and the contact for barangays without assigned field personnel. Read from the cache
     (User::maoContactsFor), so the farmer's pages cost no query for it. --}}
@php
    $mcUser = $farmer ?? auth()->user();
    $mcBarangay = $mcUser?->registeredBarangay();
    $mcContacts = \App\Models\User::maoContactsFor($mcBarangay);
    $mcPeople = $mcContacts['people'];
    $mcHead = $mcContacts['head'];
    $mcFil = ($locale ?? app()->getLocale()) === 'fil';
    // 2026-11 redesign: two initials for the round badge beside each name (decorative; the name is read out).
    $mcInitials = fn (?string $name): string => collect(preg_split('/\s+/', trim(preg_replace('/^(Engr|Dr|Mr|Mrs|Ms|Sir|Ma\'am)\.?\s+/i', '', (string) $name))))
        ->filter(fn ($part) => preg_match('/^\p{L}/u', $part))->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
@endphp
{{-- Live UAT check (2026-11-30): with nobody assigned yet the card still shows, with the office itself as the
     contact and the Message the MAO button, so a farmer always has a way to ask for help. --}}
@if ($mcBarangay || \Illuminate\Support\Facades\Route::has('messages.index'))
    <section class="mao-contact" aria-labelledby="maoContactTitle" data-farmer-mao-contact>
        @if (! empty($eyebrow))<p class="rd-eyebrow">{{ $eyebrow }}</p>@endif
        <h2 id="maoContactTitle" class="mao-contact-title">{{ $title ?? ($mcFil ? 'Ang inyong MAO personnel' : 'Your MAO personnel') }}</h2>
        @if ($mcBarangay)<p class="mao-contact-note">{{ $mcFil ? 'Para sa Barangay' : 'For Barangay' }} {{ $mcBarangay }}</p>@endif
        <ul class="mao-contact-list">
            @foreach ($mcPeople as $person)
                <li>
                    <span class="mao-contact-avatar" aria-hidden="true">{{ $mcInitials($person['name']) }}</span>
                    <span class="mao-contact-role">{{ $mcFil ? 'Ang inyong' : 'Your' }} {{ $person['position'] }}{{ isset($title) ? '' : ':' }}</span>
                    <strong>{{ $person['name'] }}</strong>
                    @if ($person['contact'])<a class="mao-contact-phone" href="tel:{{ preg_replace('/[^0-9+]/', '', $person['contact']) }}">{{ $person['contact'] }}</a>@endif
                </li>
            @endforeach
            @if ($mcPeople === [] && ! $mcHead)
                <li data-mao-contact-office>
                    <span class="mao-contact-avatar" aria-hidden="true">MAO</span>
                    <span class="mao-contact-role">{{ $mcFil ? 'Para sa tulong sa bukid' : 'For help with your farm' }}</span>
                    <strong>{{ $mcFil ? 'Municipal Agriculture Office ng Lian' : 'Municipal Agriculture Office of Lian' }}</strong>
                </li>
            @endif
            @if ($mcHead)
                <li>
                    <span class="mao-contact-avatar" aria-hidden="true">{{ $mcInitials($mcHead['name']) }}</span>
                    <span class="mao-contact-role">{{ $mcHead['position'] }}{{ isset($title) ? '' : ':' }}</span>
                    <strong>{{ $mcHead['name'] }}</strong>
                </li>
            @endif
        </ul>
        @if (\Illuminate\Support\Facades\Route::has('messages.index'))
            <a class="mfd-btn is-quiet mao-contact-btn" href="{{ route('messages.index') }}">{{ $mcFil ? 'Magpadala ng mensahe sa MAO' : 'Message the MAO' }}</a>
        @endif
    </section>
@endif
