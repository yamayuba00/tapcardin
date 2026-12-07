<?php

use App\Exceptions\ApiError;
use App\Http\Controllers\SpaController;
use App\Http\Middleware\AuthenticateMobileToken;
use App\Http\Middleware\BioDomainHost;
use App\Http\Middleware\CaddyAskMiddleware;
use App\Http\Middleware\EnsureCardOrderingOpen;
use App\Http\Middleware\EnsureNotBlocked;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\MainDomainMaintenance;
use App\Http\Middleware\PreventRequestForgery;
use App\Http\Middleware\RequireTapApiKey;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UseAdminSession;
use App\Support\ErrorRate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // otorisasi channel privat Reverb: POST /api/broadcasting/auth (sesi app., sama dengan API workspace)
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api', 'middleware' => ['web', 'auth']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Maintenance hanya untuk domain utama (subdomain tidak tersentuh); dipasang sebelum CaddyAsk di bawah → berjalan sesudahnya
        $middleware->prepend(MainDomainMaintenance::class);
        // Token bearer aplikasi native: sebelum sesi/auth, agar seluruh /api/* menerima login token
        $middleware->prepend(AuthenticateMobileToken::class);
        // Caddy on-demand TLS bertanya sebelum routing (agar tidak tertangkap rute host); lihat CaddyAskMiddleware
        $middleware->prepend(CaddyAskMiddleware::class);
        // Caddy berjalan di depan di server yang sama: percayai X-Forwarded-* dari loopback saja (IP klien & https asli)
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->web(prepend: [UseAdminSession::class], append: [SecurityHeaders::class, EnsureNotBlocked::class]);
        // domain sendiri bio link (Pro+) dipetakan ke rute resolver tap. sebelum routing & sebelum cek kunci API
        $middleware->append(BioDomainHost::class);
        $middleware->append(RequireTapApiKey::class);
        $middleware->alias([
            'workspace' => ResolveWorkspace::class,
            'platform' => EnsurePlatformStaff::class,
            'card.ordering' => EnsureCardOrderingOpen::class,
        ]);
        // Tenant harus sudah diset sebelum route model binding (global scope tenant).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveWorkspace::class);
        // API murni: tamu mendapat 401 JSON; SPA sendiri yang mengarahkan ke /login.
        $middleware->redirectGuestsTo('/login');
        // Webhook gateway pembayaran (v1) tidak memakai CSRF.
        // Login aplikasi native (guest, dibatasi throttle) tidak membawa cookie → tanpa CSRF; permintaan bearer ditangani PreventRequestForgery sendiri.
        $middleware->preventRequestForgery(except: ['webhooks/*', 'api/mobile/login/*']);
        $middleware->web(replace: [Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class => PreventRequestForgery::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // ApiError = error bisnis yang diharapkan (4xx, sudah dijawab ke klien) — bukan bug, jangan masuk log.
        $exceptions->dontReport(ApiError::class);
        // error yang dilaporkan dihitung per menit → alarm email (tapcard:alert) bila melonjak
        $exceptions->report(fn (Throwable $e) => ErrorRate::hit($e));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // BSD §8.1 — format error JSON seragam
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson()) || $e instanceof ApiError) {
                return null;
            }
            [$status, $code, $message, $fields] = match (true) {
                // model tak ditemukan: jangan bocorkan nama model/SQL ke klien (pesan asli hanya di log)
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException && $e->getPrevious() instanceof ModelNotFoundException => [404, 'not_found', 'Data tidak ditemukan.', null],
                // galat database: tanpa detail SQL; saat debug biarkan halaman galat Laravel
                $e instanceof QueryException && ! config('app.debug') => [500, 'server_error', 'Terjadi kesalahan di server. Coba lagi sebentar.', null],
                $e instanceof ValidationException => [$e->status, 'validation_failed', $e->validator->errors()->first(), $e->errors()],
                $e instanceof AuthenticationException => [401, 'unauthenticated', 'Silakan masuk terlebih dahulu.', null],
                $e instanceof AuthorizationException => [403, 'forbidden', $e->getMessage() ?: 'Anda tidak punya izin untuk aksi ini.', null],
                $e instanceof TooManyRequestsHttpException => [429, 'throttled', 'Terlalu banyak permintaan. Coba lagi sebentar lagi.', null],
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(), match ($e->getStatusCode()) {
                    404 => 'not_found', 403 => 'forbidden', 423 => 'locked', 419 => 'session_expired', default => 'http_error',
                }, $e->getMessage() ?: 'Permintaan tidak dapat diproses.', null],
                default => [null, null, null, null],
            };
            if ($status === null) {
                return null;
            }

            return response()->json(['error' => array_filter(compact('code', 'message', 'fields'))], $status);
        });

        // Galat halaman (bukan API) → shell SPA dengan halaman galat Vue bermerek; gagal merender → bawaan Laravel.
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : (config('app.debug') ? null : 500);
            if (! in_array($status, [403, 404, 419, 429, 500, 503], true)) {
                return null;
            }
            $meta = ['title' => "Galat $status · TapCard", 'description' => 'TapCard', 'image' => null, 'theme' => 'dark', 'lang' => 'id'];

            return rescue(fn () => app(SpaController::class)->render(['error' => ['status' => $status]], $meta, $status)
                ->withHeaders(($e instanceof HttpExceptionInterface ? $e->getHeaders() : []) + ['X-Robots-Tag' => 'noindex']), null, report: false);
        });
    })->create();
