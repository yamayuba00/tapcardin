<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Enums\CardStatus;
use App\Exceptions\ApiError;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Models\Card;
use App\Support\Design\SideSvg;
use App\Support\Mobile\MobileCards;
use App\Support\Mobile\MobileRender;
use App\Support\Mobile\SvgRasterizer;
use App\Support\Qr\PngRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Gambar yang dirender server (bearer wajib — aplikasi mengambilnya dengan header Authorization lalu menyimpan/menampilkannya):
 * QR kartu SVG/PNG, sisi kartu SVG (PNG kartu belum ada: butuh Imagick/rsvg di server), dan QR generik hanya untuk URL host TapCard sendiri.
 */
class RenderController extends WorkspaceController
{
    public function qrSvg(Request $request, string $id): Response
    {
        $card = $this->shareable($id);
        $url = $this->qrUrl($card);

        return MobileRender::binary($request, MobileRender::qrSvg($url), 'image/svg+xml; charset=utf-8', $this->maxAge($card, 86400));
    }

    public function qrPng(Request $request, string $id): Response
    {
        $size = $this->size($request);
        $card = $this->shareable($id);

        return MobileRender::binary($request, MobileRender::qrPng($this->qrUrl($card), $size), 'image/png', $this->maxAge($card, 86400));
    }

    /**
     * GET /cards/{id}/image?side=front|back&format=svg|png&scale=2..20&embed_fonts=0|1 (scale = px per mm, bawaan 10 → 856×540 px).
     * `embed_fonts=1`: font disisipkan di dalam SVG (berdiri sendiri, tampil persis tanpa jaringan; ukuran lebih besar).
     * PNG hanya bila server punya Imagick (SVG) atau rsvg-convert; selain itu 501 `png_unavailable` (pakai SVG).
     */
    public function image(Request $request, string $id): Response
    {
        $data = $request->validate([
            'side' => ['nullable', 'in:front,back'], 'format' => ['nullable', 'in:svg,png'], 'scale' => ['nullable', 'numeric', 'between:'.SideSvg::SCALE_MIN.','.SideSvg::SCALE_MAX],
            'embed_fonts' => ['nullable', 'boolean'],
        ]);
        $png = ($data['format'] ?? 'svg') === 'png';
        if ($png && ! SvgRasterizer::available()) {
            throw new ApiError('png_unavailable', 'Gambar kartu PNG belum didukung server (butuh Imagick dengan SVG atau rsvg-convert). Gunakan format=svg.', 501);
        }
        $card = MobileCards::find($this->user(), $id);
        $scale = (float) ($data['scale'] ?? SideSvg::SCALE_DEFAULT);
        $svg = MobileRender::cardSvg($card, $data['side'] ?? 'front', $scale, ! $png && $request->boolean('embed_fonts'));
        if (! $png) {
            return MobileRender::binary($request, $svg, 'image/svg+xml; charset=utf-8', $this->maxAge($card, 300, 300));
        }
        // lebar piksel = lebar kartu (mm) × skala
        $width = (int) round(85.6 * $scale);

        return MobileRender::binary($request, SvgRasterizer::png($svg, max(128, min(4096, $width))), 'image/png', $this->maxAge($card, 300, 300));
    }

    /** GET /qr.svg?data=URL — hanya URL di host TapCard sendiri (mencegah generator QR terbuka). */
    public function genericSvg(Request $request): Response
    {
        return MobileRender::binary($request, MobileRender::qrSvg($this->ownUrl($request)), 'image/svg+xml; charset=utf-8', 86400);
    }

    public function genericPng(Request $request): Response
    {
        $size = $this->size($request);

        return MobileRender::binary($request, MobileRender::qrPng($this->ownUrl($request), $size), 'image/png', 86400);
    }

    private function size(Request $request): int
    {
        $v = $request->validate(['size' => ['nullable', 'integer', 'between:'.PngRenderer::MIN.','.PngRenderer::MAX]]);

        return (int) ($v['size'] ?? PngRenderer::DEFAULT);
    }

    private function shareable(string $id): Card
    {
        $card = MobileCards::find($this->user(), $id);
        if ($card->status !== CardStatus::Active || ! MobileRender::shareable($card)) {
            throw new ApiError('card_not_active', 'Kartu ini tidak aktif, jadi QR-nya tidak ditampilkan.', 409);
        }

        return $card;
    }

    private function qrUrl(Card $card): string
    {
        return MobileCards::qr($card)['url'];
    }

    /** max-age: batas $cap detik, tetapi tidak melewati pergantian QR periode berikutnya. */
    private function maxAge(Card $card, int $default, ?int $cap = null): int
    {
        $left = MobileRender::secondsToRotation($card);

        return min($cap ?? $default, $left ?? PHP_INT_MAX);
    }

    private function ownUrl(Request $request): string
    {
        $data = $request->validate(['data' => ['required', 'string', 'max:300']]);
        $parts = parse_url($data['data']);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $base = strtolower((string) config('tapcard.base_domain'));
        $own = array_filter([
            parse_url((string) config('tapcard.resolver_url'), PHP_URL_HOST), parse_url((string) config('app.url'), PHP_URL_HOST),
        ]);
        $ok = in_array($parts['scheme'] ?? '', ['http', 'https'], true) && $host !== ''
            && (in_array($host, array_map('strtolower', $own), true) || $host === $base || str_ends_with($host, '.'.$base));
        if (! $ok) {
            throw new ApiError('qr_host_not_allowed', 'QR hanya bisa dibuat untuk tautan TapCard.', 422);
        }

        return $data['data'];
    }
}
