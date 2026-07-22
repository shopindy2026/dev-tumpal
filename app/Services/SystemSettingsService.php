<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as LaravelValidator;

class SystemSettingsService
{
    private const HEADER_SAFE_PATTERN = '/\A[^\x00-\x1F\x7F<>"]+\z/u';

    private const DOMAIN_PATTERN = '/\A(?=.{1,255}\z)(?!-)[a-z0-9-]+(?:\.[a-z0-9-]+)+\z/i';

    private const FROM_EMAIL_PATHS = [
        'email.platform_support_from_email',
        'email.platform_billing_from_email',
        'email.platform_domains_from_email',
        'email.store_notifications_from_email',
    ];

    public function __construct(
        private readonly PlatformAuditService $platformAuditService,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function editableSettings(): array
    {
        $values = $this->currentValues();

        return [
            'billing' => [
                'trial_days' => data_get($values, 'billing.trial_days', 7),
                'intro_price_amount' => data_get($values, 'billing.intro_price_amount', 10000),
                'intro_duration_months' => data_get($values, 'billing.intro_duration_months', 3),
                'standard_monthly_price_amount' => data_get($values, 'billing.standard_monthly_price_amount', 99000),
                'prepay_3m_enabled' => data_get($values, 'billing.prepay_3m_enabled', true),
                'prepay_6m_enabled' => data_get($values, 'billing.prepay_6m_enabled', true),
                'prepay_6m_discount_percent' => data_get($values, 'billing.prepay_6m_discount_percent', 5.0),
                'prepay_12m_enabled' => data_get($values, 'billing.prepay_12m_enabled', true),
                'prepay_12m_discount_percent' => data_get($values, 'billing.prepay_12m_discount_percent', 10.0),
                'grace_period_days' => data_get($values, 'billing.grace_period_days', 7),
                'reminder_schedule' => data_get($values, 'billing.reminder_schedule', [
                    'invoice_created_enabled' => true,
                    'due_date_enabled' => true,
                    'overdue_enabled' => true,
                    'final_enabled' => true,
                ]),
            ],
            'platform_limits' => [
                'max_custom_domains_per_store' => data_get($values, 'platform_limits.max_custom_domains_per_store', 3),
            ],
            'notifications' => [
                'default_customer_email_enabled' => data_get($values, 'notifications.default_customer_email_enabled', true),
                'default_customer_whatsapp_enabled' => data_get($values, 'notifications.default_customer_whatsapp_enabled', true),
                'default_merchant_email_enabled' => data_get($values, 'notifications.default_merchant_email_enabled', true),
                'default_merchant_whatsapp_enabled' => data_get($values, 'notifications.default_merchant_whatsapp_enabled', true),
                'default_language' => data_get($values, 'notifications.default_language', 'id'),
                'auto_apply_to_new_stores' => data_get($values, 'notifications.auto_apply_to_new_stores', true),
            ],
            'email' => [
                'default_sender_domain' => data_get($values, 'email.default_sender_domain', 'shopindy.email'),
                'platform_support_from_name' => data_get($values, 'email.platform_support_from_name', 'Shopindy'),
                'platform_support_from_email' => data_get($values, 'email.platform_support_from_email', 'support@shopindy.email'),
                'platform_support_reply_to_email' => data_get($values, 'email.platform_support_reply_to_email', 'support@shopindy.com'),
                'platform_billing_from_name' => data_get($values, 'email.platform_billing_from_name', 'Shopindy Billing'),
                'platform_billing_from_email' => data_get($values, 'email.platform_billing_from_email', 'billing@shopindy.email'),
                'platform_billing_reply_to_email' => data_get($values, 'email.platform_billing_reply_to_email', 'billing@shopindy.com'),
                'platform_domains_from_name' => data_get($values, 'email.platform_domains_from_name', 'Shopindy Domains'),
                'platform_domains_from_email' => data_get($values, 'email.platform_domains_from_email', 'domains@shopindy.email'),
                'platform_domains_reply_to_email' => data_get($values, 'email.platform_domains_reply_to_email', 'domains@shopindy.com'),
                'store_notifications_from_email' => data_get($values, 'email.store_notifications_from_email', 'notifications@shopindy.email'),
                'store_notifications_from_name_template' => data_get($values, 'email.store_notifications_from_name_template', '{{store_name}} via Shopindy'),
                'store_ops_from_name' => data_get($values, 'email.store_ops_from_name', 'Shopindy Store Alerts'),
                'email_sending_enabled' => data_get($values, 'email.email_sending_enabled', true),
                'platform_email_enabled' => data_get($values, 'email.platform_email_enabled', true),
                'store_transactional_email_enabled' => data_get($values, 'email.store_transactional_email_enabled', true),
                'test_recipient_email' => data_get($values, 'email.test_recipient_email'),
            ],
        ];
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function readonlyPolicySummary(): array
    {
        return [
            'platform_limits_and_store_rules' => [
                [
                    'label' => 'Provider identity domain is always required',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'Every store has an identity domain that always exists.',
                ],
                [
                    'label' => 'Allow alias domains',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'Stores may use additional alias domains within the custom-domain cap.',
                ],
                [
                    'label' => 'Require a primary custom domain before publish',
                    'value' => 'No',
                    'badge' => 'Locked rule',
                    'helper' => 'Current locked rules do not require a primary custom domain before publish.',
                ],
                [
                    'label' => 'Publish requires at least one product',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'This page does not change publish gating.',
                ],
                [
                    'label' => 'Reserved provider subdomain names enforced',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'Reserved provider subdomain names remain enforced.',
                ],
            ],
            'checkout_and_publish_rules' => [
                [
                    'label' => 'Checkout requires active payment status',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'Checkout stays blocked until the store has active payment status.',
                ],
                [
                    'label' => 'Browsing remains available when payments are not active',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'Browsing remains available even when checkout is disabled for payments readiness.',
                ],
                [
                    'label' => 'Checkout is blocked after billing grace window ends',
                    'value' => 'Yes',
                    'badge' => 'Derived',
                    'helper' => 'Derived from the grace-period setting in Billing defaults.',
                ],
                [
                    'label' => 'Browsing remains available when billing blocks checkout',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'Billing blocks checkout only. Storefront browsing remains available.',
                ],
                [
                    'label' => 'Minimum products required to publish',
                    'value' => '1',
                    'badge' => 'Locked rule',
                    'helper' => 'Current locked minimum.',
                ],
                [
                    'label' => 'Publish is allowed while payments onboarding is pending',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'Publishing can proceed before payment onboarding is fully completed.',
                ],
                [
                    'label' => 'Checkout disabled unless store is published',
                    'value' => 'Yes',
                    'badge' => 'Locked rule',
                    'helper' => 'Checkout remains unavailable until a store is published.',
                ],
            ],
        ];
    }

    /**
     * @return array{updated_at:mixed,updated_by:string,audit_url:string}
     */
    public function lastUpdatedContext(): array
    {
        $row = SystemSetting::query()
            ->with('updatedBy')
            ->latest('updated_at')
            ->latest('id')
            ->first();

        return [
            'updated_at' => $row?->updated_at,
            'updated_by' => $row?->updatedBy?->name ?? $row?->updatedBy?->email ?? 'Not updated yet',
            'audit_url' => '/platform/audit?action=platform.system_settings.updated',
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        /** @var SystemSetting|null $row */
        $row = SystemSetting::query()->where('key', $key)->first();

        if (! $row instanceof SystemSetting) {
            return $default;
        }

        return $this->coerceStoredValue($row->value_type, $row->value);
    }

    public function set(string $key, mixed $value, ?User $actor = null, string $group = 'system', string $valueType = 'string'): void
    {
        $persistedValue = $this->persistedValue($valueType, $value);

        $timestamp = now();

        SystemSetting::query()->upsert([
            [
                'key' => $key,
                'group' => $group,
                'value_type' => $valueType,
                'value' => $persistedValue,
                'updated_by' => $actor?->id,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ], ['key'], ['group', 'value_type', 'value', 'updated_by', 'updated_at']);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array<int, array{key:string,label:string,old:mixed,new:mixed}>>
     */
    public function changeSummary(array $payload): array
    {
        $current = $this->editableSettings();
        $normalized = $this->normalizePayload($payload, $current);
        $summary = [];

        foreach ($this->definitions() as $key => $definition) {
            $group = (string) $definition['group'];
            $path = (string) $definition['path'];
            $old = data_get($current, $path);
            $new = data_get($normalized, $path);

            if ($this->valuesEqual($definition, $old, $new)) {
                continue;
            }

            $summary[$group][] = [
                'key' => $key,
                'label' => (string) $definition['label'],
                'old' => $old,
                'new' => $new,
            ];
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{changed:bool,changes:array<string, array<int, array{key:string,label:string,old:mixed,new:mixed}>>,values:array<string, array<string, mixed>>}
     */
    public function updateSettings(array $payload, User $actor): array
    {
        $current = $this->editableSettings();
        $normalized = $this->normalizePayload($payload, $current);
        $validator = Validator::make($normalized, $this->validationRules(), $this->validationMessages());
        $validator->after(function (LaravelValidator $validator) use ($normalized): void {
            $this->validateFromAddressDomains($validator, $normalized);
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var array<string, mixed> $validated */
        $validated = $validator->validated();
        $changes = $this->changeSummary($validated);

        if ($changes === []) {
            return [
                'changed' => false,
                'changes' => [],
                'values' => $current,
            ];
        }

        $flatValidated = Arr::dot($validated);
        $rows = $this->settingRows();

        DB::transaction(function () use ($actor, $changes, $flatValidated, $rows, $validated): void {
            foreach ($this->definitions() as $key => $definition) {
                if (! array_key_exists((string) $definition['path'], $flatValidated)) {
                    continue;
                }

                $persisted = $this->persistedValue((string) $definition['type'], $flatValidated[(string) $definition['path']]);
                $row = $rows->get($key);

                if ($row instanceof SystemSetting) {
                    $row->forceFill([
                        'value' => $persisted,
                        'value_type' => (string) $definition['storage_type'],
                        'group' => (string) $definition['group'],
                        'updated_by' => $actor->id,
                    ])->save();

                    continue;
                }

                SystemSetting::query()->create([
                    'key' => $key,
                    'value' => $persisted,
                    'value_type' => (string) $definition['storage_type'],
                    'group' => (string) $definition['group'],
                    'updated_by' => $actor->id,
                ]);
            }

            app(EnsureStoreBillingDefaultsService::class)->syncDefaultPlanFromSettings($validated['billing']);
            $this->platformAuditService->logSystemSettingsUpdated($actor, $this->auditPayload($changes));
        });

        return [
            'changed' => true,
            'changes' => $changes,
            'values' => $this->editableSettings(),
        ];
    }

    public function trialDays(): int
    {
        return (int) data_get($this->currentValues(), 'billing.trial_days', 7);
    }

    /**
     * @return array<string, mixed>
     */
    public function billingDefaults(): array
    {
        return $this->editableSettings()['billing'];
    }

    public function introPriceAmount(): int
    {
        return (int) data_get($this->currentValues(), 'billing.intro_price_amount', 10000);
    }

    public function introDurationMonths(): int
    {
        return (int) data_get($this->currentValues(), 'billing.intro_duration_months', 3);
    }

    public function standardMonthlyPriceAmount(): int
    {
        return (int) data_get($this->currentValues(), 'billing.standard_monthly_price_amount', 99000);
    }

    public function gracePeriodDays(): int
    {
        return (int) data_get($this->currentValues(), 'billing.grace_period_days', 7);
    }

    /**
     * @return array{invoice_created_enabled:bool,due_date_enabled:bool,overdue_enabled:bool,final_enabled:bool}
     */
    public function billingReminderSchedule(): array
    {
        $schedule = data_get($this->currentValues(), 'billing.reminder_schedule', []);

        return [
            'invoice_created_enabled' => (bool) data_get($schedule, 'invoice_created_enabled', true),
            'due_date_enabled' => (bool) data_get($schedule, 'due_date_enabled', true),
            'overdue_enabled' => (bool) data_get($schedule, 'overdue_enabled', true),
            'final_enabled' => (bool) data_get($schedule, 'final_enabled', true),
        ];
    }

    public function maxCustomDomainsPerStore(): int
    {
        return (int) data_get($this->currentValues(), 'platform_limits.max_custom_domains_per_store', 3);
    }

    /**
     * @return array{customer_email_enabled:bool,customer_whatsapp_enabled:bool,merchant_email_enabled:bool,merchant_whatsapp_enabled:bool,default_language:string,auto_apply_to_new_stores:bool}
     */
    public function notificationDefaults(): array
    {
        $values = $this->currentValues();

        return [
            'customer_email_enabled' => (bool) data_get($values, 'notifications.default_customer_email_enabled', true),
            'customer_whatsapp_enabled' => (bool) data_get($values, 'notifications.default_customer_whatsapp_enabled', true),
            'merchant_email_enabled' => (bool) data_get($values, 'notifications.default_merchant_email_enabled', true),
            'merchant_whatsapp_enabled' => (bool) data_get($values, 'notifications.default_merchant_whatsapp_enabled', true),
            'default_language' => (string) data_get($values, 'notifications.default_language', 'id'),
            'auto_apply_to_new_stores' => (bool) data_get($values, 'notifications.auto_apply_to_new_stores', true),
        ];
    }

    public function defaultNotificationLanguage(): string
    {
        return $this->notificationDefaults()['default_language'];
    }

    /**
     * @return array{default_sender_domain:string,platform_support_from_name:string,platform_support_from_email:string,platform_support_reply_to_email:string,platform_billing_from_name:string,platform_billing_from_email:string,platform_billing_reply_to_email:string,platform_domains_from_name:string,platform_domains_from_email:string,platform_domains_reply_to_email:string,store_notifications_from_email:string,store_notifications_from_name_template:string,store_ops_from_name:string,email_sending_enabled:bool,platform_email_enabled:bool,store_transactional_email_enabled:bool,test_recipient_email:?string}
     */
    public function emailSettings(): array
    {
        $settings = $this->editableSettings()['email'];

        return [
            'default_sender_domain' => (string) $settings['default_sender_domain'],
            'platform_support_from_name' => (string) $settings['platform_support_from_name'],
            'platform_support_from_email' => (string) $settings['platform_support_from_email'],
            'platform_support_reply_to_email' => (string) $settings['platform_support_reply_to_email'],
            'platform_billing_from_name' => (string) $settings['platform_billing_from_name'],
            'platform_billing_from_email' => (string) $settings['platform_billing_from_email'],
            'platform_billing_reply_to_email' => (string) $settings['platform_billing_reply_to_email'],
            'platform_domains_from_name' => (string) $settings['platform_domains_from_name'],
            'platform_domains_from_email' => (string) $settings['platform_domains_from_email'],
            'platform_domains_reply_to_email' => (string) $settings['platform_domains_reply_to_email'],
            'store_notifications_from_email' => (string) $settings['store_notifications_from_email'],
            'store_notifications_from_name_template' => (string) $settings['store_notifications_from_name_template'],
            'store_ops_from_name' => (string) $settings['store_ops_from_name'],
            'email_sending_enabled' => (bool) $settings['email_sending_enabled'],
            'platform_email_enabled' => (bool) $settings['platform_email_enabled'],
            'store_transactional_email_enabled' => (bool) $settings['store_transactional_email_enabled'],
            'test_recipient_email' => filled($settings['test_recipient_email'] ?? null)
                ? (string) $settings['test_recipient_email']
                : null,
        ];
    }

    /**
     * @return list<int>
     */
    public function allowedPrepayMonths(): array
    {
        $values = $this->currentValues();
        $allowed = [];

        foreach ([3, 6, 12] as $months) {
            if ((bool) data_get($values, 'billing.prepay_'.$months.'m_enabled', false)) {
                $allowed[] = $months;
            }
        }

        return $allowed;
    }

    public function prepayDiscountPercent(int $months): float
    {
        return match ($months) {
            6 => (float) data_get($this->currentValues(), 'billing.prepay_6m_discount_percent', 5),
            12 => (float) data_get($this->currentValues(), 'billing.prepay_12m_discount_percent', 10),
            default => 0.0,
        };
    }

    public function prepayDiscountBps(int $months): int
    {
        return (int) round($this->prepayDiscountPercent($months) * 100);
    }

    private function currentValues(): array
    {
        $rows = $this->settingRows();
        $values = [];

        foreach ($this->definitions() as $key => $definition) {
            $row = $rows->get($key);
            $value = $row instanceof SystemSetting
                ? $this->coerceStoredValue((string) $definition['type'], $row->value)
                : $definition['default'];

            Arr::set($values, (string) $definition['path'], $value);
        }

        return $values;
    }

    private function settingRows(): Collection
    {
        return SystemSetting::query()->get()->keyBy('key');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    private function normalizePayload(array $payload, array $current): array
    {
        $normalized = $current;

        foreach ($this->definitions() as $definition) {
            $path = (string) $definition['path'];

            if (! Arr::has($payload, $path)) {
                continue;
            }

            Arr::set($normalized, $path, Arr::get($payload, $path));
        }

        $normalized = $this->normalizeEmailSettings($normalized);

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function validationRules(): array
    {
        return [
            'billing.trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'billing.intro_price_amount' => ['required', 'integer', 'min:0'],
            'billing.intro_duration_months' => ['required', 'integer', 'min:0', 'max:24'],
            'billing.standard_monthly_price_amount' => ['required', 'integer', 'min:0'],
            'billing.prepay_3m_enabled' => ['required', 'boolean'],
            'billing.prepay_6m_enabled' => ['required', 'boolean'],
            'billing.prepay_6m_discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'billing.prepay_12m_enabled' => ['required', 'boolean'],
            'billing.prepay_12m_discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'billing.grace_period_days' => ['required', 'integer', 'min:0', 'max:30'],
            'billing.reminder_schedule.invoice_created_enabled' => ['required', 'boolean'],
            'billing.reminder_schedule.due_date_enabled' => ['required', 'boolean'],
            'billing.reminder_schedule.overdue_enabled' => ['required', 'boolean'],
            'billing.reminder_schedule.final_enabled' => ['required', 'boolean'],
            'platform_limits.max_custom_domains_per_store' => ['required', 'integer', 'min:1', 'max:100'],
            'notifications.default_customer_email_enabled' => ['required', 'boolean'],
            'notifications.default_customer_whatsapp_enabled' => ['required', 'boolean'],
            'notifications.default_merchant_email_enabled' => ['required', 'boolean'],
            'notifications.default_merchant_whatsapp_enabled' => ['required', 'boolean'],
            'notifications.default_language' => ['required', 'in:id,en'],
            'notifications.auto_apply_to_new_stores' => ['required', 'boolean'],
            'email.default_sender_domain' => ['required', 'string', 'max:255', 'regex:'.self::DOMAIN_PATTERN],
            'email.platform_support_from_name' => $this->headerNameRules(120),
            'email.platform_support_from_email' => ['required', 'email', 'max:255'],
            'email.platform_support_reply_to_email' => ['required', 'email', 'max:255'],
            'email.platform_billing_from_name' => $this->headerNameRules(120),
            'email.platform_billing_from_email' => ['required', 'email', 'max:255'],
            'email.platform_billing_reply_to_email' => ['required', 'email', 'max:255'],
            'email.platform_domains_from_name' => $this->headerNameRules(120),
            'email.platform_domains_from_email' => ['required', 'email', 'max:255'],
            'email.platform_domains_reply_to_email' => ['required', 'email', 'max:255'],
            'email.store_notifications_from_email' => ['required', 'email', 'max:255'],
            'email.store_notifications_from_name_template' => $this->headerNameRules(160),
            'email.store_ops_from_name' => $this->headerNameRules(120),
            'email.email_sending_enabled' => ['required', 'boolean'],
            'email.platform_email_enabled' => ['required', 'boolean'],
            'email.store_transactional_email_enabled' => ['required', 'boolean'],
            'email.test_recipient_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'notifications.default_language.in' => 'Default language must be Indonesian or English.',
            'email.default_sender_domain.regex' => 'Default sender domain must be a valid domain, for example mail.shopindy.id.',
            'email.platform_support_from_name.regex' => 'Sender names cannot contain header-breaking characters.',
            'email.platform_billing_from_name.regex' => 'Sender names cannot contain header-breaking characters.',
            'email.platform_domains_from_name.regex' => 'Sender names cannot contain header-breaking characters.',
            'email.store_notifications_from_name_template.regex' => 'Sender names cannot contain header-breaking characters.',
            'email.store_ops_from_name.regex' => 'Sender names cannot contain header-breaking characters.',
        ];
    }

    /**
     * @return list<string>
     */
    private function headerNameRules(int $max): array
    {
        return ['required', 'string', 'max:'.$max, 'regex:'.self::HEADER_SAFE_PATTERN];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function normalizeEmailSettings(array $values): array
    {
        $domain = data_get($values, 'email.default_sender_domain');

        if (is_string($domain)) {
            Arr::set($values, 'email.default_sender_domain', strtolower(trim($domain)));
        }

        foreach (self::FROM_EMAIL_PATHS as $path) {
            $email = data_get($values, $path);

            if (is_string($email)) {
                Arr::set($values, $path, strtolower(trim($email)));
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function validateFromAddressDomains(LaravelValidator $validator, array $values): void
    {
        $domain = strtolower(trim((string) data_get($values, 'email.default_sender_domain', '')));

        if ($domain === '') {
            return;
        }

        foreach (self::FROM_EMAIL_PATHS as $path) {
            $email = strtolower(trim((string) data_get($values, $path, '')));
            $emailDomain = substr(strrchr($email, '@') ?: '', 1);

            if ($emailDomain === '' || $emailDomain === $domain) {
                continue;
            }

            $validator->errors()->add($path, 'Sender address must use the default sender domain.');
        }
    }

    private function persistedValue(string $type, mixed $value): ?string
    {
        return match ($type) {
            'boolean' => (bool) $value ? '1' : '0',
            'integer' => (string) (int) $value,
            'float' => (string) round((float) $value, 2),
            'json' => json_encode($value, JSON_THROW_ON_ERROR),
            default => $value === null ? null : (string) $value,
        };
    }

    private function coerceStoredValue(string $type, ?string $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'boolean' => in_array($value, ['1', 'true', 'on'], true),
            'integer' => (int) $value,
            'float' => (float) $value,
            'json' => json_decode($value, true, 512, JSON_THROW_ON_ERROR),
            default => $value,
        };
    }

    /**
     * @param  array{label:string,type:string}  $definition
     */
    private function valuesEqual(array $definition, mixed $old, mixed $new): bool
    {
        return match ($definition['type']) {
            'float' => round((float) $old, 2) === round((float) $new, 2),
            'json' => $old === $new,
            default => $old === $this->coerceForComparison((string) $definition['type'], $new),
        };
    }

    private function coerceForComparison(string $type, mixed $value): mixed
    {
        return match ($type) {
            'boolean' => (bool) $value,
            'integer' => (int) $value,
            'float' => round((float) $value, 2),
            default => $value,
        };
    }

    /**
     * @param  array<string, array<int, array{key:string,label:string,old:mixed,new:mixed}>>  $changes
     * @return array<string, mixed>
     */
    private function auditPayload(array $changes): array
    {
        $changedKeys = [];
        $oldValues = [];
        $newValues = [];

        foreach ($changes as $items) {
            foreach ($items as $item) {
                $changedKeys[] = $item['key'];
                $oldValues[$item['key']] = $item['old'];
                $newValues[$item['key']] = $item['new'];
            }
        }

        return [
            'changed_keys' => $changedKeys,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function definitions(): array
    {
        return [
            'billing.trial_days' => [
                'group' => 'billing',
                'path' => 'billing.trial_days',
                'label' => 'Trial period days',
                'type' => 'integer',
                'storage_type' => 'integer',
                'default' => 7,
            ],
            'billing.intro_price_amount' => [
                'group' => 'billing',
                'path' => 'billing.intro_price_amount',
                'label' => 'Intro price amount',
                'type' => 'integer',
                'storage_type' => 'integer',
                'default' => 10000,
            ],
            'billing.intro_duration_months' => [
                'group' => 'billing',
                'path' => 'billing.intro_duration_months',
                'label' => 'Intro pricing duration',
                'type' => 'integer',
                'storage_type' => 'integer',
                'default' => 3,
            ],
            'billing.standard_monthly_price_amount' => [
                'group' => 'billing',
                'path' => 'billing.standard_monthly_price_amount',
                'label' => 'Standard monthly price',
                'type' => 'integer',
                'storage_type' => 'integer',
                'default' => 99000,
            ],
            'billing.prepay_3m_enabled' => [
                'group' => 'billing',
                'path' => 'billing.prepay_3m_enabled',
                'label' => 'Allow 3-month prepay',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'billing.prepay_6m_enabled' => [
                'group' => 'billing',
                'path' => 'billing.prepay_6m_enabled',
                'label' => 'Allow 6-month prepay',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'billing.prepay_6m_discount_percent' => [
                'group' => 'billing',
                'path' => 'billing.prepay_6m_discount_percent',
                'label' => '6-month prepay discount',
                'type' => 'float',
                'storage_type' => 'float',
                'default' => 5.0,
            ],
            'billing.prepay_12m_enabled' => [
                'group' => 'billing',
                'path' => 'billing.prepay_12m_enabled',
                'label' => 'Allow 12-month prepay',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'billing.prepay_12m_discount_percent' => [
                'group' => 'billing',
                'path' => 'billing.prepay_12m_discount_percent',
                'label' => '12-month prepay discount',
                'type' => 'float',
                'storage_type' => 'float',
                'default' => 10.0,
            ],
            'billing.grace_period_days' => [
                'group' => 'billing',
                'path' => 'billing.grace_period_days',
                'label' => 'Grace period days',
                'type' => 'integer',
                'storage_type' => 'integer',
                'default' => 7,
            ],
            'billing.reminder_schedule' => [
                'group' => 'billing',
                'path' => 'billing.reminder_schedule',
                'label' => 'Billing reminder defaults',
                'type' => 'json',
                'storage_type' => 'json',
                'default' => [
                    'invoice_created_enabled' => true,
                    'due_date_enabled' => true,
                    'overdue_enabled' => true,
                    'final_enabled' => true,
                ],
            ],
            'platform_limits.max_custom_domains_per_store' => [
                'group' => 'platform_limits',
                'path' => 'platform_limits.max_custom_domains_per_store',
                'label' => 'Maximum custom domains per store',
                'type' => 'integer',
                'storage_type' => 'integer',
                'default' => 3,
            ],
            'notifications.default_customer_email_enabled' => [
                'group' => 'notifications',
                'path' => 'notifications.default_customer_email_enabled',
                'label' => 'Default customer email notifications enabled',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'notifications.default_customer_whatsapp_enabled' => [
                'group' => 'notifications',
                'path' => 'notifications.default_customer_whatsapp_enabled',
                'label' => 'Default customer WhatsApp notifications enabled',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'notifications.default_merchant_email_enabled' => [
                'group' => 'notifications',
                'path' => 'notifications.default_merchant_email_enabled',
                'label' => 'Default merchant email notifications enabled',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'notifications.default_merchant_whatsapp_enabled' => [
                'group' => 'notifications',
                'path' => 'notifications.default_merchant_whatsapp_enabled',
                'label' => 'Default merchant WhatsApp notifications enabled',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'notifications.default_language' => [
                'group' => 'notifications',
                'path' => 'notifications.default_language',
                'label' => 'Default language',
                'type' => 'string',
                'storage_type' => 'enum',
                'default' => 'id',
            ],
            'notifications.auto_apply_to_new_stores' => [
                'group' => 'notifications',
                'path' => 'notifications.auto_apply_to_new_stores',
                'label' => 'New stores inherit notification defaults automatically',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'email.default_sender_domain' => [
                'group' => 'email',
                'path' => 'email.default_sender_domain',
                'label' => 'Default sender domain',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'shopindy.email',
            ],
            'email.platform_support_from_name' => [
                'group' => 'email',
                'path' => 'email.platform_support_from_name',
                'label' => 'Support sender name',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'Shopindy',
            ],
            'email.platform_support_from_email' => [
                'group' => 'email',
                'path' => 'email.platform_support_from_email',
                'label' => 'Support sender address',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'support@shopindy.email',
            ],
            'email.platform_support_reply_to_email' => [
                'group' => 'email',
                'path' => 'email.platform_support_reply_to_email',
                'label' => 'Support inbox address',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'support@shopindy.com',
            ],
            'email.platform_billing_from_name' => [
                'group' => 'email',
                'path' => 'email.platform_billing_from_name',
                'label' => 'Billing sender name',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'Shopindy Billing',
            ],
            'email.platform_billing_from_email' => [
                'group' => 'email',
                'path' => 'email.platform_billing_from_email',
                'label' => 'Billing sender address',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'billing@shopindy.email',
            ],
            'email.platform_billing_reply_to_email' => [
                'group' => 'email',
                'path' => 'email.platform_billing_reply_to_email',
                'label' => 'Billing inbox address',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'billing@shopindy.com',
            ],
            'email.platform_domains_from_name' => [
                'group' => 'email',
                'path' => 'email.platform_domains_from_name',
                'label' => 'Domain sender name',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'Shopindy Domains',
            ],
            'email.platform_domains_from_email' => [
                'group' => 'email',
                'path' => 'email.platform_domains_from_email',
                'label' => 'Domain sender address',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'domains@shopindy.email',
            ],
            'email.platform_domains_reply_to_email' => [
                'group' => 'email',
                'path' => 'email.platform_domains_reply_to_email',
                'label' => 'Domain inbox address',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'domains@shopindy.com',
            ],
            'email.store_notifications_from_email' => [
                'group' => 'email',
                'path' => 'email.store_notifications_from_email',
                'label' => 'Store notification sender address',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'notifications@shopindy.email',
            ],
            'email.store_notifications_from_name_template' => [
                'group' => 'email',
                'path' => 'email.store_notifications_from_name_template',
                'label' => 'Store sender display template',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => '{{store_name}} via Shopindy',
            ],
            'email.store_ops_from_name' => [
                'group' => 'email',
                'path' => 'email.store_ops_from_name',
                'label' => 'Store alert sender name',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => 'Shopindy Store Alerts',
            ],
            'email.email_sending_enabled' => [
                'group' => 'email',
                'path' => 'email.email_sending_enabled',
                'label' => 'All transactional email sending enabled',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'email.platform_email_enabled' => [
                'group' => 'email',
                'path' => 'email.platform_email_enabled',
                'label' => 'Platform to merchant email enabled',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'email.store_transactional_email_enabled' => [
                'group' => 'email',
                'path' => 'email.store_transactional_email_enabled',
                'label' => 'Store to customer transactional email enabled',
                'type' => 'boolean',
                'storage_type' => 'boolean',
                'default' => true,
            ],
            'email.test_recipient_email' => [
                'group' => 'email',
                'path' => 'email.test_recipient_email',
                'label' => 'Test recipient email',
                'type' => 'string',
                'storage_type' => 'string',
                'default' => null,
            ],
        ];
    }
}
