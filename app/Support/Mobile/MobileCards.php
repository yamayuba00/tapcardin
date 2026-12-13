<?php

namespace App\Support\Mobile;

use App\Actions\Cards\CardView;
use App\Actions\Cards\ShareQr;
use App\Models\Card;
use App\Models\Tap;
use App\Models\User;
use App\Support\CardPeriod;
use App\Support\Design\CardVisual;
use App\Support\Qr\SvgRenderer;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/** Bentuk JSON kartu untuk API aplikasi native (/api/mobile/v1): ringkas untuk daftar, lengkap untuk detail. */
final class MobileCards
{
    private const API = '/api/mobile/v1';

    /** Kartu yang dipegang pengguna di workspace aktif (scope tenant berlaku): digital & fisik, bukan stok/batal. */
    public static function mine(User $user): Builder
    {
        return Card::query()->where('holder_user_id', $user->id)->whereIn('status', ['active', 'paused', 'lost'])
            ->with(['profile', 'design'])
            ->orderByRaw("form = 'digital' desc")->orderByRaw("status = 'active' desc")->orderByDesc('activated_at')->orderByDesc('id');
    }

    public static function find(User $user, string $id): Card
    {
        return self::mine($user)->where('card_token', $id)->firstOrFail();
    }

    public static function link(Card $c): string
    {
        return $c->resolverUrl().'?src=link';
    }

    public static function summary(Card $c): array
    {
        $p = $c->profile;

        return [
            'id' => $c->card_token,
            'kind' => $c->isDigital() ? 'digital' : 'physical',
            'label' => $c->label,
            'serial' => $c->serial(),
            'status' => $c->status->value,
            'tap_url' => $c->resolverUrl(),
            'share_url' => self::link($c),
            'thumbnail' => [
                'name' => $p?->display_name, 'title' => $p?->title, 'company' => $p?->company,
                'avatar_url' => $p?->avatar_path ? Storage::disk('public')->url($p->avatar_path) : null,
                'design' => $c->design?->public_id, 'template' => $c->design?->template_key,
                'orientation' => $c->design?->orientation ?? 'landscape',
            ],
            'valid_until' => $c->valid_until?->toIso8601String(),
            'updated_at' => max($c->updated_at, $p?->updated_at ?? $c->updated_at)?->toIso8601String(),
        ];
    }

    public static function detail(Card $c): array
    {
        $view = CardView::fromCard($c); // data segar (bukan cache 300 dtk): pemilik langsung melihat suntingannya
        $visual = CardVisual::for($c);

        return self::summary($c) + [
            'profile' => $view->profile ? [
                'display_name' => $view->profile['display_name'], 'title' => $view->profile['title'],
                'company' => $view->profile['company'], 'bio' => $view->profile['bio'],
                'avatar_url' => $view->profile['avatar_path'] ? Storage::disk('public')->url($view->profile['avatar_path']) : null,
                'fields' => array_map(fn ($f) => ['id' => $f['id'], 'type' => $f['type'], 'label' => $f['label'], 'value' => $f['value'], 'is_primary' => $f['is_primary']], $view->fields),
            ] : null,
            'visual' => ['orientation' => $visual['orientation'], 'design' => $visual['design'], 'front' => $visual['front'], 'back' => $visual['back']],
            'qr' => self::qr($c),
            'nfc' => self::nfc($c),
            'render' => self::render($c),
            'validity' => self::validity($c),
            'stats' => self::stats($c),
            'links' => ['share' => self::link($c), 'vcard' => $c->resolverUrl().'/vcard'],
        ];
    }

    /** QR kartu: kartu digital paket Free berganti tiap periode (`rotates`, `expires_at`); selainnya permanen. */
    public static function qr(Card $c): array
    {
        $code = ShareQr::current($c);
        $url = $code ? config('tapcard.resolver_url').'/s/'.$code->code : $c->qrUrl();

        return [
            'url' => $url,
            'payload' => SvgRenderer::payload($url),
            'rotates' => $code !== null,
            'rotation_days' => ShareQr::rotationDays($c),
            'expires_at' => $code?->expires_at->toIso8601String(),
        ];
    }

    /**
     * Isi NFC. Kartu fisik: URL berkunci chip hanya diberikan bila `tapcard.mobile.nfc_write` aktif (mode `write`);
     * kalau tidak, `read_only` tanpa URL. Kartu digital: `emulate` memakai tautan kartu biasa.
     */
    public static function nfc(Card $c): array
    {
        if ($c->isDigital()) {
            return ['mode' => 'emulate', 'url' => $c->resolverUrl()];
        }

        // URL berkunci chip TIDAK ikut di sini: hanya dilepas lewat POST /cards/{id}/nfc/write-session (dibatasi, diaudit)
        return config('tapcard.mobile.nfc_write') && $c->status->value === 'active'
            ? ['mode' => 'write', 'url' => null, 'write_session_url' => url(self::API."/cards/{$c->card_token}/nfc/write-session")]
            : ['mode' => 'read_only', 'url' => null];
    }

    /** URL gambar yang dirender server (butuh header Authorization bearer): QR (SVG/PNG) dan sisi kartu. */
    public static function render(Card $c): array
    {
        return [
            'qr_svg' => url(self::API."/cards/{$c->card_token}/qr.svg"),
            'qr_png' => url(self::API."/cards/{$c->card_token}/qr.png"),
            'image_front' => url(self::API."/cards/{$c->card_token}/image").'?side=front',
            'image_back' => url(self::API."/cards/{$c->card_token}/image").'?side=back',
        ];
    }

    public static function shareText(Card $c, User $user): string
    {
        $name = $c->profile?->display_name ?: $user->name;

        return "Halo, ini kartu nama digital $name: ".self::link($c);
    }

    public static function validity(Card $c): ?array
    {
        if (! $c->valid_until) {
            return null;
        }

        return [
            'valid_until' => $c->valid_until->toIso8601String(),
            'grace_until' => $c->valid_until->copy()->addDays(CardPeriod::graceDays())->toIso8601String(),
            'state' => CardPeriod::expired($c->valid_until) ? 'expired' : ($c->valid_until->isPast() ? 'grace' : 'active'),
        ];
    }

    public static function stats(Card $c): array
    {
        $r = Tap::where('card_id', $c->id)->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('count(*) as taps_30, count(*) filter (where created_at >= ?) as taps_7, count(distinct visitor_hash) as visitors_30', [now()->subDays(7)])->first();

        return ['taps_7' => (int) ($r->taps_7 ?? 0), 'taps_30' => (int) ($r->taps_30 ?? 0), 'visitors_30' => (int) ($r->visitors_30 ?? 0)];
    }
}
