<?php

namespace App\Support\Billing;

use App\Models\Plan;
use Illuminate\Support\Collection;

/**
 * Paket kartu digital untuk workspace personal: Gratis + Basic, Bisnis, Pro, Pro+ (dibayar per 3 bulan atau per tahun;
 * tahunan = 4× harga 3 bulan − Rp30.000). Satu sumber untuk seeder, migrasi, halaman paket (app & landing), dan
 * petunjuk "Buka di paket …". Batas & fitur tersimpan di `plans.limits` / `plans.features` (bisa diubah dari panel);
 * isi di sini adalah nilai awal + teks pemasaran.
 *
 * Untuk semua paket digital: 1 bio link (tapcard.digital_card.bio_pages), label "Dibuat dengan TapCard" selalu tampil,
 * tanpa kuota tap, dan 1 profil per akun (`profiles_per_user` = 1; setiap kartu tetap punya bio sendiri, lihat
 * ProvisionCardProfile). Webhook & integrasi bukan bagian paket digital (webhook hanya di workspace perusahaan).
 * Fitur Pro+ (PRO_PLUS) dikunci lewat PlanGate (`plans.features`).
 */
final class DigitalTiers
{
    public const FREE = 'personal_free';

    public const RECOMMENDED = 'digital_pro';

    /** Paket lama yang tidak dijual lagi → paket penerus saat perpanjangan (harga baru). */
    public const SUCCESSORS = ['personal_pro' => 'digital_pro'];

    /** Siklus paket lama → siklus paket penerus (bulanan tidak ada lagi → 3 bulan). */
    public const SUCCESSOR_CYCLES = ['monthly' => 'quarterly', 'yearly' => 'yearly', 'quarterly' => 'quarterly'];

    /** Potongan tahunan dibanding 4× harga 3 bulan. */
    public const YEARLY_DISCOUNT = 30000;

    /**
     * Fitur khusus Pro+: domain sendiri untuk bio link, analitik lanjutan (klik per blok, sumber, UTM, kota, perangkat,
     * CSV), Meta Pixel/GA4 + SEO pratinjau tautan, balasan otomatis formulir, dan jadwal tampil blok.
     */
    public const PRO_PLUS = ['bio_domain', 'advanced_analytics', 'pixel_seo', 'form_autoreply', 'block_schedule'];

    public const BLOCKS_FREE = ['save_contact', 'contacts', 'button', 'text', 'video', 'divider'];

    public const BLOCKS_BASIC = [...self::BLOCKS_FREE, 'heading', 'image', 'gallery', 'grid', 'social', 'form'];

    public const BLOCKS_BISNIS = [...self::BLOCKS_BASIC, 'product', 'faq', 'testimonial', 'map', 'countdown', 'pricing', 'hours'];

    /**
     * [key => [nama, harga 3 bulan, limits, features, untuk siapa, poin singkat]].
     *
     * @return array<string, array{0:string,1:int,2:array,3:array,4:?string,5:list<string>}>
     */
    public static function definitions(): array
    {
        $none = [
            'subdomain' => false, 'teams' => false, 'custom_roles' => false, 'custom_stages' => false,
            'lead_fields' => false, 'auto_assign' => false, 'webhooks' => false, 'dynamic_qr' => false,
            'events_checkin' => false, 'custom_domain' => false, 'event_mode' => true, 'pipeline' => true,
            'reminders' => false, 'lead_summary' => true, 'custom_handle' => false, 'priority_support' => false,
            ...array_fill_keys(self::PRO_PLUS, false),
        ];
        $base = ['members' => 1, 'cards_active' => 1, 'profiles_per_user' => 1, 'audit_days' => 0];
        $pro = ['reminders' => true, 'custom_handle' => true, 'dynamic_qr' => true];

        return [
            self::FREE => ['Gratis', 0,
                $base + ['connections' => 100, 'analytics_days' => 30, 'qr_rotation_days' => 7,
                    'bio_blocks' => self::BLOCKS_FREE, 'bio_forms' => 0, 'bio_form_export' => false, 'bio_theme_custom' => false,
                    'bio_theme_presets' => false, 'bio_upgrade_label' => 'Basic'],
                $none, null,
                ['Kartu digital & 1 bio link', 'Blok dasar: tombol, teks, kontak, video', '100 koneksi', 'Analitik 30 hari']],
            'digital_basic' => ['Basic', 59000,
                $base + ['connections' => null, 'analytics_days' => 30,
                    'bio_blocks' => self::BLOCKS_BASIC, 'bio_forms' => 1, 'bio_form_export' => false, 'bio_theme_custom' => false,
                    'bio_theme_presets' => true, 'bio_upgrade_label' => 'Bisnis'],
                $none, 'Tampil profesional',
                ['Blok gambar, galeri & media sosial', 'Pilihan tema siap pakai', '1 formulir', 'Koneksi tanpa batas']],
            'digital_bisnis' => ['Bisnis', 99000,
                $base + ['connections' => null, 'analytics_days' => 90,
                    'bio_blocks' => self::BLOCKS_BISNIS, 'bio_forms' => 3, 'bio_form_export' => true, 'bio_theme_custom' => false,
                    'bio_theme_presets' => true, 'bio_upgrade_label' => 'Pro'],
                $none, 'Jualan & promosi',
                ['Blok produk, FAQ, testimoni, peta & hitung mundur', '3 formulir + unduh jawaban (CSV)', 'Analitik 90 hari']],
            'digital_pro' => ['Pro', 159000,
                $base + ['connections' => null, 'analytics_days' => 365,
                    'bio_blocks' => null, 'bio_forms' => null, 'bio_form_export' => true, 'bio_theme_custom' => true,
                    'bio_theme_presets' => true, 'bio_upgrade_label' => 'Pro+'],
                [...$none, ...$pro], 'Kejar prospek',
                ['Semua blok & formulir tanpa batas', 'Follow-up, pengingat & Ringkasan lead', 'Warna & font bebas, @nama sendiri', 'Analitik 365 hari']],
            'digital_proplus' => ['Pro+', 199000,
                $base + ['connections' => null, 'analytics_days' => 365,
                    'bio_blocks' => null, 'bio_forms' => null, 'bio_form_export' => true, 'bio_theme_custom' => true,
                    'bio_theme_presets' => true, 'bio_upgrade_label' => 'Pro+'],
                [...$none, ...$pro, 'priority_support' => true, ...array_fill_keys(self::PRO_PLUS, true)], 'Merek & data sendiri',
                ['Semua fitur Pro + dukungan prioritas', 'Domain sendiri, mis. kartu.namaanda.com', 'Analitik lanjutan: klik per tombol, sumber & UTM',
                    'Meta Pixel, Google Analytics & SEO tautan', 'Balasan otomatis formulir & jadwal tampil blok']],
        ];
    }

    public static function yearly(int $quarterly): int
    {
        return $quarterly > 0 ? max(0, $quarterly * 4 - self::YEARLY_DISCOUNT) : 0;
    }

    public static function isDigital(?Plan $plan): bool
    {
        return $plan !== null && isset(self::definitions()[$plan->key]);
    }

    /** Paket penerus untuk perpanjangan paket lama yang sudah tidak dijual (null = perpanjang paket yang sama). */
    public static function successor(?Plan $plan): ?Plan
    {
        $key = $plan ? (self::SUCCESSORS[$plan->key] ?? null) : null;

        return $key ? Plan::where('key', $key)->first() : null;
    }

    /** Teks pemasaran per paket untuk kartu harga: untuk siapa + 3–4 poin. */
    public static function copy(Plan $plan): array
    {
        $d = self::definitions()[$plan->key] ?? null;

        return ['tagline' => $d[4] ?? null, 'bullets' => $d[5] ?? [], 'recommended' => $plan->key === self::RECOMMENDED];
    }

    /**
     * Baris tabel perbandingan lengkap: [label, nilai per paket] — nilai true/false/teks. Dibaca dari batas paket
     * yang tersimpan (bukan dari definitions), jadi ikut perubahan dari panel.
     *
     * @param  iterable<Plan>  $plans
     * @return list<array{group:string,label:string,values:array<string,bool|string>}>
     */
    public static function comparison(iterable $plans): array
    {
        $num = fn ($n) => number_format((int) $n, 0, ',', '.');
        $blocks = fn (array $types) => fn (Plan $p) => ($p->limits['bio_blocks'] ?? null) === null
            || ! array_diff($types, (array) $p->limits['bio_blocks']);
        $feature = fn (string $f) => fn (Plan $p) => (bool) ($p->features[$f] ?? false);
        $rows = [
            ['Bio link', 'Kartu digital & 1 bio link', fn () => true],
            ['Bio link', 'Tombol, teks, kontak, video, pembatas', $blocks(['button', 'text', 'contacts', 'video'])],
            ['Bio link', 'Gambar, galeri, grid, media sosial, judul', $blocks(['image', 'gallery', 'grid', 'social', 'heading'])],
            ['Bio link', 'Produk, FAQ, testimoni, peta, hitung mundur, daftar harga, jam buka', $blocks(['product', 'faq', 'testimonial', 'map', 'countdown', 'pricing', 'hours'])],
            ['Bio link', 'Tema siap pakai', fn (Plan $p) => ($p->limits['bio_theme_presets'] ?? true) !== false],
            ['Bio link', 'Warna & font bebas', fn (Plan $p) => ($p->limits['bio_theme_custom'] ?? true) !== false],
            ['Bio link', 'Jadwal tampil blok (mulai & berakhir)', $feature('block_schedule')],
            ['Bio link', 'Domain sendiri (kartu.namaanda.com)', $feature('bio_domain')],
            ['Bio link', 'Meta Pixel, Google Analytics 4 & SEO tautan', $feature('pixel_seo')],
            ['Bio link', 'Label "Dibuat dengan TapCard"', fn () => 'Selalu tampil'],
            ['Formulir', 'Formulir di bio link', fn (Plan $p) => match (true) {
                ! array_key_exists('bio_forms', $p->limits ?? []) || $p->limits['bio_forms'] === null => 'Tanpa batas',
                (int) $p->limits['bio_forms'] === 0 => false,
                default => $num($p->limits['bio_forms']),
            }],
            ['Formulir', 'Unduh jawaban (CSV)', fn (Plan $p) => ($p->limits['bio_form_export'] ?? true) !== false],
            ['Formulir', 'Balasan otomatis ke pengisi', $feature('form_autoreply')],
            ['Koneksi & lead', 'Koneksi tersimpan', fn (Plan $p) => ($p->limits['connections'] ?? null) === null ? 'Tanpa batas' : $num($p->limits['connections'])],
            ['Koneksi & lead', 'Follow-up & pengingat', fn (Plan $p) => (bool) ($p->features['reminders'] ?? false)],
            ['Koneksi & lead', 'Ringkasan lead', fn (Plan $p) => (bool) ($p->features['lead_summary'] ?? false)],
            ['Koneksi & lead', 'Analitik lanjutan: klik per tombol, sumber, UTM, kota, perangkat', $feature('advanced_analytics')],
            ['Koneksi & lead', 'Riwayat analitik', fn (Plan $p) => ($p->limits['analytics_days'] ?? null) === null ? 'Tanpa batas' : $num($p->limits['analytics_days']).' hari'],
            ['Akun', 'QR aman (dinamis) sekali pakai', fn (Plan $p) => (bool) ($p->features['dynamic_qr'] ?? false)],
            ['Akun', 'Tautan @nama sendiri', fn (Plan $p) => (bool) ($p->features['custom_handle'] ?? false)],
            ['Akun', 'Dukungan prioritas', fn (Plan $p) => (bool) ($p->features['priority_support'] ?? false)],
            ['Akun', 'Tap kartu digital', fn () => 'Tanpa batas'],
        ];
        $plans = collect($plans);

        return array_map(fn ($r) => ['group' => $r[0], 'label' => $r[1],
            'values' => $plans->mapWithKeys(fn (Plan $p) => [$p->key => $r[2]($p)])->all()], $rows);
    }

    /** Paket digital publik, urut dari termurah (dipakai untuk mencari paket termurah yang membuka fitur). */
    public static function forSale(): Collection
    {
        return Plan::where('tenant_type', 'personal')->where('is_public', true)->orderBy('sort')->orderBy('price_quarterly')->get();
    }

    /**
     * Paket termurah yang membuka sesuatu: $test(plan) true. Null bila tidak ada.
     *
     * @return array{key:string,name:string}|null
     */
    public static function cheapest(callable $test, ?Collection $plans = null): ?array
    {
        $p = ($plans ?? self::forSale())->first(fn (Plan $p) => $test($p));

        return $p ? ['key' => $p->key, 'name' => $p->name] : null;
    }

    /** Paket termurah dengan fitur `features.$feature` aktif. */
    public static function unlockFeature(string $feature, ?Collection $plans = null): ?array
    {
        return self::cheapest(fn (Plan $p) => (bool) ($p->features[$feature] ?? false), $plans);
    }
}
