<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformSiteSetting;
use App\Models\User;
use App\Services\MediaStorageService;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\File;

class PlatformLandingSettingsService
{
    private const HEX_COLOR_PATTERN = '/^#([a-fA-F0-9]{6}|[a-fA-F0-9]{3})$/';

    private const ASSET_UPLOADS = [
        'brand_logo' => ['setting' => 'brand.brand_logo', 'directory' => 'brand-logo'],
        'brand_icon' => ['setting' => 'brand.brand_icon', 'directory' => 'brand-icon'],
        'default_og_image' => ['setting' => 'seo.default_og_image', 'directory' => 'seo-og-image'],
    ];

    public function __construct(
        private readonly PlatformAuditService $auditService,
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function editableSettings(): array
    {
        $values = $this->currentValues();

        return [
            'brand' => [
                'brand_name_id' => data_get($values, 'brand.brand_name_id', 'Tokoku'),
                'brand_name_en' => data_get($values, 'brand.brand_name_en', 'Tokoku'),
                'brand_tagline_id' => data_get($values, 'brand.brand_tagline_id', 'Bangun toko online UMKM yang siap tumbuh.'),
                'brand_tagline_en' => data_get($values, 'brand.brand_tagline_en', 'Build a growing commerce home for your business.'),
                'brand_logo' => data_get($values, 'brand.brand_logo', ''),
                'brand_icon' => data_get($values, 'brand.brand_icon', ''),
            ],
            'contact' => [
                'contact_email' => data_get($values, 'contact.contact_email', 'hello@tokoku.local'),
                'contact_phone' => data_get($values, 'contact.contact_phone', '+62 812 0000 0000'),
                'support_url' => data_get($values, 'contact.support_url', ''),
                'sales_url' => data_get($values, 'contact.sales_url', ''),
                'social_instagram' => data_get($values, 'contact.social_instagram', ''),
                'social_linkedin' => data_get($values, 'contact.social_linkedin', ''),
            ],
            'footer' => [
                'footer_blurb_id' => data_get($values, 'footer.footer_blurb_id', 'Platform commerce untuk UMKM modern.'),
                'footer_blurb_en' => data_get($values, 'footer.footer_blurb_en', 'Commerce infrastructure for modern small businesses.'),
                'company_address_id' => data_get($values, 'footer.company_address_id', ''),
                'company_address_en' => data_get($values, 'footer.company_address_en', ''),
                'copyright_id' => data_get($values, 'footer.copyright_id', 'Hak cipta Tokoku.'),
                'copyright_en' => data_get($values, 'footer.copyright_en', 'Copyright Tokoku.'),
            ],
            'seo' => [
                'default_title_id' => data_get($values, 'seo.default_title_id', 'Tokoku untuk UMKM'),
                'default_title_en' => data_get($values, 'seo.default_title_en', 'Tokoku for growing businesses'),
                'default_description_id' => data_get($values, 'seo.default_description_id', ''),
                'default_description_en' => data_get($values, 'seo.default_description_en', ''),
                'default_og_image' => data_get($values, 'seo.default_og_image', ''),
            ],
            'theme' => [
                'primary_color' => data_get($values, 'theme.primary_color', '#4f46e5'),
                'primary_foreground_color' => data_get($values, 'theme.primary_foreground_color', '#ffffff'),
                'primary_glow_color' => data_get($values, 'theme.primary_glow_color', '#a855f7'),
                'accent_color' => data_get($values, 'theme.accent_color', '#f3e8ff'),
                'accent_foreground_color' => data_get($values, 'theme.accent_foreground_color', '#581c87'),
            ],
            'locale' => [
                'default_locale' => data_get($values, 'locale.default_locale', 'id'),
                'enabled_locales' => data_get($values, 'locale.enabled_locales', ['id', 'en']),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $assetUploads
     * @return array{changed:bool,values:array<string, array<string, mixed>>}
     */
    public function updateSettings(array $payload, User $actor, array $assetUploads = []): array
    {
        $current = $this->editableSettings();
        $normalized = $this->normalizePayload($payload, $current);
        $uploadedPaths = [];

        try {
            foreach ($this->validateAssetUploads($assetUploads) as $field => $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }

                $asset = self::ASSET_UPLOADS[$field];
                $path = $this->mediaStorageService->storePlatformAsset($file, $asset['directory']);
                $uploadedPaths[] = $path;

                data_set($normalized, $asset['setting'], $path);
            }

            $validated = $this->validateSettings($normalized);
        } catch (\Throwable $exception) {
            foreach ($uploadedPaths as $path) {
                $this->mediaStorageService->deleteIfManaged($path);
            }

            throw $exception;
        }

        if ($current === $validated) {
            return ['changed' => false, 'values' => $current];
        }

        try {
            DB::transaction(function () use ($validated, $actor): void {
                foreach (Arr::dot($validated) as $key => $value) {
                    PlatformSiteSetting::query()->updateOrCreate(
                        ['key' => $key],
                        [
                            'group' => explode('.', $key)[0],
                            'value_type' => is_array($value) ? 'json' : (is_bool($value) ? 'boolean' : 'string'),
                            'value' => is_array($value) ? json_encode($value) : (string) $value,
                            'updated_by' => $actor->id,
                        ],
                    );
                }
            });
        } catch (\Throwable $exception) {
            foreach ($uploadedPaths as $path) {
                $this->mediaStorageService->deleteIfManaged($path);
            }

            throw $exception;
        }

        foreach (self::ASSET_UPLOADS as $asset) {
            $oldValue = data_get($current, $asset['setting']);
            $newValue = data_get($validated, $asset['setting']);

            if ($oldValue !== $newValue && is_string($oldValue)) {
                $this->mediaStorageService->deleteIfManaged($oldValue);
            }
        }

        $this->auditService->logCmsMutation($actor, 'cms.settings.updated', 'PlatformSiteSetting', 'site_settings', [
            'changed_keys' => array_keys(Arr::dot($validated)),
        ]);

        return ['changed' => true, 'values' => $this->editableSettings()];
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array<string, array<string, mixed>>
     */
    private function validateSettings(array $normalized): array
    {
        $validated = Validator::make($normalized, [
            'brand.brand_name_id' => ['required', 'string', 'max:255'],
            'brand.brand_name_en' => ['required', 'string', 'max:255'],
            'brand.brand_tagline_id' => ['required', 'string'],
            'brand.brand_tagline_en' => ['required', 'string'],
            'brand.brand_logo' => ['nullable', 'string', 'max:2048'],
            'brand.brand_icon' => ['nullable', 'string', 'max:2048'],
            'contact.contact_email' => ['required', 'email'],
            'contact.contact_phone' => ['required', 'string', 'max:255'],
            'contact.support_url' => ['nullable', 'url'],
            'contact.sales_url' => ['nullable', 'url'],
            'contact.social_instagram' => ['nullable', 'url'],
            'contact.social_linkedin' => ['nullable', 'url'],
            'footer.footer_blurb_id' => ['required', 'string'],
            'footer.footer_blurb_en' => ['required', 'string'],
            'footer.company_address_id' => ['nullable', 'string'],
            'footer.company_address_en' => ['nullable', 'string'],
            'footer.copyright_id' => ['required', 'string'],
            'footer.copyright_en' => ['required', 'string'],
            'seo.default_title_id' => ['required', 'string', 'max:255'],
            'seo.default_title_en' => ['required', 'string', 'max:255'],
            'seo.default_description_id' => ['nullable', 'string'],
            'seo.default_description_en' => ['nullable', 'string'],
            'seo.default_og_image' => ['nullable', 'string', 'max:2048'],
            'theme.primary_color' => ['required', 'string', 'regex:'.self::HEX_COLOR_PATTERN],
            'theme.primary_foreground_color' => ['required', 'string', 'regex:'.self::HEX_COLOR_PATTERN],
            'theme.primary_glow_color' => ['required', 'string', 'regex:'.self::HEX_COLOR_PATTERN],
            'theme.accent_color' => ['required', 'string', 'regex:'.self::HEX_COLOR_PATTERN],
            'theme.accent_foreground_color' => ['required', 'string', 'regex:'.self::HEX_COLOR_PATTERN],
            'locale.default_locale' => ['required', 'in:id,en'],
            'locale.enabled_locales' => ['required', 'array', 'min:1'],
        ])->validate();

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $assetUploads
     * @return array<string, mixed>
     */
    private function validateAssetUploads(array $assetUploads): array
    {
        return Validator::make($assetUploads, [
            'brand_logo' => ['nullable', File::image(allowSvg: true)->max(config('media.image_max_kb', 5120))],
            'brand_icon' => ['nullable', File::image(allowSvg: true)->max(config('media.image_max_kb', 5120))],
            'default_og_image' => ['nullable', File::image(allowSvg: true)->max(config('media.image_max_kb', 5120))],
        ])->validate();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function currentValues(): array
    {
        return PlatformSiteSetting::query()
            ->whereIn('group', ['brand', 'contact', 'footer', 'seo', 'theme', 'locale'])
            ->get()
            ->reduce(function (array $carry, PlatformSiteSetting $setting): array {
                $value = $setting->value_type === 'json'
                    ? json_decode((string) $setting->value, true)
                    : $setting->value;

                data_set($carry, $setting->key, $value);

                return $carry;
            }, []);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function normalizePayload(array $payload, array $defaults): array
    {
        $merged = array_replace_recursive($defaults, $payload);
        $merged['locale']['enabled_locales'] = array_values(array_unique(Arr::wrap($merged['locale']['enabled_locales'] ?? ['id', 'en'])));

        return $merged;
    }
}
