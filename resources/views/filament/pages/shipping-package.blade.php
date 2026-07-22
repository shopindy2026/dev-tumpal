@php
    $settings = $shippingSettings;
    $dimensionsEnabled = (bool) old('dimensions_enabled', $settings?->dimensions_enabled);
@endphp

<x-filament-panels::page>
    <div class="mx-auto max-w-4xl">
        <form method="POST" action="{{ route('admin.settings.shipping.package.store') }}" class="grid gap-6" novalidate id="shipping-package-form">
            @csrf

            <x-filament::section heading="Package defaults" description="Package settings are optional helpers. Real checkout weight always comes from products and cart items.">
                <div class="mb-4 rounded-2xl border border-info-500/20 bg-info-50 p-4 text-sm text-info-900 dark:border-info-400/20 dark:bg-info-500/10 dark:text-info-100">
                    Real checkout shipping weight comes from your products and the current cart items. This page does not define a store-wide shipment weight.
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="grid gap-2">
                        <label for="weight_unit" class="text-sm font-medium text-gray-950 dark:text-white">Weight unit</label>
                        <x-filament::input.select id="weight_unit" name="weight_unit">
                            <option value="g" @selected(old('weight_unit', $settings?->weight_unit) === 'g')>Grams (g)</option>
                        </x-filament::input.select>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Product weight is taken from products and cart items for real shipping calculation.</p>
                        @error('weight_unit')<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-2">
                        <label for="dimensions_enabled" class="text-sm font-medium text-gray-950 dark:text-white">Dimensions enabled</label>
                        <label class="inline-flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
                            <input id="dimensions_enabled" name="dimensions_enabled" type="checkbox" value="1" @checked($dimensionsEnabled)>
                            <span>Use optional default package dimensions during shipping calculation.</span>
                        </label>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Dimensions are optional in the MVP and only support dimensional assumptions. They do not replace product weight.</p>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section heading="Optional dimensions" description="Default dimensions can improve some rate calculations, but they remain optional in the MVP.">
                <div class="grid gap-4 md:grid-cols-3" id="dimension-fields">
                    @foreach (['default_package_length' => 'Default package length', 'default_package_width' => 'Default package width', 'default_package_height' => 'Default package height'] as $field => $label)
                        <div class="grid gap-2">
                            <label for="{{ $field }}" class="text-sm font-medium text-gray-950 dark:text-white">{{ $label }}</label>
                            <x-filament::input.wrapper :valid="! $errors->has($field)">
                                <x-filament::input id="{{ $field }}" name="{{ $field }}" type="number" min="1" value="{{ old($field, $settings?->{$field}) }}" />
                            </x-filament::input.wrapper>
                            @error($field)<p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Package defaults can be used where your shipping calculation needs fallback package dimensions. Real checkout weight still comes from products in the cart.</p>
            </x-filament::section>

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit">Save</x-filament::button>
                <x-filament::button tag="a" href="{{ url('/admin/settings/shipping') }}" color="gray" outlined>Back</x-filament::button>
            </div>
        </form>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const toggle = document.getElementById('dimensions_enabled');
                const fields = document.querySelectorAll('#dimension-fields input');
                const sync = () => {
                    fields.forEach((input) => {
                        input.disabled = !toggle.checked;
                    });
                    document.getElementById('dimension-fields').classList.toggle('opacity-50', !toggle.checked);
                };
                toggle?.addEventListener('change', sync);
                sync();
            });
        </script>
    @endpush
</x-filament-panels::page>
