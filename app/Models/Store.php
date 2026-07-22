<?php

namespace App\Models;

use App\Services\MediaStorageService;
use App\Services\StoreHandlePolicy;
use App\Support\StoreTimezone;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Store extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'handle',
        'category_primary',
        'storefront_mode',
        'status',
        'contact_email',
        'contact_phone',
        'timezone',
        'logo_path',
        'hero_product_id',
    ];

    public function reportingTimezone(): string
    {
        return StoreTimezone::normalize($this->timezone);
    }

    protected function casts(): array
    {
        return [
            'analytics_tracking_started_at' => 'datetime',
            'analytics_funnel_tracking_started_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Store $store): void {
            if ($store->getAttribute('analytics_tracking_started_at') === null) {
                $store->setAttribute('analytics_tracking_started_at', now('UTC'));
            }

            if ($store->getAttribute('analytics_funnel_tracking_started_at') === null) {
                $store->setAttribute('analytics_funnel_tracking_started_at', now('UTC'));
            }

        });

        static::saving(function (Store $store): void {
            if (! $store->isDirty('handle')) {
                return;
            }

            $handle = (string) $store->getAttribute('handle');

            if (app(StoreHandlePolicy::class)->isReserved($handle)) {
                throw new DomainException('Reserved store handles cannot be persisted.');
            }
        });
    }

    /**
     * @return HasMany<StoreDomain, $this>
     */
    public function domains(): HasMany
    {
        return $this->hasMany(StoreDomain::class);
    }

    /**
     * @return HasMany<StoreUser, $this>
     */
    public function storeUsers(): HasMany
    {
        return $this->hasMany(StoreUser::class);
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<StoreCollection, $this>
     */
    public function collections(): HasMany
    {
        return $this->hasMany(StoreCollection::class, 'store_id');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Discount, $this>
     */
    public function discounts(): HasMany
    {
        return $this->hasMany(Discount::class);
    }

    /**
     * @return HasMany<PaymentProviderAccount, $this>
     */
    public function paymentProviderAccounts(): HasMany
    {
        return $this->hasMany(PaymentProviderAccount::class);
    }

    /**
     * @return HasOne<MerchantPaymentOnboardingProfile, $this>
     */
    public function paymentOnboardingProfile(): HasOne
    {
        return $this->hasOne(MerchantPaymentOnboardingProfile::class);
    }

    public function merchantPaymentPlatformReviews(): HasMany
    {
        return $this->hasMany(MerchantPaymentPlatformReview::class);
    }

    /**
     * @return HasOne<StorePaymentMethodPreference, $this>
     */
    public function paymentMethodPreference(): HasOne
    {
        return $this->hasOne(StorePaymentMethodPreference::class);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @return HasMany<PayoutRequest, $this>
     */
    public function payoutRequests(): HasMany
    {
        return $this->hasMany(PayoutRequest::class);
    }

    /**
     * @return HasMany<PayoutBankAccount, $this>
     */
    public function payoutBankAccounts(): HasMany
    {
        return $this->hasMany(PayoutBankAccount::class);
    }

    /**
     * @return HasMany<WalletLedgerEntry, $this>
     */
    public function walletLedgerEntries(): HasMany
    {
        return $this->hasMany(WalletLedgerEntry::class);
    }

    /**
     * @return HasOne<MerchantWallet, $this>
     */
    public function merchantWallet(): HasOne
    {
        return $this->hasOne(MerchantWallet::class);
    }

    /**
     * @return HasOne<StorePaymentFeeProfile, $this>
     */
    public function paymentFeeProfile(): HasOne
    {
        return $this->hasOne(StorePaymentFeeProfile::class);
    }

    /**
     * @return HasOne<StoreWalletPolicy, $this>
     */
    public function walletPolicy(): HasOne
    {
        return $this->hasOne(StoreWalletPolicy::class);
    }

    /**
     * @return HasOne<StoreShippingSetting, $this>
     */
    public function shippingSettings(): HasOne
    {
        return $this->hasOne(StoreShippingSetting::class);
    }

    /**
     * @return HasOne<StoreSubscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(StoreSubscription::class);
    }

    /**
     * @return HasMany<SubscriptionInvoice, $this>
     */
    public function subscriptionInvoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }

    /**
     * @return HasMany<SubscriptionPrepayOrder, $this>
     */
    public function subscriptionPrepayOrders(): HasMany
    {
        return $this->hasMany(SubscriptionPrepayOrder::class);
    }

    /**
     * @return HasMany<BillingOverride, $this>
     */
    public function billingOverrides(): HasMany
    {
        return $this->hasMany(BillingOverride::class);
    }

    /**
     * @return HasMany<NotificationOutbox, $this>
     */
    public function notificationOutbox(): HasMany
    {
        return $this->hasMany(NotificationOutbox::class);
    }

    /**
     * @return HasOne<StoreNotificationSetting, $this>
     */
    public function notificationSettings(): HasOne
    {
        return $this->hasOne(StoreNotificationSetting::class);
    }

    /**
     * @return HasMany<NotificationTemplate, $this>
     */
    public function notificationTemplates(): HasMany
    {
        return $this->hasMany(NotificationTemplate::class);
    }

    /**
     * @return HasMany<StoreSupportNote, $this>
     */
    public function supportNotes(): HasMany
    {
        return $this->hasMany(StoreSupportNote::class)->latest('created_at');
    }

    public function getLogoUrlAttribute(): ?string
    {
        /** @var MediaStorageService $media */
        $media = app(MediaStorageService::class);

        return $media->resolveUrl($this->getRawOriginal('logo_path'));
    }

    /**
     * @return HasMany<MerchantAuditLog, $this>
     */
    public function merchantAuditLogs(): HasMany
    {
        return $this->hasMany(MerchantAuditLog::class)->latest('created_at');
    }

    /**
     * @return HasMany<PlatformAuditLog, $this>
     */
    public function platformAuditLogs(): HasMany
    {
        return $this->hasMany(PlatformAuditLog::class)->latest('created_at');
    }

    /**
     * @return HasOne<StoreRiskState, $this>
     */
    public function riskState(): HasOne
    {
        return $this->hasOne(StoreRiskState::class);
    }

    /**
     * @return HasMany<StoreRiskFlag, $this>
     */
    public function riskFlags(): HasMany
    {
        return $this->hasMany(StoreRiskFlag::class)->latest('last_detected_at');
    }

    /**
     * @return HasMany<StoreRiskNote, $this>
     */
    public function riskNotes(): HasMany
    {
        return $this->hasMany(StoreRiskNote::class)->latest('created_at');
    }

    /**
     * @return HasMany<StoreRiskAction, $this>
     */
    public function riskActions(): HasMany
    {
        return $this->hasMany(StoreRiskAction::class)->latest('created_at');
    }

    /**
     * @return HasMany<StoreMenu, $this>
     */
    public function menus(): HasMany
    {
        return $this->hasMany(StoreMenu::class, 'store_id');
    }

    /**
     * @return HasMany<StorePage, $this>
     */
    public function storePages(): HasMany
    {
        return $this->hasMany(StorePage::class, 'store_id');
    }

    /**
     * @return HasMany<StoreTheme, $this>
     */
    public function themes(): HasMany
    {
        return $this->hasMany(StoreTheme::class, 'store_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function heroProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'hero_product_id');
    }
}
