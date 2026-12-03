<?php

namespace App\Http\Middleware;

use App\Support\Bio\BioBlocks;
use App\Support\Bio\Pixels;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** TRD §11 — CSP dengan nonce, nosniff, referrer policy, permissions policy, HSTS. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(24);
        Vite::useCspNonce($nonce);
        app()->instance('csp-nonce', $nonce);
        app()->forgetInstance(Pixels::CSP_KEY); // izin pixel berlaku per dokumen, tidak terbawa ke request berikutnya

        $response = $next($request);

        // SPA: Permissions-Policy hanya dibaca saat dokumen pertama dimuat, jadi harus berlaku untuk seluruh
        // aplikasi yang punya halaman pemindai (Mode Reader di app/{slug}, encode & QC di admin) — bukan per path.
        // Halaman publik (tap., wbh. & situs marketing) tetap tanpa kamera/NFC.
        $base = config('tapcard.base_domain');
        $host = $request->getHost();
        $isScanPage = $host !== $base && ! str_starts_with($host, 'tap.') && ! str_starts_with($host, 'wbh.');
        $dev = app()->isLocal() ? ' http://localhost:5173 ws://localhost:5173' : '';
        // unggahan di S3: gambar dimuat dari host bucket, dan diambil (fetch) saat ekspor PNG desain
        $media = config('filesystems.disks.public.driver') === 's3' && ($u = parse_url((string) config('filesystems.disks.public.url'))) && isset($u['host'])
            ? ' '.$u['scheme'].'://'.$u['host'] : '';
        // gambar blok bio link (disk `bio`, BIO_DISK_DRIVER=s3) bisa di host bucket berbeda
        if (config('filesystems.disks.bio.driver') === 's3' && ($b = parse_url((string) config('filesystems.disks.bio.url'))) && isset($b['host'])
            && ! str_contains($media, '://'.$b['host'])) {
            $media .= ' '.$b['scheme'].'://'.$b['host'];
        }
        // WebSocket Reverb (ws:// lokal, wss:// produksi) untuk notifikasi realtime
        $rt = config('broadcasting.default') === 'reverb' && ($h = config('broadcasting.connections.reverb.options.host'))
            ? ' '.(config('broadcasting.connections.reverb.options.scheme') === 'https' ? 'wss' : 'ws').'://'.$h.':'.config('broadcasting.connections.reverb.options.port')
            : '';
        // Stasiun encode mode Reader USB: konektor lokal tools/nfc-bridge di ws://127.0.0.1:<port> (hanya host panel)
        $nfcBridge = $host === config('tapcard.panel_subdomain').'.'.$base ? ' ws://127.0.0.1:*' : '';
        // Meta Pixel / GA4 (Pro+): hanya di dokumen halaman kartu yang memasangnya, hanya host resminya (Pixels::HOSTS)
        $px = Pixels::cspSources(app()->bound(Pixels::CSP_KEY) ? (array) app(Pixels::CSP_KEY) : []);
        $pxScript = $px['script'] ? ' '.implode(' ', $px['script']) : '';
        $pxConnect = $px['connect'] ? ' '.implode(' ', $px['connect']) : '';
        $pxImg = $px['img'] ? ' '.implode(' ', $px['img']) : '';
        $pxFrame = $px['frame'] ? ' '.implode(' ', $px['frame']) : '';
        $csp = implode('; ', [
            "default-src 'self'",
            "img-src 'self' data: blob: ".$this->formTargets().$media.$pxImg,
            "script-src 'self' 'nonce-$nonce'$dev$pxScript",
            "style-src 'self' 'nonce-$nonce'$dev",
            "font-src 'self'",
            "connect-src 'self'$dev$media$rt$nfcBridge$pxConnect",
            "frame-src 'self' ".implode(' ', BioBlocks::EMBED_ORIGINS).$pxFrame, // embed video bio link (+ iframe tag Google Ads di beranda)
            "frame-ancestors 'self'",
            "base-uri 'none'",
            "form-action 'self' ".$this->formTargets(),
        ]);

        $response->headers->set('Content-Security-Policy', $csp);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', $isScanPage ? 'camera=(self), nfc=(self)' : 'camera=(), nfc=(), geolocation=()');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /** Form di host tap. boleh mengirim ke app. (mis. aktivasi), dan sebaliknya. */
    private function formTargets(): string
    {
        $base = config('tapcard.base_domain');

        return "*.$base:*";
    }
}
