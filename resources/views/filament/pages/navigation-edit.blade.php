@php
    /** @var \App\Models\Store|null $store */
    /** @var \App\Models\StoreMenu|null $menu */
    $menuName = $menuKey === 'footer' ? __('Footer menu') : __('Main menu');

    $initialItemsSource = old('items');

    if (! is_array($initialItemsSource)) {
        $initialItemsSource = $menu?->items
            ?->sortBy('position')
            ->values()
            ->map(static fn ($item): array => [
                'id' => (int) $item->id,
                'label' => (string) $item->label,
                'link_type' => (string) $item->link_type,
                'link_ref_id' => $item->link_ref_id !== null ? (int) $item->link_ref_id : null,
                'url' => $item->url !== null ? (string) $item->url : null,
                'position' => (int) $item->position,
            ])
            ->all() ?? [];
    }

    $initialItems = collect($initialItemsSource)
        ->map(static function (mixed $item): array {
            if (! is_array($item)) {
                return [
                    'id' => null,
                    'label' => '',
                    'link_type' => 'home',
                    'link_ref_id' => null,
                    'url' => null,
                    'position' => 0,
                ];
            }

            $linkRefId = isset($item['link_ref_id']) && $item['link_ref_id'] !== '' ? (int) $item['link_ref_id'] : null;
            $url = isset($item['url']) ? trim((string) $item['url']) : '';

            return [
                'id' => isset($item['id']) && $item['id'] !== '' ? (int) $item['id'] : null,
                'label' => trim((string) ($item['label'] ?? '')),
                'link_type' => (string) ($item['link_type'] ?? 'home'),
                'link_ref_id' => $linkRefId,
                'url' => $url === '' ? null : $url,
                'position' => isset($item['position']) ? max(0, (int) $item['position']) : 0,
            ];
        })
        ->sortBy('position')
        ->values()
        ->all();

    $navigationEditorCopy = [
        'home' => __('Home'),
        'collection' => __('Collection'),
        'product' => __('Product'),
        'page' => __('Page'),
        'customUrl' => __('Custom URL'),
        'unknownCollection' => __('Unknown collection'),
        'unknownProduct' => __('Unknown product'),
        'unknownPage' => __('Unknown page'),
        'collectionPrefix' => __('Collection:'),
        'productPrefix' => __('Product:'),
        'pagePrefix' => __('Page:'),
        'urlPrefix' => __('URL:'),
        'moveUp' => __('Move up'),
        'moveDown' => __('Move down'),
        'edit' => __('Edit'),
        'remove' => __('Remove'),
        'labelRequired' => __('Label is required.'),
        'linkTypeRequired' => __('Link type is required.'),
        'selectCollection' => __('Please select a collection.'),
        'selectProduct' => __('Please select a product.'),
        'selectPage' => __('Please select a page.'),
        'invalidUrl' => __('Use a full URL or valid relative path.'),
        'confirmRemove' => __('Remove this menu item?'),
    ];
@endphp

<x-filament-panels::page>
<div class="space-y-6">
    @include('filament.pages.partials.navigation-tabs')

    <div class="flex items-center">
        <x-filament::button
            tag="a"
            href="{{ url('/admin/navigation') }}"
            icon="heroicon-m-arrow-left"
            color="gray"
            outlined
        >
            {{ __('Back to navigation') }}
        </x-filament::button>
    </div>

    <p class="text-sm text-gray-600 dark:text-gray-300">
        {{ __('Manage the links shown in this menu.') }}
    </p>

    @if ($errors->any())
        <x-filament::section>
            <div class="rounded-lg border border-danger-600/20 bg-danger-50 px-4 py-3 text-sm text-danger-700 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-300">
                {{ $errors->first() }}
            </div>
        </x-filament::section>
    @endif

    <form id="navigation-menu-form" method="POST" action="{{ route('admin.navigation.update', ['menu' => $menuKey]) }}" novalidate>
        @csrf
        @method('PUT')

        <div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)] xl:items-start">
            <div class="space-y-6">
                <x-filament::section :heading="__('Menu info')" :description="__('Keep the current menu identity visible while editing its storefront links.')">
                    <div class="grid gap-2">
                        <label for="menu-name" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Menu name') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="menu-name" type="text" value="{{ $menuName }}" readonly disabled />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Used internally to identify this menu.') }}</p>
                    </div>
                </x-filament::section>

                <x-filament::section :heading="__('Menu items')" :description="__('Add, edit, remove, and reorder the links that appear in this storefront menu.')">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('Add and arrange the links shown in this menu.') }}</p>
                        <x-filament::button type="button" id="add-menu-item-button" icon="heroicon-m-plus">
                            {{ __('Add menu item') }}
                        </x-filament::button>
                    </div>

                    @error('items')
                        <p class="mt-2 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror

                    <div class="overflow-x-auto rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/5">
                        <table class="min-w-[860px] w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                            <thead>
                                <tr>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">{{ __('Label') }}</th>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">{{ __('Link type') }}</th>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">{{ __('Target summary') }}</th>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">{{ __('Reorder') }}</th>
                                    <th class="px-5 py-3.5 text-left text-xs font-semibold uppercase tracking-[0.14em] text-gray-500 dark:text-gray-300">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody id="menu-items-body"></tbody>
                        </table>
                        <div id="menu-items-empty" class="border-t border-dashed border-gray-200 px-5 py-6 text-sm text-gray-500 dark:border-white/10 dark:text-gray-300">{{ __('No menu items yet') }}</div>
                    </div>

                    <div id="menu-item-inputs"></div>
                </x-filament::section>
            </div>

            <aside class="space-y-6">
                <x-filament::section :heading="__('Save')" :description="__('Menu items, order, and target changes are saved together in one update.')">
                    <div>
                        <x-filament::button type="submit" class="w-full justify-center">
                            {{ __('Save changes') }}
                        </x-filament::button>
                    </div>
                </x-filament::section>
            </aside>
        </div>
    </form>

    <x-filament::modal id="menu-item-editor-modal" width="lg" :close-by-clicking-away="false" :heading="__('Menu item')">
        <div class="grid gap-4">
            <div class="grid gap-2">
                <label for="menu-item-label" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Label') }}</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="menu-item-label" type="text" />
                </x-filament::input.wrapper>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Text shown in the storefront menu.') }}</p>
                <p id="menu-item-label-error" class="hidden text-sm text-danger-600 dark:text-danger-400"></p>
            </div>

            <div class="grid gap-2">
                <label for="menu-item-link-type" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Link type') }}</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="menu-item-link-type">
                        <option value="home">{{ __('Home') }}</option>
                        <option value="collection">{{ __('Collection') }}</option>
                        <option value="product">{{ __('Product') }}</option>
                        <option value="page">{{ __('Page') }}</option>
                        <option value="custom_url">{{ __('Custom URL') }}</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <p id="menu-item-link-type-error" class="hidden text-sm text-danger-600 dark:text-danger-400"></p>
            </div>

            <div id="menu-item-collection-field" class="hidden grid gap-2">
                <label for="menu-item-collection-target" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Collection') }}</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="menu-item-collection-target">
                        <option value="">{{ __('Choose a collection') }}</option>
                        @foreach ($availableCollections as $collection)
                            <option value="{{ $collection['id'] }}">{{ $collection['name'] }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <p id="menu-item-collection-error" class="hidden text-sm text-danger-600 dark:text-danger-400"></p>
            </div>

            <div id="menu-item-product-field" class="hidden grid gap-2">
                <label for="menu-item-product-target" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Product') }}</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="menu-item-product-target">
                        <option value="">{{ __('Choose a product') }}</option>
                        @foreach ($availableProducts as $product)
                            <option value="{{ $product['id'] }}">{{ $product['title'] }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <p id="menu-item-product-error" class="hidden text-sm text-danger-600 dark:text-danger-400"></p>
            </div>

            <div id="menu-item-page-field" class="hidden grid gap-2">
                <label for="menu-item-page-target" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Page') }}</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="menu-item-page-target">
                        <option value="">{{ __('Choose a page') }}</option>
                        @foreach ($availablePages as $page)
                            <option value="{{ $page['id'] }}">{{ $page['title'] }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <p id="menu-item-page-error" class="hidden text-sm text-danger-600 dark:text-danger-400"></p>
            </div>

            <div id="menu-item-custom-url-field" class="hidden grid gap-2">
                <label for="menu-item-custom-url" class="text-sm font-medium text-gray-950 dark:text-white">URL</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="menu-item-custom-url" type="text" />
                </x-filament::input.wrapper>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Use a full URL or valid relative path.') }}</p>
                <p id="menu-item-custom-url-error" class="hidden text-sm text-danger-600 dark:text-danger-400"></p>
            </div>
        </div>

        <x-slot name="footer">
            <div class="flex w-full flex-wrap justify-end gap-3">
                <x-filament::button type="button" color="gray" outlined id="menu-item-cancel-button">
                    {{ __('Cancel') }}
                </x-filament::button>
                <x-filament::button type="button" id="menu-item-save-button">
                    {{ __('Save item') }}
                </x-filament::button>
            </div>
        </x-slot>
    </x-filament::modal>

    @once
        @push('scripts')
            <script>
                const initialMenuItems = @json($initialItems);
                const availableCollections = @json($availableCollections);
                const availableProducts = @json($availableProducts);
                const availablePages = @json($availablePages);
                const copy = @js($navigationEditorCopy);

                const collectionMap = new Map(availableCollections.map((item) => [String(item.id), item.name]));
                const productMap = new Map(availableProducts.map((item) => [String(item.id), item.title]));
                const pageMap = new Map(availablePages.map((item) => [String(item.id), item.title]));

                const menuItemsBody = document.getElementById('menu-items-body');
                const menuItemsEmpty = document.getElementById('menu-items-empty');
                const menuItemInputs = document.getElementById('menu-item-inputs');
                const addMenuItemButton = document.getElementById('add-menu-item-button');
                const navigationMenuForm = document.getElementById('navigation-menu-form');

                const itemLabelInput = document.getElementById('menu-item-label');
                const linkTypeSelect = document.getElementById('menu-item-link-type');
                const collectionTargetSelect = document.getElementById('menu-item-collection-target');
                const productTargetSelect = document.getElementById('menu-item-product-target');
                const pageTargetSelect = document.getElementById('menu-item-page-target');
                const customUrlInput = document.getElementById('menu-item-custom-url');

                const collectionField = document.getElementById('menu-item-collection-field');
                const productField = document.getElementById('menu-item-product-field');
                const pageField = document.getElementById('menu-item-page-field');
                const customUrlField = document.getElementById('menu-item-custom-url-field');

                const itemLabelError = document.getElementById('menu-item-label-error');
                const linkTypeError = document.getElementById('menu-item-link-type-error');
                const collectionError = document.getElementById('menu-item-collection-error');
                const productError = document.getElementById('menu-item-product-error');
                const pageError = document.getElementById('menu-item-page-error');
                const customUrlError = document.getElementById('menu-item-custom-url-error');

                const saveItemButton = document.getElementById('menu-item-save-button');
                const cancelItemButton = document.getElementById('menu-item-cancel-button');

                let editingIndex = null;

                let menuItems = initialMenuItems.map((item) => normalizeItem(item));

                function normalizeItem(item) {
                    const normalized = {
                        id: item.id !== null && item.id !== undefined && item.id !== '' ? Number.parseInt(item.id, 10) : null,
                        label: String(item.label ?? '').trim(),
                        link_type: String(item.link_type ?? 'home'),
                        link_ref_id: item.link_ref_id !== null && item.link_ref_id !== undefined && item.link_ref_id !== ''
                            ? Number.parseInt(item.link_ref_id, 10)
                            : null,
                        url: item.url !== null && item.url !== undefined && String(item.url).trim() !== ''
                            ? String(item.url).trim()
                            : null,
                    };

                    if (! ['home', 'collection', 'product', 'page', 'custom_url'].includes(normalized.link_type)) {
                        normalized.link_type = 'home';
                    }

                    if (! Number.isInteger(normalized.link_ref_id) || normalized.link_ref_id <= 0) {
                        normalized.link_ref_id = null;
                    }

                    return normalized;
                }

                function formatLinkType(linkType) {
                    const labels = {
                        home: copy.home,
                        collection: copy.collection,
                        product: copy.product,
                        page: copy.page,
                        custom_url: copy.customUrl,
                    };

                    return labels[linkType] ?? copy.home;
                }

                function targetSummary(item) {
                    if (item.link_type === 'home') {
                        return copy.home;
                    }

                    if (item.link_type === 'collection') {
                        const label = collectionMap.get(String(item.link_ref_id)) ?? copy.unknownCollection;
                        return `${copy.collectionPrefix} ${label}`;
                    }

                    if (item.link_type === 'product') {
                        const label = productMap.get(String(item.link_ref_id)) ?? copy.unknownProduct;
                        return `${copy.productPrefix} ${label}`;
                    }

                    if (item.link_type === 'page') {
                        const label = pageMap.get(String(item.link_ref_id)) ?? copy.unknownPage;
                        return `${copy.pagePrefix} ${label}`;
                    }

                    return `${copy.urlPrefix} ${item.url ?? ''}`;
                }

                function rowActionButton(label, action, index, variant = 'default', disabled = false) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.dataset.action = action;
                    button.dataset.index = String(index);
                    button.disabled = disabled;
                    button.className = 'inline-flex items-center justify-center rounded-xl border px-3 py-1.5 text-xs font-medium shadow-sm transition disabled:cursor-not-allowed disabled:opacity-50 ' +
                        (variant === 'danger'
                            ? 'border-danger-200 bg-danger-50 text-danger-700 hover:bg-danger-100 dark:border-danger-500/20 dark:bg-danger-500/10 dark:text-danger-200 dark:hover:bg-danger-500/20'
                            : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-white/10 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10');
                    button.textContent = label;

                    return button;
                }

                function syncHiddenInputs() {
                    menuItemInputs.innerHTML = '';

                    menuItems.forEach((item, index) => {
                        const pairs = {
                            id: item.id ?? '',
                            label: item.label,
                            link_type: item.link_type,
                            link_ref_id: item.link_ref_id ?? '',
                            url: item.url ?? '',
                            position: index,
                        };

                        Object.entries(pairs).forEach(([key, value]) => {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = `items[${index}][${key}]`;
                            input.value = String(value);
                            menuItemInputs.appendChild(input);
                        });
                    });
                }

                function renderMenuItems() {
                    menuItemsBody.innerHTML = '';

                    menuItems.forEach((item, index) => {
                        const row = document.createElement('tr');

                        const labelCell = document.createElement('td');
                        labelCell.className = 'px-5 py-4 font-medium text-gray-950 dark:text-white';
                        labelCell.textContent = item.label;

                        const typeCell = document.createElement('td');
                        typeCell.className = 'px-5 py-4 whitespace-nowrap text-gray-600 dark:text-gray-300';
                        typeCell.textContent = formatLinkType(item.link_type);

                        const targetCell = document.createElement('td');
                        targetCell.className = 'px-5 py-4 text-gray-600 dark:text-gray-300';
                        targetCell.textContent = targetSummary(item);

                        const reorderCell = document.createElement('td');
                        reorderCell.className = 'px-5 py-4';
                        const reorderWrap = document.createElement('div');
                        reorderWrap.className = 'flex flex-wrap items-center gap-2';
                        reorderWrap.appendChild(rowActionButton(copy.moveUp, 'move-up', index, 'default', index === 0));
                        reorderWrap.appendChild(rowActionButton(copy.moveDown, 'move-down', index, 'default', index === menuItems.length - 1));
                        reorderCell.appendChild(reorderWrap);

                        const actionsCell = document.createElement('td');
                        actionsCell.className = 'px-5 py-4';
                        const actionsWrap = document.createElement('div');
                        actionsWrap.className = 'flex flex-wrap items-center gap-2';
                        actionsWrap.appendChild(rowActionButton(copy.edit, 'edit', index));
                        actionsWrap.appendChild(rowActionButton(copy.remove, 'remove', index, 'danger'));
                        actionsCell.appendChild(actionsWrap);

                        row.appendChild(labelCell);
                        row.appendChild(typeCell);
                        row.appendChild(targetCell);
                        row.appendChild(reorderCell);
                        row.appendChild(actionsCell);

                        menuItemsBody.appendChild(row);
                    });

                    menuItemsEmpty.classList.toggle('hidden', menuItems.length > 0);
                    syncHiddenInputs();
                }

                function clearModalErrors() {
                    [
                        itemLabelError,
                        linkTypeError,
                        collectionError,
                        productError,
                        pageError,
                        customUrlError,
                    ].forEach((element) => {
                        element.textContent = '';
                        element.classList.add('hidden');
                    });
                }

                function setModalError(element, message) {
                    element.textContent = message;
                    element.classList.remove('hidden');
                }

                function updateConditionalFields() {
                    const linkType = linkTypeSelect.value;

                    collectionField.classList.toggle('hidden', linkType !== 'collection');
                    productField.classList.toggle('hidden', linkType !== 'product');
                    pageField.classList.toggle('hidden', linkType !== 'page');
                    customUrlField.classList.toggle('hidden', linkType !== 'custom_url');
                }

                function openItemEditor(index = null) {
                    clearModalErrors();

                    if (index === null) {
                        editingIndex = null;
                        itemLabelInput.value = '';
                        linkTypeSelect.value = 'home';
                        collectionTargetSelect.value = '';
                        productTargetSelect.value = '';
                        pageTargetSelect.value = '';
                        customUrlInput.value = '';
                    } else {
                        const current = menuItems[index];

                        editingIndex = index;
                        itemLabelInput.value = current.label;
                        linkTypeSelect.value = current.link_type;
                        collectionTargetSelect.value = current.link_type === 'collection' && current.link_ref_id !== null ? String(current.link_ref_id) : '';
                        productTargetSelect.value = current.link_type === 'product' && current.link_ref_id !== null ? String(current.link_ref_id) : '';
                        pageTargetSelect.value = current.link_type === 'page' && current.link_ref_id !== null ? String(current.link_ref_id) : '';
                        customUrlInput.value = current.link_type === 'custom_url' && current.url !== null ? current.url : '';
                    }

                    updateConditionalFields();

                    window.dispatchEvent(new CustomEvent('open-modal', {
                        detail: { id: 'menu-item-editor-modal' },
                    }));
                }

                function closeItemEditor() {
                    window.dispatchEvent(new CustomEvent('close-modal', {
                        detail: { id: 'menu-item-editor-modal' },
                    }));
                }

                function isValidCustomUrl(url) {
                    const trimmedUrl = String(url ?? '').trim();

                    if (/^#[A-Za-z0-9][A-Za-z0-9._:-]*$/.test(trimmedUrl)) {
                        return true;
                    }

                    if (trimmedUrl.startsWith('/') && ! trimmedUrl.startsWith('//')) {
                        return true;
                    }

                    try {
                        const parsedUrl = new URL(trimmedUrl);

                        return ['http:', 'https:'].includes(parsedUrl.protocol);
                    } catch (_) {
                        return false;
                    }
                }

                function saveItemFromEditor() {
                    clearModalErrors();

                    const label = itemLabelInput.value.trim();
                    const linkType = linkTypeSelect.value;
                    let linkRefId = null;
                    let url = null;

                    let hasError = false;

                    if (label === '') {
                        setModalError(itemLabelError, copy.labelRequired);
                        hasError = true;
                    }

                    if (! ['home', 'collection', 'product', 'page', 'custom_url'].includes(linkType)) {
                        setModalError(linkTypeError, copy.linkTypeRequired);
                        hasError = true;
                    }

                    if (linkType === 'collection') {
                        const value = collectionTargetSelect.value;

                        if (value === '') {
                            setModalError(collectionError, copy.selectCollection);
                            hasError = true;
                        } else {
                            linkRefId = Number.parseInt(value, 10);
                        }
                    }

                    if (linkType === 'product') {
                        const value = productTargetSelect.value;

                        if (value === '') {
                            setModalError(productError, copy.selectProduct);
                            hasError = true;
                        } else {
                            linkRefId = Number.parseInt(value, 10);
                        }
                    }

                    if (linkType === 'page') {
                        const value = pageTargetSelect.value;

                        if (value === '') {
                            setModalError(pageError, copy.selectPage);
                            hasError = true;
                        } else {
                            linkRefId = Number.parseInt(value, 10);
                        }
                    }

                    if (linkType === 'custom_url') {
                        const value = customUrlInput.value.trim();

                        if (value === '' || ! isValidCustomUrl(value)) {
                            setModalError(customUrlError, copy.invalidUrl);
                            hasError = true;
                        } else {
                            url = value;
                        }
                    }

                    if (hasError) {
                        return;
                    }

                    const existingId = editingIndex !== null ? menuItems[editingIndex]?.id ?? null : null;
                    const normalizedItem = {
                        id: existingId,
                        label,
                        link_type: linkType,
                        link_ref_id: linkRefId,
                        url,
                    };

                    if (editingIndex === null) {
                        menuItems.push(normalizedItem);
                    } else {
                        menuItems[editingIndex] = normalizedItem;
                    }

                    renderMenuItems();
                    closeItemEditor();
                }

                addMenuItemButton.addEventListener('click', () => {
                    openItemEditor();
                });

                menuItemsBody.addEventListener('click', (event) => {
                    const button = event.target.closest('button[data-action]');

                    if (!button) {
                        return;
                    }

                    const action = button.dataset.action;
                    const index = Number.parseInt(button.dataset.index || '-1', 10);

                    if (! Number.isInteger(index) || index < 0 || index >= menuItems.length) {
                        return;
                    }

                    if (action === 'edit') {
                        openItemEditor(index);
                        return;
                    }

                    if (action === 'remove') {
                        if (window.confirm(copy.confirmRemove)) {
                            menuItems.splice(index, 1);
                            renderMenuItems();
                        }

                        return;
                    }

                    if (action === 'move-up' && index > 0) {
                        [menuItems[index - 1], menuItems[index]] = [menuItems[index], menuItems[index - 1]];
                        renderMenuItems();
                        return;
                    }

                    if (action === 'move-down' && index < menuItems.length - 1) {
                        [menuItems[index], menuItems[index + 1]] = [menuItems[index + 1], menuItems[index]];
                        renderMenuItems();
                    }
                });

                linkTypeSelect.addEventListener('change', updateConditionalFields);
                saveItemButton.addEventListener('click', saveItemFromEditor);
                cancelItemButton.addEventListener('click', closeItemEditor);

                navigationMenuForm.addEventListener('submit', () => {
                    syncHiddenInputs();
                });

                renderMenuItems();
                updateConditionalFields();
            </script>
        @endpush
    @endonce
</div>
</x-filament-panels::page>
