<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Discount;
use App\Models\Store;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Locked;

class DiscountDetail extends Page
{
    use InteractsWithAdminStore;

    protected static ?string $slug = 'discounts/{discount}';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_DISCOUNTS;

    protected string $view = 'filament.pages.discount-detail';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?Discount $discountRecord = null;

    public function mount(Discount $discount): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        if ($discount->store_id !== $this->store->id) {
            abort(404);
        }

        $this->discountRecord = $discount->loadCount('redemptions');
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.discounts.detail_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.discounts.detail_subheading');
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToDiscounts')
                ->label(__('Back to discounts'))
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(url('/admin/discounts')),
            Action::make('editDiscount')
                ->label(__('Edit'))
                ->icon('heroicon-m-pencil-square')
                ->color('primary')
                ->size(Size::Small)
                ->url(fn (): string => url('/admin/discounts/'.$this->discountRecord?->id.'/edit'))
                ->visible(fn (): bool => $this->discountRecord instanceof Discount),
            Action::make('activate')
                ->label(__('Activate'))
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->visible(fn (): bool => $this->discountRecord instanceof Discount
                    && in_array($this->discountRecord->status, [Discount::STATUS_DRAFT, Discount::STATUS_INACTIVE], true))
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->updateStatus(Discount::STATUS_ACTIVE, __('Discount activated.'));
                }),
            Action::make('deactivate')
                ->label(__('Deactivate'))
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->visible(fn (): bool => $this->discountRecord?->status === Discount::STATUS_ACTIVE)
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->updateStatus(Discount::STATUS_INACTIVE, __('Discount deactivated.'));
                }),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'discount' => $this->resolveCurrentStoreDiscount(),
        ];
    }

    private function updateStatus(string $status, string $message): void
    {
        $discount = $this->resolveCurrentStoreDiscount();

        $discount->update(['status' => $status]);
        $this->discountRecord = $discount->fresh()->loadCount('redemptions');

        Notification::make()
            ->success()
            ->title($message)
            ->send();
    }

    private function resolveCurrentStoreDiscount(): Discount
    {
        $store = $this->currentStoreOrFail();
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

    private function currentStoreOrFail(): Store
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
}
