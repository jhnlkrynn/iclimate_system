<section>
    <header>
        <h2 class="text-lg font-semibold text-ink">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-sage-700">
            {{ __("Update your account's profile information and email address.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-ink">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-sage-700 hover:text-sage-800 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-sage-500/40">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-semibold text-sm text-sage-700">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        @if ($user->role === \App\Models\User::ROLE_FARMER)
            <div>
                <x-input-label for="barangay" :value="__('Registered barangay')" />
                <select id="barangay" name="barangay" class="mt-1 block w-full rounded-md border-gray-300" autocomplete="address-level3">
                    <option value="">{{ __('Select your exact barangay') }}</option>
                    @foreach (\App\Support\LianBarangays::options(false) as $barangay => $label)
                        <option value="{{ $barangay }}" @selected(old('barangay', $user->registeredBarangay()) === $barangay)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-sm text-sage-700">{{ __('Choose the exact barangay on your registration. Do not choose a general Poblacion label.') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('barangay')" />
            </div>

            {{-- Panel revision 1.1: a farmer can be registered under more than one farmer organization. --}}
            @php
                $orgChoices = \App\Models\FarmerOrganization::query()->orderBy('name')->get(['id', 'name', 'barangay']);
                $orgTicked = array_map('strval', (array) old('farmer_organization_ids', $user->farmerProfile?->farmer_organization_ids ?? []));
            @endphp
            @if ($orgChoices->isNotEmpty())
                <fieldset data-farmer-organizations>
                    <legend class="block font-medium text-sm">{{ __('Farmer organizations') }}</legend>
                    <p class="mt-1 text-sm text-sage-700">{{ __('Tick every organization you are a member of in your selected barangay.') }}</p>
                    <input type="hidden" name="farmer_organization_ids_present" value="1">
                    <div class="check-grid mt-2" data-org-grid>
                        @foreach ($orgChoices as $org)
                            <label class="check-tile" data-org-tile data-barangay="{{ $org->barangay }}">
                                <input type="checkbox" name="farmer_organization_ids[]" value="{{ $org->id }}" @checked(in_array((string) $org->id, $orgTicked, true))>
                                <span>{{ $org->name }}<small>{{ $org->barangay }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-2 text-sm text-sage-700" data-org-empty hidden>{{ __('No organizations listed for the selected barangay.') }}</p>
                    <x-input-error class="mt-2" :messages="$errors->get('farmer_organization_ids')" />
                </fieldset>
                <script @nonce>
                    document.addEventListener('DOMContentLoaded', () => {
                        const brgy = document.getElementById('barangay');
                        const grid = document.querySelector('[data-org-grid]');
                        const empty = document.querySelector('[data-org-empty]');
                        if (! brgy || ! grid) return;

                        const sync = (clearHidden = false) => {
                            const selected = brgy.value.trim();
                            let visible = 0;
                            grid.querySelectorAll('[data-org-tile]').forEach((tile) => {
                                const match = selected !== '' && tile.dataset.barangay === selected;
                                tile.hidden = ! match;
                                const input = tile.querySelector('input[type="checkbox"]');
                                if (! match && clearHidden && input) {
                                    input.checked = false;
                                }
                                if (match) visible += 1;
                            });
                            grid.hidden = visible === 0;
                            if (empty) {
                                empty.textContent = selected === ''
                                    ? @json(__('Select a barangay above to see organizations in your area.'))
                                    : @json(__('No organizations listed for the selected barangay.'));
                                empty.hidden = visible > 0;
                            }
                        };

                        brgy.addEventListener('change', () => sync(true));
                        sync(false);
                    });
                </script>
            @endif

            {{-- Farm size and type: used for the expected yield on Home and shown on My Farm. --}}
            <div>
                <x-input-label for="farm_area" :value="__('Farm size (hectares)')" />
                <x-text-input id="farm_area" name="farm_area" type="number" min="0.01" max="{{ config('farms.max_hectares', 10000) }}" step="0.01" class="mt-1 block w-full" :value="old('farm_area', $user->farmerProfile?->farm_area)" />
                <x-hectare-hint />
                <x-input-error class="mt-2" :messages="$errors->get('farm_area')" />
            </div>
            <div>
                <x-input-label for="farm_type" :value="__('Farm type')" />
                <select id="farm_type" name="farm_type" class="mt-1 block w-full rounded-md border-gray-300">
                    <option value="">{{ __('Select') }}</option>
                    @foreach (\App\Models\FarmerPlantingSchedule::FARM_TYPES as $type)
                        <option value="{{ $type }}" @selected(old('farm_type', $user->farmerProfile?->farm_type) === $type)>{{ __('farmer.my_farm.water.'.strtolower($type)) }}</option>
                    @endforeach
                </select>
                <x-input-error class="mt-2" :messages="$errors->get('farm_type')" />
            </div>
        @endif

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="flash"
                    x-show="show"
                    x-transition
                    class="text-sm text-sage-700"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
