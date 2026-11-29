<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Support\Billing\DigitalTiers;
use Illuminate\Database\Seeder;

/**
 * PRD §11 — harga awal; semua angka bisa diubah dari panel pemilik.
 * Personal (kartu digital): Gratis, Basic, Bisnis, Pro, Pro+ per 3 bulan / per tahun (App\Support\Billing\DigitalTiers).
 * Personal Pro (bulanan) tidak dijual lagi — tetap ada untuk langganan lama, fiturnya = Pro, diperpanjang sebagai Pro.
 * Perusahaan: langganan workspace per 6 bulan, harga tetap, dibedakan batas kartu aktif; anggota tidak dibatasi.
 * Kartu fisik dibeli terpisah lewat pesanan.
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $none = [
            'subdomain' => false, 'teams' => false, 'custom_roles' => false, 'custom_stages' => false,
            'lead_fields' => false, 'auto_assign' => false, 'webhooks' => false, 'dynamic_qr' => false,
            'events_checkin' => false, 'custom_domain' => false, 'event_mode' => true, 'pipeline' => true, 'reminders' => true,
            'lead_summary' => true,
        ];
        $company = ['subdomain' => true, 'teams' => true, 'dynamic_qr' => true, 'events_checkin' => true];
        $business = [...$company, 'custom_roles' => true, 'custom_stages' => true, 'lead_fields' => true,
            'auto_assign' => true, 'webhooks' => true, 'custom_domain' => true];
        $companyLimits = fn (?int $cards, int $analytics, int $audit) => ['members' => null, 'cards_active' => $cards, 'profiles_per_user' => 3,
            'connections' => null, 'analytics_days' => $analytics, 'audit_days' => $audit];

        $sort = 0;
        foreach (DigitalTiers::definitions() as $key => [$name, $quarterly, $limits, $features]) {
            Plan::updateOrCreate(['key' => $key], [
                'tenant_type' => 'personal', 'name' => $name, 'price_monthly' => 0, 'price_quarterly' => $quarterly,
                'price_yearly' => DigitalTiers::yearly($quarterly), 'price_semiannual' => 0, 'per_seat' => false,
                'limits' => $limits, 'features' => $features, 'trial_days' => 0, 'is_public' => true, 'sort' => $sort++,
            ]);
        }
        // paket lama: fitur & batas mengikuti penerusnya (Pro), harga lama tetap untuk tagihan yang sudah terbit
        foreach (DigitalTiers::SUCCESSORS as $key => $to) {
            [, , $limits, $features] = DigitalTiers::definitions()[$to];
            Plan::updateOrCreate(['key' => $key], [
                'tenant_type' => 'personal', 'name' => 'Personal Pro', 'price_monthly' => 49000, 'price_quarterly' => 0,
                'price_yearly' => 490000, 'price_semiannual' => 0, 'per_seat' => false,
                'limits' => $limits, 'features' => $features, 'trial_days' => 0, 'is_public' => false, 'sort' => $sort++,
            ]);
        }

        // [key, nama, 6 bulan, batas, fitur]
        $plans = [
            ['starter', 'Starter', 1000000, $companyLimits(10, 365, 30), [...$none, ...$company]],
            ['growth', 'Growth', 4000000, $companyLimits(40, 730, 365), [...$none, ...$company]],
            ['business', 'Business', 10000000, $companyLimits(80, 730, 365), [...$none, ...$business]],
            ['enterprise', 'Enterprise', 0, $companyLimits(null, 730, 730), [...$none, ...$business]],
        ];

        foreach ($plans as [$key, $name, $semiannual, $limits, $features]) {
            Plan::updateOrCreate(['key' => $key], [
                'tenant_type' => 'company',
                'name' => $name,
                'price_monthly' => 0,
                'price_quarterly' => 0,
                'price_yearly' => 0,
                'price_semiannual' => $semiannual,
                'per_seat' => false,
                'limits' => $limits,
                'features' => $features,
                'trial_days' => 14,
                'is_public' => $key !== 'enterprise',
                'sort' => $sort++,
            ]);
        }
    }
}
