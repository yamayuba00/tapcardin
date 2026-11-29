<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\CardProduct;
use App\Models\LanyardWidth;
use App\Models\MerchProduct;
use App\Models\Plan;
use App\Services\Payment\PaymentService;
use App\Support\Billing\DigitalTiers;
use App\Support\Bio\BioBlocks;
use App\Support\Bio\BioTheme;
use App\Support\Design\CardGeometry;
use App\Support\Design\LanyardGeometry;
use App\Support\Design\LanyardPricing;
use App\Support\Design\Palette;
use App\Support\Design\TemplateLibrary;
use App\Support\Marketing\Landing;
use App\Support\Qr\SvgRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * GET {base}/api/showcase — data publik landing page: template kartu default (dirender dengan
 * komponen yang sama dengan Studio), preset bio link, contoh profil, dan paket. Tanpa data pengguna.
 */
class ShowcaseController extends Controller
{
    /** Contoh yang realistis untuk etalase (Variables::SAMPLE berisi label placeholder untuk Studio). */
    public const PERSONA = [
        'name' => 'Nama Anda', 'title' => 'Jabatan Anda', 'company' => 'Perusahaan Anda',
        'phone' => '+62 8xx-xxxx-xxxx', 'email' => 'email.id', 'website' => 'situs-anda.id',
    ];

    public function __invoke(): JsonResponse
    {
        // FAQ ikut di sini agar halaman & JSON-LD (FAQPage) memakai satu sumber yang sama
        return response()->json(['data' => self::data() + ['faq' => Landing::faq(self::data())]])->header('Cache-Control', 'public, max-age=600');
    }

    /** Data etalase (di-cache 1 jam) — dipakai API ini dan render server landing page (Landing). */
    public static function data(): array
    {
        return Cache::remember('showcase:v13', now()->addHour(), function () {
            $qr = SvgRenderer::payload(config('tapcard.resolver_url').'/c/XXXXXXXXXX?src=qr');

            return [
                'templates' => array_map(fn ($t) => $t + ['preview' => [
                    'landscape' => TemplateLibrary::make($t['key'], new CardGeometry('landscape')),
                    'portrait' => TemplateLibrary::make($t['key'], new CardGeometry('portrait')),
                ]], array_values(array_filter(TemplateLibrary::catalog(), fn ($t) => $t['key'] !== 'kosong'))),
                'variables' => self::PERSONA,
                'qr' => $qr,
                'bio' => BioTheme::catalog(),
                'editor' => self::editor(),
                'sample' => self::sampleProfile(),
                // paket kartu digital (personal): per 3 bulan / per tahun + teks kartu harga + tabel perbandingan
                'plans' => ($personal = Plan::where('is_public', true)->where('tenant_type', 'personal')->orderBy('sort')->get())
                    ->map(fn (Plan $p) => [
                        'key' => $p->key, 'name' => $p->name, 'price_quarterly' => (int) $p->price_quarterly, 'price_yearly' => (int) $p->price_yearly,
                        'yearly_saving' => PaymentService::yearlySaving($p), 'free' => $p->isFree(),
                        'cards' => $p->limits['cards_active'] ?? null, 'connections' => $p->limits['connections'] ?? null,
                        'analytics_days' => $p->limits['analytics_days'] ?? null,
                    ] + DigitalTiers::copy($p))->values()->all(),
                'comparison' => DigitalTiers::comparison($personal),
                // paket perusahaan: harga tetap per 6 bulan, dibedakan batas kartu aktif, uji coba gratis
                'company_plans' => Plan::where('is_public', true)->where('tenant_type', 'company')->orderBy('sort')->get()
                    ->map(fn (Plan $p) => [
                        'key' => $p->key, 'name' => $p->name, 'price_semiannual' => (int) $p->price_semiannual,
                        'trial_days' => $p->trial_days, 'members' => $p->limits['members'] ?? null,
                        'cards' => $p->limits['cards_active'] ?? null, 'analytics_days' => $p->limits['analytics_days'] ?? null,
                        'features' => array_keys(array_filter($p->features ?? [])),
                    ])->values()->all(),
                // kartu digital: tanpa kuota tap, 1 bio link di semua paket
                'digital_card' => ['bio_pages' => (int) config('tapcard.digital_card.bio_pages')],
                'physical_bio_pages' => BioBlocks::MAX_PAGES,
                'card_products' => CardProduct::where('is_active', true)->orderBy('sort')->get()
                    ->map(fn (CardProduct $c) => ['name' => $c->name, 'price' => $c->price, 'description' => $c->description, 'chip' => $c->chip_type?->value])->values()->all(),
                'lanyard_from' => LanyardWidth::where('is_active', true)->min('price_single'),
                'merch' => MerchProduct::where('is_active', true)->orderBy('sort')->get()
                    ->map(fn (MerchProduct $m) => ['name' => $m->name, 'coming_soon' => $m->status === 'coming_soon'])->values()->all(),
            ];
        });
    }

    /**
     * Data etalase editor: kartu potret dengan slot lanyard (pasangan lanyard), pola lanyard per lebar tali
     * (depan gelap, belakang terang) dan katalog harga dari tabel lanyard_widths / lanyard_hardware.
     */
    private static function editor(): array
    {
        $catalog = LanyardPricing::catalog();
        $brand = self::PERSONA['company'];
        $tiles = [];
        foreach ($catalog['widths'] as $w) {
            $g = new LanyardGeometry((float) $w['width_mm'], 150);
            $tiles[$w['width_mm']] = [
                'front' => $g->starterTile($brand, Palette::hex('onyx-950'), Palette::hex('champagne-300')),
                'back' => $g->starterTile($brand, Palette::hex('bone-50'), Palette::hex('onyx-950')),
            ];
        }

        return [
            'paired_card' => TemplateLibrary::make('onyx', new CardGeometry('portrait', true)),
            'lanyards' => $tiles,
            // selalu array JSON (bukan objek) — klien memakai .find/.map
            'widths' => collect($catalog['widths'])->values()->all(),
            'hardware' => collect($catalog['hardware'])->values()->all(),
        ];
    }

    /** Bentuk sama dengan PublicProfile (mode preview: tanpa URL aktif). */
    private static function sampleProfile(): array
    {
        $v = self::PERSONA;

        return [
            'token' => 'preview000',
            'display_name' => $v['name'],
            'title' => $v['title'],
            'company' => $v['company'],
            'bio' => 'Contoh bio singkat untuk kartu nama digital Anda.',
            'avatar_url' => null,
            'theme' => BioTheme::resolve(['preset' => 'onyx']),
            'locale' => 'id',
            'indexable' => false,
            'event' => null,
            'brand' => null,
            'quick' => ['whatsapp' => '#', 'phone' => '#', 'email' => '#'],
            'links' => [
                ['id' => 's1', 'type' => 'url', 'group' => 'business', 'icon' => 'Globe', 'action' => 'link', 'label' => 'Website', 'display' => 'situs-anda.id', 'url' => null, 'copy' => null, 'image' => null],
                ['id' => 's2', 'type' => 'instagram', 'group' => 'social', 'icon' => 'Instagram', 'action' => 'link', 'label' => 'Instagram', 'display' => '@namaanda', 'url' => null, 'copy' => null, 'image' => null],
                ['id' => 's3', 'type' => 'linkedin', 'group' => 'social', 'icon' => 'Linkedin', 'action' => 'link', 'label' => 'LinkedIn', 'display' => '@namaanda', 'url' => null, 'copy' => null, 'image' => null],
                ['id' => 's4', 'type' => 'booking', 'group' => 'business', 'icon' => 'CalendarCheck', 'action' => 'link', 'label' => 'Jadwalkan konsultasi', 'display' => 'calendly.com/namaanda', 'url' => null, 'copy' => null, 'image' => null],
                ['id' => 's5', 'type' => 'shopee', 'group' => 'store', 'icon' => 'ShoppingBag', 'action' => 'link', 'label' => 'Shopee', 'display' => '@tokoanda', 'url' => null, 'copy' => null, 'image' => null],
                ['id' => 's6', 'type' => 'bank', 'group' => 'payment', 'icon' => 'Landmark', 'action' => 'copy', 'label' => 'Rekening bank', 'display' => 'Nama bank · a.n. Nama Anda', 'url' => null, 'copy' => '0000000000', 'image' => null],
                ['id' => 's7', 'type' => 'address', 'group' => 'business', 'icon' => 'MapPin', 'action' => 'map', 'label' => 'Kantor', 'display' => 'Alamat kantor Anda', 'url' => null, 'copy' => null, 'image' => null],
            ],
            'vcard_url' => null,
            'exchange' => ['url' => null, 't' => null],
        ];
    }
}
