@php
    use Illuminate\Support\Arr;
    use Illuminate\Support\Carbon;

    $formatValue = function ($value): string {
        if ($value instanceof Carbon) {
            return $value->format('Y-m-d H:i');
        }

        if (is_bool($value)) {
            return $value ? 'Enabled' : 'Disabled';
        }

        if (is_array($value)) {
            return implode(', ', array_map(static fn ($item) => is_scalar($item) ? (string) $item : json_encode($item), $value));
        }

        return filled($value) ? (string) $value : '—';
    };

    $billingChangeSummary = data_get($changeSummary, 'billing', []);
    $platformChangeSummary = data_get($changeSummary, 'platform_limits', []);
    $notificationChangeSummary = data_get($changeSummary, 'notifications', []);
    $emailChangeSummary = data_get($changeSummary, 'email', []);
    $allChangeSummary = array_filter([
        'Billing defaults' => $billingChangeSummary,
        'Platform limits and store rules' => $platformChangeSummary,
        'Notification defaults' => $notificationChangeSummary,
        'Email and deliverability' => $emailChangeSummary,
    ], static fn ($value) => filled($value));

    $billingReadonly = Arr::wrap(data_get($readonlySummary, 'platform_limits_and_store_rules', []));
    $checkoutReadonly = Arr::wrap(data_get($readonlySummary, 'checkout_and_publish_rules', []));
    $lastUpdatedAt = data_get($lastUpdatedContext, 'updated_at');
    $lastUpdatedBy = data_get($lastUpdatedContext, 'updated_by');
    $auditUrl = data_get($lastUpdatedContext, 'audit_url', '/platform/audit');
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        @if (! empty($validationErrors))
            <x-filament::section heading="Save error">
                <div class="rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-200">
                    <p class="font-semibold">Settings were not saved. Fix the highlighted fields and try again.</p>
                    <ul class="mt-3 list-disc space-y-1 ps-5">
                        @foreach (Arr::wrap($validationErrors) as $message)
                            <li>{{ is_array($message) ? implode(' ', Arr::wrap($message)) : $message }}</li>
                        @endforeach
                    </ul>
                </div>
            </x-filament::section>
        @endif

        <form wire:submit.prevent="saveSettings" class="space-y-6">
            <x-filament::section heading="Billing defaults">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    Affects future billing cycles only. Historical invoices are not recalculated or rewritten.
                </p>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Trial period days</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="0"
                                max="90"
                                wire:model.live.debounce.500ms="formData.billing.trial_days"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Integer days. Future subscriptions use this trial length.</p>
                        @error('formData.billing.trial_days')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Intro price amount</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="0"
                                step="1"
                                wire:model.live.debounce.500ms="formData.billing.intro_price_amount"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">IDR amount used during the intro billing phase.</p>
                        @error('formData.billing.intro_price_amount')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Intro pricing duration</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="0"
                                max="24"
                                wire:model.live.debounce.500ms="formData.billing.intro_duration_months"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Months before the standard price phase begins.</p>
                        @error('formData.billing.intro_duration_months')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Standard monthly price</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="0"
                                step="1"
                                wire:model.live.debounce.500ms="formData.billing.standard_monthly_price_amount"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">IDR amount used after the intro phase.</p>
                        @error('formData.billing.standard_monthly_price_amount')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Allow 3-month prepay</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <div class="flex items-center gap-3">
                            <input
                                type="checkbox"
                                wire:model.live="formData.billing.prepay_3m_enabled"
                                class="h-5 w-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5"
                            >
                            <span class="text-sm text-gray-600 dark:text-gray-300">Enable 3-month prepay coverage.</span>
                        </div>
                        @error('formData.billing.prepay_3m_enabled')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Allow 6-month prepay</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <div class="flex items-center gap-3">
                            <input
                                type="checkbox"
                                wire:model.live="formData.billing.prepay_6m_enabled"
                                class="h-5 w-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5"
                            >
                            <span class="text-sm text-gray-600 dark:text-gray-300">Enable 6-month prepay coverage.</span>
                        </div>
                        @error('formData.billing.prepay_6m_enabled')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">6-month prepay discount</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                wire:model.live.debounce.500ms="formData.billing.prepay_6m_discount_percent"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Percentage discount applied only when 6-month prepay is enabled.</p>
                        @error('formData.billing.prepay_6m_discount_percent')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Allow 12-month prepay</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <div class="flex items-center gap-3">
                            <input
                                type="checkbox"
                                wire:model.live="formData.billing.prepay_12m_enabled"
                                class="h-5 w-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5"
                            >
                            <span class="text-sm text-gray-600 dark:text-gray-300">Enable 12-month prepay coverage.</span>
                        </div>
                        @error('formData.billing.prepay_12m_enabled')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">12-month prepay discount</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                wire:model.live.debounce.500ms="formData.billing.prepay_12m_discount_percent"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Percentage discount applied only when 12-month prepay is enabled.</p>
                        @error('formData.billing.prepay_12m_discount_percent')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Grace period days</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="0"
                                max="30"
                                wire:model.live.debounce.500ms="formData.billing.grace_period_days"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Days after an invoice due date before checkout is blocked.</p>
                        @error('formData.billing.grace_period_days')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <div class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5 md:col-span-2 xl:col-span-3">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Billing reminder defaults</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                            @foreach ([
                                'invoice_created_enabled' => 'Invoice created reminder enabled',
                                'due_date_enabled' => 'Due-date reminder enabled',
                                'overdue_enabled' => 'Overdue reminder enabled',
                                'final_enabled' => 'Final reminder enabled',
                            ] as $key => $label)
                                <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-white/10">
                                    <input
                                        type="checkbox"
                                        wire:model.live="formData.billing.reminder_schedule.{{ $key }}"
                                        class="mt-1 h-5 w-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5"
                                    >
                                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section heading="Platform limits and store rules">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    Only real platform settings are editable here. Locked product rules are informational only.
                </p>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Maximum custom domains per store</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="1"
                                max="100"
                                wire:model.live.debounce.500ms="formData.platform_limits.max_custom_domains_per_store"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Identity domain is not counted. Current locked default is 3.</p>
                        @error('formData.platform_limits.max_custom_domains_per_store')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    @foreach ($billingReadonly as $item)
                        <article class="space-y-2 rounded-xl border border-dashed border-gray-300 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ data_get($item, 'label', 'Locked rule') }}</span>
                                <x-filament::badge color="gray">{{ data_get($item, 'badge', 'Locked rule') }}</x-filament::badge>
                            </div>
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $formatValue(data_get($item, 'value')) }}</p>
                            @if (filled(data_get($item, 'helper')))
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ data_get($item, 'helper') }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </x-filament::section>

            <x-filament::section heading="Checkout and publish rules">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    These are current platform rules. This section is read-only in M11C.
                </p>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($checkoutReadonly as $item)
                        <article class="space-y-2 rounded-xl border border-dashed border-gray-300 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ data_get($item, 'label', 'Locked rule') }}</span>
                                <x-filament::badge color="gray">{{ data_get($item, 'badge', 'Locked rule') }}</x-filament::badge>
                            </div>
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $formatValue(data_get($item, 'value')) }}</p>
                            @if (filled(data_get($item, 'helper')))
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ data_get($item, 'helper') }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </x-filament::section>

            <x-filament::section heading="Notification defaults">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    These defaults apply to new stores. This page does not promise retroactive changes for existing stores.
                </p>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ([
                        'default_customer_email_enabled' => ['label' => 'Default customer email notifications enabled', 'helper' => 'Used when new stores inherit platform notification defaults.'],
                        'default_customer_whatsapp_enabled' => ['label' => 'Default customer WhatsApp notifications enabled', 'helper' => 'Used when new stores inherit platform notification defaults.'],
                        'default_merchant_email_enabled' => ['label' => 'Default merchant email notifications enabled', 'helper' => 'Used when new stores inherit platform notification defaults.'],
                        'default_merchant_whatsapp_enabled' => ['label' => 'Default merchant WhatsApp notifications enabled', 'helper' => 'Used when new stores inherit platform notification defaults.'],
                    ] as $field => $config)
                        <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $config['label'] }}</span>
                                <x-filament::badge color="gray">Editable</x-filament::badge>
                            </div>
                            <div class="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    wire:model.live="formData.notifications.{{ $field }}"
                                    class="h-5 w-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5"
                                >
                                <span class="text-sm text-gray-600 dark:text-gray-300">{{ $config['helper'] }}</span>
                            </div>
                            @error('formData.notifications.'.$field)
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </label>
                    @endforeach

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Default language</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input.select wire:model.live="formData.notifications.default_language">
                                @foreach (['id' => 'Indonesian', 'en' => 'English'] as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Used as the default notification language for new stores.</p>
                        @error('formData.notifications.default_language')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">New stores inherit notification defaults automatically</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <div class="flex items-center gap-3">
                            <input
                                type="checkbox"
                                wire:model.live="formData.notifications.auto_apply_to_new_stores"
                                class="h-5 w-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5"
                            >
                            <span class="text-sm text-gray-600 dark:text-gray-300">Applies to stores created after this change.</span>
                        </div>
                        @error('formData.notifications.auto_apply_to_new_stores')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>
                </div>
            </x-filament::section>

            <x-filament::section heading="Email and deliverability">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    Controls transactional sender identities. Provider secrets stay in environment variables.
                </p>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Default sender domain</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="text"
                                wire:model.live.debounce.500ms="formData.email.default_sender_domain"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Used as the platform reference domain for sender addresses.</p>
                        @error('formData.email.default_sender_domain')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    @foreach ([
                        'platform_support' => ['label' => 'Support', 'name' => 'platform_support_from_name', 'email' => 'platform_support_from_email', 'reply' => 'platform_support_reply_to_email'],
                        'platform_billing' => ['label' => 'Billing', 'name' => 'platform_billing_from_name', 'email' => 'platform_billing_from_email', 'reply' => 'platform_billing_reply_to_email'],
                        'platform_domains' => ['label' => 'Domains', 'name' => 'platform_domains_from_name', 'email' => 'platform_domains_from_email', 'reply' => 'platform_domains_reply_to_email'],
                    ] as $identity)
                        <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $identity['label'] }} identity</span>
                                <x-filament::badge color="gray">Editable</x-filament::badge>
                            </div>

                            @foreach ([
                                $identity['name'] => 'Sender name',
                                $identity['email'] => 'Sender address',
                                $identity['reply'] => 'Inbox reply-to',
                            ] as $field => $label)
                                <label class="space-y-1">
                                    <span class="text-xs font-medium text-gray-600 dark:text-gray-300">{{ $label }}</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input
                                            type="text"
                                            wire:model.live.debounce.500ms="formData.email.{{ $field }}"
                                        />
                                    </x-filament::input.wrapper>
                                    @error('formData.email.'.$field)
                                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                    @enderror
                                </label>
                            @endforeach
                        </div>
                    @endforeach

                    @foreach ([
                        'store_notifications_from_email' => ['label' => 'Store notification sender address', 'helper' => 'Used for store-to-customer transactional email.'],
                        'store_notifications_from_name_template' => ['label' => 'Store sender display template', 'helper' => 'Use {{store_name}} where the store name should appear.'],
                        'store_ops_from_name' => ['label' => 'Store alert sender name', 'helper' => 'Used for operational alerts sent to merchants.'],
                        'test_recipient_email' => ['label' => 'Test recipient email', 'helper' => 'Optional mailbox for future test-send actions.'],
                    ] as $field => $config)
                        <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $config['label'] }}</span>
                                <x-filament::badge color="gray">Editable</x-filament::badge>
                            </div>
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    type="text"
                                    wire:model.live.debounce.500ms="formData.email.{{ $field }}"
                                />
                            </x-filament::input.wrapper>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $config['helper'] }}</p>
                            @error('formData.email.'.$field)
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </label>
                    @endforeach

                    @foreach ([
                        'email_sending_enabled' => ['label' => 'All transactional email sending enabled', 'helper' => 'Global email kill switch.'],
                        'platform_email_enabled' => ['label' => 'Platform to merchant email enabled', 'helper' => 'Controls account, billing, domain, and support emails.'],
                        'store_transactional_email_enabled' => ['label' => 'Store to customer transactional email enabled', 'helper' => 'Controls customer-facing order and account emails.'],
                    ] as $field => $config)
                        <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $config['label'] }}</span>
                                <x-filament::badge color="gray">Editable</x-filament::badge>
                            </div>
                            <div class="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    wire:model.live="formData.email.{{ $field }}"
                                    class="h-5 w-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-white/20 dark:bg-white/5"
                                >
                                <span class="text-sm text-gray-600 dark:text-gray-300">{{ $config['helper'] }}</span>
                            </div>
                            @error('formData.email.'.$field)
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </label>
                    @endforeach
                </div>
            </x-filament::section>

            <x-filament::section heading="Change summary and save actions">
                <div class="space-y-4">
                    @if ($isDirty)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-500/30 dark:bg-amber-500/10">
                            <p class="text-sm font-semibold text-amber-900 dark:text-amber-100">Pending changes</p>
                            <div class="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                @foreach ($allChangeSummary as $groupLabel => $items)
                                    <article class="rounded-lg border border-amber-200 bg-white p-3 dark:border-amber-500/20 dark:bg-white/5">
                                        <p class="text-xs uppercase tracking-[0.14em] text-amber-700 dark:text-amber-200">{{ $groupLabel }}</p>
                                        <ul class="mt-2 space-y-1 text-sm text-amber-900 dark:text-amber-50">
                                            @foreach (Arr::wrap($items) as $item)
                                                @if (is_array($item))
                                                    <li>{{ data_get($item, 'label', data_get($item, 'key', 'Changed setting')) }}</li>
                                                @else
                                                    <li>{{ $item }}</li>
                                                @endif
                                            @endforeach
                                        </ul>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                            No changes to save.
                        </div>
                    @endif

                    <div class="flex flex-col gap-3 sm:flex-row">
                        <x-filament::button type="submit" size="sm" :disabled="! $isDirty" wire:loading.attr="disabled">
                            Save settings
                        </x-filament::button>

                        <x-filament::button
                            type="button"
                            size="sm"
                            color="gray"
                            outlined
                            :disabled="! $isDirty"
                            wire:click="resetUnsavedChanges"
                            wire:loading.attr="disabled"
                        >
                            Reset unsaved changes
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section heading="Audit and last updated context">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    Shows the last committed settings change.
                </p>

                <div class="grid gap-4 md:grid-cols-3">
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Last updated at</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $formatValue($lastUpdatedAt) }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Last updated by</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $formatValue($lastUpdatedBy) }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Audit log</p>
                        <div class="mt-3">
                            <x-filament::button tag="a" href="{{ url($auditUrl) }}" size="sm" color="gray" outlined>
                                View audit logs
                            </x-filament::button>
                        </div>
                    </article>
                </div>
            </x-filament::section>
        </form>

        <x-filament::section heading="Subscription plan payment commissions">
            <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                Platform controls the commission percentage per payment method for each subscription plan. Saving a plan keeps the rates even if provider split-rule sync still needs attention.
            </p>

            <div class="space-y-6">
                @foreach ($subscriptionPlans as $plan)
                    <form wire:submit.prevent="savePlanRates({{ $plan['id'] }})" class="space-y-4">
                        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-white/10 dark:bg-white/5">
                            <div class="flex flex-col gap-3 border-b border-gray-200 pb-4 dark:border-white/10 md:flex-row md:items-center md:justify-between">
                                <div>
                                    <p class="text-base font-semibold text-gray-950 dark:text-white">{{ $plan['name'] }}</p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $plan['code'] }}</p>
                                </div>
                                <x-filament::badge :color="$plan['is_active'] ? 'success' : 'gray'">
                                    {{ $plan['is_active'] ? 'Active' : 'Inactive' }}
                                </x-filament::badge>
                            </div>

                            <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
                                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                                    <thead class="bg-gray-50 dark:bg-white/5">
                                        <tr>
                                            @foreach (['Payment method', 'Family', 'Commission %', 'Sync status', 'Split rule', 'Sync detail'] as $heading)
                                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                                        @foreach ($plan['methods'] as $method)
                                            <tr>
                                                <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $method['label'] }}</td>
                                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $method['family'] }}</td>
                                                <td class="px-4 py-3">
                                                    <div class="w-28 space-y-1">
                                                        <x-filament::input.wrapper>
                                                            <x-filament::input
                                                                type="number"
                                                                min="0"
                                                                max="99.99"
                                                                step="0.01"
                                                                wire:model.live.debounce.500ms="planRateData.{{ $plan['id'] }}.{{ $method['method_code'] }}"
                                                            />
                                                        </x-filament::input.wrapper>
                                                        @error('planRateData.'.$plan['id'].'.'.$method['method_code'])
                                                            <p class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <x-filament::badge :color="match ($method['sync_status']) {
                                                        'ready' => 'success',
                                                        'sync_failed' => 'danger',
                                                        default => 'warning',
                                                    }">
                                                        {{ $method['sync_label'] }}
                                                    </x-filament::badge>
                                                </td>
                                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                                    {{ $method['provider_split_rule_id'] ?: 'Not created yet' }}
                                                </td>
                                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                                    {{ $method['last_error_message'] ?: 'No current sync issue.' }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="mt-4 flex justify-end">
                                <x-filament::button type="submit" size="sm" wire:loading.attr="disabled">
                                    Save commission matrix
                                </x-filament::button>
                            </div>
                        </div>
                    </form>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
