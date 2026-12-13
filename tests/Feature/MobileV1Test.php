<?php

namespace Tests\Feature;

use App\Actions\Cards\ShareQr;
use App\Enums\CardStatus;
use App\Models\Card;
use App\Models\Connection;
use App\Models\Notification;
use App\Models\Tap;
use App\Models\User;
use App\Support\Mobile\MobileAuth;
use App\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** API aplikasi native /api/mobile/v1: bootstrap, kartu, berbagi, scan, kotak masuk, koneksi, sinkron offline (bearer, tanpa sesi). */
class MobileV1Test extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function url(string $path): string
    {
        return $this->host('app', '/api/mobile/v1'.$path);
    }

    /** Panggilan sebagai pengguna lewat token bearer (guard dikosongkan antar-panggilan seperti MobileAuthTest). */
    private function as(User $user, string $method, string $path, array $data = [], array $headers = [])
    {
        $this->app['auth']->forgetGuards();
        $token = MobileAuth::issue($user, 'Pixel 8', 'android')['token'];

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, $this->url($path), $data, $headers);
    }

    private function digitalOf(User $u): Card
    {
        return Card::acrossTenants()->where(['holder_user_id' => $u->id, 'form' => 'digital'])->firstOrFail();
    }

    private function connections()
    {
        return Connection::withoutGlobalScope(TenantScope::class);
    }

    public function test_bootstrap_has_the_stable_shape_and_lists_digital_and_physical_cards(): void
    {
        $rina = $this->makeUser();
        $physical = $this->makeCard(CardStatus::Active, $rina);
        $digital = $this->digitalOf($rina);

        $res = $this->as($rina, 'GET', '/bootstrap', headers: ['X-App-Version' => '1.0.0'])->assertOk()
            ->assertJsonStructure(['data' => [
                'user' => ['id', 'name', 'email', 'handle'],
                'workspace' => ['name', 'type', 'slug', 'plan'],
                'app' => ['min_version', 'latest_version', 'outdated', 'update_available'],
                'features' => ['push', 'nfc_write', 'dynamic_qr', 'scan_save', 'connections'],
                'device' => ['push_registered'],
                'counts' => ['unread_notifications', 'new_leads_7d'],
                'cards' => [['id', 'kind', 'label', 'serial', 'status', 'tap_url', 'share_url', 'thumbnail' => ['name', 'orientation'], 'updated_at']],
            ], 'meta' => ['server_time']])
            ->assertJsonPath('data.user.email', 'rina@example.com')
            ->assertJsonPath('data.app.outdated', false);

        $cards = collect($res->json('data.cards'))->keyBy('id');
        $this->assertCount(2, $cards);
        $this->assertSame('digital', $cards[$digital->card_token]['kind']);
        $this->assertSame('physical', $cards[$physical->card_token]['kind']);
        $this->assertSame($physical->serial(), $cards[$physical->card_token]['serial']);
        $this->assertMatchesRegularExpression('/^TC-[0-9A-Z]{4}-[0-9A-Z]{4}$/', $cards[$physical->card_token]['serial']);
        $this->assertSame('digital', $res->json('data.cards.0.kind'), 'kartu digital tampil pertama');
        $this->assertStringContainsString("/c/{$physical->card_token}", $cards[$physical->card_token]['tap_url']);
    }

    public function test_requires_a_token_and_has_its_own_rate_limit_bucket(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson($this->url('/bootstrap'))->assertUnauthorized();

        $this->assertNotNull(RateLimiter::limiter('mobile-v1'), 'ember batas laju khusus aplikasi terdaftar');
        foreach (['mobile.v1.bootstrap', 'mobile.v1.cards', 'mobile.v1.scan', 'mobile.v1.sync'] as $name) {
            $this->assertContains('throttle:mobile-v1', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }

    public function test_card_detail_for_digital_and_physical_and_other_users_card_is_404(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $physical = $this->makeCard(CardStatus::Active, $rina);
        $digital = $this->digitalOf($rina);
        $budiCard = $this->makeCard(CardStatus::Active, $budi);

        $d = $this->as($rina, 'GET', "/cards/{$digital->card_token}")->assertOk()
            ->assertJsonStructure(['data' => ['id', 'kind', 'profile' => ['display_name', 'fields'], 'visual' => ['orientation', 'front', 'back'],
                'qr' => ['url', 'payload', 'rotates', 'expires_at'], 'nfc' => ['mode', 'url'], 'stats' => ['taps_7', 'taps_30'], 'links' => ['share', 'vcard']]])
            ->assertJsonPath('data.kind', 'digital')->assertJsonPath('data.nfc.mode', 'emulate')->json('data');
        $rotates = ShareQr::rotationDays($digital) !== null; // paket Free: QR berganti tiap periode
        $this->assertSame($rotates, $d['qr']['rotates']);
        $this->assertSame($rotates, $d['qr']['expires_at'] !== null);

        $p = $this->as($rina, 'GET', "/cards/{$physical->card_token}")->assertOk()
            ->assertJsonPath('data.kind', 'physical')->assertJsonPath('data.nfc.mode', 'read_only')->assertJsonPath('data.nfc.url', null)
            ->assertJsonPath('data.qr.rotates', false)->json('data');
        $this->assertStringContainsString("/c/{$physical->card_token}", $p['qr']['url']);

        config(['tapcard.mobile.nfc_write' => true]);
        $this->as($rina, 'GET', "/cards/{$physical->card_token}")->assertOk()->assertJsonPath('data.nfc.mode', 'write')
            ->assertJsonPath('data.nfc.url', null) // URL berkunci chip hanya lewat write-session (dibatasi & diaudit)
            ->assertJsonStructure(['data' => ['nfc' => ['write_session_url'], 'render' => ['qr_svg', 'qr_png', 'image_front', 'image_back']]]);

        // kartu milik orang lain: 404 di detail, QR, dan berbagi; tidak muncul di daftar
        $this->as($rina, 'GET', "/cards/{$budiCard->card_token}")->assertNotFound();
        $this->as($rina, 'GET', "/cards/{$budiCard->card_token}/qr")->assertNotFound();
        $this->as($rina, 'POST', "/cards/{$budiCard->card_token}/share")->assertNotFound();
        $this->assertNotContains($budiCard->card_token, collect($this->as($rina, 'GET', '/cards')->assertOk()->json('data'))->pluck('id')->all());
    }

    public function test_get_endpoints_support_etag_revalidation(): void
    {
        $rina = $this->makeUser();
        $first = $this->as($rina, 'GET', '/cards')->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->as($rina, 'GET', '/cards', headers: ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_share_returns_targets_and_records_the_share_event(): void
    {
        $rina = $this->makeUser();
        $card = $this->digitalOf($rina);

        $r = $this->as($rina, 'POST', "/cards/{$card->card_token}/share", ['channel' => 'whatsapp'])->assertOk()
            ->assertJsonStructure(['data' => ['link', 'qr' => ['url', 'payload', 'expires_at'], 'vcard_url', 'text', 'whatsapp_url', 'sms_url', 'email_url']])->json('data');
        $this->assertStringEndsWith("/c/{$card->card_token}?src=link", $r['link']);
        $this->assertStringStartsWith('https://wa.me/?text=', $r['whatsapp_url']);
        $this->assertDatabaseHas('product_events', ['name' => 'card_shared', 'user_id' => $rina->id]);

        $this->as($rina, 'POST', "/cards/{$card->card_token}/share", ['channel' => 'bogus'])->assertStatus(422);
        $this->as($rina, 'GET', "/cards/{$card->card_token}/qr")->assertOk()->assertJsonPath('data.rotates', ShareQr::rotationDays($card) !== null);
    }

    public function test_scan_preview_resolves_a_public_profile_without_recording_a_tap_or_saving(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $budiCard = $this->makeCard(CardStatus::Active, $budi);
        $rinaCard = $this->makeCard(CardStatus::Active, $rina);

        foreach ([$budiCard->qrUrl(), 'tc·'.strtolower($budiCard->formattedShortCode())] as $value) {
            $this->as($rina, 'POST', '/scan', ['value' => $value])->assertOk()
                ->assertJsonPath('data.kind', 'tapcard')->assertJsonPath('data.state', 'profile')
                ->assertJsonPath('data.preview.name', 'Budi Santoso')->assertJsonPath('data.saveable', true)->assertJsonPath('data.own_card', false)
                ->assertJsonStructure(['data' => ['token', 'tap_url', 'preview' => ['name', 'title', 'company', 'avatar_url', 'contacts']]]);
        }
        $this->assertSame(0, Tap::withoutGlobalScope(TenantScope::class)->where('card_id', $budiCard->id)->count(), 'pratinjau tidak mencatat tap');
        $this->assertSame(0, $this->connections()->count(), 'pratinjau tidak menyimpan apa pun');

        $this->as($rina, 'POST', '/scan', ['value' => $rinaCard->qrUrl()])->assertOk()->assertJsonPath('data.own_card', true)->assertJsonPath('data.saveable', false);
        $this->as($rina, 'POST', '/scan', ['value' => 'https://kartu-lain.com/u/andi'])->assertOk()->assertJsonPath('data.kind', 'external')->assertJsonPath('data.needs_name', true);
        $this->as($rina, 'POST', '/scan', ['value' => 'ZZZZZZZZzz'])->assertNotFound()->assertJsonPath('error.code', 'card_not_found');
        $this->as($rina, 'POST', '/scan', [])->assertStatus(422);
    }

    public function test_scan_save_creates_a_lead_notifies_the_owner_and_inbox_can_be_read(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $budiCard = $this->makeCard(CardStatus::Active, $budi);

        $this->as($rina, 'POST', '/scan/save', ['value' => $budiCard->qrUrl(), 'tags' => ['expo']])->assertCreated()
            ->assertJsonPath('data.kind', 'tapcard')->assertJsonPath('data.connection.name', 'Budi Santoso')->assertJsonPath('data.connection.source', 'scan_tapcard');
        $this->assertSame(1, $this->connections()->where('captured_by_user_id', $rina->id)->count());
        $this->as($rina, 'POST', '/scan/save', ['value' => $budiCard->qrUrl()])->assertOk()->assertJsonPath('data.duplicate', true);
        $this->assertSame(1, $this->connections()->count());

        $this->as($rina, 'POST', '/scan/save', ['value' => 'https://kartu-lain.com/u/andi'])->assertStatus(422)->assertJsonPath('error.code', 'name_required');
        $this->as($rina, 'POST', '/scan/save', ['value' => $this->digitalOf($rina)->qrUrl()])->assertStatus(422)->assertJsonPath('error.code', 'own_card');

        // koneksi terbaru (ringan) milik Rina
        $list = $this->as($rina, 'GET', '/connections')->assertOk()->assertJsonPath('data.0.name', 'Budi Santoso')->assertJsonPath('meta.has_more', false)->json('data.0');
        $this->assertSame(['id', 'name', 'company', 'job_title', 'email', 'phone', 'source', 'stage', 'created_at'], array_keys($list));

        // Budi diberi tahu "menyimpan Anda" → kotak masuk + tandai dibaca
        $this->assertSame(1, Notification::where('user_id', $budi->id)->where('type', 'saved_back')->count());
        $inbox = $this->as($budi, 'GET', '/inbox')->assertOk()->assertJsonPath('meta.has_more', false);
        $item = collect($inbox->json('data'))->firstWhere('type', 'saved_back');
        $this->assertNotNull($item);
        $this->assertFalse($item['read']);
        $unread = $inbox->json('meta.unread');
        $this->assertGreaterThanOrEqual(1, $unread);
        $this->as($budi, 'GET', '/bootstrap')->assertJsonPath('data.counts.unread_notifications', $unread);
        $this->as($budi, 'POST', '/inbox/read', ['ids' => [$item['id']]])->assertOk()->assertJsonPath('data.updated', 1);
        $after = $this->as($budi, 'GET', '/inbox')->assertJsonPath('meta.unread', $unread - 1);
        $this->assertTrue(collect($after->json('data'))->firstWhere('id', $item['id'])['read']);
    }

    public function test_sync_is_idempotent_per_client_id_and_reports_per_item_results(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $budiCard = $this->makeCard(CardStatus::Active, $budi);
        $batch = ['items' => [
            ['client_id' => 'off-1', 'type' => 'scan_save', 'payload' => ['value' => $budiCard->qrUrl()]],
            ['client_id' => 'off-2', 'type' => 'scan_save', 'payload' => ['value' => $this->digitalOf($rina)->qrUrl()]],
            ['client_id' => 'off-3', 'type' => 'read', 'payload' => []],
        ]];

        $first = $this->as($rina, 'POST', '/sync', $batch)->assertOk()->json('data.results');
        $this->assertSame(['ok', 'error', 'ok'], array_column($first, 'status'));
        $this->assertFalse($first[0]['replayed']);
        $this->assertSame('own_card', $first[1]['error']['code']);
        $this->assertSame('Budi Santoso', $first[0]['result']['connection']['name']);
        $this->assertSame(1, $this->connections()->count());

        // kirim ulang batch yang sama: tidak menggandakan lead; butir sukses diputar ulang, butir gagal diproses lagi (dan gagal sama)
        $again = $this->as($rina, 'POST', '/sync', $batch)->assertOk()->json('data.results');
        $this->assertTrue($again[0]['replayed']);
        $this->assertSame($first[0]['result']['connection']['id'], $again[0]['result']['connection']['id']);
        $this->assertFalse($again[1]['replayed']);
        $this->assertSame('error', $again[1]['status']);
        $this->assertSame(1, $this->connections()->count(), 'client_id yang sama dua kali → satu lead');
        $this->assertSame(2, DB::table('mobile_sync_receipts')->where('user_id', $rina->id)->count());

        // client_id kembar dalam satu batch tetap satu lead
        $dup = ['items' => [
            ['client_id' => 'off-9', 'type' => 'scan_save', 'payload' => ['value' => 'https://kartu-lain.com/u/andi', 'name' => 'Andi']],
            ['client_id' => 'off-9', 'type' => 'scan_save', 'payload' => ['value' => 'https://kartu-lain.com/u/andi', 'name' => 'Andi']],
        ]];
        $r = $this->as($rina, 'POST', '/sync', $dup)->assertOk()->json('data.results');
        $this->assertFalse($r[0]['replayed']);
        $this->assertTrue($r[1]['replayed']);
        $this->assertSame(2, $this->connections()->count());
    }

    public function test_sync_validates_batch_limits(): void
    {
        $rina = $this->makeUser();
        $item = fn (int $i) => ['client_id' => "c$i", 'type' => 'read', 'payload' => []];

        $this->as($rina, 'POST', '/sync', ['items' => array_map($item, range(1, 51))])->assertStatus(422);
        $this->as($rina, 'POST', '/sync', ['items' => []])->assertStatus(422);
        $this->as($rina, 'POST', '/sync', ['items' => [['client_id' => 'x', 'type' => 'nuke', 'payload' => []]]])->assertStatus(422);
        $this->as($rina, 'POST', '/sync', ['items' => array_map($item, range(1, 50))])->assertOk()->assertJsonCount(50, 'data.results');
    }

    public function test_prune_removes_only_sync_receipts_older_than_30_days(): void
    {
        $rina = $this->makeUser();
        $row = fn (string $client, $at) => ['user_id' => $rina->id, 'client_id' => $client, 'type' => 'read', 'result' => '{}', 'created_at' => $at];
        DB::table('mobile_sync_receipts')->insert([$row('old-1', now()->subDays(31)), $row('old-2', now()->subDays(90)), $row('fresh', now()->subDays(29))]);

        $this->artisan('tapcard:prune')->assertSuccessful();

        $this->assertSame(['fresh'], DB::table('mobile_sync_receipts')->pluck('client_id')->all());
    }
}
