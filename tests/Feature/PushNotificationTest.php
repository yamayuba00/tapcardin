<?php

namespace Tests\Feature;

use App\Models\MobileToken;
use App\Support\Notify;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Push ke aplikasi mobile lewat FCM HTTP v1: kirim, hapus token mati, ulang saat gangguan, mati tanpa kredensial. */
class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function credentials(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        return json_encode(['client_email' => 'push@tapcard-test.iam.gserviceaccount.com', 'private_key' => $pem, 'project_id' => 'tapcard-test']);
    }

    private function device(int $userId, string $push, ?string $revoked = null): MobileToken
    {
        return MobileToken::create(['user_id' => $userId, 'token_hash' => hash('sha256', $push), 'platform' => 'android', 'push_token' => $push,
            'push_platform' => 'fcm', 'expires_at' => now()->addDays(30), 'revoked_at' => $revoked]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function notify(int $userId): void
    {
        Notify::user($userId, null, 'invoice_paid', ['id' => 'INV1', 'number' => 'INV/2026/12/000001', 'plan' => 'Pro', 'period' => '3 bulan']);
    }

    public function test_notification_is_pushed_to_every_active_device_with_a_deep_link(): void
    {
        config(['tapcard.push.fcm_credentials' => $this->credentials()]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/tapcard-test/messages/1']),
        ]);
        $user = $this->makeUser();
        $this->device($user->id, 'device-a');
        $this->device($user->id, 'device-b');
        $this->device($user->id, 'device-revoked', now()->toDateTimeString());

        $this->notify($user->id);

        $sent = Http::recorded(fn ($req) => str_contains($req->url(), 'fcm.googleapis.com'));
        $this->assertCount(2, $sent, 'perangkat yang dicabut tidak dikirimi');
        [$req] = $sent->values()->first();
        $this->assertSame('https://fcm.googleapis.com/v1/projects/tapcard-test/messages:send', $req->url());
        $this->assertSame('Bearer ya29.test', $req->header('Authorization')[0]);
        $msg = $req->data()['message'];
        $this->assertSame('Pembayaran berhasil', $msg['notification']['title']);
        $this->assertStringNotContainsString('**', $msg['notification']['body']);
        $this->assertSame('invoice_paid', $msg['data']['type']);
        $this->assertSame('/billing/invoices/INV1', $msg['data']['path']);
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), 'oauth2.googleapis.com')), 'token akses dipakai ulang untuk kedua perangkat');
    }

    public function test_dead_tokens_are_removed_so_they_are_never_tried_again(): void
    {
        config(['tapcard.push.fcm_credentials' => $this->credentials()]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test']),
            'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNREGISTERED']], 404),
        ]);
        $user = $this->makeUser();
        $d = $this->device($user->id, 'device-gone');

        $this->notify($user->id);

        $this->assertNull($d->fresh()->push_token);
        $this->assertNull($d->fresh()->push_platform);
    }

    public function test_nothing_is_sent_without_credentials_or_when_the_user_turned_push_off(): void
    {
        Http::fake();
        $user = $this->makeUser();
        $this->device($user->id, 'device-a');

        $this->notify($user->id); // tanpa kredensial FCM
        Http::assertNothingSent();

        config(['tapcard.push.fcm_credentials' => $this->credentials()]);
        $user->update(['notification_prefs' => ['invoice_paid' => ['push' => false]]]);
        $this->notify($user->id);
        Http::assertNothingSent();
    }

    public function test_a_temporary_failure_keeps_the_token(): void
    {
        config(['tapcard.push.fcm_credentials' => $this->credentials()]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test']),
            'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503),
        ]);
        $user = $this->makeUser();
        $d = $this->device($user->id, 'device-a');

        try {
            $this->notify($user->id);
        } catch (\Throwable) {
            // antrean sync: release() di luar worker boleh melempar; yang diuji: token tetap ada
        }

        $this->assertSame('device-a', $d->fresh()->push_token);
    }
}
