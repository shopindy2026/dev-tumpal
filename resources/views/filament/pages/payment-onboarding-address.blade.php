<x-filament-panels::page>
    <div class="space-y-6">
        @include('filament.pages.payment-onboarding.partials.stepper', ['steps' => $steps, 'currentStepKey' => $currentStepKey])

        <form method="POST" action="{{ route('admin.settings.payments.onboarding.address.store') }}" class="grid gap-6" novalidate>
            @csrf

            <x-filament::section heading="Business address" description="Use the registered or operating address that provider-side verification should be able to validate.">
                <div class="grid gap-6 md:grid-cols-2">
                    <div class="grid gap-2 md:col-span-2">
                        <label for="address_line1" class="text-sm font-medium text-gray-950 dark:text-white">Address line 1</label>
                        <x-filament::input.wrapper :valid="! $errors->has('address_line1')">
                            <x-filament::input id="address_line1" name="address_line1" type="text" value="{{ old('address_line1', data_get($profile, 'address_line1')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use the registered or operating street address for your business.</p>
                        @error('address_line1') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2 md:col-span-2">
                        <label for="address_line2" class="text-sm font-medium text-gray-950 dark:text-white">Address line 2</label>
                        <x-filament::input.wrapper :valid="! $errors->has('address_line2')">
                            <x-filament::input id="address_line2" name="address_line2" type="text" value="{{ old('address_line2', data_get($profile, 'address_line2')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Add building, floor, unit, or district details if needed.</p>
                        @error('address_line2') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="city" class="text-sm font-medium text-gray-950 dark:text-white">City</label>
                        <x-filament::input.wrapper :valid="! $errors->has('city')">
                            <x-filament::input id="city" name="city" type="text" value="{{ old('city', data_get($profile, 'city')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use the city or regency for the registered address.</p>
                        @error('city') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="province" class="text-sm font-medium text-gray-950 dark:text-white">Province / state</label>
                        <x-filament::input.wrapper :valid="! $errors->has('province')">
                            <x-filament::input id="province" name="province" type="text" value="{{ old('province', data_get($profile, 'province')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use the province or state associated with the business address.</p>
                        @error('province') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="postal_code" class="text-sm font-medium text-gray-950 dark:text-white">Postal code</label>
                        <x-filament::input.wrapper :valid="! $errors->has('postal_code')">
                            <x-filament::input id="postal_code" name="postal_code" type="text" value="{{ old('postal_code', data_get($profile, 'postal_code')) }}" />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Enter the postal code used for this registered address.</p>
                        @error('postal_code') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-2">
                        <label for="country_code" class="text-sm font-medium text-gray-950 dark:text-white">Country</label>
                        <x-filament::input.wrapper :valid="! $errors->has('country_code')">
                            <x-filament::input.select id="country_code" name="country_code">
                                <option value="">Choose a country</option>
                                @foreach ($countryOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('country_code', data_get($profile, 'country_code')) === $value)>{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Choose the country associated with this business address.</p>
                        @error('country_code') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-filament::section>

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" name="intent" value="save_draft" color="gray" outlined>Save draft</x-filament::button>
                <x-filament::button type="submit" name="intent" value="save_continue">Save &amp; continue</x-filament::button>
                <x-filament::button tag="a" href="{{ url('/admin/settings/payments/onboarding/business') }}" color="gray" outlined>Back</x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
