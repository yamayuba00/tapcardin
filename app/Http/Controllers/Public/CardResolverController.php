<?php

namespace App\Http\Controllers\Public;

use App\Actions\Cards\DynamicQr;
use App\Actions\Cards\ResolveCard;
use App\Actions\Cards\ShareQr;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SpaController;
use App\Support\Bio\Pixels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolver kartu (PRD §8). Tap selalu dicatat tepat sekali per pemuatan:
 *   GET /c/{token}      — URL di chip/QR: shell SPA dengan data profil sudah disisipkan (tanpa panggilan API kedua)
 *   GET /api/c/{token}  — dipakai SPA saat navigasi di dalam aplikasi (mis. dari /k)
 */
class CardResolverController extends Controller
{
    public function __invoke(Request $request, string $token, ResolveCard $resolve): JsonResponse
    {
        $r = $resolve->handle($request, $token);

        return $this->headers(response()->json(['data' => $r['data']], $r['status']), $r['indexable']);
    }

    public function shell(Request $request, string $token, ResolveCard $resolve, SpaController $spa): Response
    {
        // Mode cache (CARD_CACHE_TTL > 0): profil aktif tanpa pixel disajikan sebagai halaman publik yang boleh di-cache edge/Nginx;
        // tap-nya dicatat beacon dari browser (`beacon: true` di data awal). Selain itu (kartu hilang/nonaktif/pixel, kartu tak dikenal)
        // tetap tidak di-cache dan tap dicatat di sini seperti biasa — termasuk peringatan "kartu hilang di-tap".
        $ttl = (int) config('tapcard.card_cache.ttl');
        $r = $resolve->handle($request, $token, record: $ttl <= 0);
        $cache = $ttl > 0 && self::cacheable($r);
        if ($ttl > 0 && ! $cache) {
            $resolve->record($request, $token);
        }
        // pixel hanya di dokumen halaman kartu ini: CSP dibuka untuk host Meta/Google yang dipakai saja
        Pixels::allowInCsp($r['meta']['pixels'] ?? []);
        $data = ['token' => $token] + $r['data'] + ($cache ? ['beacon' => true] : []);

        return $this->headers($spa->render(['initial' => ['card' => $data]], $r['meta'], $r['status']), $r['indexable'], $cache ? $ttl : 0);
    }

    /** POST /api/c/{token}/hit — beacon pencatatan tap dari halaman kartu yang di-cache. Selalu 204 (tidak membocorkan status kartu). */
    public function hit(Request $request, string $token, ResolveCard $resolve): Response
    {
        $resolve->record($request, $token);

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }

    /** \param  array{status:int, data:array, meta:?array}  $r */
    private static function cacheable(array $r): bool
    {
        return $r['status'] === 200 && ($r['data']['state'] ?? null) === 'profile' && ! array_filter((array) ($r['meta']['pixels'] ?? []));
    }

    /** GET /s/{code} — QR kartu digital berjangka (ShareQr): redirect ke profil, atau "QR sudah kedaluwarsa". */
    public function shared(string $code, SpaController $spa): Response
    {
        $url = ShareQr::redeem($code);

        return $url ? $this->headers(redirect()->away($url), false) : $this->expired($spa);
    }

    /** GET /q/{token} — QR dinamis (AFD F-11): redirect sekali pakai, atau P-07 "QR sudah kedaluwarsa". */
    public function dynamic(string $token, SpaController $spa): Response
    {
        $url = DynamicQr::redeem($token);
        if ($url) {
            return $this->headers(redirect()->away($url), false);
        }

        return $this->expired($spa);
    }

    private function expired(SpaController $spa): Response
    {
        return $this->headers($spa->render(['initial' => ['qr' => ['state' => 'expired']]], ['title' => 'QR sudah kedaluwarsa · TapCard', 'description' => 'Minta pemilik kartu menampilkan QR baru.', 'image' => null, 'theme' => 'dark', 'lang' => 'id'], 410), false);
    }

    /** \param  int  $cacheTtl  detik cache publik (s-maxage); 0 = tidak di-cache */
    private function headers(Response $response, bool $indexable, int $cacheTtl = 0): Response
    {
        // Tanpa mode cache, setiap tap harus sampai ke server agar tercatat (TRD §6.2 langkah 6). Dengan mode cache, HTML boleh
        // disimpan edge `s-maxage` detik (browser tetap revalidasi: max-age=0) dan tap dicatat lewat beacon.
        $response->headers->set('Cache-Control', $cacheTtl > 0
            ? 'public, max-age=0, s-maxage='.$cacheTtl.', stale-while-revalidate='.(int) config('tapcard.card_cache.swr')
            : 'private, no-store');
        if ($cacheTtl > 0) {
            $response->headers->set('X-Accel-Expires', (string) $cacheTtl); // Nginx fastcgi_cache memakai ini (dibuang sebelum ke klien)
        }
        $response->headers->set('X-Robots-Tag', $indexable ? 'all' : 'noindex, nofollow');

        return $response;
    }
}
