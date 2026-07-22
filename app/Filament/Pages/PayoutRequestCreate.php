<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\PayoutBankAccount;
use App\Models\PayoutChannel;
use App\Models\Store;
use App\Services\CreatePayoutBankAccountService;
use App\Services\CreatePayoutRequestService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantFinanceService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\RawJs;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class PayoutRequestCreate extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithAdminStore;
    use InteractsWithForms;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'finance/payouts/request';

    protected string $view = 'filament.pages.payout-request-create';

    #[Locked]
    public ?Store $store = null;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $overview = null;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($this->store, true);
        $this->overview = app(MerchantFinanceService::class)->walletOverview($this->store);
        $this->form->fill([
            'payout_bank_account_id' => null,
            'amount' => null,
        ]);
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.finance.payout_request.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.finance.payout_request.subheading');
    }

    public function getMaxContentWidth(): Width
    {
        return Width::FiveExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToPayouts')
                ->label(__('merchant.finance.payout_request.back'))
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(url('/admin/finance/payouts')),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make(1)->schema([
                    Section::make(__('merchant.finance.payout_request.destination_heading'))
                        ->description(__('merchant.finance.payout_request.destination_description'))
                        ->schema([
                            Select::make('payout_bank_account_id')
                                ->label(__('merchant.finance.payout_request.select_bank_account'))
                                ->options(fn (): array => $this->payoutBankAccountOptions())
                                ->native(false)
                                ->live()
                                ->searchable()
                                ->required()
                                ->placeholder(__('merchant.finance.payout_request.select_bank_placeholder'))
                                ->helperText(__('merchant.finance.payout_request.select_bank_helper')),
                            Placeholder::make('empty_bank_account_state')
                                ->hiddenLabel()
                                ->content(new HtmlString(__('merchant.finance.payout_request.empty_bank_account_html')))
                                ->visible(fn (): bool => $this->payoutBankAccountOptions() === []),
                            Actions::make([
                                Action::make('addPayoutBankAccount')
                                    ->label(__('merchant.finance.payout_request.add_bank_account'))
                                    ->icon('heroicon-m-plus')
                                    ->schema([
                                        Select::make('payout_channel_id')
                                            ->label(__('merchant.finance.payout_request.bank'))
                                            ->options(fn (): array => $this->payoutChannelOptions())
                                            ->native(false)
                                            ->searchable()
                                            ->required()
                                            ->placeholder(__('merchant.finance.payout_request.select_bank')),
                                        TextInput::make('account_holder_name')
                                            ->label(__('merchant.finance.payout_request.account_holder_name'))
                                            ->required()
                                            ->maxLength(120)
                                            ->helperText(__('merchant.finance.payout_request.account_holder_helper')),
                                        TextInput::make('account_number')
                                            ->label(__('merchant.finance.payout_request.account_number'))
                                            ->required()
                                            ->maxLength(60),
                                    ])
                                    ->modalHeading(__('merchant.finance.payout_request.add_bank_account'))
                                    ->modalSubmitActionLabel(__('merchant.finance.payout_request.save_bank_account'))
                                    ->disabled(fn (): bool => $this->payoutChannelOptions() === [])
                                    ->action(function (array $data): void {
                                        $this->addPayoutBankAccount($data);
                                    }),
                            ]),
                        ]),
                    Section::make(__('merchant.finance.payout_request.amount_heading'))
                        ->description(__('merchant.finance.payout_request.amount_description'))
                        ->schema([
                            Grid::make(2)->schema([
                                TextInput::make('amount')
                                    ->label(__('merchant.finance.payout_request.amount'))
                                    ->mask(RawJs::make('$money($input)'))
                                    ->stripCharacters(',')
                                    ->numeric()
                                    ->required()
                                    ->minValue(fn (): int => $this->minimumPayoutAmount())
                                    ->prefix('IDR')
                                    ->maxValue(fn (): int => $this->effectiveMaximumPayoutAmount())
                                    ->helperText(fn (): string => $this->amountHelperText()),
                                Placeholder::make('available_balance_reminder')
                                    ->label(__('merchant.finance.payout_request.available_to_withdraw'))
                                    ->content(fn (): string => $this->money($this->availableBalance())),
                            ]),
                        ]),
                    Section::make(__('merchant.finance.payout_request.review_heading'))
                        ->description(__('merchant.finance.payout_request.review_description'))
                        ->schema([
                            Placeholder::make('destination_preview')
                                ->label(__('merchant.finance.payout_request.destination_summary'))
                                ->content(function (): HtmlString {
                                    $payoutBankAccount = $this->selectedPayoutBankAccount();

                                    if (! $payoutBankAccount instanceof PayoutBankAccount) {
                                        return new HtmlString(__('merchant.finance.payout_request.destination_missing_html'));
                                    }

                                    return new HtmlString(e($payoutBankAccount->displayLabel()));
                                }),
                            Placeholder::make('amount_preview')
                                ->label(__('merchant.finance.payout_request.requested_amount'))
                                ->content(fn (): string => $this->money($this->normalizedAmount())),
                            Placeholder::make('review_note')
                                ->label(__('merchant.finance.payout_request.review_note'))
                                ->content(__('merchant.finance.payout_request.review_note_content')),
                            Actions::make([
                                Action::make('submitPayoutRequest')
                                    ->label(__('merchant.finance.payout_request.submit'))
                                    ->action(function (): void {
                                        $this->save();
                                    })
                                    ->disabled(fn (): bool => ! $this->canRequestPayout()),
                                Action::make('cancel')
                                    ->label(__('merchant.finance.payout_request.cancel'))
                                    ->color('gray')
                                    ->url(url('/admin/finance/payouts')),
                            ])->fullWidth(),
                        ]),
                ])->columnSpanFull(),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        try {
            $payoutRequest = app(CreatePayoutRequestService::class)->create(
                store: $this->storeOrFail(),
                amount: (int) ($data['amount'] ?? 0),
                payoutBankAccount: $this->payoutBankAccountOrFail((int) ($data['payout_bank_account_id'] ?? 0)),
                requestedBy: auth()->user(),
            );
        } catch (ValidationException $exception) {
            throw $exception;
        }

        Notification::make()
            ->success()
            ->title(__('merchant.finance.payout_request.submitted'))
            ->send();

        $this->redirect('/admin/finance/payouts/'.$payoutRequest->id, navigate: true);
    }

    /**
     * @return array<string, mixed>
     */
    private function overview(): array
    {
        $store = $this->currentStoreOrFail();

        if ($this->overview !== null) {
            return $this->overview;
        }

        return $this->overview = app(MerchantFinanceService::class)->walletOverview($store);
    }

    private function availableBalance(): int
    {
        return (int) data_get($this->overview(), 'wallet.available_balance', 0);
    }

    private function canRequestPayout(): bool
    {
        return (bool) data_get($this->overview(), 'canRequestPayout', false);
    }

    private function money(int $value): string
    {
        return 'IDR '.number_format($value);
    }

    /**
     * @return array<int, string>
     */
    private function payoutBankAccountOptions(): array
    {
        $store = $this->currentStoreOrFail();

        return PayoutBankAccount::query()
            ->where('store_id', $store->id)
            ->where('status', PayoutBankAccount::STATUS_ACTIVE)
            ->orderByDesc('is_default')
            ->orderBy('bank_name')
            ->get()
            ->mapWithKeys(fn (PayoutBankAccount $account): array => [$account->id => $account->displayLabel()])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function payoutChannelOptions(): array
    {
        return PayoutChannel::query()
            ->enabledBanks(EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->get()
            ->mapWithKeys(fn (PayoutChannel $channel): array => [$channel->id => $channel->merchantDisplayName()])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function addPayoutBankAccount(array $data): void
    {
        $account = app(CreatePayoutBankAccountService::class)->create(
            $this->storeOrFail(),
            (int) ($data['payout_channel_id'] ?? 0),
            (string) ($data['account_holder_name'] ?? ''),
            (string) ($data['account_number'] ?? ''),
        );

        $this->data['payout_bank_account_id'] = $account->id;
        $this->form->fill($this->data);

        Notification::make()
            ->success()
            ->title(__('merchant.finance.payout_request.bank_saved'))
            ->send();
    }

    private function selectedPayoutBankAccount(): ?PayoutBankAccount
    {
        $id = (int) ($this->data['payout_bank_account_id'] ?? 0);

        if ($id <= 0) {
            return null;
        }

        $store = $this->currentStoreOrFail();

        return PayoutBankAccount::query()
            ->where('store_id', $store->id)
            ->where('status', PayoutBankAccount::STATUS_ACTIVE)
            ->find($id);
    }

    private function selectedPayoutChannel(): ?PayoutChannel
    {
        $payoutBankAccount = $this->selectedPayoutBankAccount();

        if (! $payoutBankAccount instanceof PayoutBankAccount) {
            return null;
        }

        return $payoutBankAccount->payoutChannel()->first();
    }

    private function minimumPayoutAmount(): int
    {
        $channel = $this->selectedPayoutChannel();
        $minimumAmount = CreatePayoutRequestService::PLATFORM_MINIMUM_PAYOUT_AMOUNT;

        if ($channel instanceof PayoutChannel && $channel->minimum_amount !== null) {
            return max($minimumAmount, (int) $channel->minimum_amount);
        }

        return $minimumAmount;
    }

    private function maximumPayoutAmount(): int
    {
        $channel = $this->selectedPayoutChannel();
        $maximumAmount = CreatePayoutRequestService::PLATFORM_MAXIMUM_PAYOUT_AMOUNT;

        if ($channel instanceof PayoutChannel && $channel->maximum_amount !== null) {
            return min($maximumAmount, (int) $channel->maximum_amount);
        }

        return $maximumAmount;
    }

    private function effectiveMaximumPayoutAmount(): int
    {
        return max($this->minimumPayoutAmount(), min($this->availableBalance(), $this->maximumPayoutAmount()));
    }

    private function amountHelperText(): string
    {
        return __('merchant.finance.payout_request.allowed_amount', [
            'minimum' => $this->money($this->minimumPayoutAmount()),
            'maximum' => $this->money($this->maximumPayoutAmount()),
        ]);
    }

    private function normalizedAmount(): int
    {
        return (int) preg_replace('/[^\d]/', '', (string) ($this->data['amount'] ?? ''));
    }

    private function payoutBankAccountOrFail(int $id): PayoutBankAccount
    {
        $store = $this->currentStoreOrFail();

        return PayoutBankAccount::query()
            ->where('store_id', $store->id)
            ->where('status', PayoutBankAccount::STATUS_ACTIVE)
            ->findOrFail($id);
    }

    private function storeOrFail(): Store
    {
        return $this->currentStoreOrFail();
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
            && $this->store instanceof Store
            && $store->id === $this->store->id,
            404,
        );

        $this->store = $store;

        return $store;
    }
}
