<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformSiteSetting;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use App\Services\SystemSettingsService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PlatformLandingPricingService
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
        private readonly PlatformAuditService $auditService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function truthSummary(): array
    {
        return $this->systemSettingsService->editableSettings()['billing'];
    }

    /**
     * @return array<string, mixed>
     */
    public function content(): array
    {
        $values = PlatformSiteSetting::query()
            ->where('group', 'pricing_content')
            ->get()
            ->reduce(function (array $carry, PlatformSiteSetting $setting): array {
                data_set($carry, $setting->key, $setting->value);
                return $carry;
            }, []);

        return [
            'hero_title_id' => data_get($values, 'pricing_content.hero_title_id', 'Harga yang transparan untuk UMKM'),
            'hero_title_en' => data_get($values, 'pricing_content.hero_title_en', 'Transparent pricing for growing businesses'),
            'hero_body_id' => data_get($values, 'pricing_content.hero_body_id', ''),
            'hero_body_en' => data_get($values, 'pricing_content.hero_body_en', ''),
            'support_title_id' => data_get($values, 'pricing_content.support_title_id', 'Butuh paket khusus?'),
            'support_title_en' => data_get($values, 'pricing_content.support_title_en', 'Need a custom plan?'),
            'support_body_id' => data_get($values, 'pricing_content.support_body_id', ''),
            'support_body_en' => data_get($values, 'pricing_content.support_body_en', ''),
            'sales_cta_label_id' => data_get($values, 'pricing_content.sales_cta_label_id', 'Hubungi tim'),
            'sales_cta_label_en' => data_get($values, 'pricing_content.sales_cta_label_en', 'Talk to sales'),
            'sales_cta_url' => data_get($values, 'pricing_content.sales_cta_url', ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{changed:bool,content:array<string, mixed>}
     */
    public function save(array $payload, User $actor): array
    {
        $current = $this->content();
        $validated = Validator::make($payload, [
            'hero_title_id' => ['required', 'string', 'max:255'],
            'hero_title_en' => ['required', 'string', 'max:255'],
            'hero_body_id' => ['nullable', 'string'],
            'hero_body_en' => ['nullable', 'string'],
            'support_title_id' => ['required', 'string', 'max:255'],
            'support_title_en' => ['required', 'string', 'max:255'],
            'support_body_id' => ['nullable', 'string'],
            'support_body_en' => ['nullable', 'string'],
            'sales_cta_label_id' => ['required', 'string', 'max:255'],
            'sales_cta_label_en' => ['required', 'string', 'max:255'],
            'sales_cta_url' => ['nullable', 'url'],
        ])->validate();

        if ($current === $validated) {
            return ['changed' => false, 'content' => $current];
        }

        DB::transaction(function () use ($validated, $actor): void {
            foreach ($validated as $key => $value) {
                PlatformSiteSetting::query()->updateOrCreate(
                    ['key' => 'pricing_content.'.$key],
                    [
                        'group' => 'pricing_content',
                        'value_type' => 'string',
                        'value' => (string) $value,
                        'updated_by' => $actor->id,
                    ],
                );
            }
        });

        $this->auditService->logCmsMutation($actor, 'cms.pricing.updated', 'PlatformSiteSetting', 'pricing_content', [
            'changed_keys' => array_keys(Arr::dot($validated)),
        ]);

        return ['changed' => true, 'content' => $this->content()];
    }
}
