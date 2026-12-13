<?php

namespace App\Providers;

use App\Authz\Access;
use App\Authz\PlatformAccess;
use App\Database\PostgresConnection;
use App\Support\Crockford;
use App\Support\Hasher;
use App\Support\Mobile\MobileAuth;
use App\Support\Shipping\DummyShippingProvider;
use App\Support\Shipping\ShippingProvider;
use App\Tenancy\CurrentTenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu instance per request (aman untuk Octane/queue worker yang berumur panjang).
        $this->app->scoped(CurrentTenant::class);
        $this->app->scoped(Access::class);
        $this->app->scoped(PlatformAccess::class);

        $this->app->bind(ShippingProvider::class, fn () => match (config('services.shipping.driver')) {
            'dummy' => new DummyShippingProvider,
            default => throw new \RuntimeException('Driver ongkir belum didukung: '.config('services.shipping.driver')),
        });

        // tanggal ke Postgres selalu membawa offset zona waktu (lihat App\Database\PostgresConnection)
        Connection::resolverFor('pgsql', fn ($pdo, $database, $prefix, $config) => new PostgresConnection($pdo, $database, $prefix, $config));
    }

    public function boot(): void
    {
        // GET /up gagal (500) bila database tidak terjangkau — dipakai pemantau uptime internal & eksternal
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));

        // TRD §11 — batas laju
        $ip = fn (Request $r) => Hasher::ip($r->ip());
        // per perangkat (IP + browser) + batas longgar per jaringan: satu Wi-Fi event dipakai ratusan pengunjung
        $ua = fn (Request $r) => substr(hash('xxh3', (string) $r->userAgent()), 0, 12);
        RateLimiter::for('tap', fn (Request $r) => [
            Limit::perMinute(60)->by('d|'.$ip($r).'|'.$ua($r).'|'.$r->route('token')),
            Limit::perMinute(1200)->by('n|'.$ip($r).'|'.$r->route('token')),
        ]);
        RateLimiter::for('vcard', fn (Request $r) => Limit::perMinute(30)->by($ip($r)));
        RateLimiter::for('connect', fn (Request $r) => Limit::perMinutes(10, 5)->by($ip($r)));
        // formulir bio: lebih longgar (salah isi pertanyaan wajib ikut terhitung), per IP + kartu
        RateLimiter::for('bio-form', fn (Request $r) => Limit::perMinutes(10, 10)->by($ip($r).'|'.$r->route('token')));
        RateLimiter::for('shortcode', fn (Request $r) => Limit::perMinute(20)->by($ip($r)));
        RateLimiter::for('activate', fn (Request $r) => [
            // dinormalisasi agar variasi penulisan kode pendek tidak menghindari batas
            Limit::perHour(5)->by('card:'.($r->input('token') ?? Crockford::normalize((string) $r->input('short_code')))),
            Limit::perHour(20)->by($ip($r)),
        ]);
        // login email + kata sandi di host perusahaan: per IP+email (tebak sandi satu akun) dan longgar per IP
        RateLimiter::for('company-login', fn (Request $r) => [
            Limit::perMinutes(15, 10)->by('pw:'.$ip($r).'|'.strtolower((string) $r->input('email'))),
            Limit::perMinute(60)->by('pwip:'.$ip($r)),
        ]);
        // API aplikasi native /api/mobile/v1: ember sendiri per pengguna (+ longgar per IP untuk permintaan tanpa login), terpisah dari web
        // Dengan pengguna: ember per pengguna+perangkat (X-Device-Id sah atau device_id token; satu perangkat nakal tidak
        // menghabiskan jatah perangkat lain) + batas atas per pengguna yang tidak bisa dihindari dengan ganti-ganti ID.
        RateLimiter::for('mobile-v1', function (Request $r) use ($ip) {
            if (! $r->user()) {
                return Limit::perMinute(30)->by('mv1:ip:'.$ip($r));
            }
            $uid = $r->user()->id;
            $device = MobileAuth::deviceId($r) ?? $r->attributes->get('device_id');

            return array_values(array_filter([
                $device ? Limit::perMinute(180)->by("mv1:ud:$uid:$device") : null,
                Limit::perMinute($device ? 400 : 180)->by('mv1:u:'.$uid),
            ]));
        });
        // aktivasi kartu dari aplikasi: per kartu (id rute) dan per pengguna — pengaman tambahan di atas penguncian ActivateCard
        RateLimiter::for('mobile-activate', fn (Request $r) => [
            Limit::perHour(10)->by('mact:c:'.$r->route('id')),
            Limit::perHour(20)->by('mact:u:'.($r->user()?->id ?? $ip($r))),
        ]);
        // aktivasi undangan: per token dan per IP
        RateLimiter::for('invite-accept', fn (Request $r) => [
            Limit::perHour(10)->by('invite:'.$r->route('token')),
            Limit::perHour(30)->by('invite-ip:'.$ip($r)),
        ]);
    }
}
