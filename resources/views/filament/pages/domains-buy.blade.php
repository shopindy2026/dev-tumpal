<x-filament-panels::page>
    <div class="mx-auto grid max-w-5xl gap-6">
        <x-filament::section heading="Search domain" description="Search for a domain and choose one to continue into the Shopindy-managed purchase flow.">
            <form wire:submit="search" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto]">
                <div class="grid gap-1.5">
                    <label for="domain-search" class="text-sm font-medium text-gray-950 dark:text-white">Domain search</label>
                    <x-filament::input.wrapper :valid="! $errors->has('query')">
                        <x-filament::input id="domain-search" type="text" wire:model.defer="query" placeholder="brand.com or brand" />
                    </x-filament::input.wrapper>
                    @error('query')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-end">
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="search">
                        <span wire:loading.remove wire:target="search">Search</span>
                        <span wire:loading.flex wire:target="search" class="items-center gap-2">
                            <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path>
                            </svg>
                            Searching...
                        </span>
                    </x-filament::button>
                </div>
            </form>

            @if ($results !== [])
                <div class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-[0.16em] text-gray-500 dark:bg-white/5 dark:text-gray-400">
                            <tr>
                                <th class="px-4 py-3 font-medium">Domain</th>
                                <th class="px-4 py-3 font-medium">Status</th>
                                <th class="px-4 py-3 font-medium">Price</th>
                                <th class="px-4 py-3 font-medium">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($results as $result)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-gray-950 dark:text-white">{{ $result['domain'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ ucfirst($result['status']) }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                        {{ $result['price'] !== null ? number_format($result['price']) . ' ' . ($result['currency'] ?? 'IDR') : 'Unavailable' }}
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($result['available'] && $result['price'] !== null)
                                            @if ($selectedDomain === $result['domain'])
                                                <x-filament::badge color="success">Selected</x-filament::badge>
                                            @else
                                                <x-filament::button
                                                    type="button"
                                                    size="sm"
                                                    wire:click="choose('{{ $result['domain'] }}', {{ $result['price'] }}, '{{ $result['currency'] ?? 'IDR' }}')"
                                                >
                                                    Select
                                                </x-filament::button>
                                            @endif
                                        @elseif ($result['available'])
                                            <x-filament::badge color="warning">Price unavailable</x-filament::badge>
                                        @else
                                            <x-filament::badge color="gray">Not available</x-filament::badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif ($hasSearched)
                <div class="mt-6 rounded-2xl border border-gray-200 bg-gray-50 px-4 py-5 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    No domain suggestions were found. Try searching an exact domain like <span class="font-medium text-gray-950 dark:text-white">brand.com</span>.
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Start checkout" description="Choose an available domain and provide the registrant details for the purchase.">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">Selected domain</label>
                    <div class="rounded-xl border border-dashed border-gray-300 px-4 py-3 text-sm text-gray-600 dark:border-white/10 dark:text-gray-300">
                        {{ $selectedDomain ?? 'No domain selected yet.' }}
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">Selected price</label>
                    <div class="rounded-xl border border-dashed border-gray-300 px-4 py-3 text-sm text-gray-600 dark:border-white/10 dark:text-gray-300">
                        {{ $selectedPriceAmount !== null ? number_format($selectedPriceAmount) . ' IDR' : 'Search and select a domain first.' }}
                    </div>
                </div>
            </div>

            <div class="mt-6 grid gap-4 md:grid-cols-2">
                <div class="grid gap-1.5">
                    <label for="contact-full-name" class="text-sm font-medium text-gray-950 dark:text-white">Registrant name</label>
                    <x-filament::input.wrapper :valid="! $errors->has('contactFullName')">
                        <x-filament::input id="contact-full-name" type="text" wire:model.defer="contactFullName" />
                    </x-filament::input.wrapper>
                    @error('contactFullName')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1.5">
                    <label for="contact-email" class="text-sm font-medium text-gray-950 dark:text-white">Registrant email</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="contact-email" type="email" wire:model.defer="contactEmail" />
                    </x-filament::input.wrapper>
                </div>

                <div class="grid gap-1.5">
                    <label for="contact-phone-country-code" class="text-sm font-medium text-gray-950 dark:text-white">Phone country code</label>
                    <div class="max-w-24">
                        <x-filament::input.wrapper :valid="! $errors->has('contactPhoneCountryCode')">
                            <x-filament::input id="contact-phone-country-code" type="text" wire:model.defer="contactPhoneCountryCode" placeholder="62" inputmode="numeric" maxlength="3" />
                        </x-filament::input.wrapper>
                    </div>
                    @error('contactPhoneCountryCode')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1.5">
                    <label for="contact-phone" class="text-sm font-medium text-gray-950 dark:text-white">Registrant phone</label>
                    <x-filament::input.wrapper :valid="! $errors->has('contactPhone')">
                        <x-filament::input id="contact-phone" type="text" wire:model.defer="contactPhone" />
                    </x-filament::input.wrapper>
                    @error('contactPhone')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1.5 md:col-span-2">
                    <label for="contact-company-name" class="text-sm font-medium text-gray-950 dark:text-white">Company name</label>
                    <x-filament::input.wrapper :valid="! $errors->has('contactCompanyName')">
                        <x-filament::input id="contact-company-name" type="text" wire:model.defer="contactCompanyName" />
                    </x-filament::input.wrapper>
                    @error('contactCompanyName')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1.5 md:col-span-2">
                    <label for="contact-address-line-1" class="text-sm font-medium text-gray-950 dark:text-white">Address line 1</label>
                    <x-filament::input.wrapper :valid="! $errors->has('contactAddressLine1')">
                        <x-filament::input id="contact-address-line-1" type="text" wire:model.defer="contactAddressLine1" />
                    </x-filament::input.wrapper>
                    @error('contactAddressLine1')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1.5 md:col-span-2">
                    <label for="contact-address-line-2" class="text-sm font-medium text-gray-950 dark:text-white">Address line 2</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="contact-address-line-2" type="text" wire:model.defer="contactAddressLine2" />
                    </x-filament::input.wrapper>
                </div>

                <div class="grid gap-1.5">
                    <label for="contact-city" class="text-sm font-medium text-gray-950 dark:text-white">City</label>
                    <x-filament::input.wrapper :valid="! $errors->has('contactCity')">
                        <x-filament::input id="contact-city" type="text" wire:model.defer="contactCity" />
                    </x-filament::input.wrapper>
                    @error('contactCity')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1.5">
                    <label for="contact-province" class="text-sm font-medium text-gray-950 dark:text-white">Province</label>
                    <x-filament::input.wrapper :valid="! $errors->has('contactProvince')">
                        <x-filament::input id="contact-province" type="text" wire:model.defer="contactProvince" />
                    </x-filament::input.wrapper>
                    @error('contactProvince')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1.5">
                    <label for="contact-country-code" class="text-sm font-medium text-gray-950 dark:text-white">Country code</label>
                    <x-filament::input.wrapper :valid="! $errors->has('contactCountryCode')">
                        <x-filament::input id="contact-country-code" type="text" wire:model.defer="contactCountryCode" placeholder="ID" />
                    </x-filament::input.wrapper>
                    @error('contactCountryCode')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-1.5">
                    <label for="contact-postal-code" class="text-sm font-medium text-gray-950 dark:text-white">Postal code</label>
                    <x-filament::input.wrapper :valid="! $errors->has('contactPostalCode')">
                        <x-filament::input id="contact-postal-code" type="text" wire:model.defer="contactPostalCode" />
                    </x-filament::input.wrapper>
                    @error('contactPostalCode')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                <x-filament::button type="button" wire:click="startCheckout">
                    Continue to payment
                </x-filament::button>

                <x-filament::button tag="a" href="{{ url('/admin/settings/domains') }}" color="gray" outlined>
                    Back to Domains
                </x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
