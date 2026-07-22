@php
    $settings = $shippingSettings;
    $originSummary = collect([
        $settings?->origin_address_line_1,
        $settings?->origin_address_line_2,
        collect([$settings?->origin_subdistrict_name, $settings?->origin_district_name, $settings?->origin_city_name, $settings?->origin_province_name, $settings?->origin_postal_code])->filter()->implode(', '),
    ])->filter()->implode(' • ');
@endphp

<x-filament-panels::page>
    <div class="space-y-6" id="shipping-test-rates"
        data-search-url="{{ route('admin.settings.shipping.destination-search') }}"
        data-rates-url="{{ route('admin.settings.shipping.test-rates') }}"
        data-csrf="{{ csrf_token() }}"
        data-dimensions-enabled="{{ $settings?->dimensions_enabled ? '1' : '0' }}">
        <x-filament::section heading="Origin summary" description="Rate testing uses your current saved origin and a direct-search destination identity.">
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $settings?->origin_contact_name ?: 'Shipping origin not set' }}</p>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $originSummary !== '' ? $originSummary : 'Complete your shipping origin before testing rates.' }}</p>
            </div>
        </x-filament::section>

        <x-filament::section heading="Sample destination input" description="Use direct search so the selected destination keeps the provider-compatible identity used for live rate calculation.">
            <div class="grid gap-3">
                <div class="grid gap-2">
                    <label for="shipping_test_destination_search" class="text-sm font-medium text-gray-950 dark:text-white">Search destination</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="shipping_test_destination_search" type="text" placeholder="Search city, district, or subdistrict" />
                    </x-filament::input.wrapper>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Use direct search to preserve the provider-compatible destination identity.</p>
                </div>
                <div id="shipping-test-search-state" class="text-sm text-gray-500 dark:text-gray-400">Search for a destination to begin.</div>
                <div id="shipping-test-search-results" class="grid gap-2"></div>
                <div id="shipping-test-selected-destination" class="hidden rounded-2xl border border-success-500/20 bg-success-50 p-4 text-sm text-success-900 dark:border-success-400/20 dark:bg-success-500/10 dark:text-success-100"></div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Package / weight summary" description="This uses a test-only weight input. Real checkout shipping still derives weight from the current cart items.">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div class="grid gap-2 md:col-span-2 xl:col-span-1">
                    <label for="test_weight_grams" class="text-sm font-medium text-gray-950 dark:text-white">Test total weight</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="test_weight_grams" type="number" min="1" value="1000" />
                    </x-filament::input.wrapper>
                    <p class="text-xs text-gray-500 dark:text-gray-400">This input is for rate testing only. Real checkout shipping weight comes from the current cart items.</p>
                </div>
                <div class="grid gap-2 shipping-test-dimension-field {{ $settings?->dimensions_enabled ? '' : 'hidden' }}">
                    <label for="sample_length" class="text-sm font-medium text-gray-950 dark:text-white">Length</label>
                    <x-filament::input.wrapper><x-filament::input id="sample_length" type="number" min="1" value="{{ $settings?->default_package_length }}" /></x-filament::input.wrapper>
                </div>
                <div class="grid gap-2 shipping-test-dimension-field {{ $settings?->dimensions_enabled ? '' : 'hidden' }}">
                    <label for="sample_width" class="text-sm font-medium text-gray-950 dark:text-white">Width</label>
                    <x-filament::input.wrapper><x-filament::input id="sample_width" type="number" min="1" value="{{ $settings?->default_package_width }}" /></x-filament::input.wrapper>
                </div>
                <div class="grid gap-2 shipping-test-dimension-field {{ $settings?->dimensions_enabled ? '' : 'hidden' }}">
                    <label for="sample_height" class="text-sm font-medium text-gray-950 dark:text-white">Height</label>
                    <x-filament::input.wrapper><x-filament::input id="sample_height" type="number" min="1" value="{{ $settings?->default_package_height }}" /></x-filament::input.wrapper>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap gap-3">
                <x-filament::button type="button" id="shipping-test-check-rates">Check rates</x-filament::button>
                <x-filament::button tag="a" href="{{ url('/admin/settings/shipping') }}" color="gray" outlined>Back</x-filament::button>
            </div>
        </x-filament::section>

        <x-filament::section heading="Rate results" description="Only real returned services should appear here. No preview or placeholder services are shown.">
            <div id="shipping-test-rate-state" class="rounded-2xl border border-dashed border-gray-300 bg-white/60 p-6 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                No rates have been loaded yet.
            </div>
            <div id="shipping-test-rate-results" class="mt-4 grid gap-3"></div>
        </x-filament::section>

        <x-filament::section heading="Troubleshooting / help" description="Use these checks when live rates do not return from the current origin and destination pair.">
            <div class="grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                <p>Possible reasons no rates are returned:</p>
                <ul class="list-disc space-y-1 pl-5">
                    <li>Origin is incomplete.</li>
                    <li>Destination is invalid or not specific enough.</li>
                    <li>Weight is missing or invalid.</li>
                    <li>Courier or provider response is unavailable.</li>
                </ul>
            </div>
        </x-filament::section>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const root = document.getElementById('shipping-test-rates');
                if (!root) return;

                const searchInput = document.getElementById('shipping_test_destination_search');
                const searchState = document.getElementById('shipping-test-search-state');
                const searchResults = document.getElementById('shipping-test-search-results');
                const selectedDestination = document.getElementById('shipping-test-selected-destination');
                const rateState = document.getElementById('shipping-test-rate-state');
                const rateResults = document.getElementById('shipping-test-rate-results');
                const checkButton = document.getElementById('shipping-test-check-rates');
                let destinationPayload = null;
                let searchTimer = null;

                const clearRates = (message) => {
                    rateState.textContent = message;
                    rateResults.innerHTML = '';
                };

                const renderSelectedDestination = (destination) => {
                    selectedDestination.classList.remove('hidden');
                    selectedDestination.innerHTML = `
                        <p class="font-semibold">Selected destination</p>
                        <p class="mt-2">${destination.label}</p>
                        <p class="mt-1 text-xs opacity-80">Provider destination ID: ${destination.provider_destination_id}</p>
                    `;
                };

                const renderSearchResults = (results) => {
                    searchResults.innerHTML = '';

                    if (!results.length) {
                        searchState.textContent = 'No matching destinations found.';
                        return;
                    }

                    searchState.textContent = 'Choose the correct destination below.';

                    results.forEach((destination) => {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'rounded-2xl border border-gray-200 bg-white px-4 py-3 text-left text-sm text-gray-700 shadow-sm transition hover:border-primary-300 hover:bg-gray-50 dark:border-white/10 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10';
                        button.textContent = destination.label;
                        button.addEventListener('click', () => {
                            destinationPayload = destination;
                            renderSelectedDestination(destination);
                            clearRates('Selected destination saved. Check rates to load shipping options.');
                        });
                        searchResults.appendChild(button);
                    });
                };

                searchInput.addEventListener('input', () => {
                    const query = searchInput.value.trim();
                    clearTimeout(searchTimer);
                    destinationPayload = null;
                    selectedDestination.classList.add('hidden');
                    clearRates('No rates have been loaded yet.');

                    if (query.length < 3) {
                        searchState.textContent = 'Search for a destination to begin.';
                        searchResults.innerHTML = '';
                        return;
                    }

                    searchState.textContent = 'Searching destinations...';
                    searchTimer = setTimeout(async () => {
                        try {
                            const enterprise = {{ $shippingSettings?->enterprise_delivery_enabled ? 'true' : 'false' }};
                            const response = await fetch(`${root.dataset.searchUrl}?${enterprise ? 'enterprise=1&' : ''}search=${encodeURIComponent(query)}`, {
                                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            const payload = await response.json();

                            if (!response.ok) {
                                searchResults.innerHTML = '';
                                searchState.textContent = payload.message || 'Destination search failed. Try again.';
                                return;
                            }

                            renderSearchResults(payload.data || []);
                        } catch (error) {
                            searchResults.innerHTML = '';
                            searchState.textContent = 'Destination search failed. Try again.';
                        }
                    }, 250);
                });

                checkButton.addEventListener('click', async () => {
                    if (!destinationPayload) {
                        clearRates('Select a destination before checking rates.');
                        return;
                    }

                    clearRates('Loading shipping rates...');

                    const response = await fetch(root.dataset.ratesUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': root.dataset.csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            shipping_destination_payload: JSON.stringify(destinationPayload),
                            test_weight_grams: document.getElementById('test_weight_grams').value,
                            length: document.getElementById('sample_length')?.value || null,
                            width: document.getElementById('sample_width')?.value || null,
                            height: document.getElementById('sample_height')?.value || null,
                        }),
                    });

                    const payload = await response.json();

                    if (!response.ok) {
                        clearRates(payload.message || 'Shipping rates could not be loaded.');
                        return;
                    }

                    const rates = payload.data?.rates || [];

                    if (!rates.length) {
                        clearRates('No rates were returned for the current origin, destination, and test package.');
                        return;
                    }

                    rateState.textContent = 'Available shipping rates';
                    rateResults.innerHTML = rates.map((rate) => `
                        <article class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                            <div class="grid gap-2 md:grid-cols-4 md:items-center">
                                <div><p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Courier</p><p class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">${rate.courier_name}</p></div>
                                <div><p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Service</p><p class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">${rate.service_name}</p></div>
                                <div><p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Estimated delivery</p><p class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">${rate.etd_text || '-'}</p></div>
                                <div><p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Price</p><p class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">IDR ${Number(rate.cost_amount).toLocaleString('en-US')}</p></div>
                            </div>
                        </article>
                    `).join('');
                });
            });
        </script>
    @endpush
</x-filament-panels::page>
