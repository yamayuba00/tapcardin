<?php

namespace App\Support\Qr;

use RuntimeException;

/**
 * QR → PNG hitam-putih dengan GD (tanpa dependensi tambahan). Quiet zone 4 modul; tiap modul digambar pada
 * batas piksel hasil pembulatan sehingga gambar persis `size`×`size`. Tanpa logo tengah (level koreksi M cukup untuk dipindai).
 */
final class PngRenderer
{
    public const MIN = 128;

    public const MAX = 1024;

    public const DEFAULT = 512;

    public static function available(): bool
    {
        return function_exists('imagecreate') && function_exists('imagepng');
    }

    public static function clamp(int $size): int
    {
        return max(self::MIN, min(self::MAX, $size));
    }

    public static function render(string $data, int $size = self::DEFAULT): string
    {
        if (! self::available()) {
            throw new RuntimeException('GD tidak tersedia.');
        }
        $size = self::clamp($size);
        $m = QrEncoder::encode($data, level: 'M');
        $total = $m->size + 8;
        $img = imagecreate($size, $size);
        imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        $edge = fn (int $i) => (int) round($i * $size / $total);
        for ($y = 0; $y < $m->size; $y++) {
            for ($x = 0; $x < $m->size; $x++) {
                if ($m->get($x, $y)) {
                    imagefilledrectangle($img, $edge($x + 4), $edge($y + 4), $edge($x + 5) - 1, $edge($y + 5) - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($img, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }
}
