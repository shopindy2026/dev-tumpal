<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformFeatureCard;
use App\Models\PlatformLogoItem;
use App\Models\PlatformTestimonial;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

class PlatformLandingLibraryService
{
    public function __construct(
        private readonly PlatformAuditService $auditService,
    ) {}

    public function ensureDefaults(): void
    {
        $this->replaceBootstrapPlaceholders();

        foreach ($this->defaultTestimonials() as $testimonial) {
            PlatformTestimonial::query()->firstOrCreate(['name' => $testimonial['name']], $testimonial);
        }

        foreach ($this->defaultLogos() as $logo) {
            PlatformLogoItem::query()->firstOrCreate(['name' => $logo['name']], $logo);
        }

        foreach ($this->defaultFeatures() as $feature) {
            PlatformFeatureCard::query()->firstOrCreate(['feature_key' => $feature['feature_key']], $feature);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(string $type, array $filters = []): LengthAwarePaginator
    {
        $this->ensureDefaults();

        return $this->queryFor($type)
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters, $type): void {
                $search = trim((string) $filters['search']);

                if ($type === 'testimonials') {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('role_or_company', 'like', '%'.$search.'%');

                    return;
                }

                if ($type === 'logos') {
                    $query->where('name', 'like', '%'.$search.'%');

                    return;
                }

                $query->where('feature_key', 'like', '%'.$search.'%')
                    ->orWhere('title_id', 'like', '%'.$search.'%')
                    ->orWhere('title_en', 'like', '%'.$search.'%');
            })
            ->orderBy('sort_order')
            ->paginate(20);
    }

    /**
     * @return array<string, mixed>
     */
    public function blank(string $type): array
    {
        return match ($type) {
            'testimonials' => [
                'id' => null,
                'name' => '',
                'role_or_company' => '',
                'quote_id' => '',
                'quote_en' => '',
                'image' => '',
                'brand_logo' => '',
                'link' => '',
                'is_active' => true,
                'sort_order' => (int) PlatformTestimonial::query()->max('sort_order') + 1,
            ],
            'logos' => [
                'id' => null,
                'name' => '',
                'logo_image' => '',
                'alt_text_id' => '',
                'alt_text_en' => '',
                'url' => '',
                'is_active' => true,
                'sort_order' => (int) PlatformLogoItem::query()->max('sort_order') + 1,
            ],
            default => [
                'id' => null,
                'feature_key' => '',
                'icon_or_image' => '',
                'title_id' => '',
                'title_en' => '',
                'body_id' => '',
                'body_en' => '',
                'cta_label_id' => '',
                'cta_label_en' => '',
                'cta_url' => '',
                'is_active' => true,
                'sort_order' => (int) PlatformFeatureCard::query()->max('sort_order') + 1,
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{changed:bool,item:Model}
     */
    public function save(string $type, array $payload, User $actor): array
    {
        $validated = Validator::make($payload, $this->rulesFor($type))->validate();
        $modelClass = $this->modelClassFor($type);
        /** @var Model $item */
        $item = isset($validated['id']) && $validated['id'] ? $modelClass::query()->findOrFail($validated['id']) : new $modelClass;
        $original = $item->exists ? Arr::only($item->toArray(), array_keys($validated)) : [];

        if ($original === $validated) {
            return ['changed' => false, 'item' => $item];
        }

        $item->fill($validated)->save();

        $this->auditService->logCmsMutation($actor, 'cms.library.updated', class_basename($item), (string) $item->getKey(), [
            'library_type' => $type,
            'event' => $original === [] ? 'created' : 'updated',
        ]);

        return ['changed' => true, 'item' => $item->fresh()];
    }

    public function move(string $type, int $id, string $direction, User $actor): bool
    {
        $modelClass = $this->modelClassFor($type);
        /** @var Model $item */
        $item = $modelClass::query()->findOrFail($id);
        $siblings = $modelClass::query()->orderBy('sort_order')->get()->values();
        $ordered = $siblings->pluck('id')->all();
        $current = array_search($id, $ordered, true);
        $swap = $direction === 'up' ? $current - 1 : $current + 1;

        if ($current === false || ! isset($ordered[$swap])) {
            return false;
        }

        [$ordered[$current], $ordered[$swap]] = [$ordered[$swap], $ordered[$current]];

        foreach (array_values($ordered) as $index => $orderedId) {
            $modelClass::query()->whereKey($orderedId)->update(['sort_order' => $index + 1]);
        }

        $this->auditService->logCmsMutation($actor, 'cms.library.updated', class_basename($item), (string) $id, [
            'library_type' => $type,
            'event' => 'reordered',
            'ordered_ids' => $ordered,
        ]);

        return true;
    }

    private function queryFor(string $type)
    {
        return $this->modelClassFor($type)::query();
    }

    /**
     * @return class-string<Model>
     */
    private function modelClassFor(string $type): string
    {
        return match ($type) {
            'testimonials' => PlatformTestimonial::class,
            'logos' => PlatformLogoItem::class,
            'features' => PlatformFeatureCard::class,
            default => abort(404),
        };
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rulesFor(string $type): array
    {
        return match ($type) {
            'testimonials' => [
                'id' => ['nullable', 'integer'],
                'name' => ['required', 'string', 'max:255'],
                'role_or_company' => ['required', 'string', 'max:255'],
                'quote_id' => ['required', 'string'],
                'quote_en' => ['required', 'string'],
                'image' => ['nullable', 'string', 'max:2048'],
                'brand_logo' => ['nullable', 'string', 'max:2048'],
                'link' => ['nullable', 'url'],
                'is_active' => ['required', 'boolean'],
                'sort_order' => ['required', 'integer', 'min:1'],
            ],
            'logos' => [
                'id' => ['nullable', 'integer'],
                'name' => ['required', 'string', 'max:255'],
                'logo_image' => ['nullable', 'string', 'max:2048'],
                'alt_text_id' => ['required', 'string', 'max:255'],
                'alt_text_en' => ['required', 'string', 'max:255'],
                'url' => ['nullable', 'url'],
                'is_active' => ['required', 'boolean'],
                'sort_order' => ['required', 'integer', 'min:1'],
            ],
            default => [
                'id' => ['nullable', 'integer'],
                'feature_key' => ['required', 'string', 'max:255'],
                'icon_or_image' => ['nullable', 'string', 'max:2048'],
                'title_id' => ['required', 'string', 'max:255'],
                'title_en' => ['required', 'string', 'max:255'],
                'body_id' => ['required', 'string'],
                'body_en' => ['required', 'string'],
                'cta_label_id' => ['nullable', 'string', 'max:255'],
                'cta_label_en' => ['nullable', 'string', 'max:255'],
                'cta_url' => ['nullable', 'url'],
                'is_active' => ['required', 'boolean'],
                'sort_order' => ['required', 'integer', 'min:1'],
            ],
        };
    }

    private function replaceBootstrapPlaceholders(): void
    {
        $placeholderTestimonial = PlatformTestimonial::query()
            ->where('name', 'Ayu Florist')
            ->where('quote_id', 'Tokoku membantu kami tampil lebih profesional.')
            ->first();

        if ($placeholderTestimonial !== null) {
            $placeholderTestimonial->forceFill($this->defaultTestimonials()[0])->save();
        }

        $placeholderLogo = PlatformLogoItem::query()
            ->where('name', 'Demo Partner')
            ->where('alt_text_id', 'Logo Demo Partner')
            ->first();

        if ($placeholderLogo !== null) {
            $placeholderLogo->forceFill($this->defaultLogos()[0])->save();
        }

        $placeholderFeature = PlatformFeatureCard::query()
            ->where('feature_key', 'checkout')
            ->where('title_id', 'Checkout lokal')
            ->first();

        if ($placeholderFeature !== null) {
            $checkoutFeature = collect($this->defaultFeatures())->firstWhere('feature_key', 'checkout');

            if ($checkoutFeature !== null) {
                $placeholderFeature->forceFill($checkoutFeature)->save();
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultLogos(): array
    {
        return collect([
            'Dapur Bunda',
            'Kopi Kenanga',
            'Batik Arini',
            'Hijab Salma',
            'Toko Pak Tani',
            'Sneaker ID',
        ])->map(fn (string $name, int $index): array => [
            'name' => $name,
            'logo_image' => '',
            'alt_text_id' => 'Logo '.$name,
            'alt_text_en' => $name.' logo',
            'url' => null,
            'is_active' => true,
            'sort_order' => $index + 1,
        ])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultFeatures(): array
    {
        return [
            [
                'feature_key' => 'themes',
                'icon_or_image' => '',
                'title_id' => 'Tema storefront siap pakai',
                'title_en' => 'Ready-to-use storefront themes',
                'body_id' => 'Pilih tema profesional yang bisa dikustomisasi tanpa coding. Toko online Anda live dalam hitungan menit.',
                'body_en' => 'Choose a professional theme you can customize without code. Your online store can go live in minutes.',
                'cta_label_id' => null,
                'cta_label_en' => null,
                'cta_url' => null,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'feature_key' => 'catalog',
                'icon_or_image' => '',
                'title_id' => 'Manajemen produk & stok',
                'title_en' => 'Product and stock management',
                'body_id' => 'Kelola ribuan produk, varian, dan stok multi-gudang dari satu dashboard yang rapi.',
                'body_en' => 'Manage thousands of products, variants, and multi-warehouse stock from one clean dashboard.',
                'cta_label_id' => null,
                'cta_label_en' => null,
                'cta_url' => null,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'feature_key' => 'checkout',
                'icon_or_image' => '',
                'title_id' => 'Checkout & pembayaran lokal',
                'title_en' => 'Local checkout and payments',
                'body_id' => 'QRIS, e-wallet, transfer bank, dan kartu kredit - semua metode favorit pelanggan Indonesia.',
                'body_en' => 'QRIS, e-wallet, bank transfer, and credit cards - all the payment methods Indonesian customers prefer.',
                'cta_label_id' => null,
                'cta_label_en' => null,
                'cta_url' => null,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'feature_key' => 'orders',
                'icon_or_image' => '',
                'title_id' => 'Manajemen pesanan',
                'title_en' => 'Order management',
                'body_id' => 'Pantau, proses, dan kirim pesanan dengan alur kerja yang dirancang untuk kecepatan UMKM.',
                'body_en' => 'Track, process, and ship orders with workflows designed for MSME speed.',
                'cta_label_id' => null,
                'cta_label_en' => null,
                'cta_url' => null,
                'is_active' => true,
                'sort_order' => 4,
            ],
            [
                'feature_key' => 'shipping',
                'icon_or_image' => '',
                'title_id' => 'Integrasi pengiriman',
                'title_en' => 'Shipping integrations',
                'body_id' => 'Terhubung langsung dengan JNE, J&T, SiCepat, AnterAja, dan kurir instan kota Anda.',
                'body_en' => 'Connect directly with JNE, J&T, SiCepat, AnterAja, and instant couriers in your city.',
                'cta_label_id' => null,
                'cta_label_en' => null,
                'cta_url' => null,
                'is_active' => true,
                'sort_order' => 5,
            ],
            [
                'feature_key' => 'customers',
                'icon_or_image' => '',
                'title_id' => 'Akun pelanggan & loyalitas',
                'title_en' => 'Customer accounts and loyalty',
                'body_id' => 'Bangun basis pelanggan setia dengan akun, riwayat pesanan, dan program loyalitas bawaan.',
                'body_en' => 'Build a loyal customer base with accounts, order history, and built-in loyalty programs.',
                'cta_label_id' => null,
                'cta_label_en' => null,
                'cta_url' => null,
                'is_active' => true,
                'sort_order' => 6,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultTestimonials(): array
    {
        return [
            [
                'name' => 'Rina Pertiwi',
                'role_or_company' => 'Dapur Bunda Rina - Bandung',
                'quote_id' => 'Sebelumnya saya jualan di marketplace dan WhatsApp. Setelah pakai Shopindy, omzet naik 3x karena pelanggan bisa checkout sendiri 24/7.',
                'quote_en' => 'Before Shopindy, I sold through marketplaces and WhatsApp. With Shopindy, revenue grew 3x because customers can check out by themselves 24/7.',
                'image' => null,
                'brand_logo' => null,
                'link' => null,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Budi Santoso',
                'role_or_company' => 'Kopi Kenanga - Yogyakarta',
                'quote_id' => 'Setup tokonya benar-benar 10 menit. Tema bagus, QRIS langsung jalan, dan tim support membantu saat saya bingung.',
                'quote_en' => 'Store setup really took 10 minutes. The theme looked good, QRIS worked right away, and support helped when I got confused.',
                'image' => null,
                'brand_logo' => null,
                'link' => null,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Salma Hadi',
                'role_or_company' => 'Hijab Salma - Surabaya',
                'quote_id' => 'Saya bisa fokus jualan, urusan stok dan ongkir sudah otomatis. Shopindy bikin bisnis kecil terasa profesional.',
                'quote_en' => 'I can focus on selling while stock and shipping are automated. Shopindy makes a small business feel professional.',
                'image' => null,
                'brand_logo' => null,
                'link' => null,
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];
    }
}
