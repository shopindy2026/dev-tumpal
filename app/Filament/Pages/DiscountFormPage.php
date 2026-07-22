<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Discount;
use App\Models\Store;
use App\Services\DiscountSaveService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

abstract class DiscountFormPage extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithAdminStore;
    use InteractsWithForms;

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?Discount $discountRecord = null;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToDiscounts')
                ->label(__('Back to discounts'))
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(url('/admin/discounts')),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make([
                    'default' => 1,
                    'xl' => 5,
                ])->schema([
                    Group::make([
                        Section::make(__('Discount basics'))
                            ->description(__('Enter the coupon code customers will apply during checkout.'))
                            ->schema([
                                TextInput::make('code')
                                    ->label(__('Code'))
                                    ->required()
                                    ->maxLength(40)
                                    ->autofocus()
                                    ->helperText(__('Stored uppercase automatically for reliable checkout matching.')),
                            ]),
                        Section::make(__('Discount value'))
                            ->description(__('Choose whether the coupon subtracts a percentage or a fixed amount from the items subtotal.'))
                            ->schema([
                                Grid::make(2)->schema([
                                    Select::make('type')
                                        ->label(__('Discount type'))
                                        ->options([
                                            Discount::TYPE_PERCENT => __('Percentage'),
                                            Discount::TYPE_FIXED => __('Fixed amount'),
                                        ])
                                        ->native(false)
                                        ->required()
                                        ->live(),
                                    TextInput::make('value')
                                        ->label(__('Discount value'))
                                        ->numeric()
                                        ->required()
                                        ->minValue(1)
                                        ->helperText(fn (Get $get): string => $get('type') === Discount::TYPE_FIXED
                                            ? __('Enter a fixed amount to subtract from the items subtotal.')
                                            : __('Use a percentage between 1 and 100.')),
                                ]),
                            ]),
                        Section::make(__('Applicability rules'))
                            ->description(__('MVP discounts apply to items subtotal only.'))
                            ->schema([
                                Placeholder::make('applies_to')
                                    ->label(__('Applies to'))
                                    ->content(__('Items subtotal only. Shipping and payment fees are excluded in this milestone.')),
                                TextInput::make('minimum_subtotal')
                                    ->label(__('Minimum subtotal'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->helperText(__('Leave blank for no minimum spend requirement.')),
                            ]),
                        Section::make(__('Usage limits'))
                            ->description(__('Count total redemptions only. Per-customer limits remain out of scope for this MVP.'))
                            ->schema([
                                TextInput::make('usage_limit_total')
                                    ->label(__('Total usage limit'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->helperText(__('Leave blank for no total usage limit.')),
                                Placeholder::make('per_customer_limit')
                                    ->label(__('Per-customer limit'))
                                    ->content(__('Not supported in this milestone.')),
                            ]),
                        Section::make(__('Schedule'))
                            ->description(__('Leave dates blank to make the code available immediately or without an end date.'))
                            ->schema([
                                Grid::make(2)->schema([
                                    DateTimePicker::make('starts_at')
                                        ->label(__('Start date/time'))
                                        ->native(false),
                                    DateTimePicker::make('ends_at')
                                        ->label(__('End date/time'))
                                        ->native(false),
                                ]),
                            ]),
                    ])->columnSpan([
                        'default' => 1,
                        'xl' => 3,
                    ]),
                    Group::make([
                        Section::make(__('Current status'))
                            ->schema([
                                Placeholder::make('status_summary')
                                    ->hiddenLabel()
                                    ->content(fn (): HtmlString => $this->statusSummary()),
                            ]),
                        Section::make(__('Save'))
                            ->schema([
                                Actions::make($this->saveActions())
                                    ->fullWidth(),
                            ]),
                    ])->columnSpan([
                        'default' => 1,
                        'xl' => 2,
                    ]),
                ]),
            ]);
    }

    public function saveDefault(): void
    {
        if ($this->isEditing()) {
            $this->save();

            return;
        }

        $this->saveDraft();
    }

    public function saveDraft(): void
    {
        $this->saveWithStatus(Discount::STATUS_DRAFT, __('Discount saved as draft.'));
    }

    public function saveAndActivate(): void
    {
        $this->saveWithStatus(Discount::STATUS_ACTIVE, __('Discount saved and activated.'));
    }

    public function save(): void
    {
        $store = $this->storeOrFail();
        $discount = $this->discountOrFail($store);

        $this->saveWithStatus(
            $discount->status,
            __('Discount updated.'),
            $store,
            $discount,
        );
    }

    protected function fillFormFromDiscount(?Discount $discount = null): void
    {
        $this->discountRecord = $discount?->loadCount('redemptions');

        $this->form->fill([
            'code' => $discount?->code,
            'type' => $discount?->type ?? Discount::TYPE_PERCENT,
            'value' => $discount?->value,
            'minimum_subtotal' => $discount?->minimum_subtotal,
            'usage_limit_total' => $discount?->usage_limit_total,
            'starts_at' => $discount?->starts_at,
            'ends_at' => $discount?->ends_at,
        ]);
    }

    protected function isEditing(): bool
    {
        return $this->discountRecord instanceof Discount;
    }

    /**
     * @return array<int, Action>
     */
    private function saveActions(): array
    {
        if ($this->isEditing()) {
            return [
                Action::make('save')
                    ->label(__('Save'))
                    ->action(function (): void {
                        $this->save();
                    }),
            ];
        }

        return [
            Action::make('saveDraft')
                ->label(__('Save draft'))
                ->color('gray')
                ->action(function (): void {
                    $this->saveDraft();
                }),
            Action::make('saveAndActivate')
                ->label(__('Save & activate'))
                ->action(function (): void {
                    $this->saveAndActivate();
                }),
        ];
    }

    private function saveWithStatus(string $status, string $message, ?Store $resolvedStore = null, ?Discount $resolvedDiscount = null): void
    {
        $store = $resolvedStore ?? $this->storeOrFail();
        $discount = $resolvedDiscount ?? (
            $this->discountRecord instanceof Discount
                ? $this->discountOrFail($store)
                : null
        );
        $data = $this->form->getState();

        $savedDiscount = app(DiscountSaveService::class)->save(
            store: $store,
            data: [
                'code' => $data['code'] ?? null,
                'type' => $data['type'] ?? null,
                'value' => $data['value'] ?? null,
                'minimum_subtotal' => $data['minimum_subtotal'] ?? null,
                'usage_limit_total' => $data['usage_limit_total'] ?? null,
                'status' => $status,
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
            ],
            discount: $discount,
        );

        $this->discountRecord = $savedDiscount;

        Notification::make()
            ->success()
            ->title($message)
            ->send();

        $this->redirect('/admin/discounts/'.$savedDiscount->id, navigate: true);
    }

    private function statusSummary(): HtmlString
    {
        if ($this->discountRecord instanceof Discount) {
            return new HtmlString(sprintf(
                '<div class="space-y-2"><p class="text-sm font-medium text-gray-950 dark:text-white">%s</p><p class="text-sm text-gray-500 dark:text-gray-400">%s</p></div>',
                e($this->discountRecord->displayStatusLabel()),
                e(__('Use the detail page to activate or deactivate this coupon without changing its pricing rules.')),
            ));
        }

        return new HtmlString(sprintf(
            '<div class="space-y-2"><p class="text-sm font-medium text-gray-950 dark:text-white">%s</p><p class="text-sm text-gray-500 dark:text-gray-400">%s</p></div>',
            e(__('Draft by default')),
            e(__('Create discounts as drafts or activate them immediately after saving.')),
        ));
    }

    protected function storeOrFail(): Store
    {
        $store = $this->resolveAdminStore();
        $mountedStoreId = $this->store?->getKey();

        abort_unless(
            $store instanceof Store && $mountedStoreId !== null && $store->id === $mountedStoreId,
            404,
        );

        $this->store = $store;

        return $store;
    }

    private function discountOrFail(Store $store): Discount
    {
        $discountId = $this->discountRecord?->getKey();

        abort_unless($discountId !== null, 404);

        $discount = Discount::query()
            ->where('store_id', $store->id)
            ->whereKey($discountId)
            ->firstOrFail()
            ->loadCount('redemptions');

        $this->discountRecord = $discount;

        return $discount;
    }
}
