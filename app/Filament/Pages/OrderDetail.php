<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MerchantAccessService;
use App\Services\MerchantOrderOperationsService;
use App\Services\RetryOrderPaymentService;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class OrderDetail extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'orders/{order}';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?Order $orderRecord = null;

    /**
     * @var array<string, mixed>
     */
    public array $retryAvailability = [];

    /**
     * @var array<string, mixed>
     */
    public array $reservationSummary = [];

    /**
     * @var array<string, mixed>
     */
    public array $financeSummary = [];

    /**
     * @var array<string, mixed>
     */
    public array $refundSummary = [];

    /**
     * @var array<string, mixed>
     */
    public array $fulfillmentSummary = [];

    /**
     * @var array<string, mixed>
     */
    public array $paymentSnapshot = [];

    /**
     * @var list<array<string, string>>
     */
    public array $orderItemRows = [];

    /**
     * @var list<array<string, string>>
     */
    public array $attemptHistoryRows = [];

    public bool $canManageReturns = false;

    public bool $canAccessFinance = false;

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        $middleware = static::getRouteMiddleware($panel);

        if ($configuration) {
            $middleware = [
                ...$middleware,
                "page-configuration:{$configuration->getKey()}",
            ];
        }

        Route::get(static::getRoutePath($panel), static::class)
            ->middleware($middleware)
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->whereNumber('order')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $order): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->orderRecord = Order::query()
            ->where('store_id', $this->store->id)
            ->whereKey($order)
            ->firstOrFail();

        $this->loadDetailState();
        $this->dispatchSessionNotifications();
    }

    public function hydrate(): void
    {
        if ($this->orderRecord instanceof Order) {
            $this->loadDetailState();
        }
    }

    public function getTitle(): string
    {
        return 'Order '.($this->orderRecord?->order_number ?? '');
    }

    public function getSubheading(): ?string
    {
        if (! $this->orderRecord instanceof Order) {
            return null;
        }

        return $this->orderRecord->created_at->format('d M Y H:i').' · '.$this->orderRecord->paymentStatusLabel();
    }

    public function getPageClasses(): array
    {
        return ['order-detail-page'];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('topSummary'),
            Grid::make([
                'default' => 1,
                'xl' => 3,
            ])->schema([
                Group::make([
                    EmbeddedSchema::make('leftColumn'),
                ])->columnSpan([
                    'xl' => 2,
                ]),
                Group::make([
                    EmbeddedSchema::make('rightColumn'),
                ])->columnSpan([
                    'xl' => 1,
                ]),
            ]),
        ]);
    }

    public function topSummary(Schema $schema): Schema
    {
        return $schema
            ->record($this->orderRecord)
            ->components([
                Section::make('Order summary')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->description('The current commercial and fulfillment state for this order.')
                    ->columns([
                        'sm' => 2,
                        'xl' => 6,
                    ])
                    ->schema([
                        TextEntry::make('overview_order')
                            ->label('Order number')
                            ->state(fn (): string => $this->orderRecord?->order_number ?? 'Unavailable')
                            ->weight(FontWeight::SemiBold)
                            ->copyable(),
                        TextEntry::make('overview_created_at')
                            ->label('Created')
                            ->state(fn (): string => $this->formatDateTime($this->orderRecord?->created_at)),
                        TextEntry::make('overview_payment_status')
                            ->label('Payment')
                            ->state(fn (): string => $this->orderRecord?->paymentStatusLabel() ?? 'Unknown')
                            ->badge()
                            ->color(fn (): string => $this->orderRecord?->paymentStatusColor() ?? 'gray')
                            ->icon(fn (): string => $this->orderRecord?->paymentStatusIcon() ?? 'heroicon-m-credit-card'),
                        TextEntry::make('overview_order_status')
                            ->label('Order')
                            ->state(fn (): string => $this->orderRecord?->orderStatusLabel() ?? 'Unknown')
                            ->badge()
                            ->color(fn (): string => $this->orderRecord?->orderStatusColor() ?? 'gray'),
                        TextEntry::make('overview_fulfillment_status')
                            ->label('Fulfillment')
                            ->state(fn (): string => $this->orderRecord?->fulfillmentStatusLabel() ?? 'Unknown')
                            ->badge()
                            ->color(fn (): string => $this->orderRecord?->fulfillmentStatusColor() ?? 'gray'),
                        TextEntry::make('overview_total')
                            ->label('Order total')
                            ->state(fn (): string => $this->money($this->orderRecord?->total_amount))
                            ->weight(FontWeight::SemiBold),
                    ]),
            ]);
    }

    public function leftColumn(Schema $schema): Schema
    {
        return $schema
            ->record($this->orderRecord)
            ->components([
                Section::make('Customer snapshot')
                    ->icon('heroicon-o-user')
                    ->description('Contact details captured when the customer placed this order.')
                    ->columns([
                        'md' => 3,
                    ])
                    ->schema([
                        TextEntry::make('customer_name')
                            ->label('Customer')
                            ->state(fn (): string => $this->orderRecord?->shippingAddress?->recipient_name
                                ?? $this->orderRecord?->customer?->name
                                ?? 'Customer unavailable'),
                        TextEntry::make('customer_email')
                            ->label('Email')
                            ->state(fn (): string => (string) ($this->orderRecord?->customer_email_snapshot ?: 'Not available'))
                            ->copyable(fn (): bool => filled($this->orderRecord?->customer_email_snapshot)),
                        TextEntry::make('customer_phone')
                            ->label('Phone / WhatsApp')
                            ->state(fn (): string => (string) ($this->orderRecord?->customer_phone_snapshot ?: 'Not available'))
                            ->copyable(fn (): bool => filled($this->orderRecord?->customer_phone_snapshot)),
                    ]),
                Section::make('Order items')
                    ->icon('heroicon-o-shopping-bag')
                    ->description('Purchased item details are preserved from checkout and do not change with the catalog.')
                    ->schema([
                        RepeatableEntry::make('order_items')
                            ->hiddenLabel()
                            ->state(fn (): array => $this->orderItemRows)
                            ->grid([
                                'default' => 1,
                            ])
                            ->columns([
                                'sm' => 2,
                                'xl' => 3,
                            ])
                            ->schema([
                                TextEntry::make('product')
                                    ->label('Product')
                                    ->weight(FontWeight::SemiBold),
                                TextEntry::make('variant')
                                    ->label('Variant'),
                                TextEntry::make('sku')
                                    ->label('SKU')
                                    ->copyable(fn (string $state): bool => $state !== 'Not set'),
                                TextEntry::make('quantity')
                                    ->label('Quantity'),
                                TextEntry::make('unit_price')
                                    ->label('Unit price'),
                                TextEntry::make('line_total')
                                    ->label('Line total')
                                    ->weight(FontWeight::SemiBold),
                            ]),
                    ]),
                Section::make('Shipping summary')
                    ->icon('heroicon-o-map-pin')
                    ->description('The delivery address and service selected during checkout.')
                    ->columns([
                        'md' => 2,
                    ])
                    ->schema([
                        TextEntry::make('shipping_address')
                            ->label('Shipping address')
                            ->state(fn (): string => $this->shippingAddressSummary())
                            ->columnSpanFull(),
                        TextEntry::make('shipping_service')
                            ->label('Selected shipping service')
                            ->state(fn (): string => $this->shippingServiceSummary()),
                        TextEntry::make('shipping_workflow')
                            ->label('Delivery workflow')
                            ->state(fn (): string => $this->isManagedDelivery() ? 'Managed Enterprise delivery' : 'Manual delivery')
                            ->badge()
                            ->color(fn (): string => $this->isManagedDelivery() ? 'info' : 'gray'),
                    ]),
                Section::make('Payment activity')
                    ->icon('heroicon-o-credit-card')
                    ->description('Every payment link remains attached to this order, including expired and superseded attempts.')
                    ->schema([
                        Grid::make([
                            'default' => 1,
                            'md' => 2,
                        ])->schema([
                            TextEntry::make('payment_link')
                                ->label('Customer payment link')
                                ->state('Open latest checkout')
                                ->url(fn (): ?string => $this->paymentSnapshot['checkout_url'] ?? null)
                                ->openUrlInNewTab()
                                ->visible(fn (): bool => filled($this->paymentSnapshot['checkout_url'] ?? null)),
                            TextEntry::make('payment_activity_helper')
                                ->label('Operational note')
                                ->state(fn (): string => (string) ($this->paymentSnapshot['helper'] ?? 'Not available'))
                                ->columnSpanFull(),
                        ]),
                        RepeatableEntry::make('attempt_history')
                            ->hiddenLabel()
                            ->state(fn (): array => $this->attemptHistoryRows)
                            ->grid([
                                'default' => 1,
                            ])
                            ->columns([
                                'sm' => 2,
                                'xl' => 3,
                            ])
                            ->schema([
                                TextEntry::make('attempt')
                                    ->label('Attempt')
                                    ->weight(FontWeight::SemiBold),
                                TextEntry::make('status')
                                    ->label('Status'),
                                TextEntry::make('reference')
                                    ->label('Reference'),
                                TextEntry::make('created_at')
                                    ->label('Created'),
                                TextEntry::make('expires_at')
                                    ->label('Expires / expired'),
                                TextEntry::make('paid_at')
                                    ->label('Paid'),
                            ]),
                    ]),
            ]);
    }

    public function rightColumn(Schema $schema): Schema
    {
        return $schema
            ->record($this->orderRecord)
            ->components([
                Section::make('Payment status')
                    ->icon('heroicon-o-credit-card')
                    ->compact()
                    ->footerActions([
                        $this->retryPaymentAction(),
                    ])
                    ->columns([
                        'md' => 2,
                    ])
                    ->schema([
                        TextEntry::make('payment_current_status')
                            ->label('Current payment status')
                            ->state(fn (): string => (string) ($this->paymentSnapshot['current_status'] ?? 'Unknown'))
                            ->badge()
                            ->color(fn (): string => (string) ($this->paymentSnapshot['current_status_color'] ?? 'gray'))
                            ->icon(fn (): string => $this->orderRecord?->paymentStatusIcon() ?? 'heroicon-m-credit-card'),
                        TextEntry::make('payment_latest_status')
                            ->label('Latest visible attempt')
                            ->state(fn (): string => (string) ($this->paymentSnapshot['latest_status'] ?? 'No payment attempt yet')),
                        TextEntry::make('payment_method')
                            ->label('Payment method')
                            ->state(fn (): string => (string) ($this->paymentSnapshot['method'] ?? 'Not available')),
                        TextEntry::make('payment_amount')
                            ->label('Payment amount')
                            ->state(fn (): string => $this->money($this->orderRecord?->total_amount)),
                        TextEntry::make('payment_expires_at')
                            ->label('Expires / expired')
                            ->state(fn (): string => (string) ($this->paymentSnapshot['expires_at'] ?? 'Not set')),
                        TextEntry::make('payment_paid_at')
                            ->label('Paid')
                            ->state(fn (): string => (string) ($this->paymentSnapshot['paid_at'] ?? 'Not paid')),
                        TextEntry::make('payment_retry_blocker')
                            ->label('Payment follow-up')
                            ->state(fn (): string => (string) ($this->retryAvailability['reason'] ?? 'A new payment link is not available.'))
                            ->icon('heroicon-m-information-circle')
                            ->color('warning')
                            ->columnSpanFull()
                            ->visible(fn (): bool => $this->shouldShowRetryBlocker()),
                    ]),
                Section::make('Totals')
                    ->icon('heroicon-o-receipt-percent')
                    ->compact()
                    ->columns([
                        'md' => 2,
                    ])
                    ->schema([
                        TextEntry::make('items_subtotal')
                            ->label('Items subtotal')
                            ->state(fn (): string => $this->money($this->orderRecord?->items_subtotal_amount)),
                        TextEntry::make('discount_amount')
                            ->label('Discount')
                            ->state(fn (): string => $this->money($this->orderRecord?->discount_amount)),
                        TextEntry::make('shipping_amount')
                            ->label('Shipping')
                            ->state(fn (): string => $this->money($this->orderRecord?->shipping_amount)),
                        TextEntry::make('total_amount')
                            ->label('Total')
                            ->state(fn (): string => $this->money($this->orderRecord?->total_amount))
                            ->weight(FontWeight::SemiBold),
                        TextEntry::make('discount_snapshot')
                            ->label('Discount snapshot')
                            ->state(fn (): string => (string) ($this->orderRecord?->discount_code_snapshot ?: 'No discount code'))
                            ->columnSpanFull(),
                    ]),
                Section::make('Stock reservation')
                    ->icon('heroicon-o-cube')
                    ->compact()
                    ->description('How this order currently affects available inventory.')
                    ->schema([
                        TextEntry::make('reservation_label')
                            ->label('Reservation status')
                            ->state(fn (): string => (string) ($this->reservationSummary['label'] ?? 'Unknown'))
                            ->badge()
                            ->color(fn (): string => (string) ($this->reservationSummary['color'] ?? 'gray')),
                        TextEntry::make('reservation_description')
                            ->hiddenLabel()
                            ->state(fn (): string => (string) ($this->reservationSummary['description'] ?? '')),
                    ]),
                Section::make('Finance summary')
                    ->icon('heroicon-o-banknotes')
                    ->compact()
                    ->description('Finalized payment and merchant entitlement for this order.')
                    ->collapsible()
                    ->collapsed(fn (): bool => ! $this->hasTransaction())
                    ->footerActions([
                        Action::make('openFinanceLedger')
                            ->label('Open finance ledger')
                            ->icon('heroicon-m-banknotes')
                            ->color('gray')
                            ->outlined()
                            ->url(fn (): ?string => $this->financeLedgerUrl())
                            ->visible(fn (): bool => $this->canAccessFinance && $this->financeLedgerUrl() !== null),
                    ])
                    ->columns([
                        'md' => 2,
                    ])
                    ->schema([
                        TextEntry::make('finance_amount_paid')
                            ->label('Amount paid')
                            ->state(fn (): string => (string) ($this->financeSummary['amount_paid'] ?? ''))
                            ->visible(fn (): bool => $this->hasTransaction()),
                        TextEntry::make('finance_applied_commission')
                            ->label('Applied commission')
                            ->state(fn (): string => (string) ($this->financeSummary['applied_commission'] ?? ''))
                            ->visible(fn (): bool => $this->hasTransaction()),
                        TextEntry::make('finance_shopindy_fee')
                            ->label('Shopindy fee')
                            ->state(fn (): string => (string) ($this->financeSummary['shopindy_fee'] ?? ''))
                            ->visible(fn (): bool => $this->hasTransaction()),
                        TextEntry::make('finance_your_amount')
                            ->label('Your amount')
                            ->state(fn (): string => (string) ($this->financeSummary['your_amount'] ?? ''))
                            ->visible(fn (): bool => $this->hasTransaction()),
                        TextEntry::make('finance_release_state')
                            ->label('Release state')
                            ->state(fn (): string => (string) ($this->financeSummary['release_state'] ?? ''))
                            ->visible(fn (): bool => $this->hasTransaction()),
                        TextEntry::make('finance_note')
                            ->hiddenLabel()
                            ->state(fn (): string => (string) ($this->financeSummary['commercial_note'] ?? ''))
                            ->columnSpanFull()
                            ->visible(fn (): bool => $this->hasTransaction()),
                        TextEntry::make('finance_helper')
                            ->hiddenLabel()
                            ->state(fn (): string => (string) ($this->financeSummary['helper'] ?? ''))
                            ->columnSpanFull()
                            ->visible(fn (): bool => ! $this->hasTransaction()),
                    ]),
                Section::make('Refunds')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->compact()
                    ->description('Refund progress and the remaining refundable amount for this order.')
                    ->collapsible()
                    ->collapsed(fn (): bool => ! $this->hasRefundActivity() && ! $this->hasRefundActions())
                    ->footerActions([
                        Action::make('createReturn')
                            ->label('Create return')
                            ->icon('heroicon-m-arrow-uturn-left')
                            ->color('gray')
                            ->outlined()
                            ->url(fn (): string => url('/admin/orders/'.$this->orderRecord?->id.'/returns/create'))
                            ->visible(fn (): bool => $this->canCreateReturn()),
                        Action::make('requestRefund')
                            ->label('Request refund')
                            ->icon('heroicon-m-arrow-path-rounded-square')
                            ->url(fn (): string => url('/admin/orders/'.$this->orderRecord?->id.'/refunds/create'))
                            ->visible(fn (): bool => $this->canRequestRefund()),
                        Action::make('recordManualRefund')
                            ->label('Record manual refund')
                            ->icon('heroicon-m-pencil-square')
                            ->color('gray')
                            ->outlined()
                            ->url(fn (): string => url('/admin/orders/'.$this->orderRecord?->id.'/refunds/create?mode=manual'))
                            ->visible(fn (): bool => $this->canRecordManualRefund()),
                        Action::make('relatedReturnOrRefund')
                            ->label(fn (): string => (string) ($this->refundSummary['related_link_label'] ?? 'View related return / refund'))
                            ->icon('heroicon-m-link')
                            ->color('gray')
                            ->outlined()
                            ->url(fn (): ?string => $this->refundSummary['related_link'] ?? null)
                            ->visible(fn (): bool => $this->canAccessRelatedReturnOrRefund()),
                    ])
                    ->columns([
                        'md' => 2,
                    ])
                    ->schema([
                        TextEntry::make('refund_status')
                            ->label('Refund status summary')
                            ->state(fn (): string => (string) ($this->refundSummary['status_label'] ?? 'No refund'))
                            ->badge()
                            ->color(fn (): string => (string) ($this->refundSummary['status_color'] ?? 'gray')),
                        TextEntry::make('refund_refunded_amount')
                            ->label('Refunded amount')
                            ->state(fn (): string => $this->money($this->refundSummary['refunded_amount'] ?? 0)),
                        TextEntry::make('refund_latest')
                            ->label('Latest refund')
                            ->state(fn (): string => (string) ($this->refundSummary['latestRefund']?->refund_number ?? 'No refund requested yet')),
                        TextEntry::make('refund_latest_amount')
                            ->label('Latest refund amount')
                            ->state(fn (): string => $this->money($this->refundSummary['latest_refund_amount'] ?? 0)),
                        TextEntry::make('refund_mode_truth')
                            ->label('Refund method')
                            ->state(fn (): string => (string) ($this->refundSummary['mode_truth'] ?? '')),
                        TextEntry::make('refund_helper')
                            ->label('Latest refund state')
                            ->state(fn (): string => (string) ($this->refundSummary['helper'] ?? 'No refund has been requested yet.')),
                        TextEntry::make('refund_automatic_support')
                            ->label('Automatic refund availability')
                            ->state(fn (): string => ($this->refundSummary['automatic_supported'] ?? false)
                                ? 'Provider refund is available for this payment path and uses the original payment request.'
                                : 'Provider refund is not shown because this payment path does not support it.'),
                        TextEntry::make('refund_commercial_truth')
                            ->label('Refund accounting')
                            ->state(fn (): string => (string) ($this->refundSummary['commercial_truth'] ?? '')),
                    ]),
                Section::make('Fulfillment summary')
                    ->icon('heroicon-o-truck')
                    ->compact()
                    ->description('Shipment progress is summarized here; use Delivery for packing, AWB, pickup, labels, and tracking.')
                    ->columns([
                        'md' => 2,
                    ])
                    ->schema([
                        TextEntry::make('fulfillment_status')
                            ->label('Status')
                            ->state(fn (): string => (string) ($this->fulfillmentSummary['status_label'] ?? 'Unknown'))
                            ->badge()
                            ->color(fn (): string => (string) ($this->fulfillmentSummary['status_color'] ?? 'gray')),
                        TextEntry::make('fulfillment_courier')
                            ->label('Courier')
                            ->state(fn (): string => $this->selectedCourierLabel()),
                        TextEntry::make('fulfillment_tracking_number')
                            ->label('Tracking number')
                            ->state(fn (): string => (string) (($this->fulfillmentSummary['tracking_number'] ?? null) ?: 'Not set')),
                        TextEntry::make('shipment_tracking_url')
                            ->label('Live tracking')
                            ->state('Open courier tracking')
                            ->url(fn (): ?string => $this->trackingUrl())
                            ->openUrlInNewTab()
                            ->visible(fn (): bool => filled($this->trackingUrl())),
                        TextEntry::make('enterprise_booking_status')
                            ->label('Booking')
                            ->state(fn (): string => $this->shipmentStateLabel('booking_status', 'Not booked'))
                            ->badge()
                            ->color(fn (): string => $this->enterpriseStateColor('booking'))
                            ->visible(fn (): bool => $this->isManagedDelivery()),
                        TextEntry::make('enterprise_pickup_status')
                            ->label('Pickup')
                            ->state(fn (): string => $this->shipmentStateLabel('pickup_status', 'Not requested'))
                            ->badge()
                            ->color(fn (): string => $this->enterpriseStateColor('pickup'))
                            ->visible(fn (): bool => $this->isManagedDelivery()),
                        TextEntry::make('enterprise_awb')
                            ->label('AWB')
                            ->state(fn (): string => (string) ($this->orderRecord?->shipment?->awb_number ?: 'Pending'))
                            ->copyable(fn (): bool => filled($this->orderRecord?->shipment?->awb_number))
                            ->visible(fn (): bool => $this->isManagedDelivery()),
                        TextEntry::make('enterprise_label_status')
                            ->label('Official label')
                            ->state(fn (): string => $this->shipmentLabelStatus())
                            ->badge()
                            ->color(fn (): string => $this->enterpriseStateColor('label'))
                            ->visible(fn (): bool => $this->isManagedDelivery()),
                        TextEntry::make('fulfillment_packed_at')
                            ->label('Packed at')
                            ->state(fn (): string => $this->formatDateTime($this->fulfillmentSummary['packed_at'] ?? null, 'Not packed yet')),
                        TextEntry::make('fulfillment_shipped_at')
                            ->label('Shipped at')
                            ->state(fn (): string => $this->formatDateTime($this->fulfillmentSummary['shipped_at'] ?? null, 'Not shipped yet')),
                        TextEntry::make('fulfillment_helper')
                            ->hiddenLabel()
                            ->state(fn (): string => (string) ($this->fulfillmentSummary['helper'] ?? ''))
                            ->columnSpanFull(),
                        TextEntry::make('shipment_empty')
                            ->hiddenLabel()
                            ->state('No shipment record exists yet. Use the delivery workspace to handle shipment execution.')
                            ->columnSpanFull()
                            ->visible(fn (): bool => $this->orderRecord?->shipment === null),
                    ]),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('openDeliveryWorkspace')
                ->label('Open delivery workspace')
                ->icon('heroicon-m-truck')
                ->url(fn (): ?string => $this->deliveryWorkspaceUrl())
                ->visible(fn (): bool => $this->deliveryWorkspaceUrl() !== null),
            Action::make('backToOrders')
                ->label('Back to Orders')
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->outlined()
                ->url(url('/admin/orders')),
        ];
    }

    private function loadDetailState(): void
    {
        $orderRecord = $this->resolveCurrentStoreOrder();

        if (! $orderRecord instanceof Order) {
            return;
        }

        $detail = app(MerchantOrderOperationsService::class)->detail($orderRecord);

        /** @var Order $order */
        $order = $detail['order'];
        /** @var PaymentAttempt|null $latestAttempt */
        $latestAttempt = $detail['latestAttempt'];
        /** @var Transaction|null $transaction */
        $transaction = $detail['financeSummary']['transaction'];

        $this->orderRecord = $order;
        $this->retryAvailability = $detail['retryAvailability'];
        $this->reservationSummary = $detail['reservationSummary'];
        $membership = $this->resolveCurrentStoreMembership();
        $accessService = app(MerchantAccessService::class);
        $this->canManageReturns = $accessService->canAccessModule($membership, MerchantAccessService::MODULE_RETURNS);
        $this->canAccessFinance = $accessService->canAccessModule($membership, MerchantAccessService::MODULE_FINANCE);
        $this->financeSummary = $this->canAccessFinance ? [
            'helper' => (string) ($detail['financeSummary']['helper'] ?? ''),
            'amount_paid' => $transaction instanceof Transaction ? $this->money($transaction->gross_amount) : null,
            'applied_commission' => $transaction instanceof Transaction ? $this->percent($transaction->commission_percent) : null,
            'shopindy_fee' => $transaction instanceof Transaction ? $this->money($transaction->platformGrossFeeAmount()) : null,
            'your_amount' => $transaction instanceof Transaction ? $this->money($transaction->merchantEntitlementAmount()) : null,
            'release_state' => $transaction instanceof Transaction ? $transaction->releaseStatusLabel() : null,
            'commercial_note' => $transaction instanceof Transaction
                ? 'Your amount reflects the applied '.$this->percent($transaction->commission_percent).' commission rate for this payment. Xendit processor fees are absorbed by Shopindy and are not deducted again from this merchant-facing amount.'
                : null,
            'transaction_number' => $transaction?->transaction_number,
        ] : [
            'helper' => 'Finance details are available only to staff with Finance access.',
            'amount_paid' => null,
            'applied_commission' => null,
            'shopindy_fee' => null,
            'your_amount' => null,
            'release_state' => null,
            'commercial_note' => null,
            'transaction_number' => null,
        ];
        $this->refundSummary = $this->canManageReturns ? $detail['refundSummary'] : [
            'transaction' => null,
            'linkedReturn' => null,
            'refunds' => collect(),
            'latestRefund' => null,
            'committed_amount' => 0,
            'refunded_amount' => 0,
            'remaining_refundable_amount' => 0,
            'automatic_supported' => false,
            'manual_supported' => false,
            'status_label' => 'Refund details restricted',
            'status_color' => 'gray',
            'latest_refund_amount' => 0,
            'latest_payment_request_id' => null,
            'mode_truth' => '',
            'helper' => 'Refund details are available only to staff with Returns access.',
            'commercial_truth' => '',
            'latestReturn' => null,
            'related_link' => null,
            'related_link_label' => null,
        ];
        $this->fulfillmentSummary = $detail['fulfillmentSummary'];
        $this->paymentSnapshot = [
            'current_status' => $order->paymentStatusLabel(),
            'current_status_color' => $order->paymentStatusColor(),
            'latest_status' => $latestAttempt?->statusLabel() ?? 'No payment attempt yet',
            'method' => $latestAttempt?->paymentMethodLabel() ?? 'Not available',
            'expires_at' => $this->formatDateTime($latestAttempt?->expired_at ?? $latestAttempt?->expires_at, 'Not set'),
            'paid_at' => $this->formatDateTime($latestAttempt?->paid_at, 'Not paid'),
            'checkout_url' => $this->safeAbsoluteHttpUrl($latestAttempt?->provider_checkout_url),
            'helper' => (string) ($detail['retryAvailability']['helper'] ?? ''),
        ];
        $this->orderItemRows = $order->items
            ->map(fn ($item): array => [
                'product' => (string) $item->title_snapshot,
                'variant' => (string) ($item->variant_snapshot ?: 'Simple product'),
                'sku' => (string) ($item->sku_snapshot ?: 'Not set'),
                'quantity' => (string) $item->quantity,
                'unit_price' => $this->money($item->unit_price_amount),
                'line_total' => $this->money($item->line_subtotal_amount),
            ])
            ->all();
        $this->attemptHistoryRows = collect($detail['attemptHistory'])
            ->map(fn (PaymentAttempt $attempt): array => [
                'attempt' => 'Attempt '.$attempt->attempt_number,
                'status' => $attempt->statusLabel(),
                'reference' => (string) ($attempt->provider_reference_id ?: 'No provider reference'),
                'created_at' => $this->formatDateTime($attempt->created_at),
                'expires_at' => $this->formatDateTime($attempt->expired_at ?? $attempt->expires_at, 'Not set'),
                'paid_at' => $this->formatDateTime($attempt->paid_at, 'Not paid'),
            ])
            ->all();

    }

    private function retryPaymentAction(): Action
    {
        return Action::make('retryPayment')
            ->label('Generate new payment link')
            ->visible(fn (): bool => (bool) ($this->retryAvailability['allowed'] ?? false))
            ->requiresConfirmation()
            ->modalHeading('Generate a new payment link?')
            ->modalDescription('This keeps the same order and creates a new payment attempt. Previous payment attempts remain in the order history.')
            ->modalSubmitActionLabel('Generate payment link')
            ->action(function (): void {
                $orderRecord = $this->resolveCurrentStoreOrder();

                if (! $orderRecord instanceof Order) {
                    return;
                }

                try {
                    app(RetryOrderPaymentService::class)->retry($orderRecord, auth()->id());

                    Notification::make()
                        ->success()
                        ->title('A fresh payment attempt is ready.')
                        ->send();

                    $this->redirect(url('/admin/orders/'.$orderRecord->id), navigate: true);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title((string) (collect($exception->errors())->flatten()->first() ?? 'A new payment link could not be generated.'))
                        ->send();
                } catch (\Throwable $exception) {
                    report($exception);

                    Notification::make()
                        ->danger()
                        ->title('A new payment link could not be generated right now.')
                        ->send();
                }
            })
            ->after(function (): void {
                $this->loadDetailState();
            });
    }

    private function canCreateReturn(): bool
    {
        return $this->canManageReturns
            && in_array((string) $this->orderRecord?->payment_status, [
                Order::PAYMENT_STATUS_PAID,
                Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
                Order::PAYMENT_STATUS_REFUNDED,
            ], true);
    }

    private function canRequestRefund(): bool
    {
        return $this->canManageReturns
            && (bool) ($this->refundSummary['automatic_supported'] ?? false)
            && (int) ($this->refundSummary['remaining_refundable_amount'] ?? 0) > 0;
    }

    private function canRecordManualRefund(): bool
    {
        return $this->canManageReturns
            && (bool) ($this->refundSummary['manual_supported'] ?? false)
            && (int) ($this->refundSummary['remaining_refundable_amount'] ?? 0) > 0;
    }

    private function hasTransaction(): bool
    {
        return filled($this->financeSummary['transaction_number'] ?? null);
    }

    private function hasRefundActivity(): bool
    {
        return ($this->refundSummary['latestRefund'] ?? null) !== null
            || (int) ($this->refundSummary['refunded_amount'] ?? 0) > 0;
    }

    private function hasRefundActions(): bool
    {
        return $this->canCreateReturn()
            || $this->canRequestRefund()
            || $this->canRecordManualRefund()
            || $this->canAccessRelatedReturnOrRefund();
    }

    private function shouldShowRetryBlocker(): bool
    {
        return ! (bool) ($this->retryAvailability['allowed'] ?? false)
            && filled($this->retryAvailability['reason'] ?? null)
            && ! in_array((string) $this->orderRecord?->payment_status, [
                Order::PAYMENT_STATUS_PAID,
                Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
                Order::PAYMENT_STATUS_REFUNDED,
            ], true);
    }

    private function canAccessRelatedReturnOrRefund(): bool
    {
        $url = (string) ($this->refundSummary['related_link'] ?? '');

        if (! $this->canManageReturns || $url === '') {
            return false;
        }

        return ! str_starts_with($url, '/admin/finance/') || $this->canAccessFinance;
    }

    private function isManagedDelivery(): bool
    {
        return $this->orderRecord?->shippingLine?->provider_code === 'rajaongkir_delivery';
    }

    private function selectedCourierLabel(): string
    {
        return (string) ($this->orderRecord?->shipment?->courier_name
            ?: $this->orderRecord?->shippingLine?->courier_name
            ?: ($this->orderRecord?->shippingLine?->courier_code
                ? strtoupper((string) $this->orderRecord->shippingLine->courier_code)
                : 'Not set'));
    }

    private function trackingUrl(): ?string
    {
        $url = $this->orderRecord?->shipment?->provider_live_tracking_url
            ?: $this->orderRecord?->shipment?->tracking_url;

        return $this->safeAbsoluteHttpUrl($url);
    }

    private function safeAbsoluteHttpUrl(mixed $value): ?string
    {
        $url = trim((string) $value);
        $parts = $url !== '' ? parse_url($url) : false;

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
            && filter_var($url, FILTER_VALIDATE_URL) !== false
                ? $url
                : null;
    }

    private function shipmentStateLabel(string $attribute, string $fallback): string
    {
        $value = $this->orderRecord?->shipment?->{$attribute};

        return filled($value)
            ? str((string) $value)->replace('_', ' ')->title()->toString()
            : $fallback;
    }

    private function shipmentLabelStatus(): string
    {
        $status = $this->orderRecord?->shipment?->labelDocuments?->first()?->status;

        return filled($status)
            ? str((string) $status)->replace('_', ' ')->title()->toString()
            : 'Pending';
    }

    private function enterpriseStateColor(string $operation): string
    {
        $state = match ($operation) {
            'booking' => $this->orderRecord?->shipment?->booking_status,
            'pickup' => $this->orderRecord?->shipment?->pickup_status,
            'label' => $this->orderRecord?->shipment?->labelDocuments?->first()?->status,
            default => null,
        };

        return match ($state) {
            'booked', 'scheduled', 'generated' => 'success',
            'booking', 'waiting_for_booking', 'requesting', 'generating' => 'warning',
            'failed', 'unknown', 'ambiguous' => 'danger',
            default => 'gray',
        };
    }

    private function financeLedgerUrl(): ?string
    {
        if (! $this->canAccessFinance) {
            return null;
        }

        $transactionNumber = $this->financeSummary['transaction_number'] ?? null;

        if (! filled($transactionNumber)) {
            return null;
        }

        return url('/admin/finance/ledger?keyword='.urlencode((string) $transactionNumber));
    }

    private function deliveryWorkspaceUrl(): ?string
    {
        if (! $this->orderRecord instanceof Order) {
            return null;
        }

        return url('/admin/deliveries/'.$this->orderRecord->id);
    }

    private function resolveCurrentStoreOrder(): ?Order
    {
        $store = $this->resolveAdminStore();

        if (! $store instanceof Store || ! $this->orderRecord instanceof Order) {
            return null;
        }

        return Order::query()
            ->where('store_id', $store->id)
            ->whereKey($this->orderRecord->id)
            ->first();
    }

    private function resolveCurrentStoreMembership(): ?StoreUser
    {
        $store = $this->resolveAdminStore();
        $user = auth()->user();

        if (! $store instanceof Store || ! $user instanceof User) {
            return null;
        }

        return $user->storeUsers()
            ->with('store')
            ->where('store_id', $store->id)
            ->first();
    }

    private function shippingAddressSummary(): string
    {
        $address = $this->orderRecord?->shippingAddress;

        if ($address === null) {
            return 'Shipping snapshot is not available for this order.';
        }

        return collect([
            $address->recipient_name,
            $address->phone,
            $address->address_line1,
            $address->address_line2,
            trim(collect([
                $address->subdistrict_name ?: null,
                $address->district_name ?: null,
                $address->city_name ?: ($address->city_id ? 'City '.$address->city_id : null),
                $address->province_name ?: ($address->province_id ? 'Province '.$address->province_id : null),
                $address->postal_code,
            ])->filter()->implode(', ')),
        ])->filter()->implode(' • ');
    }

    private function shippingServiceSummary(): string
    {
        $shippingLine = $this->orderRecord?->shippingLine;

        if ($shippingLine === null) {
            return 'Shipping service snapshot is not available for this order.';
        }

        return collect([
            $shippingLine->displayServiceSummary() ?: 'Shipping service unavailable',
            $shippingLine->etd_text ? 'ETA '.$shippingLine->etd_text : null,
            'Shipping amount '.$this->money($shippingLine->cost_amount),
        ])->filter()->implode(' • ');
    }

    private function shipmentStatusLabel(): string
    {
        return $this->orderRecord?->shipment?->statusLabel() ?? 'No shipment yet';
    }

    private function shipmentStatusColor(): string
    {
        return $this->orderRecord?->shipment?->statusColor() ?? 'gray';
    }

    private function shipmentValue(string $attribute): string
    {
        if (! $this->orderRecord?->shipment) {
            return 'Not set';
        }

        return (string) ($this->orderRecord->shipment->{$attribute} ?: 'Not set');
    }

    private function formatDateTime(mixed $value, string $fallback = 'Not available'): string
    {
        if ($value === null) {
            return $fallback;
        }

        return $value->format('Y-m-d H:i');
    }

    private function money(int|string|null $value): string
    {
        return 'IDR '.number_format((int) $value);
    }

    private function percent(int|string|null $value): string
    {
        if ($value === null || $value === '') {
            return 'Awaiting commission data';
        }

        return number_format((float) $value, 2, '.', '').'%';
    }
}
