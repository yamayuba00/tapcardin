<?php

namespace App\Support\Mobile;

use App\Support\Design\Fonts;
use Illuminate\Support\Facades\Cache;

/**
 * Berkas font (woff2, public/fonts) untuk aplikasi: manifest + tanda tangan (sha256) agar aplikasi mengunduh sekali, menyimpan,
 * dan mendaftarkannya sebagai font aplikasi — SVG kartu yang dirender server memakai nama font yang sama, jadi tampil persis
 * tanpa jaringan. Hash dihitung sekali per berkas (cache menurut waktu ubah).
 */
final class MobileFonts
{
    /** @return list<array{family:string,weight:int,format:string,url:string,bytes:int,sha256:string}> */
    public static function manifest(): array
    {
        $out = [];
        foreach (Fonts::all() as $f) {
            foreach ($f['weights'] as $w) {
                if ($row = self::file($f['family'], $f['slug'], (int) $w)) {
                    $out[] = $row;
                }
            }
        }

        return $out;
    }

    /**
     * Font yang dipakai desain (kunci "Keluarga|berat" dari SideSvg::usedFonts), dipetakan ke berat tersedia terdekat.
     *
     * @param  list<string>  $keys
     * @return list<array{family:string,weight:int,format:string,url:string,bytes:int,sha256:string}>
     */
    public static function forKeys(array $keys): array
    {
        $meta = array_column(Fonts::all(), null, 'family');
        $out = [];
        foreach ($keys as $key) {
            [$family, $weight] = explode('|', $key) + [1 => '400'];
            $f = $meta[$family] ?? null;
            if (! $f) {
                continue;
            }
            $w = (int) collect($f['weights'])->sortBy(fn ($x) => abs($x - (int) $weight))->first();
            if ($row = self::file($family, $f['slug'], $w)) {
                $out[$family.'|'.$w] = $row;
            }
        }

        return array_values($out);
    }

    /** Berkas font sebagai data URI (untuk SVG yang berdiri sendiri). */
    public static function dataUri(string $slug, int $weight): ?string
    {
        $path = public_path("fonts/$slug-$weight.woff2");

        return is_file($path) ? 'data:font/woff2;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }

    private static function file(string $family, string $slug, int $weight): ?array
    {
        $path = public_path("fonts/$slug-$weight.woff2");
        if (! is_file($path)) {
            return null;
        }
        $base = rtrim((string) config('app.url'), '/');
        $sha = Cache::remember("mobile:font:$slug:$weight:".filemtime($path), 86400 * 30, fn () => hash_file('sha256', $path));

        return ['family' => $family, 'weight' => $weight, 'format' => 'woff2', 'url' => "$base/fonts/$slug-$weight.woff2", 'bytes' => (int) filesize($path), 'sha256' => $sha];
    }
}
