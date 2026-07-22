<?php

namespace App\Services;

class RenderNotificationTemplateService
{
    /**
     * @param  array<string, string>  $variables
     */
    public function render(?string $content, array $variables): string
    {
        $content ??= '';
        $replacements = [];

        foreach ($variables as $key => $value) {
            $replacements['{{'.$key.'}}'] = $value;
            $replacements['{{ '.$key.' }}'] = $value;
        }

        return strtr($content, $replacements);
    }

    /**
     * @return array<string, string>
     */
    public function previewSampleVariables(): array
    {
        return [
            'store_name' => 'Toko Contoh',
            'customer_name' => 'Ayu',
            'order_number' => 'ORD-EXAMPLE123',
            'payment_link' => 'https://pay.shopindy.test/example',
            'expiry_time' => '31 Mar 2026 18:00 WIB',
            'order_status' => 'Open',
            'payment_status' => 'Awaiting Payment',
            'courier' => 'JNE',
            'tracking_number' => 'JNE123456789',
            'invoice_number' => 'SUBINV-EXAMPLE',
            'billing_phase' => 'Intro',
            'due_date' => '31 Mar 2026',
            'amount' => 'IDR 99,000',
        ];
    }
}
