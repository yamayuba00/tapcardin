<?php

namespace App\Http\Middleware;

use App\Actions\Cards\CardView;
use App\Support\Domains\BioDomains;
use App\Support\PublicUrl;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Domain sendiri bio link (Pro+), sebelum routing: permintaan ke `kartu.namaanda.com` dipetakan ke rute resolver
 * `tap.{base}` milik SATU kartu itu — `/` → `/c/{token}`, plus `/c/{token}/…` (vCard, klik) dan `/api/c/{token}/…`
 * (data profil, formulir, Tukar Kontak). Jalur lain & token kartu lain → 404, jadi domain tidak bisa dipakai untuk
 * menyajikan kartu orang lain. Domain belum terverifikasi / paket tidak lagi mencakup → diarahkan ke tautan biasa.
 * Origin asli disimpan di atribut request (PublicUrl) agar tautan di halaman tetap di domain pemilik.
 */
class BioDomainHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $base = strtolower((string) config('tapcard.base_domain'));
        if ($host === $base || str_ends_with($host, '.'.$base) || ! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)) {
            return $next($request);
        }
        $site = BioDomains::lookup($host);
        if (! $site) {
            return $next($request); // domain kustom workspace perusahaan / host tak dikenal → rute biasa
        }
        $token = $site['token'];
        $resolver = rtrim((string) config('tapcard.resolver_url'), '/')."/c/$token";
        $path = '/'.ltrim($request->path(), '/');

        if (! $site['serving']) {
            // tetap bisa dibuka: arahkan ke alamat kartu biasa (tanpa membuka halaman di domain yang belum/tidak aktif)
            return $request->isMethod('GET') && ! str_starts_with($path, '/api/') ? redirect()->away($resolver, 302) : response('', 404);
        }
        if ($path === '/robots.txt') {
            $indexable = (bool) (CardView::cached($token)?->profile['is_indexable'] ?? false);

            return response("User-agent: *\n".($indexable ? "Allow: /\n" : "Disallow: /\n"), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $q = preg_quote($token, '#');
        if ($path !== '/' && ! preg_match("#^/(api/)?c/$q(/|$)#", $path)) {
            abort(404);
        }
        if ($path === "/c/$token" && $request->isMethod('GET')) {
            // alamat kanonis di domain sendiri = akar domain
            return redirect()->to('/'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
        }

        $port = $request->getPort();
        $suffix = $port && ! in_array($port, [80, 443], true) ? ':'.$port : '';
        $server = $request->server->all();
        $server['HTTP_HOST'] = 'tap.'.$base.$suffix;
        $server['SERVER_NAME'] = 'tap.'.$base;
        unset($server['HTTP_X_FORWARDED_HOST']);
        $server['REQUEST_URI'] = ($path === '/' ? "/c/$token" : $path).($request->getQueryString() !== null ? '?'.$request->getQueryString() : '');
        $mapped = $request->duplicate(server: $server);
        $mapped->attributes->set(PublicUrl::ATTR, ['domain' => $host, 'origin' => $request->getScheme().'://'.$host.$suffix, 'token' => $token]);
        app()->instance('request', $mapped);

        return $next($mapped);
    }
}
