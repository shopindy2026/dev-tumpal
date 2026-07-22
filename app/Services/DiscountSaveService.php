<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\Store;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class DiscountSaveService
{
    public function __construct(
        private readonly DiscountValidationService $discountValidationService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(Store $store, array $data, ?Discount $discount = null): Discount
    {
        abort_unless(
            $discount === null || (int) $discount->store_id === (int) $store->id,
            404,
        );

        $normalizedCode = $this->discountValidationService->normalizeCode((string) ($data['code'] ?? ''));

        $validated = Validator::make([
            ...$data,
            'code' => $normalizedCode,
        ], [
            'code' => [
                'required',
                'string',
                'max:40',
                Rule::unique('discounts', 'code')
                    ->where(fn ($query) => $query->where('store_id', $store->id))
                    ->ignore($discount?->id),
            ],
            'type' => ['required', Rule::in([Discount::TYPE_PERCENT, Discount::TYPE_FIXED])],
            'value' => ['required', 'integer', 'min:1'],
            'minimum_subtotal' => ['nullable', 'integer', 'min:1'],
            'usage_limit_total' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', Rule::in([Discount::STATUS_DRAFT, Discount::STATUS_ACTIVE, Discount::STATUS_INACTIVE])],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ])
            ->after(function ($validator) use ($data): void {
                if (($data['type'] ?? null) === Discount::TYPE_PERCENT && (int) ($data['value'] ?? 0) > 100) {
                    $validator->errors()->add('value', 'Percentage discounts must be between 1 and 100.');
                }
            })
            ->validate();

        $target = $discount ?? new Discount;
        $target->store_id = $store->id;
        $target->code = (string) $validated['code'];
        $target->type = (string) $validated['type'];
        $target->value = (int) $validated['value'];
        $target->applies_to = 'items_subtotal';
        $target->minimum_subtotal = isset($validated['minimum_subtotal']) ? (int) $validated['minimum_subtotal'] : null;
        $target->usage_limit_total = isset($validated['usage_limit_total']) ? (int) $validated['usage_limit_total'] : null;
        $target->status = (string) $validated['status'];
        $target->starts_at = $validated['starts_at'] ?? null;
        $target->ends_at = $validated['ends_at'] ?? null;
        $target->save();

        return $target->fresh()->loadCount('redemptions');
    }
}
