<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestForgery;
use App\Models\MobileToken;
use App\Models\User;
use App\Support\Mobile\MobileAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Login token aplikasi native: Google & kartu, bearer ke seluruh /api/*, perangkat, push, versi minimum, tautan universal. */
class MobileAuthTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'web-client', 'tapcard.mobile.google_client_ids' => ['ios-client']]);
    }

    private function url(string $path): string
    {
        return $this->host('app', $path);
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards(); // guard dipakai bersama antar-permintaan dalam satu tes
        $this->withoutHeader('Authorization')->withoutHeader('X-App-Version');
    }

    private function claims(array $over = []): array
    {
        return $over + ['aud' => 'ios-client', 'iss' => 'https://accounts.google.com', 'email' => 'rina@example.com', 'email_verified' => 'true',
            'sub' => 'google-sub-1', 'name' => 'Rina Mobile', 'exp' => (string) (time() + 3000)];
    }

    private function login(array $claims = [], array $body = []): array
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response($this->claims($claims), 200)]);
        $res = $this->postJson($this->url('/api/mobile/login/google'), ['id_token' => 'x.y.z'] + $body)->assertOk();
        $this->guest();

        return $res->json('data');
    }

    private function bearer(string $token): static
    {
        $this->guest();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_google_login_issues_a_hashed_token_that_opens_the_whole_api_without_a_session(): void
    {
        $d = $this->login(body: ['device_name' => 'Pixel 8', 'platform' => 'android']);
        $this->assertStringStartsWith('tcm_', $d['token']);
        $this->assertSame('rina@example.com', $d['user']['email']);

        $row = MobileToken::firstOrFail();
        $this->assertNotSame($d['token'], $row->token_hash);
        $this->assertSame(hash('sha256', $d['token']), $row->token_hash, 'hanya hash yang disimpan');
        $this->assertSame(['Pixel 8', 'android'], [$row->device_name, $row->platform]);
        $this->assertEqualsWithDelta(now()->addDays(90)->timestamp, $row->expires_at->timestamp, 5);

        $me = $this->bearer($d['token'])->getJson($this->url('/api/me'))->assertOk();
        $this->assertSame('rina@example.com', $me->json('data.email'));
        $this->bearer($d['token'])->getJson($this->url('/api/cards'))->assertOk();
        $this->assertSame(0, DB::table('sessions')->count(), 'permintaan bertoken tidak menulis sesi');

        // tanpa token = tamu
        $this->guest();
        $this->getJson($this->url('/api/me'))->assertUnauthorized();
        $this->getJson($this->url('/api/me'), ['Authorization' => 'Bearer bukan-token-kami'])->assertUnauthorized();
    }

    public function test_google_token_must_match_audience_issuer_verification_and_expiry(): void
    {
        $post = function (array $c, int $status = 200) {
            Http::fake(['oauth2.googleapis.com/*' => Http::response($c, $status)]);

            return $this->postJson($this->url('/api/mobile/login/google'), ['id_token' => 'a.b.c']);
        };

        $post($this->claims(['aud' => 'client-orang-lain']))->assertStatus(422);
        $post($this->claims(['iss' => 'https://evil.example']))->assertStatus(422);
        $post($this->claims(['email_verified' => 'false']))->assertStatus(422);
        $post($this->claims(['exp' => (string) (time() - 5)]))->assertStatus(422);
        $post(['error' => 'invalid_token'], 400)->assertStatus(422);
        $this->assertSame(0, MobileToken::count());
        $this->assertSame(0, User::where('email', 'rina@example.com')->count(), 'login gagal tidak membuat akun');

        config(['services.google.client_id' => null, 'tapcard.mobile.google_client_ids' => []]);
        $this->postJson($this->url('/api/mobile/login/google'), ['id_token' => 'a.b.c'])->assertNotFound();
    }

    public function test_revoked_expired_blocked_and_malformed_tokens_are_rejected(): void
    {
        $t = $this->login()['token'];
        $row = MobileToken::firstOrFail();

        $this->bearer($t)->getJson($this->url('/api/me'))->assertOk();
        $this->bearer('tcm_'.str_repeat('a', 48))->getJson($this->url('/api/me'))->assertStatus(401)->assertJsonPath('error.code', 'invalid_token');
        $this->bearer('tcm_pendek')->getJson($this->url('/api/me'))->assertStatus(401)->assertJsonPath('error.code', 'invalid_token');

        $row->update(['expires_at' => now()->subMinute()]);
        $this->bearer($t)->getJson($this->url('/api/me'))->assertStatus(401)->assertJsonPath('error.code', 'invalid_token');
        $row->update(['expires_at' => now()->addDays(30), 'revoked_at' => now()]);
        $this->bearer($t)->getJson($this->url('/api/me'))->assertStatus(401);

        $row->update(['revoked_at' => null]);
        User::where('email', 'rina@example.com')->first()->forceFill(['blocked_at' => now()])->save();
        $this->bearer($t)->getJson($this->url('/api/me'))->assertStatus(401)->assertJsonPath('error.code', 'blocked');
    }

    public function test_sliding_expiry_and_device_cap(): void
    {
        $t = $this->login()['token'];
        $row = MobileToken::firstOrFail();
        $row->update(['expires_at' => now()->addDays(20), 'last_used_at' => now()->subHour()]);
        $this->bearer($t)->getJson($this->url('/api/me'))->assertOk();
        $this->assertGreaterThan(now()->addDays(85)->timestamp, $row->fresh()->expires_at->timestamp, 'diperpanjang saat hampir habis');
        $this->assertTrue($row->fresh()->last_used_at->gt(now()->subMinute()));

        $user = User::where('email', 'rina@example.com')->first();
        for ($i = 0; $i < MobileAuth::MAX_DEVICES + 2; $i++) {
            MobileAuth::issue($user, "HP $i", 'android');
        }
        $active = MobileToken::where('user_id', $user->id)->whereNull('revoked_at')->count();
        $this->assertSame(MobileAuth::MAX_DEVICES, $active, 'perangkat terlama dicabut');
    }

    public function test_devices_logout_revoke_and_push_token(): void
    {
        $a = $this->login(body: ['device_name' => 'HP A', 'platform' => 'android'])['token'];
        $b = $this->login(body: ['device_name' => 'HP B', 'platform' => 'ios'])['token'];

        $list = $this->bearer($a)->getJson($this->url('/api/mobile/devices'))->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertSame(['HP A'], array_column(array_filter($list, fn ($d) => $d['current']), 'device_name'));

        $this->bearer($a)->postJson($this->url('/api/mobile/push-token'), ['token' => 'fcm-123', 'platform' => 'fcm'])->assertNoContent();
        $this->bearer($b)->postJson($this->url('/api/mobile/push-token'), ['token' => 'fcm-123', 'platform' => 'apns'])->assertNoContent();
        $this->assertSame([null, 'fcm-123'], [MobileToken::where('device_name', 'HP A')->value('push_token'), MobileToken::where('device_name', 'HP B')->value('push_token')], 'satu token push = satu perangkat');
        $this->bearer($a)->postJson($this->url('/api/mobile/push-token'), ['token' => 'x', 'platform' => 'sms'])->assertStatus(422);

        $idB = MobileToken::where('device_name', 'HP B')->value('id');
        $this->bearer($a)->deleteJson($this->url("/api/mobile/devices/$idB"))->assertOk()->assertJsonPath('data.revoked', 1);
        $this->bearer($b)->getJson($this->url('/api/me'))->assertStatus(401);
        $this->bearer($a)->deleteJson($this->url('/api/mobile/devices/999999'))->assertNotFound();

        $this->bearer($a)->postJson($this->url('/api/mobile/logout'))->assertNoContent();
        $this->bearer($a)->getJson($this->url('/api/me'))->assertStatus(401);
    }

    public function test_minimum_app_version_forces_an_upgrade(): void
    {
        $t = $this->login()['token'];
        config(['tapcard.mobile.min_version' => '1.2.0']);

        $this->bearer($t)->withHeader('X-App-Version', '1.1.9')->getJson($this->url('/api/me'))->assertStatus(426)->assertJsonPath('error.code', 'upgrade_required');
        $this->bearer($t)->withHeader('X-App-Version', '1.2.0')->getJson($this->url('/api/me'))->assertOk();
        $this->bearer($t)->withHeader('X-App-Version', '2.0.0')->getJson($this->url('/api/me'))->assertOk();
        $this->bearer($t)->getJson($this->url('/api/me'))->assertOk(); // tanpa header: lolos
        $this->guest();
        $this->getJson($this->url('/api/mobile/config'))->assertOk()->assertJsonPath('data.min_version', '1.2.0')->assertJsonPath('data.login.google', true);
    }

    public function test_card_login_rejects_bad_input_with_a_generic_message(): void
    {
        $this->postJson($this->url('/api/mobile/login/card'), ['token' => 'bukan', 'key' => 'zz', 'code' => '12'])->assertStatus(422);
        $this->postJson($this->url('/api/mobile/login/card'), ['token' => 'ABCDEFGHIJ', 'key' => str_repeat('a', 12), 'code' => '123456'])
            ->assertStatus(422)->assertJsonPath('error.message', 'Kartu atau kode akun salah.');
        $this->assertSame(0, MobileToken::count());
    }

    public function test_bearer_requests_skip_csrf_but_cookie_requests_do_not(): void
    {
        $skips = fn (Request $r) => (function () use ($r) {
            return $this->inExceptArray($r);
        })->call(app(PreventRequestForgery::class));
        $plain = Request::create('/api/me', 'POST');
        $this->assertFalse($skips($plain));
        $bearer = Request::create('/api/me', 'POST');
        $bearer->attributes->set('mobile_token', new MobileToken);
        $this->assertTrue($skips($bearer));
        $this->assertTrue($skips(Request::create('/api/mobile/login/google', 'POST')), 'login guest dikecualikan');
    }

    public function test_universal_link_files_are_served_only_when_configured(): void
    {
        $tap = fn (string $p) => $this->get($this->host('tap', $p));
        $tap('/.well-known/apple-app-site-association')->assertNotFound();
        $tap('/.well-known/assetlinks.json')->assertNotFound();

        config(['tapcard.mobile.ios_app_ids' => ['ABCDE12345.id.tapco.app'], 'tapcard.mobile.android_package' => 'id.tapco.app', 'tapcard.mobile.android_sha256' => ['AA:BB']]);
        $tap('/.well-known/apple-app-site-association')->assertOk()->assertJsonPath('applinks.details.0.appIDs.0', 'ABCDE12345.id.tapco.app')
            ->assertJsonPath('applinks.details.0.components.0./', '/c/*');
        $tap('/.well-known/assetlinks.json')->assertOk()->assertJsonPath('0.target.package_name', 'id.tapco.app')->assertJsonPath('0.target.sha256_cert_fingerprints.0', 'AA:BB');
        $this->get($this->url('/.well-known/assetlinks.json'))->assertOk();
    }
}
