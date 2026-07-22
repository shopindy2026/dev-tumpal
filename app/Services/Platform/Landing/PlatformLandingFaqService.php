<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformFaqItem;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

class PlatformLandingFaqService
{
    public function __construct(
        private readonly PlatformAuditService $auditService,
    ) {}

    public function ensureDefaults(): void
    {
        $defaultItems = $this->defaultFaqItems();
        $itemsCount = PlatformFaqItem::query()->count();

        if ($itemsCount === 0) {
            foreach ($defaultItems as $item) {
                PlatformFaqItem::query()->create($item);
            }

            return;
        }

        if ($itemsCount === 1) {
            $placeholder = PlatformFaqItem::query()
                ->where('question_id', 'Bagaimana cara memulai?')
                ->first();

            if ($placeholder) {
                $placeholder->forceFill($defaultItems[0])->save();

                foreach (array_slice($defaultItems, 1) as $item) {
                    PlatformFaqItem::query()->firstOrCreate(
                        ['question_id' => $item['question_id']],
                        $item,
                    );
                }
            }

            return;
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $this->ensureDefaults();

        return PlatformFaqItem::query()
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters): void {
                $search = trim((string) $filters['search']);
                $query->where(function ($nested) use ($search): void {
                    $nested->where('category', 'like', '%'.$search.'%')
                        ->orWhere('question_id', 'like', '%'.$search.'%')
                        ->orWhere('question_en', 'like', '%'.$search.'%');
                });
            })
            ->when(filled($filters['category'] ?? null), fn ($query) => $query->where('category', (string) $filters['category']))
            ->orderBy('sort_order')
            ->paginate(20);
    }

    /**
     * @return array<string, mixed>
     */
    public function blank(): array
    {
        return [
            'id' => null,
            'category' => 'general',
            'faq_group' => 'general',
            'question_id' => '',
            'question_en' => '',
            'answer_id' => '',
            'answer_en' => '',
            'sort_order' => (int) PlatformFaqItem::query()->max('sort_order') + 1,
            'is_visible' => true,
            'is_featured_home' => false,
            'is_featured_pricing' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{changed:bool,item:PlatformFaqItem}
     */
    public function save(array $payload, User $actor): array
    {
        $validated = Validator::make($payload, [
            'id' => ['nullable', 'integer'],
            'category' => ['required', 'string', 'max:255'],
            'faq_group' => ['nullable', 'string', 'max:255'],
            'question_id' => ['required', 'string'],
            'question_en' => ['required', 'string'],
            'answer_id' => ['required', 'string'],
            'answer_en' => ['required', 'string'],
            'sort_order' => ['required', 'integer', 'min:1'],
            'is_visible' => ['required', 'boolean'],
            'is_featured_home' => ['required', 'boolean'],
            'is_featured_pricing' => ['required', 'boolean'],
        ])->validate();

        $item = isset($validated['id']) && $validated['id']
            ? PlatformFaqItem::query()->findOrFail($validated['id'])
            : new PlatformFaqItem;

        $original = $item->exists ? Arr::only($item->toArray(), array_keys($validated)) : [];

        if ($original === $validated) {
            return ['changed' => false, 'item' => $item];
        }

        $item->fill($validated)->save();

        $this->auditService->logCmsMutation($actor, 'cms.faq.updated', 'PlatformFaqItem', (string) $item->id, [
            'event' => $original === [] ? 'created' : 'updated',
        ]);

        return ['changed' => true, 'item' => $item->fresh()];
    }

    public function delete(PlatformFaqItem $item, User $actor): bool
    {
        $itemId = $item->id;
        $details = Arr::only($item->toArray(), [
            'category',
            'faq_group',
            'question_id',
            'question_en',
        ]);

        $item->delete();

        $this->auditService->logCmsMutation($actor, 'cms.faq.deleted', 'PlatformFaqItem', (string) $itemId, [
            'event' => 'deleted',
            ...$details,
        ]);

        return true;
    }

    public function move(PlatformFaqItem $item, string $direction, User $actor): bool
    {
        $siblings = PlatformFaqItem::query()->orderBy('sort_order')->get()->values();
        $ordered = $siblings->pluck('id')->all();
        $current = array_search($item->id, $ordered, true);
        $swap = $direction === 'up' ? $current - 1 : $current + 1;

        if ($current === false || ! isset($ordered[$swap])) {
            return false;
        }

        [$ordered[$current], $ordered[$swap]] = [$ordered[$swap], $ordered[$current]];

        foreach (array_values($ordered) as $index => $id) {
            PlatformFaqItem::query()->whereKey($id)->update(['sort_order' => $index + 1]);
        }

        $this->auditService->logCmsMutation($actor, 'cms.faq.updated', 'PlatformFaqItem', (string) $item->id, [
            'event' => 'reordered',
            'ordered_ids' => $ordered,
        ]);

        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultFaqItems(): array
    {
        return [
            [
                'category' => 'Umum',
                'faq_group' => 'general',
                'question_id' => 'Apa itu Shopindy?',
                'question_en' => 'What is Shopindy?',
                'answer_id' => 'Shopindy adalah platform commerce all-in-one yang dibuat khusus untuk UMKM Indonesia. Anda bisa membuat toko online, mengelola produk, menerima pembayaran lokal, dan mengelola pesanan dari satu tempat.',
                'answer_en' => 'Shopindy is an all-in-one commerce platform built for Indonesian MSMEs. You can create an online store, manage products, accept local payments, and manage orders in one place.',
                'sort_order' => 1,
                'is_visible' => true,
                'is_featured_home' => true,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Umum',
                'faq_group' => 'general',
                'question_id' => 'Apakah saya butuh keahlian teknis untuk mulai?',
                'question_en' => 'Do I need technical skills to start?',
                'answer_id' => 'Tidak. Shopindy dirancang agar siapa pun bisa membuka toko dalam hitungan menit. Tidak perlu kode, tidak perlu hosting, semua sudah terurus.',
                'answer_en' => 'No. Shopindy is designed so anyone can open a store in minutes. No code, no hosting, everything is handled.',
                'sort_order' => 2,
                'is_visible' => true,
                'is_featured_home' => true,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Umum',
                'faq_group' => 'general',
                'question_id' => 'Berapa lama proses setup toko?',
                'question_en' => 'How long does store setup take?',
                'answer_id' => 'Rata-rata merchant kami live dalam 5-15 menit setelah daftar. Tim onboarding kami siap membantu jika Anda butuh panduan tambahan.',
                'answer_en' => 'Most merchants go live within 5-15 minutes after signing up. Our onboarding team can help if you need extra guidance.',
                'sort_order' => 3,
                'is_visible' => true,
                'is_featured_home' => true,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Pembayaran',
                'faq_group' => 'payments',
                'question_id' => 'Metode pembayaran apa saja yang didukung?',
                'question_en' => 'Which payment methods are supported?',
                'answer_id' => 'QRIS, transfer bank (semua bank besar), e-wallet (GoPay, OVO, DANA, ShopeePay), kartu kredit/debit, dan virtual account.',
                'answer_en' => 'QRIS, bank transfers from major banks, e-wallets like GoPay, OVO, DANA, ShopeePay, credit/debit cards, and virtual accounts.',
                'sort_order' => 4,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => true,
            ],
            [
                'category' => 'Pembayaran',
                'faq_group' => 'payments',
                'question_id' => 'Berapa biaya transaksi yang dikenakan?',
                'question_en' => 'What transaction fees are charged?',
                'answer_id' => 'Biaya transaksi mengikuti tarif standar payment gateway lokal, biasanya 0.7% untuk QRIS dan 2.9% untuk kartu kredit. Tidak ada biaya tambahan dari Shopindy.',
                'answer_en' => 'Transaction fees follow local payment gateway rates, usually 0.7% for QRIS and 2.9% for credit cards. Shopindy does not add extra fees.',
                'sort_order' => 5,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => true,
            ],
            [
                'category' => 'Pembayaran',
                'faq_group' => 'payments',
                'question_id' => 'Kapan dana masuk ke rekening saya?',
                'question_en' => 'When are funds settled to my account?',
                'answer_id' => 'Dana akan otomatis di-settle ke rekening Anda sesuai jadwal payment gateway, umumnya H+1 hingga H+2 hari kerja.',
                'answer_en' => 'Funds are settled automatically to your account based on the payment gateway schedule, usually within one to two business days.',
                'sort_order' => 6,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Pengiriman',
                'faq_group' => 'shipping',
                'question_id' => 'Apakah Shopindy terintegrasi dengan kurir?',
                'question_en' => 'Does Shopindy integrate with couriers?',
                'answer_id' => 'Ya. Kami terintegrasi langsung dengan JNE, J&T, SiCepat, AnterAja, Pos Indonesia, dan kurir instan seperti GoSend dan GrabExpress.',
                'answer_en' => 'Yes. We integrate directly with JNE, J&T, SiCepat, AnterAja, Pos Indonesia, and instant couriers such as GoSend and GrabExpress.',
                'sort_order' => 7,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Pengiriman',
                'faq_group' => 'shipping',
                'question_id' => 'Bagaimana sistem ongkir dihitung?',
                'question_en' => 'How is shipping calculated?',
                'answer_id' => 'Ongkir dihitung otomatis berdasarkan asal toko, tujuan pelanggan, dan berat produk - sama persis dengan tarif kurir resmi.',
                'answer_en' => 'Shipping is calculated automatically from the store origin, customer destination, and product weight, using official courier rates.',
                'sort_order' => 8,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Pengiriman',
                'faq_group' => 'shipping',
                'question_id' => 'Bisa pakai jasa kurir sendiri?',
                'question_en' => 'Can I use my own courier?',
                'answer_id' => 'Bisa. Anda bebas menambahkan opsi pengiriman manual atau ojek lokal langganan Anda di pengaturan.',
                'answer_en' => 'Yes. You can add manual shipping options or your preferred local courier in settings.',
                'sort_order' => 9,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Tema & Toko',
                'faq_group' => 'themes',
                'question_id' => 'Apakah saya bisa custom tampilan toko?',
                'question_en' => 'Can I customize my store design?',
                'answer_id' => 'Ya. Pilih dari koleksi tema kami, lalu sesuaikan warna, logo, banner, dan layout tanpa coding. Untuk kustomisasi lanjutan, tema mendukung CSS custom.',
                'answer_en' => 'Yes. Choose from our theme collection, then customize colors, logo, banners, and layout without code. For advanced customization, themes support custom CSS.',
                'sort_order' => 10,
                'is_visible' => true,
                'is_featured_home' => true,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Tema & Toko',
                'faq_group' => 'themes',
                'question_id' => 'Bisa pakai domain sendiri?',
                'question_en' => 'Can I use my own domain?',
                'answer_id' => 'Bisa. Anda dapat menghubungkan domain pribadi (.com, .id, dsb.) di paket Intro dan Standard.',
                'answer_en' => 'Yes. You can connect a custom domain such as .com or .id on the Intro and Standard plans.',
                'sort_order' => 11,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => true,
            ],
            [
                'category' => 'Tema & Toko',
                'faq_group' => 'themes',
                'question_id' => 'Apakah toko saya mobile-friendly?',
                'question_en' => 'Will my store be mobile-friendly?',
                'answer_id' => 'Semua tema Shopindy responsif dan dioptimalkan untuk pelanggan mobile-first di Indonesia.',
                'answer_en' => 'All Shopindy themes are responsive and optimized for mobile-first customers in Indonesia.',
                'sort_order' => 12,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Akun & Billing',
                'faq_group' => 'billing',
                'question_id' => 'Bagaimana cara membayar langganan?',
                'question_en' => 'How do I pay for my subscription?',
                'answer_id' => 'Anda bisa membayar via transfer bank, kartu kredit, e-wallet, atau virtual account. Untuk paket prepay, tersedia diskon hingga 25%.',
                'answer_en' => 'You can pay by bank transfer, credit card, e-wallet, or virtual account. Prepay plans include discounts up to 25%.',
                'sort_order' => 13,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => true,
            ],
            [
                'category' => 'Akun & Billing',
                'faq_group' => 'billing',
                'question_id' => 'Bisakah saya batalkan kapan saja?',
                'question_en' => 'Can I cancel anytime?',
                'answer_id' => 'Tentu. Tidak ada kontrak jangka panjang. Anda bisa berhenti berlangganan kapan saja dari halaman billing.',
                'answer_en' => 'Yes. There are no long-term contracts. You can stop your subscription anytime from the billing page.',
                'sort_order' => 14,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => true,
            ],
            [
                'category' => 'Akun & Billing',
                'faq_group' => 'billing',
                'question_id' => 'Apakah ada refund?',
                'question_en' => 'Are refunds available?',
                'answer_id' => 'Untuk pembayaran prepay, kami menyediakan refund pro-rata sesuai sisa periode langganan.',
                'answer_en' => 'For prepaid billing, we provide pro-rated refunds based on the remaining subscription period.',
                'sort_order' => 15,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => true,
            ],
            [
                'category' => 'Integrasi',
                'faq_group' => 'integrations',
                'question_id' => 'Apakah Shopindy bisa terhubung ke marketplace?',
                'question_en' => 'Can Shopindy connect to marketplaces?',
                'answer_id' => 'Ya. Tersedia integrasi sinkron stok dan pesanan dengan Tokopedia, Shopee, TikTok Shop, dan Lazada.',
                'answer_en' => 'Yes. Stock and order sync integrations are available for Tokopedia, Shopee, TikTok Shop, and Lazada.',
                'sort_order' => 16,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Integrasi',
                'faq_group' => 'integrations',
                'question_id' => 'Apakah ada API untuk developer?',
                'question_en' => 'Is there an API for developers?',
                'answer_id' => 'Tersedia REST API publik di paket Standard untuk integrasi kustom dengan ERP, CRM, atau sistem internal Anda.',
                'answer_en' => 'A public REST API is available on the Standard plan for custom integrations with your ERP, CRM, or internal systems.',
                'sort_order' => 17,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => false,
            ],
            [
                'category' => 'Integrasi',
                'faq_group' => 'integrations',
                'question_id' => 'Bisakah terhubung dengan WhatsApp?',
                'question_en' => 'Can it connect with WhatsApp?',
                'answer_id' => 'Ya. Notifikasi pesanan via WhatsApp dan tombol chat WhatsApp di toko tersedia secara native.',
                'answer_en' => 'Yes. Order notifications via WhatsApp and WhatsApp chat buttons on the storefront are available natively.',
                'sort_order' => 18,
                'is_visible' => true,
                'is_featured_home' => false,
                'is_featured_pricing' => false,
            ],
        ];
    }
}
