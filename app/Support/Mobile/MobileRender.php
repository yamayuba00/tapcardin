<?php

namespace App\Support\Mobile;

use App\Actions\Cards\ShareQr;
use App\Exceptions\ApiError;
use App\Models\Card;
use App\Support\CardPeriod;
use App\Support\Design\CardVisual;
use App\Support\Design\SideSvg;
use App\Support\Qr\PngRenderer;
use App\Support\Qr\SvgRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Gambar yang dirender SERVER untuk aplikasi native (aplikasi tidak butuh pustaka QR/renderer kartu): QR (SVG/PNG) dan sisi kartu (SVG).
 * Semua dilayani dengan ETag + `Cache-Control: private`; QR kartu yang berganti periode mendapat max-age sebatas `expires_at`.
 */
final class MobileRender
{
    /** SVG QR hitam di atas putih (warna eksplisit, bukan currentColor, agar tampil benar di renderer SVG mana pun). */
    public static function qrSvg(string $url): string
    {
        return str_replace('currentColor', '#000000', SvgRenderer::forUrl($url, '#ffffff'));
    }

    public static function qrPng(string $url, int $size): string
    {
        if (! PngRenderer::available()) {
            throw new ApiError('png_unavailable', 'Server belum bisa membuat PNG (ekstensi GD tidak aktif). Gunakan qr.svg.', 501);
        }

        return PngRenderer::render($url, $size);
    }

    /** SVG satu sisi kartu dari desain + bio kartu itu sendiri. @param 'front'|'back' $side */
    public static function cardSvg(Card $card, string $side, float $scale = SideSvg::SCALE_DEFAULT, bool $embedFonts = false): string
    {
        return self::sideSvg(CardVisual::for($card), $side, $scale, $card, $embedFonts);
    }

    /** Sama dengan cardSvg() untuk visual yang sudah dihitung (paket offline memakainya dua kali tanpa menghitung ulang). */
    public static function sideSvg(array $visual, string $side, float $scale, Card $card, bool $embedFonts = false): string
    {
        return SideSvg::render($visual[$side], $visual['qr'], $visual['kit'], $scale, 'Kartu TapCard '.$card->serial(), $embedFonts);
    }

    /** Kartu tak boleh menampilkan QR/tautan bila tidak aktif atau masa pakainya habis (sama dengan /c/{token}/qr.svg di web). */
    public static function shareable(Card $card): bool
    {
        return $card->status->value === 'active' && ! CardPeriod::expired($card->valid_until);
    }

    /** Detik sampai QR berganti periode (null bila permanen). */
    public static function secondsToRotation(Card $card): ?int
    {
        $code = ShareQr::current($card);

        return $code ? max(0, (int) floor(now()->diffInSeconds($code->expires_at, false))) : null;
    }

    /** Respons biner ber-ETag; `If-None-Match` cocok → 304. $maxAge detik. */
    public static function binary(Request $request, string $body, string $type, int $maxAge): Response
    {
        $res = response($body, 200, ['Content-Type' => $type, 'Cache-Control' => 'private, max-age='.max(0, $maxAge)]);
        $res->setEtag(substr(hash('xxh3', $body), 0, 16));
        $res->isNotModified($request);

        return $res;
    }
}
