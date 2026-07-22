@php
    $settings = $shippingSettings;
    $selectedProvinceId = old('origin_province_id', $settings?->origin_province_id);
    $selectedCityId = old('origin_city_id', $settings?->origin_city_id);
    $selectedDistrictId = old('origin_district_id', $settings?->origin_district_id);
    $selectedSubdistrictId = old('origin_subdistrict_id', $settings?->origin_subdistrict_id);
    $contactName = old('origin_contact_name', $settings?->origin_contact_name) ?: '-';
    $phoneNumber = old('origin_phone', $settings?->origin_phone) ?: '-';
    $cityName = old('origin_city_name', $settings?->origin_city_name);
    $provinceName = old('origin_province_name', $settings?->origin_province_name);
    $postalCode = old('origin_postal_code', $settings?->origin_postal_code) ?: '-';
    $locationSummary = collect([$cityName, $provinceName])->filter()->implode(', ') ?: '-';

    $summaryItems = [
        [
            'label' => 'Kontak',
            'value' => $contactName,
            'icon' => 'heroicon-o-user',
        ],
        [
            'label' => 'Telepon',
            'value' => $phoneNumber,
            'icon' => 'heroicon-o-phone',
        ],
        [
            'label' => 'Lokasi',
            'value' => $locationSummary,
            'icon' => 'heroicon-o-map-pin',
        ],
        [
            'label' => 'Kode pos',
            'value' => $postalCode,
            'icon' => 'heroicon-o-envelope',
        ],
    ];
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full max-w-7xl">
        <form method="POST" action="{{ route('admin.settings.shipping.origin.store') }}" class="grid gap-6" novalidate id="shipping-origin-form"
            data-cities-url="{{ route('admin.settings.shipping.options.cities') }}"
            data-districts-url="{{ route('admin.settings.shipping.options.districts') }}"
            data-subdistricts-url="{{ route('admin.settings.shipping.options.subdistricts') }}">
            @csrf

            @if (! empty($locationProviderError))
                <div class="rounded-lg border border-danger-500/20 bg-danger-50 p-4 text-sm text-danger-900 shadow-sm dark:border-danger-400/20 dark:bg-danger-500/10 dark:text-danger-100">
                    {{ $locationProviderError }}
                </div>
            @endif

            <div id="shipping-origin-load-error" class="hidden rounded-lg border border-danger-500/20 bg-danger-50 p-4 text-sm text-danger-900 shadow-sm dark:border-danger-400/20 dark:bg-danger-500/10 dark:text-danger-100"></div>

            <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_18rem] xl:items-start">
                <div class="space-y-6">
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                        <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-4 xl:divide-x xl:divide-gray-200 dark:xl:divide-white/10">
                            @foreach ($summaryItems as $item)
                                <article class="flex items-center gap-4 xl:px-5 xl:first:pl-0 xl:last:pr-0">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                        <x-filament::icon :icon="$item['icon']" class="h-5 w-5" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $item['label'] }}</p>
                                        <p class="mt-1 truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $item['value'] }}</p>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>

                    <x-filament::section heading="Kontak">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="grid gap-2">
                                <label for="origin_contact_name" class="text-sm font-medium text-gray-950 dark:text-white">Nama kontak</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_contact_name')">
                                    <x-filament::input id="origin_contact_name" name="origin_contact_name" type="text" value="{{ old('origin_contact_name', $settings?->origin_contact_name) }}" />
                                </x-filament::input.wrapper>
                                @error('origin_contact_name')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="grid gap-2">
                                <label for="origin_phone" class="text-sm font-medium text-gray-950 dark:text-white">Nomor telepon</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_phone')">
                                    <x-filament::input id="origin_phone" name="origin_phone" type="text" value="{{ old('origin_phone', $settings?->origin_phone) }}" />
                                </x-filament::input.wrapper>
                                @error('origin_phone')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="grid gap-2 md:col-span-2">
                                <label for="origin_email" class="text-sm font-medium text-gray-950 dark:text-white">Email pengirim</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_email')">
                                    <x-filament::input id="origin_email" name="origin_email" type="email" value="{{ old('origin_email', $settings?->origin_email) }}" />
                                </x-filament::input.wrapper>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Required when Enterprise managed delivery is enabled.</p>
                                @error('origin_email')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </x-filament::section>

                    <x-filament::section heading="Enterprise managed delivery" description="Use the Enterprise destination identity required for AWB, pickup, and courier labels.">
                        <div class="grid gap-4">
                            <label class="flex items-center gap-3 text-sm font-medium text-gray-950 dark:text-white">
                                <input type="checkbox" name="enterprise_delivery_enabled" value="1" @checked(old('enterprise_delivery_enabled', $settings?->enterprise_delivery_enabled)) class="rounded border-gray-300 text-primary-600" />
                                Enable managed Enterprise delivery
                            </label>
                            <div class="grid gap-2">
                                <label for="enterprise_origin_search" class="text-sm font-medium text-gray-950 dark:text-white">Enterprise pickup location</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input id="enterprise_origin_search" type="search" placeholder="Search district, subdistrict, city, or postal code" />
                                </x-filament::input.wrapper>
                                <p id="enterprise-origin-status" class="text-sm text-gray-500 dark:text-gray-400">{{ $settings?->delivery_origin_label ?: 'No Enterprise origin selected.' }}</p>
                                <div id="enterprise-origin-results" class="grid gap-2"></div>
                                <input type="hidden" id="delivery_origin_token" name="delivery_origin_token" value="" />
                                <input type="hidden" name="delivery_origin_destination_id" value="{{ old('delivery_origin_destination_id', $settings?->delivery_origin_destination_id) }}" />
                                <input type="hidden" name="delivery_origin_label" value="{{ old('delivery_origin_label', $settings?->delivery_origin_label) }}" />
                                @error('delivery_origin_destination_id')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </x-filament::section>

                    <x-filament::section heading="Alamat">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="grid gap-2 md:col-span-2">
                                <label for="origin_address_line_1" class="text-sm font-medium text-gray-950 dark:text-white">Alamat baris 1</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_address_line_1')">
                                    <x-filament::input id="origin_address_line_1" name="origin_address_line_1" type="text" value="{{ old('origin_address_line_1', $settings?->origin_address_line_1) }}" />
                                </x-filament::input.wrapper>
                                @error('origin_address_line_1')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="grid gap-2">
                                <label for="origin_address_line_2" class="text-sm font-medium text-gray-950 dark:text-white">Alamat baris 2 (opsional)</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_address_line_2')">
                                    <x-filament::input id="origin_address_line_2" name="origin_address_line_2" type="text" value="{{ old('origin_address_line_2', $settings?->origin_address_line_2) }}" />
                                </x-filament::input.wrapper>
                                @error('origin_address_line_2')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="grid gap-2">
                                <label for="origin_postal_code" class="text-sm font-medium text-gray-950 dark:text-white">Kode pos</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_postal_code')">
                                    <x-filament::input id="origin_postal_code" name="origin_postal_code" type="text" value="{{ old('origin_postal_code', $settings?->origin_postal_code) }}" />
                                </x-filament::input.wrapper>
                                @error('origin_postal_code')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </x-filament::section>

                    <x-filament::section heading="Lokasi">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="grid gap-2">
                                <label for="origin_province_id" class="text-sm font-medium text-gray-950 dark:text-white">Provinsi</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_province_id') && ! $errors->has('origin_province_name')" class="shipping-origin-location-select">
                                    <x-filament::input.select id="origin_province_id" name="origin_province_id" data-name-target="origin_province_name" class="font-medium text-gray-950 dark:text-white">
                                        <option value="">Pilih provinsi</option>
                                        @foreach ($provinceOptions as $option)
                                            <option value="{{ $option['id'] }}" @selected((int) $selectedProvinceId === (int) $option['id'])>{{ $option['name'] }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                <input type="hidden" id="origin_province_name" name="origin_province_name" value="{{ old('origin_province_name', $settings?->origin_province_name) }}">
                                @error('origin_province_id')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                @error('origin_province_name')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="grid gap-2">
                                <label for="origin_city_id" class="text-sm font-medium text-gray-950 dark:text-white">Kota</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_city_id') && ! $errors->has('origin_city_name')" class="shipping-origin-location-select">
                                    <x-filament::input.select id="origin_city_id" name="origin_city_id" data-name-target="origin_city_name" :disabled="blank($selectedProvinceId)" class="font-medium text-gray-950 dark:text-white">
                                        <option value="">Pilih kota</option>
                                        @foreach ($cityOptions as $option)
                                            <option value="{{ $option['id'] }}" @selected((int) $selectedCityId === (int) $option['id'])>{{ $option['name'] }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                <input type="hidden" id="origin_city_name" name="origin_city_name" value="{{ old('origin_city_name', $settings?->origin_city_name) }}">
                                @error('origin_city_id')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                @error('origin_city_name')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="grid gap-2">
                                <label for="origin_district_id" class="text-sm font-medium text-gray-950 dark:text-white">Kecamatan</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_district_id') && ! $errors->has('origin_district_name')" class="shipping-origin-location-select">
                                    <x-filament::input.select id="origin_district_id" name="origin_district_id" data-name-target="origin_district_name" :disabled="blank($selectedCityId)" class="font-medium text-gray-950 dark:text-white">
                                        <option value="">Pilih kecamatan</option>
                                        @foreach ($districtOptions as $option)
                                            <option value="{{ $option['id'] }}" @selected((int) $selectedDistrictId === (int) $option['id'])>{{ $option['name'] }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                <input type="hidden" id="origin_district_name" name="origin_district_name" value="{{ old('origin_district_name', $settings?->origin_district_name) }}">
                                @error('origin_district_id')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                @error('origin_district_name')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="grid gap-2">
                                <label for="origin_subdistrict_id" class="text-sm font-medium text-gray-950 dark:text-white">Kelurahan / Desa</label>
                                <x-filament::input.wrapper :valid="! $errors->has('origin_subdistrict_id') && ! $errors->has('origin_subdistrict_name')" class="shipping-origin-location-select">
                                    <x-filament::input.select id="origin_subdistrict_id" name="origin_subdistrict_id" data-name-target="origin_subdistrict_name" :disabled="blank($selectedDistrictId)" class="font-medium text-gray-950 dark:text-white">
                                        <option value="">Pilih kelurahan / desa</option>
                                        @foreach ($subdistrictOptions as $option)
                                            <option value="{{ $option['id'] }}" @selected((int) $selectedSubdistrictId === (int) $option['id'])>{{ $option['name'] }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                <input type="hidden" id="origin_subdistrict_name" name="origin_subdistrict_name" value="{{ old('origin_subdistrict_name', $settings?->origin_subdistrict_name) }}">
                                @error('origin_subdistrict_id')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                                @error('origin_subdistrict_name')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </x-filament::section>
                </div>

                <aside class="xl:sticky xl:top-24">
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                            <x-filament::icon icon="heroicon-o-shield-check" class="h-5 w-5" />
                        </span>
                        <h2 class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">Jaga pengiriman tetap siap</h2>
                        <p class="mt-2 text-sm leading-6 text-gray-500 dark:text-gray-400">Tinjau detail origin agar pengiriman berjalan lancar.</p>
                    </section>
                </aside>
            </div>

            <div class="flex flex-col gap-3 rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900 sm:flex-row sm:items-center sm:justify-end">
                <x-filament::button tag="a" href="{{ url('/admin/settings/shipping') }}" color="gray" outlined>
                    Kembali
                </x-filament::button>
                <x-filament::button type="submit" name="intent" value="save_draft" color="gray" outlined>
                    Simpan draft
                </x-filament::button>
                <x-filament::button type="submit" name="intent" value="save_check">
                    Simpan
                </x-filament::button>
            </div>
        </form>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const form = document.getElementById('shipping-origin-form');
                if (!form) return;

                const province = form.querySelector('#origin_province_id');
                const city = form.querySelector('#origin_city_id');
                const district = form.querySelector('#origin_district_id');
                const subdistrict = form.querySelector('#origin_subdistrict_id');
                const endpoints = {
                    cities: form.dataset.citiesUrl,
                    districts: form.dataset.districtsUrl,
                    subdistricts: form.dataset.subdistrictsUrl,
                };
                const enterpriseSearch = form.querySelector('#enterprise_origin_search');
                const enterpriseResults = form.querySelector('#enterprise-origin-results');
                const enterpriseStatus = form.querySelector('#enterprise-origin-status');
                const enterpriseToken = form.querySelector('#delivery_origin_token');
                let enterpriseTimer;

                enterpriseSearch?.addEventListener('input', () => {
                    window.clearTimeout(enterpriseTimer);
                    enterpriseResults.innerHTML = '';
                    if (enterpriseSearch.value.trim().length < 3) return;
                    enterpriseTimer = window.setTimeout(async () => {
                        enterpriseStatus.textContent = 'Searching Enterprise destinations...';
                        try {
                            const response = await fetch(`{{ route('admin.settings.shipping.destination-search') }}?enterprise=1&search=${encodeURIComponent(enterpriseSearch.value.trim())}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                            const payload = await response.json();
                            if (!response.ok) throw new Error(payload.message || 'Destination search failed.');
                            enterpriseStatus.textContent = (payload.data || []).length ? 'Choose the pickup location below.' : 'No matching location found.';
                            (payload.data || []).forEach((destination) => {
                                const button = document.createElement('button');
                                button.type = 'button';
                                button.className = 'rounded-lg border border-gray-200 px-4 py-3 text-left text-sm hover:border-primary-500 dark:border-white/10';
                                button.textContent = destination.label;
                                button.addEventListener('click', () => {
                                    enterpriseToken.value = destination.destination_token;
                                    enterpriseStatus.textContent = `Selected: ${destination.label}`;
                                    enterpriseResults.innerHTML = '';
                                });
                                enterpriseResults.appendChild(button);
                            });
                        } catch (error) {
                            enterpriseStatus.textContent = error.message;
                        }
                    }, 300);
                });

                const updateHiddenName = (select) => {
                    const hidden = document.getElementById(select.dataset.nameTarget);
                    if (!hidden) return;
                    hidden.value = select.options[select.selectedIndex]?.text && select.value !== ''
                        ? select.options[select.selectedIndex].text
                        : '';
                };

                const resetSelect = (select, placeholder) => {
                    select.innerHTML = `<option value="">${placeholder}</option>`;
                    select.value = '';
                    select.disabled = true;
                    updateHiddenName(select);
                };

                const loadOptions = async (url, queryKey, value, target, placeholder, loadingMessage, errorMessage) => {
                    resetSelect(target, loadingMessage);

                    const response = await fetch(`${url}?${queryKey}=${encodeURIComponent(value)}`, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    });

                    const payload = await response.json();

                    if (!response.ok) {
                        resetSelect(target, placeholder);
                        throw new Error(payload.message || errorMessage);
                    }

                    resetSelect(target, placeholder);
                    target.disabled = false;

                    (payload.data || []).forEach((option) => {
                        const opt = document.createElement('option');
                        opt.value = option.id;
                        opt.textContent = option.name;
                        target.appendChild(opt);
                    });
                };

                [province, city, district, subdistrict].forEach((select) => {
                    select?.addEventListener('change', () => updateHiddenName(select));
                });

                const loadError = document.getElementById('shipping-origin-load-error');
                const showLoadError = (message) => {
                    if (!loadError) return;
                    loadError.textContent = message;
                    loadError.classList.remove('hidden');
                };
                const clearLoadError = () => {
                    if (!loadError) return;
                    loadError.textContent = '';
                    loadError.classList.add('hidden');
                };

                province?.addEventListener('change', async () => {
                    updateHiddenName(province);
                    resetSelect(city, 'Pilih kota');
                    resetSelect(district, 'Pilih kecamatan');
                    resetSelect(subdistrict, 'Pilih kelurahan / desa');

                    if (!province.value) return;

                    try {
                        clearLoadError();
                        await loadOptions(endpoints.cities, 'province_id', province.value, city, 'Pilih kota', 'Memuat kota...', 'Gagal memuat kota.');
                    } catch (error) {
                        showLoadError(error.message);
                    }
                });

                city?.addEventListener('change', async () => {
                    updateHiddenName(city);
                    resetSelect(district, 'Pilih kecamatan');
                    resetSelect(subdistrict, 'Pilih kelurahan / desa');

                    if (!city.value) return;

                    try {
                        clearLoadError();
                        await loadOptions(endpoints.districts, 'city_id', city.value, district, 'Pilih kecamatan', 'Memuat kecamatan...', 'Gagal memuat kecamatan.');
                    } catch (error) {
                        showLoadError(error.message);
                    }
                });

                district?.addEventListener('change', async () => {
                    updateHiddenName(district);
                    resetSelect(subdistrict, 'Pilih kelurahan / desa');

                    if (!district.value) return;

                    try {
                        clearLoadError();
                        await loadOptions(endpoints.subdistricts, 'district_id', district.value, subdistrict, 'Pilih kelurahan / desa', 'Memuat kelurahan / desa...', 'Gagal memuat kelurahan / desa.');
                    } catch (error) {
                        showLoadError(error.message);
                    }
                });

                updateHiddenName(province);
                updateHiddenName(city);
                updateHiddenName(district);
                updateHiddenName(subdistrict);
            });
        </script>
    @endpush
</x-filament-panels::page>
