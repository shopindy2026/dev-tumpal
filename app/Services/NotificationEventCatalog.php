<?php

namespace App\Services;

use App\Models\NotificationOutbox;
use App\Models\NotificationTemplate;

class NotificationEventCatalog
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->events();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function events(): array
    {
        return [
            NotificationOutbox::EVENT_ORDER_CREATED => [
                'label' => 'Order created',
                'audience' => NotificationTemplate::AUDIENCE_CUSTOMER,
                'required_variables' => ['payment_link', 'expiry_time'],
            ],
            NotificationOutbox::EVENT_ORDER_PAID => [
                'label' => 'Order paid',
                'audience' => NotificationTemplate::AUDIENCE_CUSTOMER,
                'required_variables' => [],
            ],
            NotificationOutbox::EVENT_ORDER_SHIPPED => [
                'label' => 'Order shipped',
                'audience' => NotificationTemplate::AUDIENCE_CUSTOMER,
                'required_variables' => ['courier', 'tracking_number'],
            ],
            NotificationOutbox::EVENT_ORDER_EXPIRED => [
                'label' => 'Order expired',
                'audience' => NotificationTemplate::AUDIENCE_CUSTOMER,
                'required_variables' => [],
            ],
            NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED => [
                'label' => 'Merchant order created',
                'audience' => NotificationTemplate::AUDIENCE_MERCHANT,
                'required_variables' => [],
            ],
            NotificationOutbox::EVENT_MERCHANT_ORDER_PAID => [
                'label' => 'Merchant order paid',
                'audience' => NotificationTemplate::AUDIENCE_MERCHANT,
                'required_variables' => [],
            ],
            NotificationOutbox::EVENT_BILLING_INVOICE_CREATED => [
                'label' => 'Billing invoice created',
                'audience' => NotificationTemplate::AUDIENCE_BILLING,
                'required_variables' => ['invoice_number', 'due_date', 'amount', 'payment_link'],
            ],
            NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER => [
                'label' => 'Billing invoice reminder',
                'audience' => NotificationTemplate::AUDIENCE_BILLING,
                'required_variables' => ['invoice_number', 'due_date', 'amount', 'payment_link'],
            ],
            NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => [
                'label' => 'Domain pending review',
                'audience' => NotificationTemplate::AUDIENCE_MERCHANT,
                'required_variables' => ['domain_name', 'review_status'],
                'category' => 'merchant_domain',
                'channels' => [NotificationTemplate::CHANNEL_EMAIL],
                'materialize_platform_template' => false,
            ],
            NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => [
                'label' => 'Domain expiring soon',
                'audience' => NotificationTemplate::AUDIENCE_MERCHANT,
                'required_variables' => ['domain_name', 'expiry_date'],
                'category' => 'merchant_domain',
                'channels' => [NotificationTemplate::CHANNEL_EMAIL],
                'materialize_platform_template' => false,
            ],
            NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => [
                'label' => 'Domain renewal failed',
                'audience' => NotificationTemplate::AUDIENCE_MERCHANT,
                'required_variables' => ['domain_name', 'next_step'],
                'category' => 'merchant_domain',
                'channels' => [NotificationTemplate::CHANNEL_EMAIL],
                'materialize_platform_template' => false,
            ],
            NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => [
                'label' => 'Domain DNS drift detected',
                'audience' => NotificationTemplate::AUDIENCE_MERCHANT,
                'required_variables' => ['domain_name', 'drift_summary'],
                'category' => 'merchant_domain',
                'channels' => [NotificationTemplate::CHANNEL_EMAIL],
                'materialize_platform_template' => false,
            ],
            NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => [
                'label' => 'Identity fallback restored',
                'audience' => NotificationTemplate::AUDIENCE_MERCHANT,
                'required_variables' => ['domain_name', 'identity_domain'],
                'category' => 'merchant_domain',
                'channels' => [NotificationTemplate::CHANNEL_EMAIL],
                'materialize_platform_template' => false,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function channels(): array
    {
        return [
            NotificationTemplate::CHANNEL_WHATSAPP,
            NotificationTemplate::CHANNEL_EMAIL,
        ];
    }

    /**
     * @return list<string>
     */
    public function languages(): array
    {
        return [
            NotificationTemplate::LANGUAGE_ID,
            NotificationTemplate::LANGUAGE_EN,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public function variableGroups(): array
    {
        return [
            'Common order variables' => [
                'store_name',
                'customer_name',
                'order_number',
                'payment_link',
                'expiry_time',
                'order_status',
                'payment_status',
            ],
            'Shipping variables' => [
                'courier',
                'tracking_number',
            ],
            'Billing variables' => [
                'invoice_number',
                'billing_phase',
                'due_date',
                'amount',
                'payment_link',
            ],
            'Domain variables' => [
                'domain_name',
                'review_status',
                'expiry_date',
                'next_step',
                'drift_summary',
                'identity_domain',
            ],
        ];
    }

    public function event(string $eventKey): array
    {
        $event = $this->events()[$eventKey] ?? null;

        if ($event === null) {
            throw new \InvalidArgumentException('Unsupported notification event key: '.$eventKey);
        }

        return $event;
    }

    public function audienceFor(string $eventKey): string
    {
        return (string) $this->event($eventKey)['audience'];
    }

    public function labelFor(string $eventKey): string
    {
        return (string) $this->event($eventKey)['label'];
    }

    /**
     * @return list<string>
     */
    public function requiredVariablesFor(string $eventKey): array
    {
        return $this->event($eventKey)['required_variables'];
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultTemplate(string $eventKey, string $channel, string $language): array
    {
        $label = $this->labelFor($eventKey);
        $subject = $channel === NotificationTemplate::CHANNEL_EMAIL
            ? $this->defaultEmailSubject($eventKey, $language)
            : null;

        return [
            'event_key' => $eventKey,
            'event_label' => $label,
            'audience' => $this->audienceFor($eventKey),
            'channel' => $channel,
            'language' => $language,
            'subject' => $subject,
            'body' => $this->defaultBody($eventKey, $channel, $language),
            'is_active' => true,
        ];
    }

    public function languageLabel(string $language): string
    {
        return $language === NotificationTemplate::LANGUAGE_EN ? 'English' : 'Indonesian';
    }

    public function channelLabel(string $channel): string
    {
        return $channel === NotificationTemplate::CHANNEL_EMAIL ? 'Email' : 'WhatsApp';
    }

    public function audienceLabel(string $audience): string
    {
        return match ($audience) {
            NotificationTemplate::AUDIENCE_MERCHANT => 'Merchant',
            NotificationTemplate::AUDIENCE_BILLING => 'Billing',
            default => 'Customer',
        };
    }

    public function routeKey(string $eventKey, string $channel, string $language): string
    {
        return implode('--', [$eventKey, $channel, $language]);
    }

    /**
     * @return array{event_key:string,channel:string,language:string}
     */
    public function parseRouteKey(string $routeKey): array
    {
        $parts = explode('--', $routeKey);

        if (count($parts) !== 3) {
            throw new \InvalidArgumentException('Invalid notification template key.');
        }

        [$eventKey, $channel, $language] = $parts;

        $this->event($eventKey);

        if (! in_array($channel, $this->channels(), true) || ! in_array($language, $this->languages(), true)) {
            throw new \InvalidArgumentException('Invalid notification template key.');
        }

        return [
            'event_key' => $eventKey,
            'channel' => $channel,
            'language' => $language,
        ];
    }

    private function defaultEmailSubject(string $eventKey, string $language): string
    {
        return match ($language) {
            NotificationTemplate::LANGUAGE_EN => match ($eventKey) {
                NotificationOutbox::EVENT_ORDER_CREATED => 'Complete payment for order {{order_number}}',
                NotificationOutbox::EVENT_ORDER_PAID => 'Payment received for order {{order_number}}',
                NotificationOutbox::EVENT_ORDER_SHIPPED => 'Your order {{order_number}} has been shipped',
                NotificationOutbox::EVENT_ORDER_EXPIRED => 'Payment expired for order {{order_number}}',
                NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED => 'New order {{order_number}} received',
                NotificationOutbox::EVENT_MERCHANT_ORDER_PAID => 'Order {{order_number}} has been paid',
                NotificationOutbox::EVENT_BILLING_INVOICE_CREATED => 'New billing invoice {{invoice_number}} is ready',
                NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER => 'Billing reminder for invoice {{invoice_number}}',
                NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => 'Domain {{domain_name}} is pending review',
                NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => 'Domain {{domain_name}} is expiring soon',
                NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => 'Domain {{domain_name}} renewal needs attention',
                NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => 'Domain {{domain_name}} DNS needs attention',
                NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => 'Storefront reverted to {{identity_domain}}',
                default => 'Notification from {{store_name}}',
            },
            default => match ($eventKey) {
                NotificationOutbox::EVENT_ORDER_CREATED => 'Selesaikan pembayaran untuk pesanan {{order_number}}',
                NotificationOutbox::EVENT_ORDER_PAID => 'Pembayaran diterima untuk pesanan {{order_number}}',
                NotificationOutbox::EVENT_ORDER_SHIPPED => 'Pesanan {{order_number}} sudah dikirim',
                NotificationOutbox::EVENT_ORDER_EXPIRED => 'Pembayaran pesanan {{order_number}} sudah kedaluwarsa',
                NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED => 'Pesanan baru {{order_number}} masuk',
                NotificationOutbox::EVENT_MERCHANT_ORDER_PAID => 'Pesanan {{order_number}} sudah dibayar',
                NotificationOutbox::EVENT_BILLING_INVOICE_CREATED => 'Invoice billing baru {{invoice_number}} sudah tersedia',
                NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER => 'Pengingat billing untuk invoice {{invoice_number}}',
                NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => 'Domain {{domain_name}} sedang ditinjau',
                NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => 'Domain {{domain_name}} akan segera kedaluwarsa',
                NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => 'Perpanjangan domain {{domain_name}} perlu tindakan',
                NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => 'DNS domain {{domain_name}} perlu perhatian',
                NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => 'Storefront kembali ke {{identity_domain}}',
                default => 'Notifikasi dari {{store_name}}',
            },
        };
    }

    private function defaultBody(string $eventKey, string $channel, string $language): string
    {
        return match ($language) {
            NotificationTemplate::LANGUAGE_EN => $this->englishBody($eventKey, $channel),
            default => $this->indonesianBody($eventKey, $channel),
        };
    }

    private function indonesianBody(string $eventKey, string $channel): string
    {
        return match ($eventKey) {
            NotificationOutbox::EVENT_ORDER_CREATED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Halo {{customer_name}},\n\nPesanan {{order_number}} dari {{store_name}} sudah dibuat. Silakan selesaikan pembayaran melalui {{payment_link}} sebelum {{expiry_time}}.\n\nStatus pembayaran: {{payment_status}}"
                : 'Halo {{customer_name}}, pesanan {{order_number}} dari {{store_name}} sudah dibuat. Bayar melalui {{payment_link}} sebelum {{expiry_time}}.',
            NotificationOutbox::EVENT_ORDER_PAID => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Halo {{customer_name}},\n\nPembayaran untuk pesanan {{order_number}} sudah kami terima. Status pesanan saat ini: {{order_status}}."
                : 'Halo {{customer_name}}, pembayaran pesanan {{order_number}} sudah diterima. Status: {{order_status}}.',
            NotificationOutbox::EVENT_ORDER_SHIPPED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Halo {{customer_name}},\n\nPesanan {{order_number}} sudah dikirim lewat {{courier}}. Nomor resi: {{tracking_number}}."
                : 'Halo {{customer_name}}, pesanan {{order_number}} sudah dikirim via {{courier}}. Resi: {{tracking_number}}.',
            NotificationOutbox::EVENT_ORDER_EXPIRED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Halo {{customer_name}},\n\nPembayaran untuk pesanan {{order_number}} sudah kedaluwarsa pada {{expiry_time}}. Jika masih ingin melanjutkan, silakan buat pembayaran baru dari halaman status pesanan."
                : 'Halo {{customer_name}}, pembayaran pesanan {{order_number}} sudah kedaluwarsa pada {{expiry_time}}.',
            NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => "Halo {{store_name}},\n\nDomain {{domain_name}} masih menunggu tinjauan. Status saat ini: {{review_status}}.",
            NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => "Halo {{store_name}},\n\nDomain {{domain_name}} akan segera kedaluwarsa pada {{expiry_date}}.",
            NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => "Halo {{store_name}},\n\nPerpanjangan domain {{domain_name}} gagal diproses. Tindakan berikutnya: {{next_step}}.",
            NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => "Halo {{store_name}},\n\nKami mendeteksi perubahan DNS pada {{domain_name}}. Ringkasan: {{drift_summary}}.",
            NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => "Halo {{store_name}},\n\nCustom domain {{domain_name}} sedang bermasalah, jadi storefront kembali dilayani dari {{identity_domain}}.",
            NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Pesanan baru {{order_number}} masuk ke {{store_name}}.\n\nPelanggan: {{customer_name}}\nStatus pembayaran: {{payment_status}}"
                : 'Pesanan baru {{order_number}} masuk. Pelanggan: {{customer_name}}. Status pembayaran: {{payment_status}}.',
            NotificationOutbox::EVENT_MERCHANT_ORDER_PAID => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Pesanan {{order_number}} di {{store_name}} sudah dibayar.\n\nPelanggan: {{customer_name}}\nStatus pembayaran: {{payment_status}}"
                : 'Pesanan {{order_number}} sudah dibayar. Pelanggan: {{customer_name}}.',
            NotificationOutbox::EVENT_BILLING_INVOICE_CREATED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Invoice billing {{invoice_number}} sudah tersedia.\n\nFase billing: {{billing_phase}}\nJatuh tempo: {{due_date}}\nJumlah: {{amount}}\nBayar di: {{payment_link}}"
                : 'Invoice billing {{invoice_number}} tersedia. Jatuh tempo {{due_date}}. Jumlah {{amount}}. Bayar: {{payment_link}}.',
            NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Pengingat billing untuk invoice {{invoice_number}}.\n\nJatuh tempo: {{due_date}}\nJumlah: {{amount}}\nLink pembayaran: {{payment_link}}"
                : 'Pengingat billing {{invoice_number}}. Jatuh tempo {{due_date}}. Jumlah {{amount}}. Bayar: {{payment_link}}.',
            default => '{{store_name}}',
        };
    }

    private function englishBody(string $eventKey, string $channel): string
    {
        return match ($eventKey) {
            NotificationOutbox::EVENT_ORDER_CREATED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Hi {{customer_name}},\n\nYour order {{order_number}} from {{store_name}} has been created. Please complete payment through {{payment_link}} before {{expiry_time}}.\n\nPayment status: {{payment_status}}"
                : 'Hi {{customer_name}}, your order {{order_number}} from {{store_name}} has been created. Pay via {{payment_link}} before {{expiry_time}}.',
            NotificationOutbox::EVENT_ORDER_PAID => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Hi {{customer_name}},\n\nWe have received payment for order {{order_number}}. Current order status: {{order_status}}."
                : 'Hi {{customer_name}}, payment for order {{order_number}} has been received. Status: {{order_status}}.',
            NotificationOutbox::EVENT_ORDER_SHIPPED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Hi {{customer_name}},\n\nOrder {{order_number}} has been shipped with {{courier}}. Tracking number: {{tracking_number}}."
                : 'Hi {{customer_name}}, order {{order_number}} has been shipped with {{courier}}. Tracking: {{tracking_number}}.',
            NotificationOutbox::EVENT_ORDER_EXPIRED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Hi {{customer_name}},\n\nPayment for order {{order_number}} expired at {{expiry_time}}. If you still want to complete the purchase, please create a new payment from the order status page."
                : 'Hi {{customer_name}}, payment for order {{order_number}} expired at {{expiry_time}}.',
            NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => "Hello {{store_name}},\n\nDomain {{domain_name}} is still pending review. Current status: {{review_status}}.",
            NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => "Hello {{store_name}},\n\nDomain {{domain_name}} will expire on {{expiry_date}}.",
            NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => "Hello {{store_name}},\n\nThe renewal for {{domain_name}} could not be completed. Next step: {{next_step}}.",
            NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => "Hello {{store_name}},\n\nWe detected storefront DNS drift on {{domain_name}}. Summary: {{drift_summary}}.",
            NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => "Hello {{store_name}},\n\nYour custom domain {{domain_name}} is unhealthy, so storefront traffic has been restored to {{identity_domain}}.",
            NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "A new order {{order_number}} has been created for {{store_name}}.\n\nCustomer: {{customer_name}}\nPayment status: {{payment_status}}"
                : 'New order {{order_number}} created. Customer: {{customer_name}}. Payment status: {{payment_status}}.',
            NotificationOutbox::EVENT_MERCHANT_ORDER_PAID => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Order {{order_number}} for {{store_name}} has been paid.\n\nCustomer: {{customer_name}}\nPayment status: {{payment_status}}"
                : 'Order {{order_number}} has been paid. Customer: {{customer_name}}.',
            NotificationOutbox::EVENT_BILLING_INVOICE_CREATED => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Billing invoice {{invoice_number}} is ready.\n\nBilling phase: {{billing_phase}}\nDue date: {{due_date}}\nAmount: {{amount}}\nPay here: {{payment_link}}"
                : 'Billing invoice {{invoice_number}} is ready. Due {{due_date}}. Amount {{amount}}. Pay: {{payment_link}}.',
            NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER => $channel === NotificationTemplate::CHANNEL_EMAIL
                ? "Billing reminder for invoice {{invoice_number}}.\n\nDue date: {{due_date}}\nAmount: {{amount}}\nPayment link: {{payment_link}}"
                : 'Billing reminder {{invoice_number}}. Due {{due_date}}. Amount {{amount}}. Pay: {{payment_link}}.',
            default => '{{store_name}}',
        };
    }
}
