<?php

namespace App\Support;

/**
 * Alamat halaman kartu publik. Biasanya resolver `tap.{base}/c/{token}`; saat halaman disajikan lewat domain sendiri
 * (Pro+, lihat BioDomainHost) tautan memakai origin domain itu agar pengunjung tetap di domain pemilik (same-origin).
 */
final class PublicUrl
{
    /** Atribut request yang diisi BioDomainHost: ['domain' => ..., 'origin' => ..., 'token' => ...]. */
    public const ATTR = 'bio_domain';

    public static function site(): ?array
    {
        $site = app()->bound('request') ? request()->attributes->get(self::ATTR) : null;

        return is_array($site) ? $site : null;
    }

    /** Awalan endpoint kartu (vCard, redirect tautan, formulir): `{origin}/c/{token}`. */
    public static function cardBase(string $token): string
    {
        $site = self::site();

        return ($site && $site['token'] === $token ? $site['origin'] : rtrim((string) config('tapcard.resolver_url'), '/')).'/c/'.$token;
    }

    /** Awalan API publik kartu: `{origin}/api/c/{token}`. */
    public static function apiBase(string $token): string
    {
        $site = self::site();

        return ($site && $site['token'] === $token ? $site['origin'] : rtrim((string) config('tapcard.resolver_url'), '/')).'/api/c/'.$token;
    }

    /** Alamat halaman yang dibagikan: domain sendiri (akar) atau resolver. */
    public static function card(string $token): string
    {
        $site = self::site();

        return $site && $site['token'] === $token ? $site['origin'].'/' : rtrim((string) config('tapcard.resolver_url'), '/').'/c/'.$token;
    }
}
