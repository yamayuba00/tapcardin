<?php

namespace App\Support\Mobile;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * SVG → PNG di server, bila server punya penerjemahnya: Imagick dengan dukungan SVG, atau biner `rsvg-convert` (paket librsvg2-bin).
 * Tanpa keduanya `available()` false dan endpoint menjawab 501 (aplikasi memakai SVG). Catatan fidelitas: penerjemah ini memakai
 * font SISTEM, bukan @font-face woff2 di SVG — pasang font TTF yang sama di server bila PNG harus identik dengan tampilan SVG.
 */
final class SvgRasterizer
{
    /** 'imagick' | 'rsvg' | null */
    public static function driver(): ?string
    {
        static $driver = false;
        if ($driver === false) {
            $driver = null;
            if (class_exists(\Imagick::class)) {
                try {
                    if (in_array('SVG', array_map('strtoupper', \Imagick::queryFormats('SVG')), true)) {
                        $driver = 'imagick';
                    }
                } catch (\Throwable) {
                }
            }
            if ($driver === null && (new ExecutableFinder)->find('rsvg-convert')) {
                $driver = 'rsvg';
            }
        }

        return $driver;
    }

    public static function available(): bool
    {
        return self::driver() !== null;
    }

    /** @param  int  $width  lebar PNG dalam piksel (tinggi mengikuti rasio) */
    public static function png(string $svg, int $width): string
    {
        return match (self::driver()) {
            'imagick' => self::viaImagick($svg, $width),
            'rsvg' => self::viaRsvg($svg, $width),
            default => throw new RuntimeException('Tidak ada penerjemah SVG di server.'),
        };
    }

    private static function viaImagick(string $svg, int $width): string
    {
        $im = new \Imagick;
        $im->setBackgroundColor(new \ImagickPixel('transparent'));
        $im->readImageBlob($svg);
        $im->setImageFormat('png');
        $im->resizeImage($width, 0, \Imagick::FILTER_LANCZOS, 1);
        $png = $im->getImageBlob();
        $im->clear();

        return $png;
    }

    private static function viaRsvg(string $svg, int $width): string
    {
        $p = new Process([(string) (new ExecutableFinder)->find('rsvg-convert'), '-f', 'png', '-w', (string) $width], null, null, $svg, 20);
        $p->mustRun();

        return $p->getOutput();
    }
}
