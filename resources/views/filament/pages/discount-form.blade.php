@php
    /** @var \App\Models\Discount|null $discount */
    $isEdit = $discount !== null;
    $formAction = (string) ($formAction ?? url('/admin/discounts'));
    $formMethod = strtoupper((string) ($formMethod ?? 'POST'));

    $code = old('code', $discount?->code ?? '');
    $type = old('type', $discount?->type ?? \App\Models\Discount::TYPE_PERCENT);
    $value = old('value', $discount?->value ?? '');
    $minimumSubtotal = old('minimum_subtotal', $discount?->minimum_subtotal ?? '');
    $usageLimitTotal = old('usage_limit_total', $discount?->usage_limit_total ?? '');
    $startsAt = old('starts_at', $discount?->starts_at?->format('Y-m-d\TH:i') ?? '');
    $endsAt = old('ends_at', $discount?->ends_at?->format('Y-m-d\TH:i') ?? '');
    $statusLabel = $discount?->displayStatusLabel() ?? 'Draft';

    $effectiveTypeLabel = $type === \App\Models\Discount::TYPE_FIXED ? 'Fixed amount' : 'Percent';
    $valueSummary = $type === \App\Models\Discount::TYPE_FIXED
        ? 'IDR '.number_format((int) $value)
        : ((int) $value).'%';
@endphp

<x-filament-panels::page>
    <div class="grid gap-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-filament::button tag="a" href="{{ url('/admin/discounts') }}" color="gray" outlined icon="heroicon-m-arrow-left">
                Back to discounts
            </x-filament::button>

            @if ($isEdit)
                <x-filament::badge :color="$discount?->displayStatusColor()">
                    {{ $discount?->displayStatusLabel() }}
                </x-filament::badge>
            @endif
        </div>

        <form action="{{ $formAction }}" method="POST" class="grid gap-6 xl:grid-cols-[minmax(0,1.5fr)_minmax(320px,0.75fr)]">
            @csrf
            @if ($formMethod !== 'POST')
                @method($formMethod)
            @endif

            <div class="grid gap-6">
                <x-filament::section heading="Discount basics" description="Enter the coupon code and set its visible state.">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2 md:col-span-2">
                            <label for="code" class="text-sm font-medium text-gray-700 dark:text-gray-300">Code</label>
                            <x-filament::input.wrapper :valid="! $errors->has('code')">
                                <x-filament::input
                                    id="code"
                                    name="code"
                                    type="text"
                                    value="{{ $code }}"
                                    placeholder="SAVE10"
                                />
                            </x-filament::input.wrapper>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Customers will enter this code at checkout.</p>
                            @error('code')
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300 md:col-span-2">
                            <p class="font-semibold text-gray-950 dark:text-white">Status</p>
                            <p class="mt-2 leading-7">{{ $statusLabel }}</p>
                            <p class="mt-2 leading-7">
                                {{ $isEdit ? 'Use the activate or deactivate action to change availability.' : 'New discounts save as a draft unless you choose Save &amp; activate.' }}
                            </p>
                        </div>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Discount value" description="Choose whether the coupon subtracts a percentage or a fixed amount from the items subtotal.">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2">
                            <label for="type" class="text-sm font-medium text-gray-700 dark:text-gray-300">Discount type</label>
                            <x-filament::input.wrapper :valid="! $errors->has('type')">
                                <x-filament::input.select id="type" name="type">
                                    <option value="percent" @selected($type === \App\Models\Discount::TYPE_PERCENT)>Percentage</option>
                                    <option value="fixed" @selected($type === \App\Models\Discount::TYPE_FIXED)>Fixed amount</option>
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                            <p class="text-sm text-gray-500 dark:text-gray-400">For example, enter 10 for 10% off the items subtotal.</p>
                            @error('type')
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-2">
                            <label for="value" class="text-sm font-medium text-gray-700 dark:text-gray-300">Discount value</label>
                            <x-filament::input.wrapper :valid="! $errors->has('value')">
                                <x-filament::input
                                    id="value"
                                    name="value"
                                    type="number"
                                    min="1"
                                    step="1"
                                    value="{{ $value }}"
                                    placeholder="{{ $type === \App\Models\Discount::TYPE_FIXED ? '25000' : '10' }}"
                                />
                            </x-filament::input.wrapper>
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ $type === \App\Models\Discount::TYPE_FIXED ? 'Enter a fixed amount to subtract from the items subtotal.' : 'Use a sensible percentage between 1 and 100.' }}
                            </p>
                            @error('value')
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Applicability rules" description="MVP discounts only apply to items subtotal.">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2">
                            <label for="applies_to" class="text-sm font-medium text-gray-700 dark:text-gray-300">Applies to</label>
                            <x-filament::input.wrapper>
                                <x-filament::input.select id="applies_to" name="applies_to" disabled>
                                    <option value="items_subtotal" selected>Items subtotal only</option>
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                            <input type="hidden" name="applies_to" value="items_subtotal">
                            <p class="text-sm text-gray-500 dark:text-gray-400">Discounts do not apply to shipping or payment fees in this milestone.</p>
                        </div>

                        <div class="space-y-2">
                            <label for="minimum_subtotal" class="text-sm font-medium text-gray-700 dark:text-gray-300">Minimum subtotal</label>
                            <x-filament::input.wrapper :valid="! $errors->has('minimum_subtotal')">
                                <x-filament::input
                                    id="minimum_subtotal"
                                    name="minimum_subtotal"
                                    type="number"
                                    min="1"
                                    step="1"
                                    value="{{ $minimumSubtotal }}"
                                    placeholder="Leave blank for no minimum"
                                />
                            </x-filament::input.wrapper>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Customers must meet this items subtotal before the code can be applied.</p>
                            @error('minimum_subtotal')
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Usage limits" description="Count total redemptions only. Per-customer limits stay out of this MVP screen.">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2">
                            <label for="usage_limit_total" class="text-sm font-medium text-gray-700 dark:text-gray-300">Total usage limit</label>
                            <x-filament::input.wrapper :valid="! $errors->has('usage_limit_total')">
                                <x-filament::input
                                    id="usage_limit_total"
                                    name="usage_limit_total"
                                    type="number"
                                    min="1"
                                    step="1"
                                    value="{{ $usageLimitTotal }}"
                                    placeholder="Leave blank for no limit"
                                />
                            </x-filament::input.wrapper>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Usage is counted when an order is created successfully with this discount.</p>
                            @error('usage_limit_total')
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                            <p class="font-semibold text-gray-950 dark:text-white">Per-customer usage limit</p>
                            <p class="mt-2 leading-7">This screen keeps the MVP safe by omitting per-customer enforcement until the backend explicitly supports it.</p>
                        </div>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Schedule" description="Leave dates blank to make the code available immediately or without an end date.">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2">
                            <label for="starts_at" class="text-sm font-medium text-gray-700 dark:text-gray-300">Start date/time</label>
                            <x-filament::input.wrapper :valid="! $errors->has('starts_at')">
                                <x-filament::input
                                    id="starts_at"
                                    name="starts_at"
                                    type="datetime-local"
                                    value="{{ $startsAt }}"
                                />
                            </x-filament::input.wrapper>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Leave blank to make the discount available immediately.</p>
                            @error('starts_at')
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-2">
                            <label for="ends_at" class="text-sm font-medium text-gray-700 dark:text-gray-300">End date/time</label>
                            <x-filament::input.wrapper :valid="! $errors->has('ends_at')">
                                <x-filament::input
                                    id="ends_at"
                                    name="ends_at"
                                    type="datetime-local"
                                    value="{{ $endsAt }}"
                                />
                            </x-filament::input.wrapper>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Leave blank for no end date.</p>
                            @error('ends_at')
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Review / help" description="Review the coupon settings before saving.">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
                            <dl class="space-y-3 text-sm">
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-gray-500 dark:text-gray-400">Code</dt>
                                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $code !== '' ? $code : 'Not set yet' }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-gray-500 dark:text-gray-400">Type</dt>
                                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $effectiveTypeLabel }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-gray-500 dark:text-gray-400">Value</dt>
                                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $valueSummary }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-gray-500 dark:text-gray-400">Minimum subtotal</dt>
                                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $minimumSubtotal !== '' ? 'IDR '.number_format((int) $minimumSubtotal) : 'None' }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-gray-500 dark:text-gray-400">Usage limit</dt>
                                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $usageLimitTotal !== '' ? (int) $usageLimitTotal : 'No limit' }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-gray-500 dark:text-gray-400">Status</dt>
                                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $statusLabel }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="rounded-xl border border-warning-500/20 bg-warning-50 p-4 text-sm text-warning-900 dark:border-warning-400/20 dark:bg-warning-500/10 dark:text-warning-100">
                            <p class="font-semibold">Reminder</p>
                            <ul class="mt-2 space-y-2 leading-7">
                                <li>Discounts apply to items subtotal only.</li>
                                <li>Customers apply the code during checkout.</li>
                                <li>Historical orders must keep their own discount snapshot.</li>
                            </ul>
                        </div>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Actions" description="Choose whether to save a draft or activate the coupon now.">
                    <div class="flex flex-wrap gap-3">
                        @if (! $isEdit)
                            <x-filament::button type="submit" name="intent" value="save_draft" color="gray" outlined>
                                Save draft
                            </x-filament::button>

                            <x-filament::button type="submit" name="intent" value="save_activate">
                                Save &amp; activate
                            </x-filament::button>
                        @else
                            <x-filament::button type="submit">
                                Save changes
                            </x-filament::button>
                        @endif

                        <x-filament::button tag="a" href="{{ url('/admin/discounts') }}" color="gray" outlined>
                            Back
                        </x-filament::button>
                    </div>

                    @if ($isEdit)
                        <div class="mt-4 flex flex-wrap gap-3">
                            @if (($discount?->status ?? '') === \App\Models\Discount::STATUS_ACTIVE)
                                <form method="POST" action="{{ url('/admin/discounts/'.$discount?->id.'/deactivate') }}">
                                    @csrf
                                    <x-filament::button type="submit" color="gray" outlined>
                                        Deactivate
                                    </x-filament::button>
                                </form>
                            @elseif (in_array($discount?->status, [\App\Models\Discount::STATUS_DRAFT, \App\Models\Discount::STATUS_INACTIVE], true))
                                <form method="POST" action="{{ url('/admin/discounts/'.$discount?->id.'/activate') }}">
                                    @csrf
                                    <x-filament::button type="submit">
                                        Activate
                                    </x-filament::button>
                                </form>
                            @else
                                <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                    Activation toggles stay hidden for scheduled or expired codes until the discount is edited back into a valid state.
                                </div>
                            @endif
                        </div>
                    @endif
                </x-filament::section>
            </div>

            <div class="grid gap-6">
                <x-filament::section heading="Quick summary" description="Keep the key values visible while editing.">
                    <div class="grid gap-3">
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Code</p>
                            <p class="mt-2 break-all text-sm font-semibold text-gray-950 dark:text-white">{{ $code !== '' ? $code : 'Not set yet' }}</p>
                        </article>

                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Type / value</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $effectiveTypeLabel }}</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $valueSummary }}</p>
                        </article>

                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Minimum subtotal</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $minimumSubtotal !== '' ? 'IDR '.number_format((int) $minimumSubtotal) : 'None' }}</p>
                        </article>

                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Schedule</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $startsAt !== '' ? $startsAt : 'Starts immediately' }}</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $endsAt !== '' ? $endsAt : 'No end date' }}</p>
                        </article>

                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Usage limit</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $usageLimitTotal !== '' ? (int) $usageLimitTotal : 'No limit' }}</p>
                        </article>
                    </div>
                </x-filament::section>
            </div>
        </form>
    </div>
</x-filament-panels::page>
