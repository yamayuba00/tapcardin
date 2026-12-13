<?php

namespace App\Support\Mobile;

use App\Actions\Cards\CardView;
use App\Models\Card;
use App\Models\ProfileField;
use App\Models\User;
use App\Support\Design\CardVisual;
use App\Support\Design\SideSvg;
use App\Support\VCard;
use App\Tenancy\TenantScope;
use Illuminate\Support\Carbon;

/**
 * Paket offline satu kartu: semua yang dibutuhkan HP untuk MENAMPILKAN & membagikan kartu tanpa sinyal — gambar depan/belakang (SVG
 * dari server), QR siap tampil (SVG), vCard 3.0, tautan + teks berbagi, no. seri. `version` = hash isi (berubah bila profil/desain/QR berubah);
 * `cache_until` = batas simpan bila QR berganti periode (kartu digital Free), null = boleh disimpan sampai `version` berubah.
 * Kartu yang tidak aktif / kedaluwarsa: `usable=false` dan qr/share/vcard null (aplikasi berhenti menampilkannya).
 */
final class MobileOffline
{
    /** Waktu perubahan terakhir yang murah dihitung (kartu, bio, field, desain, kode QR berjalan) — untuk filter `since` di bundel. */
    public static function updatedAt(Card $c): string
    {
        $times = [$c->updated_at, $c->profile?->updated_at, $c->design?->updated_at];
        if ($c->profile_id) {
            $times[] = ProfileField::withoutGlobalScope(TenantScope::class)->where('profile_id', $c->profile_id)->max('updated_at');
        }

        return collect($times)->filter()->map(fn ($t) => Carbon::parse($t))->max()?->toIso8601String() ?? now()->toIso8601String();
    }

    public static function pack(Card $c, User $user, bool $embedFonts = false): array
    {
        $usable = MobileRender::shareable($c);
        $visual = CardVisual::for($c);
        $view = CardView::fromCard($c);
        $qr = $usable ? MobileCards::qr($c) : null;

        $core = [
            'id' => $c->card_token,
            'kind' => $c->isDigital() ? 'digital' : 'physical',
            'label' => $c->label,
            'serial' => $c->serial(),
            'status' => $c->status->value,
            'usable' => $usable,
            'name' => $view->profile['display_name'] ?? $user->name,
            'visual' => ['orientation' => $visual['orientation'], 'front' => $visual['front'], 'back' => $visual['back']],
            'svg' => [
                'front' => MobileRender::sideSvg($visual, 'front', SideSvg::SCALE_DEFAULT, $c, $embedFonts),
                'back' => MobileRender::sideSvg($visual, 'back', SideSvg::SCALE_DEFAULT, $c, $embedFonts),
            ],
            // font yang dipakai kartu ini (unduh sekali dari `url`, cek sha256, daftarkan sebagai font aplikasi → SVG tampil persis offline)
            'fonts' => MobileFonts::forKeys(array_values(array_unique([
                ...SideSvg::usedFonts($visual['front'], $visual['qr'], $visual['kit']),
                ...SideSvg::usedFonts($visual['back'], $visual['qr'], $visual['kit']),
            ]))),
            'qr' => $qr ? ['url' => $qr['url'], 'svg' => MobileRender::qrSvg($qr['url']), 'rotates' => $qr['rotates'], 'expires_at' => $qr['expires_at']] : null,
            'vcard' => $usable && $view->profile ? VCard::fromView($view, withPhoto: false)->render() : null,
            'share' => $usable ? ['link' => MobileCards::link($c), 'text' => MobileCards::shareText($c, $user), 'vcard_url' => $c->resolverUrl().'/vcard'] : null,
            'valid_until' => $c->valid_until?->toIso8601String(),
        ];

        return ['version' => substr(hash('xxh3', json_encode($core)), 0, 16)] + $core + [
            'updated_at' => self::updatedAt($c),
            'cache_until' => $qr['expires_at'] ?? null,
        ];
    }
}
