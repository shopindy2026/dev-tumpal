@php
    /** @var \App\Models\Store|null $store */
    /** @var \App\Models\StoreCollection|null $collection */
    $isEdit = $collection !== null;
    $formAction = $isEdit ? route('admin.collections.update', $collection) : route('admin.collections.store');
    $formMethod = $isEdit ? 'PUT' : 'POST';

    $initialStatus = old('status', $collection?->status ?? 'draft');

    $availableProductsCollection = collect($availableProducts ?? [])->map(static function (array $product): array {
        return [
            'id' => (int) ($product['id'] ?? 0),
            'title' => (string) ($product['title'] ?? ''),
            'status' => (string) ($product['status'] ?? 'draft'),
            'image_url' => $product['image_url'] !== null ? (string) $product['image_url'] : null,
        ];
    })->filter(static fn (array $product): bool => $product['id'] > 0 && $product['title'] !== '')->values();

    $productLookup = $availableProductsCollection->keyBy('id');

    $selectedProductIds = old('selected_product_ids');
    if (! is_array($selectedProductIds)) {
        $selectedProductIds = $initialSelectedProductIds ?? [];
    }

    $selectedProductIds = collect($selectedProductIds)
        ->map(static fn (mixed $id): int => (int) $id)
        ->filter(static fn (int $id): bool => $id > 0)
        ->unique()
        ->values();

    $savedStatus = $collection?->status;
    $savedStatusLabel = $savedStatus !== null ? ucfirst($savedStatus) : 'Not saved yet';
@endphp

<x-filament-panels::page>
<div class="space-y-6">
    <div class="flex items-center">
        <x-filament::button
            tag="a"
            href="{{ url('/admin/collections') }}"
            icon="heroicon-m-arrow-left"
            color="gray"
            outlined
        >
            Back to collections
        </x-filament::button>
    </div>

    @if (session('status'))
        <div class="rounded-2xl border border-success-500/20 bg-success-50 px-4 py-3 text-sm font-medium text-success-900 dark:border-success-400/20 dark:bg-success-500/10 dark:text-success-100">
            {{ session('status') }}
        </div>
    @endif

    <form id="collection-form" method="POST" action="{{ $formAction }}" novalidate>
        @csrf
        @if ($formMethod === 'PUT')
            @method('PUT')
        @endif

        <input type="hidden" name="status" id="status-input" value="{{ $initialStatus }}">

        <div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)] xl:items-start">
            <div class="space-y-6">
                <x-filament::section heading="Basic info" description="Set the collection name and supporting description customers will see in storefront collection areas.">
                    <div class="grid gap-2">
                        <label for="collection_name" class="text-sm font-medium text-gray-950 dark:text-white">Collection name</label>
                        <x-filament::input.wrapper :valid="! $errors->has('name')">
                            <x-filament::input
                                id="collection_name"
                                name="name"
                                type="text"
                                value="{{ old('name', $collection?->name) }}"
                                required
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Shown in your storefront and collection sections.</p>
                        @error('name')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="mt-4 grid gap-2">
                        <label for="collection_description" class="text-sm font-medium text-gray-950 dark:text-white">Description</label>
                        <x-filament::input.wrapper :valid="! $errors->has('description')">
                            <textarea
                                id="collection_description"
                                name="description"
                                rows="4"
                                class="block min-h-24 w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none dark:text-white"
                            >{{ old('description', $collection?->description) }}</textarea>
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Optional short description for this collection.</p>
                        @error('description')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </div>
                </x-filament::section>

                <x-filament::section heading="Collection image" description="Use an image that represents the manual collection across storefront sections and collection pages.">
                    <div class="grid gap-2">
                        <label for="image_url" class="text-sm font-medium text-gray-950 dark:text-white">Image URL</label>
                        <x-filament::input.wrapper :valid="! $errors->has('image_url')">
                            <x-filament::input
                                id="image_url"
                                name="image_url"
                                type="text"
                                value="{{ old('image_url', $collection?->image_url) }}"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Used in homepage collection sections and storefront collection displays.</p>
                        @error('image_url')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </div>
                </x-filament::section>

                <x-filament::section heading="Products in collection" description="Choose products for this manual collection, then reorder them in the sequence you want to keep.">
                    <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end">
                        <div class="grid gap-2">
                            <label for="product-picker-search" class="text-sm font-medium text-gray-950 dark:text-white">Search product</label>
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    id="product-picker-search"
                                    type="search"
                                    placeholder="Search products"
                                />
                            </x-filament::input.wrapper>
                        </div>

                        <div class="grid gap-2">
                            <label for="product-picker" class="text-sm font-medium text-gray-950 dark:text-white">Select product</label>
                            <x-filament::input.wrapper>
                                <x-filament::input.select id="product-picker">
                                    <option value="">Choose a product</option>
                                    @foreach ($availableProductsCollection as $product)
                                        <option value="{{ $product['id'] }}">{{ $product['title'] }} ({{ ucfirst($product['status']) }})</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </div>

                        <div class="md:pb-px">
                            <x-filament::button type="button" id="add-selected-product" color="gray" outlined>
                                Add product
                            </x-filament::button>
                        </div>
                    </div>

                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Choose products to include in this manual collection, then reorder them.</p>
                    @error('selected_product_ids')
                        <p class="mt-2 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror

                    <div class="overflow-x-auto rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/5">
                        <table class="min-w-[760px] w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                            <thead>
                                <tr>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">Thumbnail</th>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">Product title</th>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">Reorder</th>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">Remove</th>
                                </tr>
                            </thead>
                            <tbody id="selected-products-body"></tbody>
                        </table>
                        <div id="selected-products-empty" class="border-t border-dashed border-gray-200 px-5 py-6 text-sm text-gray-500 dark:border-white/10 dark:text-gray-300">
                            No products added yet
                        </div>
                    </div>

                    <div id="selected-product-inputs">
                        @foreach ($selectedProductIds as $productId)
                            <input type="hidden" name="selected_product_ids[]" value="{{ $productId }}">
                        @endforeach
                    </div>
                </x-filament::section>
            </div>

            <aside class="space-y-6">
                <x-filament::section heading="Status" description="Collections stay draft until you explicitly save them as active.">
                    <div class="grid gap-2">
                        <label for="status-picker" class="text-sm font-medium text-gray-950 dark:text-white">Status</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="status-picker">
                                <option value="draft" {{ $initialStatus === 'draft' ? 'selected' : '' }}>Draft</option>
                                <option value="active" {{ $initialStatus === 'active' ? 'selected' : '' }}>Active</option>
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs text-gray-500 dark:text-gray-300">
                        <span>Saved status:</span>
                        <x-filament::badge
                            id="saved-status-badge"
                            :color="$savedStatus === 'active' ? 'success' : 'gray'"
                            size="sm"
                        >
                            {{ $savedStatusLabel }}
                        </x-filament::badge>
                    </div>

                    <p id="pending-status-hint" class="mt-2 hidden text-xs text-gray-500 dark:text-gray-300">
                        Saving as <span id="pending-status-value"></span>...
                    </p>
                </x-filament::section>

                <x-filament::section heading="Save" description="Status and product order are saved together on the same update.">
                    <div class="grid gap-3">
                        <x-filament::button
                            type="submit"
                            color="gray"
                            class="w-full justify-center"
                            data-save-status="draft"
                            data-default-label="Save draft"
                            data-loading-label="Saving draft..."
                        >
                            Save draft
                        </x-filament::button>
                        <x-filament::button
                            type="submit"
                            class="w-full justify-center"
                            data-save-status="active"
                            data-default-label="Save active"
                            data-loading-label="Saving active..."
                        >
                            Save active
                        </x-filament::button>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Status and product order are saved together.</p>
                </x-filament::section>
            </aside>
        </div>
    </form>

    @once
        @push('scripts')
            <script>
                const availableProducts = @json($availableProductsCollection->values()->all());
                const productMap = new Map(availableProducts.map((product) => [String(product.id), product]));

                const form = document.getElementById('collection-form');
                const selectedProductInputsContainer = document.getElementById('selected-product-inputs');
                const selectedProductsBody = document.getElementById('selected-products-body');
                const selectedProductsEmpty = document.getElementById('selected-products-empty');
                const productPicker = document.getElementById('product-picker');
                const productPickerSearch = document.getElementById('product-picker-search');
                const addSelectedProductButton = document.getElementById('add-selected-product');
                const statusPicker = document.getElementById('status-picker');
                const statusInput = document.getElementById('status-input');
                const saveButtons = Array.from(document.querySelectorAll('[data-save-status]'));
                const pendingStatusHint = document.getElementById('pending-status-hint');
                const pendingStatusValue = document.getElementById('pending-status-value');

                let selectedProductIds = Array.from(selectedProductInputsContainer.querySelectorAll('input[name="selected_product_ids[]"]'))
                    .map((input) => String(input.value))
                    .filter((value, index, values) => value !== '' && values.indexOf(value) === index);

                let isSubmitting = false;
                let submitStatus = null;

                const updatePickerOptions = () => {
                    const query = productPickerSearch.value.trim().toLowerCase();

                    Array.from(productPicker.options).forEach((option) => {
                        if (option.value === '') {
                            option.hidden = false;
                            return;
                        }

                        option.hidden = query !== '' && !option.text.toLowerCase().includes(query);
                    });
                };

                const syncHiddenInputs = () => {
                    selectedProductInputsContainer.innerHTML = '';

                    selectedProductIds.forEach((productId) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'selected_product_ids[]';
                        input.value = productId;
                        selectedProductInputsContainer.appendChild(input);
                    });
                };

                const createActionButton = (label, action, productId, disabled = false) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.dataset.action = action;
                    button.dataset.productId = productId;
                    button.disabled = disabled;
                    button.className = 'inline-flex items-center justify-center rounded-xl border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-white/10 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10';
                    button.textContent = label;

                    return button;
                };

                const renderSelectedProducts = () => {
                    selectedProductsBody.innerHTML = '';

                    selectedProductIds.forEach((productId, index) => {
                        const product = productMap.get(productId);

                        if (!product) {
                            return;
                        }

                        const row = document.createElement('tr');
                        row.className = 'divide-x-0';

                        const thumbnailCell = document.createElement('td');
                        thumbnailCell.className = 'px-5 py-4';
                        if (product.image_url) {
                            const image = document.createElement('img');
                            image.src = product.image_url;
                            image.alt = product.title;
                            image.className = 'h-10 w-10 rounded-xl border border-gray-200 object-cover shadow-sm dark:border-white/10';
                            thumbnailCell.appendChild(image);
                        } else {
                            const placeholder = document.createElement('span');
                            placeholder.className = 'inline-flex h-10 w-10 rounded-xl border border-dashed border-gray-300 bg-gray-100 dark:border-white/10 dark:bg-white/5';
                            thumbnailCell.appendChild(placeholder);
                        }

                        const titleCell = document.createElement('td');
                        titleCell.className = 'px-5 py-4 font-medium text-gray-950 dark:text-white';
                        titleCell.textContent = product.title;

                        const reorderCell = document.createElement('td');
                        reorderCell.className = 'px-5 py-4';
                        const reorderWrap = document.createElement('div');
                        reorderWrap.className = 'flex flex-wrap items-center gap-2';
                        reorderWrap.appendChild(createActionButton('Move up', 'move-up', productId, index === 0));
                        reorderWrap.appendChild(createActionButton('Move down', 'move-down', productId, index === selectedProductIds.length - 1));
                        reorderCell.appendChild(reorderWrap);

                        const removeCell = document.createElement('td');
                        removeCell.className = 'px-5 py-4';
                        removeCell.appendChild(createActionButton('Remove', 'remove', productId));

                        row.appendChild(thumbnailCell);
                        row.appendChild(titleCell);
                        row.appendChild(reorderCell);
                        row.appendChild(removeCell);

                        selectedProductsBody.appendChild(row);
                    });

                    selectedProductsEmpty.classList.toggle('hidden', selectedProductIds.length > 0);
                    syncHiddenInputs();
                };

                addSelectedProductButton.addEventListener('click', () => {
                    const selectedProductId = String(productPicker.value || '');

                    if (selectedProductId === '' || !productMap.has(selectedProductId)) {
                        return;
                    }

                    if (!selectedProductIds.includes(selectedProductId)) {
                        selectedProductIds.push(selectedProductId);
                        renderSelectedProducts();
                    }
                });

                selectedProductsBody.addEventListener('click', (event) => {
                    const button = event.target.closest('button[data-action]');

                    if (!button) {
                        return;
                    }

                    const action = button.dataset.action;
                    const productId = String(button.dataset.productId || '');
                    const index = selectedProductIds.indexOf(productId);

                    if (index === -1) {
                        return;
                    }

                    if (action === 'remove') {
                        selectedProductIds.splice(index, 1);
                    }

                    if (action === 'move-up' && index > 0) {
                        [selectedProductIds[index - 1], selectedProductIds[index]] = [selectedProductIds[index], selectedProductIds[index - 1]];
                    }

                    if (action === 'move-down' && index < selectedProductIds.length - 1) {
                        [selectedProductIds[index], selectedProductIds[index + 1]] = [selectedProductIds[index + 1], selectedProductIds[index]];
                    }

                    renderSelectedProducts();
                });

                productPickerSearch.addEventListener('input', updatePickerOptions);

                statusPicker.addEventListener('change', () => {
                    statusInput.value = statusPicker.value;
                });

                saveButtons.forEach((button) => {
                    button.addEventListener('click', () => {
                        submitStatus = button.dataset.saveStatus;
                        statusInput.value = submitStatus;
                        statusPicker.value = submitStatus;
                    });
                });

                form.addEventListener('submit', (event) => {
                    if (isSubmitting) {
                        event.preventDefault();
                        return;
                    }

                    isSubmitting = true;

                    const finalStatus = submitStatus || statusInput.value || statusPicker.value || 'draft';
                    statusInput.value = finalStatus;
                    statusPicker.value = finalStatus;

                    saveButtons.forEach((button) => {
                        const isTargetButton = button.dataset.saveStatus === finalStatus;
                        const loadingLabel = button.dataset.loadingLabel || 'Saving...';

                        button.disabled = true;
                        button.setAttribute('aria-busy', isTargetButton ? 'true' : 'false');

                        if (isTargetButton) {
                            button.textContent = loadingLabel;
                        }
                    });

                    addSelectedProductButton.disabled = true;
                    addSelectedProductButton.setAttribute('aria-busy', 'true');

                    if (pendingStatusHint && pendingStatusValue) {
                        pendingStatusValue.textContent = finalStatus === 'active' ? 'Active' : 'Draft';
                        pendingStatusHint.classList.remove('hidden');
                    }
                });

                updatePickerOptions();
                renderSelectedProducts();
            </script>
        @endpush
    @endonce
</div>
</x-filament-panels::page>
