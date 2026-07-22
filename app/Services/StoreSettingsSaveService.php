<?php

namespace App\Services;

use App\Models\Store;
use App\Support\StoreTimezone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

class StoreSettingsSaveService
{
    public function __construct(
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    /**
     * @param  array{store_name?: mixed, contact_email?: mixed, contact_phone?: mixed, timezone?: mixed, logo_path?: mixed, logo_file?: mixed, remove_logo?: mixed}  $data
     *
     * @throws ValidationException
     */
    public function save(Store $store, array $data): Store
    {
        $validated = Validator::make($data, [
            'store_name' => ['required', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'timezone' => ['required', 'string', Rule::in(StoreTimezone::values())],
            'logo_path' => ['nullable', 'string', 'max:2048'],
            'logo_file' => [
                'nullable',
                File::image(allowSvg: true)->max(config('media.image_max_kb', 5120)),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (
                        $value instanceof UploadedFile
                        && $this->mediaStorageService->isSvgUpload($value)
                        && ! $this->mediaStorageService->isSafeSvgUpload($value)
                    ) {
                        $fail(__('The logo SVG contains unsafe content.'));
                    }
                },
            ],
            'remove_logo' => ['nullable', 'boolean'],
        ], [
            'timezone.required' => __('merchant.store_timezone.validation'),
            'timezone.in' => __('merchant.store_timezone.validation'),
        ])->validate();

        $oldLogoPath = $store->getRawOriginal('logo_path');
        $newLogoPath = $oldLogoPath;
        $uploadedLogoPath = null;
        $existingLogoPath = isset($validated['logo_path'])
            ? trim((string) $validated['logo_path'])
            : '';

        $logoFile = $validated['logo_file'] ?? null;

        if ($logoFile instanceof UploadedFile) {
            $uploadedLogoPath = $this->mediaStorageService->storeLogo($store, $logoFile);
            $newLogoPath = $uploadedLogoPath;
        } elseif ($existingLogoPath !== '') {
            if (
                ! $this->mediaStorageService->isExternalUrl($existingLogoPath)
                && ! $this->mediaStorageService->isStoreLogoPath($store, $existingLogoPath)
            ) {
                throw ValidationException::withMessages([
                    'logo_path' => __('The selected logo does not belong to this store.'),
                ]);
            }

            $newLogoPath = $existingLogoPath;
        } elseif ((bool) ($validated['remove_logo'] ?? false)) {
            $newLogoPath = null;
        }

        try {
            $store->update([
                'name' => trim((string) $validated['store_name']),
                'contact_email' => $validated['contact_email'] !== null ? trim((string) $validated['contact_email']) : null,
                'contact_phone' => $validated['contact_phone'] !== null ? trim((string) $validated['contact_phone']) : null,
                'timezone' => $validated['timezone'],
                'logo_path' => $newLogoPath,
            ]);
        } catch (\Throwable $exception) {
            if ($uploadedLogoPath !== null) {
                $this->mediaStorageService->deleteIfManaged($uploadedLogoPath);
            }

            throw $exception;
        }

        if ($oldLogoPath !== $newLogoPath) {
            $this->mediaStorageService->deleteIfManaged($oldLogoPath);
        }

        return $store->fresh();
    }
}
