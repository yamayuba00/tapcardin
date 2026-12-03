<?php

namespace App\Support\Bio;

/**
 * Meta Pixel & Google Analytics 4 di halaman kartu publik (Pro+). Hanya ID yang diterima (regex ketat, juga CHECK di
 * database); snippet resmi ditulis aplikasi sendiri di resources/views/app.blade.php dengan nonce CSP, dan CSP dibuka
 * hanya untuk host Meta/Google yang dibutuhkan, hanya di halaman kartu itu (SecurityHeaders).
 */
final class Pixels
{
    public const META = '/^\d{15,16}$/';

    public const GA4 = '/^G-[A-Z0-9]{6,12}$/';

    /** Host per layanan untuk CSP (script-src, connect-src, img-src). */
    public const HOSTS = [
        'meta' => [
            'script' => ['https://connect.facebook.net'],
            'connect' => ['https://www.facebook.com', 'https://connect.facebook.net'],
            'img' => ['https://www.facebook.com'],
        ],
        'ga4' => [
            'script' => ['https://www.googletagmanager.com'],
            'connect' => ['https://www.google-analytics.com', 'https://region1.google-analytics.com', 'https://region1.analytics.google.com', 'https://www.googletagmanager.com'],
            'img' => ['https://www.google-analytics.com', 'https://www.googletagmanager.com'],
        ],
        // Google Ads (konversi & remarketing lewat GTM) — hanya dibuka di beranda marketing (SpaController::landing)
        'ads' => [
            'script' => ['https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://pagead2.googlesyndication.com'],
            'connect' => ['https://www.google.com', 'https://www.google.co.id', 'https://googleads.g.doubleclick.net', 'https://stats.g.doubleclick.net',
                'https://pagead2.googlesyndication.com', 'https://www.googleadservices.com', 'https://analytics.google.com'],
            'img' => ['https://googleads.g.doubleclick.net', 'https://www.google.com', 'https://www.google.co.id', 'https://pagead2.googlesyndication.com',
                'https://www.googleadservices.com', 'https://stats.g.doubleclick.net'],
            'frame' => ['https://td.doubleclick.net', 'https://googleads.g.doubleclick.net', 'https://www.googletagmanager.com'],
        ],
    ];

    /** Container instance (dibaca SecurityHeaders setelah respons dibuat). */
    public const CSP_KEY = 'csp.pixels';

    public static function normalizeMeta(?string $v): ?string
    {
        $v = preg_replace('/\s+/', '', (string) $v);

        return $v === '' ? null : $v;
    }

    public static function normalizeGa4(?string $v): ?string
    {
        $v = strtoupper(preg_replace('/\s+/', '', (string) $v));

        return $v === '' ? null : $v;
    }

    /** ID yang lolos regex saja (pertahanan berlapis saat render). @return array{meta:?string, ga4:?string} */
    public static function safe(?string $meta, ?string $ga4): array
    {
        return [
            'meta' => $meta !== null && preg_match(self::META, $meta) ? $meta : null,
            'ga4' => $ga4 !== null && preg_match(self::GA4, $ga4) ? $ga4 : null,
        ];
    }

    /** Tandai respons halaman ini agar CSP mengizinkan host layanan yang dipakai. */
    public static function allowInCsp(array $pixels): void
    {
        $on = array_keys(array_filter($pixels));
        if ($on) {
            app()->instance(self::CSP_KEY, $on);
        }
    }

    /** @return array{script: list<string>, connect: list<string>, img: list<string>, frame: list<string>} */
    public static function cspSources(array $services): array
    {
        $out = ['script' => [], 'connect' => [], 'img' => [], 'frame' => []];
        foreach ($services as $s) {
            foreach (self::HOSTS[$s] ?? [] as $dir => $hosts) {
                $out[$dir] = array_values(array_unique([...$out[$dir], ...$hosts]));
            }
        }

        return $out;
    }
}
