<?php

namespace App\Support\Design;

use App\Support\Mobile\MobileFonts;
use App\Support\Qr\SvgRenderer;
use Illuminate\Support\Facades\Storage;

/**
 * Render satu sisi kartu (JSON desain dari CardVisual) menjadi SVG mandiri di server — padanan PHP dari
 * resources/js/components/studio/CardSide (mode tanpa editor), supaya aplikasi native tidak butuh renderer kartu sendiri.
 * Satuan viewBox = mm, ukuran potong (tanpa bleed). Gambar ditanam sebagai data URI (SVG berdiri sendiri, juga untuk offline);
 * font non-dasar dirujuk lewat @font-face ke /fonts (butuh jaringan; bila tidak termuat, font sistem dipakai).
 */
final class SideSvg
{
    /** Piksel per mm default & batasnya (856×540 px untuk kartu 85,6×54 mm pada skala 10). */
    public const SCALE_DEFAULT = 10.0;

    public const SCALE_MIN = 2.0;

    public const SCALE_MAX = 20.0;

    private const MAX_EMBED_BYTES = 1_500_000;

    private int $clipSeq = 0;

    private string $defs = '';

    /** @var array<string, true> */
    private array $fonts = [];

    /** Sisipkan berkas font sebagai data URI (SVG berdiri sendiri, tampil persis tanpa jaringan; ukuran lebih besar). */
    private bool $embed = false;

    private function __construct(private readonly array $side, private readonly ?array $qr, private readonly ?array $kit) {}

    /** @param array{modules:int,path:string,logo:?array}|null $qr  */
    public static function render(array $side, ?array $qr = null, ?array $kit = null, float $scale = self::SCALE_DEFAULT, string $label = 'Kartu TapCard', bool $embedFonts = false): string
    {
        $svg = new self($side, $qr, $kit);
        $svg->embed = $embedFonts;

        return $svg->build(max(self::SCALE_MIN, min(self::SCALE_MAX, $scale)), $label);
    }

    /** Kunci "Keluarga|berat" semua font yang dipakai sisi ini (untuk manifest font paket offline). @return list<string> */
    public static function usedFonts(array $side, ?array $qr = null, ?array $kit = null): array
    {
        $svg = new self($side, $qr, $kit);
        $svg->build(self::SCALE_DEFAULT, '');

        return array_keys($svg->fonts);
    }

    private function build(float $scale, string $label): string
    {
        $w = (float) $this->side['size']['w'];
        $h = (float) $this->side['size']['h'];
        $bg = $this->color($this->side['background']['value'] ?? null, 'transparent');
        $body = sprintf('<rect width="%s" height="%s" fill="%s"/>', $this->n($w), $this->n($h), $bg);
        $bgImg = ($this->side['background']['type'] ?? null) === 'image' ? $this->side['background'] : null;
        if ($bgImg && ($href = $this->href($bgImg['asset'] ?? null, $bgImg['url'] ?? null))) {
            $par = ($bgImg['fit'] ?? 'cover') === 'contain' ? 'xMidYMid meet' : 'xMidYMid slice';
            $body .= sprintf('<image href="%s" width="%s" height="%s" preserveAspectRatio="%s"/>', $this->e($href), $this->n($w), $this->n($h), $par);
        }
        foreach ($this->side['layers'] ?? [] as $l) {
            if (! empty($l['hidden'])) {
                continue;
            }
            $g = $this->layer($l);
            if ($g === '') {
                continue;
            }
            $op = ($l['type'] ?? '') !== 'rings' && isset($l['opacity']) ? sprintf(' opacity="%s"', $this->n((float) $l['opacity'])) : '';
            $rot = ! empty($l['rotate']) ? sprintf(' transform="rotate(%s %s %s)"', $this->n((float) $l['rotate']), ...array_map($this->n(...), $this->center($l))) : '';
            $body .= "<g$rot$op>$g</g>";
        }
        $style = $this->fontFaces();

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 %1$s %2$s" width="%3$s" height="%4$s" role="img" aria-label="%5$s">%6$s<defs>%7$s<clipPath id="tc-trim"><rect width="%1$s" height="%2$s"/></clipPath></defs><g clip-path="url(#tc-trim)">%8$s</g></svg>',
            $this->n($w), $this->n($h), (int) round($w * $scale), (int) round($h * $scale), $this->e($label), $style, $this->defs, $body,
        );
    }

    private function layer(array $l): string
    {
        return match ($l['type'] ?? '') {
            'text' => $this->text($l),
            'rect' => sprintf('<rect x="%s" y="%s" width="%s" height="%s" rx="%s" fill="%s"%s/>', $this->n($l['x']), $this->n($l['y']), $this->n($l['w']), $this->n($l['h']), $this->n($l['rx'] ?? 0), $this->color($l['fill'] ?? null), $this->stroke($l)),
            'ellipse' => sprintf('<ellipse cx="%s" cy="%s" rx="%s" ry="%s" fill="%s"%s/>', $this->n($l['x'] + $l['w'] / 2), $this->n($l['y'] + $l['h'] / 2), $this->n($l['w'] / 2), $this->n($l['h'] / 2), $this->color($l['fill'] ?? null), $this->stroke($l)),
            'polygon' => sprintf('<polygon points="%s" fill="%s"%s stroke-linejoin="round"/>', self::polygonPoints($l), $this->color($l['fill'] ?? null), $this->stroke($l)),
            'line' => sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s"%s/>', $this->n($l['x1']), $this->n($l['y1']), $this->n($l['x2']), $this->n($l['y2']), $this->stroke($l, $l['color'] ?? null, $l['width'] ?? 0.3, 'round')),
            'circle' => sprintf('<circle cx="%s" cy="%s" r="%s" fill="none"%s/>', $this->n($l['cx']), $this->n($l['cy']), $this->n($l['r']), $this->stroke($l)),
            'rings' => $this->rings($l),
            'icon' => $this->glyph('nfc', (float) $l['x'], (float) $l['y'], (float) $l['size'], $this->color($l['color'] ?? null), 1.6),
            'glyph' => $this->glyph((string) ($l['name'] ?? 'star'), (float) $l['x'], (float) $l['y'], (float) $l['size'], $this->color($l['color'] ?? null), (float) ($l['strokeWidth'] ?? 2)),
            'image' => $this->image($l),
            'qr' => $this->qr($l),
            'shortcode' => $this->shortcode($l),
            'brand' => $this->brand($l),
            default => '',
        };
    }

    // ── teks ──

    private function text(array $l): string
    {
        $this->fonts[($l['font'] ?? 'IBM Plex Sans').'|'.(int) ($l['weight'] ?? 400)] = true;
        $attrs = sprintf(
            ' fill="%s" font-family="%s" font-weight="%d"%s',
            $this->color($l['color'] ?? null), $this->e($this->fontStack($l['font'] ?? null)), (int) ($l['weight'] ?? 400), ! empty($l['italic']) ? ' font-style="italic"' : '',
        ).($l['outline'] ?? null ? sprintf(' stroke="%s" stroke-width="%s" paint-order="stroke" stroke-linejoin="round"', $this->color($l['outline']), $this->n($l['outlineWidth'] ?? 0.2)) : '');

        if (TextLayout::isCurved($l)) {
            $id = 'tc-cp'.(++$this->clipSeq);
            $this->defs .= sprintf('<path id="%s" d="%s" fill="none"/>', $id, self::curvePath($l));
            $size = $this->fontMm($l);
            $text = $this->e(implode(' ', $this->lines($l)));

            return sprintf('<text%s font-size="%s" text-anchor="middle" letter-spacing="%s"><textPath href="#%s" xlink:href="#%s" startOffset="50%%">%s</textPath></text>', $attrs, $this->n($size), $this->n(($l['tracking'] ?? 0) * $size), $id, $id, $text);
        }

        [$x, $y] = $this->anchor($l);
        $size = $this->fontMm($l);
        $anchor = ['center' => 'middle', 'right' => 'end'][$l['align'] ?? ''] ?? 'start';
        $spans = '';
        foreach ($this->lines($l) as $i => $line) {
            $spans .= sprintf('<tspan x="%s"%s>%s</tspan>', $this->n($x), $i === 0 ? '' : sprintf(' dy="%s"', $this->n($size * ($l['lineHeight'] ?? 1.25))), $this->e($line === '' ? ' ' : $line));
        }
        $fit = TextLayout::isBox($l) ? null : $this->autoFit($l);
        $len = $fit ? $this->maxLineLength($l, $size, $fit) : '';

        return sprintf('<text x="%s" y="%s"%s font-size="%s" text-anchor="%s" letter-spacing="%s"%s>%s</text>', $this->n($x), $this->n($y), $attrs, $this->n($size), $anchor, $this->n(($l['tracking'] ?? 0) * $size), $len, $spans);
    }

    /** Lebar maksimum teks ber-data (fitWidth, atau sisa ruang sampai zona aman): dirapatkan bila perkiraan lebar melebihinya. */
    private function autoFit(array $l): ?float
    {
        if (! empty($l['fitWidth'])) {
            return (float) $l['fitWidth'];
        }
        $text = (string) ($l['text'] ?? '');
        if (! empty($l['allowBleed']) || ! empty($l['rotate']) || str_contains($text, "\n")) {
            return null;
        }
        $safe = (float) ($this->side['zones']['safe'] ?? CardGeometry::SAFE);
        $left = $l['x'] - $safe;
        $right = $this->side['size']['w'] - $safe - $l['x'];
        $w = match ($l['align'] ?? 'left') {
            'center' => 2 * min($left, $right), 'right' => $left, default => $right,
        };

        return $w > 5 ? round($w, 2) : null;
    }

    private function maxLineLength(array $l, float $sizeMm, float $max): string
    {
        $w = TextLayout::width($l, (string) ($l['text'] ?? ''), $sizeMm);

        return $w > $max ? sprintf(' textLength="%s" lengthAdjust="spacingAndGlyphs"', $this->n($max)) : '';
    }

    private function fontMm(array $l): float
    {
        return DesignValidator::textSize($l) * TextLayout::PT_MM;
    }

    /** @return list<string> */
    private function lines(array $l): array
    {
        if (TextLayout::isBox($l)) {
            return TextLayout::fitBox($l)['lines'];
        }
        $t = (string) ($l['text'] ?? '');

        return explode("\n", ! empty($l['uppercase']) ? mb_strtoupper($t) : $t);
    }

    /** Titik jangkar & garis dasar baris pertama: kotak teks dihitung dari perataan, teks biasa = (x, y). @return array{0:float,1:float} */
    private function anchor(array $l): array
    {
        if (! TextLayout::isBox($l)) {
            return [(float) $l['x'], (float) $l['y']];
        }
        $fit = TextLayout::fitBox($l);
        $h = $fit['size'] * TextLayout::PT_MM;
        $height = $h + $h * ($l['lineHeight'] ?? 1.25) * (count($fit['lines']) - 1);
        $top = match ($l['valign'] ?? null) {
            'middle' => $l['y'] + ($l['h'] - $height) / 2, 'bottom' => $l['y'] + $l['h'] - $height, default => $l['y'],
        };
        $x = match ($l['align'] ?? 'left') {
            'center' => $l['x'] + $l['w'] / 2, 'right' => $l['x'] + $l['w'], default => $l['x'],
        };

        return [round($x, 3), round($top + $h * 0.8, 3)];
    }

    /** Jalur lingkaran penuh untuk textPath (sama dengan curvePath di design.js). */
    private static function curvePath(array $l): string
    {
        $r = (float) $l['curveR'];
        $up = ($l['curve'] ?? 'up') !== 'down';
        $c = ['x' => (float) $l['x'], 'y' => $up ? $l['y'] + $r : $l['y'] - $r];
        $rot = function (array $p) use ($c, $l) {
            $deg = (float) ($l['curveAngle'] ?? 0);
            if (! $deg) {
                return $p;
            }
            $a = deg2rad($deg);

            return ['x' => $c['x'] + ($p['x'] - $c['x']) * cos($a) - ($p['y'] - $c['y']) * sin($a), 'y' => $c['y'] + ($p['x'] - $c['x']) * sin($a) + ($p['y'] - $c['y']) * cos($a)];
        };
        $p0 = $rot(['x' => $c['x'], 'y' => $up ? $c['y'] + $r : $c['y'] - $r]);
        $p1 = $rot(['x' => $c['x'], 'y' => $up ? $c['y'] - $r : $c['y'] + $r]);
        $f = fn (float $n) => rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
        $sweep = $up ? 1 : 0;

        return sprintf('M%s %sA%s %s 0 1 %d %s %sA%s %s 0 1 %d %s %s', $f($p0['x']), $f($p0['y']), $f($r), $f($r), $sweep, $f($p1['x']), $f($p1['y']), $f($r), $f($r), $sweep, $f($p0['x']), $f($p0['y']));
    }

    // ── bentuk ──

    private function stroke(array $l, mixed $color = null, mixed $width = null, ?string $cap = null): string
    {
        $color ??= $l['stroke'] ?? null;
        $width ??= $l['strokeWidth'] ?? null;
        if (! $color) {
            return '';
        }
        $w = (float) ($width ?? 0.3);
        $style = $l['strokeStyle'] ?? (! empty($l['dash']) ? 'dashed' : null);
        $dash = '';
        $linecap = $cap;
        if ($style === 'dotted') {
            $dash = sprintf(' stroke-dasharray="0.01 %s"', $this->n($w * 2));
            $linecap = 'round';
        } elseif ($style === 'dashed') {
            $len = (float) ($l['dashLen'] ?? $w * 3);
            $dash = sprintf(' stroke-dasharray="%s %s"', $this->n($len), $this->n($len * 0.6));
        }

        return sprintf(' stroke="%s" stroke-width="%s"%s%s', $this->color($color), $this->n($w), $dash, $linecap ? " stroke-linecap=\"$linecap\"" : '');
    }

    private function rings(array $l): string
    {
        $n = max(1, (int) floor(($l['to'] - $l['from']) / $l['step']) + 1);
        $out = '';
        for ($i = 0; $i < $n; $i++) {
            $o = ($l['opacity'] ?? 0.3) * (1 - $i / ($n + 1));
            $out .= sprintf('<circle cx="%s" cy="%s" r="%s" fill="none" stroke="%s" stroke-width="0.25" stroke-opacity="%s"/>', $this->n($l['cx']), $this->n($l['cy']), $this->n($l['from'] + $i * $l['step']), $this->color($l['color'] ?? null), $this->n($o));
        }

        return $out;
    }

    public static function polygonPoints(array $l): string
    {
        $n = max(3, min(12, (int) round($l['sides'] ?? 6)));
        $cx = $l['x'] + $l['w'] / 2;
        $cy = $l['y'] + $l['h'] / 2;
        $star = ! empty($l['star']);
        $count = $star ? $n * 2 : $n;
        $pts = [];
        for ($i = 0; $i < $count; $i++) {
            $a = -M_PI / 2 + ($i * 2 * M_PI) / $count;
            $k = $star && $i % 2 ? ($l['inner'] ?? 0.5) : 1;
            $pts[] = round($cx + cos($a) * $l['w'] * $k / 2, 3).','.round($cy + sin($a) * $l['h'] * $k / 2, 3);
        }

        return implode(' ', $pts);
    }

    /** Ikon lucide 24×24 yang diskalakan ke kotak `size` mm di (x, y). */
    private function glyph(string $name, float $x, float $y, float $size, string $color, float $stroke): string
    {
        $shapes = GlyphPaths::SHAPES[$name] ?? GlyphPaths::SHAPES['star'] ?? [];
        $inner = '';
        foreach ($shapes as [$tag, $attrs]) {
            $a = '';
            foreach ($attrs as $k => $v) {
                $a .= sprintf(' %s="%s"', $k, $this->e($v));
            }
            $inner .= "<$tag$a/>";
        }

        return sprintf('<svg x="%s" y="%s" width="%3$s" height="%3$s" viewBox="0 0 24 24" fill="none" stroke="%4$s" stroke-width="%5$s" stroke-linecap="round" stroke-linejoin="round">%6$s</svg>', $this->n($x), $this->n($y), $this->n($size), $color, $this->n($stroke), $inner);
    }

    // ── gambar, QR, sistem ──

    private function image(array $l): string
    {
        $ref = ($l['asset'] ?? '') === 'kit:logo' ? ($this->kit['logo'] ?? null) : ['asset' => $l['asset'] ?? null, 'url' => $l['url'] ?? null];
        $href = $ref ? $this->href($ref['asset'] ?? null, $ref['url'] ?? null) : null;
        if (! $href) {
            return '';
        }
        $z = max(1.0, (float) ($l['cropZoom'] ?? 1));
        $w = $l['w'] * $z;
        $h = $l['h'] * $z;
        $x = $l['x'] - (($w - $l['w']) * (($l['cropX'] ?? 0) + 1)) / 2;
        $y = $l['y'] - (($h - $l['h']) * (($l['cropY'] ?? 0) + 1)) / 2;
        $flip = '';
        if (! empty($l['flipX']) || ! empty($l['flipY'])) {
            $flip = sprintf(' transform="translate(%s %s) scale(%d %d) translate(%s %s)"', $this->n($l['x'] + $l['w'] / 2), $this->n($l['y'] + $l['h'] / 2), ! empty($l['flipX']) ? -1 : 1, ! empty($l['flipY']) ? -1 : 1, $this->n(-($l['x'] + $l['w'] / 2)), $this->n(-($l['y'] + $l['h'] / 2)));
        }
        $img = sprintf('<image href="%s" x="%s" y="%s" width="%s" height="%s"%s preserveAspectRatio="%s"/>', $this->e($href), $this->n($x), $this->n($y), $this->n($w), $this->n($h), $flip, ($l['fit'] ?? 'contain') === 'cover' ? 'xMidYMid slice' : 'xMidYMid meet');
        $mask = $l['mask'] ?? null;
        if (! $mask && $z <= 1) {
            return $img;
        }
        $id = 'tc-m'.(++$this->clipSeq);
        $shape = match (true) {
            $mask === 'circle' => sprintf('<ellipse cx="%s" cy="%s" rx="%s" ry="%s"/>', $this->n($l['x'] + $l['w'] / 2), $this->n($l['y'] + $l['h'] / 2), $this->n($l['w'] / 2), $this->n($l['h'] / 2)),
            in_array($mask, ['star', 'polygon', 'hexagon'], true) => sprintf('<polygon points="%s"/>', self::polygonPoints(['x' => $l['x'], 'y' => $l['y'], 'w' => $l['w'], 'h' => $l['h']] + match ($mask) {
                'star' => ['sides' => 5, 'star' => true, 'inner' => 0.5], 'polygon' => ['sides' => $l['maskSides'] ?? 6], default => ['sides' => 6],
            })),
            default => sprintf('<rect x="%s" y="%s" width="%s" height="%s" rx="%s"/>', $this->n($l['x']), $this->n($l['y']), $this->n($l['w']), $this->n($l['h']), $mask === 'rounded' ? $this->n($l['radius'] ?? 2) : '0'),
        };
        $this->defs .= sprintf('<clipPath id="%s">%s</clipPath>', $id, $shape);

        return sprintf('<g clip-path="url(#%s)">%s</g>', $id, $img);
    }

    private function qr(array $l): string
    {
        $out = sprintf('<rect x="%s" y="%s" width="%3$s" height="%3$s" rx="%4$s" fill="%5$s"/>', $this->n($l['x']), $this->n($l['y']), $this->n($l['size']), $this->n($l['rx'] ?? 0), $this->color($l['bg'] ?? null, '#ffffff'));
        if (! $this->qr) {
            return $out;
        }
        $m = $this->qr['modules'];
        $fg = $this->color($l['fg'] ?? null, '#000000');
        $inner = sprintf('<path d="%s" fill="%s"/>', $this->qr['path'], $fg);
        if ($logo = $this->qr['logo'] ?? null) {
            $inner .= sprintf(
                '<svg x="%d" y="%d" width="%3$d" height="%3$d" viewBox="0 0 24 24" shape-rendering="geometricPrecision"><rect width="24" height="24" rx="5" fill="%4$s"/><path d="%5$s" fill="none" stroke="%6$s" stroke-width="1.6" stroke-linecap="round"/></svg>',
                $logo['x'] + 1, $logo['y'] + 1, $logo['size'] - 2, $fg, SvgRenderer::MARK, $this->color($l['bg'] ?? null, '#ffffff'),
            );
        }

        return $out.sprintf('<svg x="%s" y="%s" width="%3$s" height="%3$s" viewBox="0 0 %4$d %4$d" shape-rendering="crispEdges">%5$s</svg>', $this->n($l['x'] + 1.5), $this->n($l['y'] + 1.5), $this->n($l['size'] - 3), $m, $inner);
    }

    private function shortcode(array $l): string
    {
        $mm = $l['size'] * TextLayout::PT_MM;
        $anchor = ['center' => 'middle', 'right' => 'end'][$l['align'] ?? ''] ?? 'start';
        $this->fonts['IBM Plex Mono|500'] = true;

        return sprintf('<text x="%s" y="%s" fill="%s" font-family="IBM Plex Mono, monospace" font-weight="500" font-size="%s" text-anchor="%s" letter-spacing="%s">%s</text>', $this->n($l['x']), $this->n($l['y']), $this->color($l['color'] ?? null), $this->n($mm), $anchor, $this->n(0.12 * $mm), $this->e((string) ($l['text'] ?? '')));
    }

    private function brand(array $l): string
    {
        $mm = $l['size'] * TextLayout::PT_MM;
        $tx = ($l['align'] ?? '') === 'center' ? $l['x'] - $mm * 2.6 : $l['x'];
        $color = $this->color($l['color'] ?? null);
        $this->fonts['Syne|700'] = true;

        return sprintf(
            '<g transform="translate(%s %s)"><svg width="%3$s" height="%3$s" viewBox="0 0 24 24" fill="none" stroke="%4$s" stroke-width="1.8" stroke-linecap="round"><rect x="2.75" y="2.75" width="18.5" height="18.5" rx="2"/><path d="M6.5 9.5h7M10 9.5v8"/><path d="M15.5 8.2a1.6 1.6 0 0 1 1.3 1.3"/><path d="M15.5 6.4a3.4 3.4 0 0 1 3.1 3.1"/><path d="M15.5 4.6a5.2 5.2 0 0 1 4.9 4.9"/></svg><text x="%5$s" y="%6$s" fill="%4$s" font-family="Syne, sans-serif" font-weight="700" font-size="%7$s">TapCard</text></g>',
            $this->n($tx), $this->n($l['y'] - $mm * 0.95), $this->n($mm * 1.15), $color, $this->n($mm * 1.45), $this->n($mm * 0.95), $this->n($mm),
        );
    }

    // ── util ──

    /** Data URI dari berkas disk publik (≤ 1,5 MB), atau URL absolut sebagai cadangan. */
    private function href(?string $asset, ?string $url): ?string
    {
        if ($asset && $asset !== 'kit:logo') {
            try {
                $disk = Storage::disk('public');
                if ($disk->exists($asset) && $disk->size($asset) <= self::MAX_EMBED_BYTES) {
                    $mime = $disk->mimeType($asset) ?: 'image/png';

                    return 'data:'.$mime.';base64,'.base64_encode($disk->get($asset));
                }
            } catch (\Throwable) {
                // jatuh ke URL
            }
        }
        if (! $url) {
            return null;
        }

        return preg_match('~^https?://~', $url) ? $url : rtrim((string) config('app.url'), '/').'/'.ltrim($url, '/');
    }

    private function fontStack(?string $family): string
    {
        $family ??= 'IBM Plex Sans';
        $generic = match (Fonts::category($family)) {
            'serif' => 'serif', 'mono' => 'monospace', 'script' => 'cursive', default => 'sans-serif',
        };

        return "$family, $generic";
    }

    private function fontFaces(): string
    {
        $css = '';
        $base = rtrim((string) config('app.url'), '/');
        $meta = array_column(Fonts::all(), null, 'family');
        foreach (array_keys($this->fonts) as $key) {
            [$family, $weight] = explode('|', $key);
            $f = $meta[$family] ?? null;
            if (! $f || (! empty($f['base']) && ! $this->embed)) {
                continue;
            }
            $w = collect($f['weights'])->sortBy(fn ($x) => abs($x - (int) $weight))->first();
            $src = $this->embed && ($uri = MobileFonts::dataUri($f['slug'], (int) $w)) ? $uri : "$base/fonts/{$f['slug']}-$w.woff2";
            $css .= sprintf('@font-face{font-family:"%s";font-weight:%d;src:url(%s) format("woff2");font-display:swap}', $family, $weight, $src);
        }

        return $css === '' ? '' : "<style>$css</style>";
    }

    /** Warna akhir: hex apa adanya, `kit:*` dari brand kit, `none`; selain itu cadangan (hitam bila kosong). */
    private function color(mixed $v, string $fallback = '#000000'): string
    {
        if (! is_string($v)) {
            return $fallback;
        }
        if ($v === 'none') {
            return 'none';
        }
        if (str_starts_with($v, 'kit:')) {
            return $this->e((string) ($this->kit['colors'][substr($v, 4)] ?? $fallback));
        }

        return $this->e($v);
    }

    /** @return array{0:float,1:float} */
    private function center(array $l): array
    {
        $b = DesignValidator::box($l + ['rotate' => 0]);
        if ($l['type'] === 'rings') {
            return [(float) $l['cx'], (float) $l['cy']];
        }
        if (in_array($l['type'], ['qr', 'shortcode', 'brand'], true)) {
            return [(float) $l['x'] + (float) ($l['size'] ?? 0) / 2, (float) $l['y'] + (float) ($l['size'] ?? 0) / 2];
        }

        return $b ? [$b['x'] + $b['w'] / 2, $b['y'] + $b['h'] / 2] : [0.0, 0.0];
    }

    private function n(mixed $v): string
    {
        $s = rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');

        return $s === '' || $s === '-0' ? '0' : $s;
    }

    private function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
