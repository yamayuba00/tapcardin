<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Models\AuditLog;
use App\Models\Card;
use App\Models\MobileToken;
use App\Models\User;
use App\Support\Mobile\MobileAuth;
use App\Support\Mobile\SvgRasterizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** /api/mobile/v1 — aksi kartu, X-Device-Id, tulis NFC, paket offline, gambar yang dirender server, dan spesifikasi OpenAPI. */
class MobileV1ActionsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function url(string $path): string
    {
        return $this->host('app', '/api/mobile/v1'.$path);
    }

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

    private function reload(Card $card): Card
    {
        return Card::acrossTenants()->findOrFail($card->id);
    }

    private function history(Card $card, string $to): int
    {
        return DB::table('card_status_history')->where('card_id', $card->id)->where('to_status', $to)->count();
    }

    private function audits(string $action, Card $card): int
    {
        return AuditLog::where('action', $action)->where('subject_type', 'Card')->where('subject_id', $card->id)->count();
    }

    // ── aksi kartu ──

    public function test_lost_found_pause_resume_use_the_web_flow_and_are_idempotent(): void
    {
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);
        $id = $card->card_token;

        $this->as($rina, 'POST', "/cards/$id/pause")->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonPath('data.id', $id)
            ->assertJsonStructure(['data' => ['visual', 'qr', 'nfc', 'render']]);
        $this->as($rina, 'POST', "/cards/$id/pause")->assertOk()->assertJsonPath('data.status', 'paused');
        $this->assertSame(1, $this->history($card, 'paused'), 'jeda berulang tidak menggandakan riwayat');

        $this->as($rina, 'POST', "/cards/$id/resume")->assertOk()->assertJsonPath('data.status', 'active');
        $this->as($rina, 'POST', "/cards/$id/resume")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame(1, $this->history($card, 'active'));

        $this->as($rina, 'POST', "/cards/$id/lost")->assertOk()->assertJsonPath('data.status', 'lost');
        $this->as($rina, 'POST', "/cards/$id/lost")->assertOk()->assertJsonPath('data.status', 'lost');
        $this->assertSame(1, $this->history($card, 'lost'));
        $this->assertSame(1, AuditLog::where('action', 'card.status_changed')->where('subject_id', $card->id)->where('after->status', 'lost')->count());
        $this->assertNotNull($this->reload($card)->lost_at);

        // kartu hilang: resume ditolak jelas, jeda tidak diizinkan oleh aturan transisi web
        $this->as($rina, 'POST', "/cards/$id/resume")->assertStatus(409)->assertJsonPath('error.code', 'card_lost');
        $this->as($rina, 'POST', "/cards/$id/pause")->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');

        $this->as($rina, 'POST', "/cards/$id/found")->assertOk()->assertJsonPath('data.status', 'active');
        $this->as($rina, 'POST', "/cards/$id/found")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertNull($this->reload($card)->lost_at);

        // kartu yang dijeda bukan "hilang"
        $this->as($rina, 'POST', "/cards/$id/pause")->assertOk();
        $this->as($rina, 'POST', "/cards/$id/found")->assertStatus(409)->assertJsonPath('error.code', 'card_not_lost');
    }

    public function test_digital_card_can_pause_but_not_be_reported_lost(): void
    {
        $rina = $this->makeUser();
        $digital = $this->digitalOf($rina);

        $this->as($rina, 'POST', "/cards/{$digital->card_token}/lost")->assertStatus(422)->assertJsonPath('error.code', 'card_digital');
        $this->as($rina, 'POST', "/cards/{$digital->card_token}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
        $this->as($rina, 'POST', "/cards/{$digital->card_token}/resume")->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_card_actions_on_someone_elses_card_are_404_and_change_nothing(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $budiCard = $this->makeCard(CardStatus::Active, $budi);

        foreach (['lost', 'found', 'pause', 'resume'] as $action) {
            $this->as($rina, 'POST', "/cards/{$budiCard->card_token}/$action")->assertNotFound();
        }
        $this->as($rina, 'PATCH', "/cards/{$budiCard->card_token}", ['label' => 'Curian'])->assertNotFound();
        $fresh = $this->reload($budiCard);
        $this->assertSame(CardStatus::Active, $fresh->status);
        $this->assertNotSame('Curian', $fresh->label);
    }

    public function test_patch_changes_only_the_label(): void
    {
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);

        $this->as($rina, 'PATCH', "/cards/{$card->card_token}", ['label' => '  Kartu kantor '])->assertOk()->assertJsonPath('data.label', 'Kartu kantor');
        $this->as($rina, 'PATCH', "/cards/{$card->card_token}", ['label' => str_repeat('a', 41)])->assertStatus(422);
        $this->as($rina, 'PATCH', "/cards/{$card->card_token}", ['label' => null, 'status' => 'lost'])->assertOk()->assertJsonPath('data.label', null)->assertJsonPath('data.status', 'active');
        $this->as($rina, 'PATCH', "/cards/{$card->card_token}", [])->assertStatus(422);
    }

    public function test_activate_with_code_is_idempotent_and_wrong_codes_are_counted(): void
    {
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $card = $this->makeCard(CardStatus::Unclaimed);
        $id = $card->card_token;

        $this->as($budi, 'POST', "/cards/$id/activate")->assertStatus(422)->assertJsonPath('error.code', 'activation_code_required');
        $this->as($budi, 'POST', "/cards/$id/activate", ['code' => 'WRONGONE'])->assertStatus(422)->assertJsonPath('error.code', 'activation_code_invalid');
        $this->assertSame(1, $this->reload($card)->activation_attempts);

        $this->as($budi, 'POST', "/cards/$id/activate", ['code' => self::ACTIVATION_CODE])->assertOk()
            ->assertJsonPath('data.id', $id)->assertJsonPath('data.status', 'active')->assertJsonPath('meta.already_active', false);
        $this->assertSame($budi->id, $this->reload($card)->holder_user_id);
        $this->assertSame(1, $this->history($card, 'active'));

        $this->as($budi, 'POST', "/cards/$id/activate", ['code' => self::ACTIVATION_CODE])->assertOk()->assertJsonPath('meta.already_active', true);
        $this->assertSame(1, $this->history($card, 'active'), 'aktivasi ulang tidak mengubah apa pun');

        // pengguna lain tidak bisa mengaktifkan kartu yang sudah aktif milik Budi
        $rina = $this->makeUser();
        $this->as($rina, 'POST', "/cards/$id/activate", ['code' => self::ACTIVATION_CODE])->assertNotFound()->assertJsonPath('error.code', 'card_not_activatable');
    }

    public function test_activate_by_the_buyer_needs_no_code_and_five_wrong_codes_lock_the_card(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $bought = $this->makeCard(CardStatus::Unclaimed, buyer: $rina);
        $this->as($rina, 'POST', "/cards/{$bought->card_token}/activate")->assertOk()->assertJsonPath('data.status', 'active');

        $locked = $this->makeCard(CardStatus::Unclaimed);
        foreach (range(1, 4) as $_) {
            $this->as($budi, 'POST', "/cards/{$locked->card_token}/activate", ['code' => 'WRONGONE'])->assertJsonPath('error.code', 'activation_code_invalid');
        }
        $this->as($budi, 'POST', "/cards/{$locked->card_token}/activate", ['code' => 'WRONGONE'])->assertStatus(423)->assertJsonPath('error.code', 'activation_locked');
    }

    // ── X-Device-Id ──

    public function test_device_id_is_stored_updated_exposed_and_invalid_values_are_ignored(): void
    {
        $rina = $this->makeUser();
        $token = MobileAuth::issue($rina, 'Pixel 8', 'android', '1.0.0', 'device-AAAA.1111')['token'];
        $row = fn () => MobileToken::where('token_hash', MobileAuth::hash($token))->firstOrFail();
        $this->assertSame('device-AAAA.1111', $row()->device_id, 'tersimpan saat login');

        $call = function (array $headers) use ($token) {
            $this->app['auth']->forgetGuards();

            return $this->withHeader('Authorization', 'Bearer '.$token)->getJson($this->host('app', '/api/mobile/devices'), $headers);
        };

        $call(['X-Device-Id' => 'bad id!'])->assertOk();           // tidak sah (spasi, tanda seru)
        $call(['X-Device-Id' => 'short'])->assertOk();             // terlalu pendek
        $call(['X-Device-Id' => str_repeat('a', 65)])->assertOk(); // terlalu panjang
        $this->assertSame('device-AAAA.1111', $row()->device_id, 'nilai tidak sah diabaikan');

        $list = $call(['X-Device-Id' => 'device-BBBB_2222'])->assertOk()->json('data');
        $this->assertSame('device-BBBB_2222', $row()->device_id, 'berubah saat dipakai dari ID baru');
        $this->assertSame('device-BBBB_2222', collect($list)->firstWhere('current', true)['device_id']);

        $this->assertNull(MobileAuth::deviceId(Request::create('/x')));
        $this->assertSame('abcdefgh', MobileAuth::deviceId(Request::create('/x', server: ['HTTP_X_DEVICE_ID' => 'abcdefgh'])));
    }

    public function test_rate_limiter_is_keyed_by_user_and_device_with_a_per_user_ceiling(): void
    {
        $rina = $this->makeUser();
        $limiter = RateLimiter::limiter('mobile-v1');
        $limitsFor = function (?string $device) use ($rina, $limiter) {
            $req = Request::create('/api/mobile/v1/cards');
            $device && $req->headers->set('X-Device-Id', $device);
            $req->setUserResolver(fn () => $rina);

            return $limiter($req);
        };

        $a = $limitsFor('device-AAAA1111');
        $b = $limitsFor('device-BBBB2222');
        $none = $limitsFor(null);

        $this->assertCount(2, $a);
        $this->assertNotSame($a[0]->key, $b[0]->key, 'ember per perangkat berbeda');
        $this->assertStringContainsString('device-AAAA1111', $a[0]->key);
        $this->assertSame($a[1]->key, $b[1]->key, 'batas atas per pengguna sama untuk semua perangkat');
        $this->assertGreaterThan($a[0]->maxAttempts, $a[1]->maxAttempts, 'batas pengguna lebih longgar dari batas perangkat');
        $this->assertCount(1, $none, 'tanpa ID perangkat: hanya ember pengguna');
        $this->assertSame($none[0]->key, $a[1]->key);
        $this->assertStringStartsWith('mv1:ip:', $limiter(Request::create('/api/mobile/v1/cards'))->key);
    }

    // ── tulis NFC ──

    public function test_nfc_write_endpoints_are_403_when_the_flag_is_off(): void
    {
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);

        $this->as($rina, 'POST', "/cards/{$card->card_token}/nfc/write-session")->assertForbidden()->assertJsonPath('error.code', 'nfc_write_disabled');
        $this->as($rina, 'POST', "/cards/{$card->card_token}/nfc/write-confirm", ['session' => 'x'])->assertForbidden()->assertJsonPath('error.code', 'nfc_write_disabled');
        $this->as($rina, 'GET', "/cards/{$card->card_token}")->assertJsonPath('data.nfc.mode', 'read_only')->assertJsonPath('data.nfc.url', null);
        $this->assertSame(0, $this->audits('card.nfc_write_session', $card));
    }

    public function test_nfc_write_session_releases_the_chip_url_audits_every_time_and_is_capped_per_day(): void
    {
        config(['tapcard.mobile.nfc_write' => true, 'tapcard.mobile.nfc_write_per_day' => 2]);
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $card = $this->makeCard(CardStatus::Active, $rina);
        $id = $card->card_token;

        $first = $this->as($rina, 'POST', "/cards/$id/nfc/write-session", [], ['X-Device-Id' => 'device-AAAA1111'])->assertOk()
            ->assertJsonPath('data.url', $card->chipUrl())->assertJsonPath('data.key_included', true)->assertJsonPath('meta.remaining_today', 1)
            ->assertJsonStructure(['data' => ['url', 'key_included', 'expires_at', 'session']])->json('data');
        $this->assertStringContainsString('?k='.$card->chipKey(), $first['url']);
        $this->assertSame(1, $this->audits('card.nfc_write_session', $card));
        $this->assertSame('device-AAAA1111', AuditLog::where('action', 'card.nfc_write_session')->first()->after['device_id']);

        $second = $this->as($rina, 'POST', "/cards/$id/nfc/write-session")->assertOk()->assertJsonPath('meta.remaining_today', 0)->json('data');
        $this->as($rina, 'POST', "/cards/$id/nfc/write-session")->assertStatus(429)->assertJsonPath('error.code', 'nfc_write_limit')->assertJsonPath('error.limit', 2);
        $this->assertSame(2, $this->audits('card.nfc_write_session', $card), 'sesi yang ditolak tidak diaudit');

        // konfirmasi: idempoten, diaudit sekali; sesi palsu / milik kartu atau pengguna lain ditolak
        $this->as($rina, 'POST', "/cards/$id/nfc/write-confirm", ['session' => $first['session']])->assertOk()->assertJsonPath('data.confirmed', true)->assertJsonPath('data.already_confirmed', false);
        $this->as($rina, 'POST', "/cards/$id/nfc/write-confirm", ['session' => $first['session']])->assertOk()->assertJsonPath('data.already_confirmed', true);
        $this->assertSame(1, $this->audits('card.nfc_write_confirmed', $card));
        $this->as($rina, 'POST', "/cards/$id/nfc/write-confirm", ['session' => $second['session'].'x'])->assertStatus(422)->assertJsonPath('error.code', 'nfc_session_invalid');
        $this->as($rina, 'POST', "/cards/$id/nfc/write-confirm", ['session' => 'bukan-sesi'])->assertStatus(422)->assertJsonPath('error.code', 'nfc_session_invalid');
        $this->as($rina, 'POST', "/cards/$id/nfc/write-confirm", [])->assertStatus(422);

        $other = $this->makeCard(CardStatus::Active, $rina);
        $this->as($rina, 'POST', "/cards/{$other->card_token}/nfc/write-confirm", ['session' => $first['session']])->assertStatus(422)->assertJsonPath('error.code', 'nfc_session_invalid');

        // 24 jam kemudian jatah kembali; sesi kedaluwarsa tidak bisa dikonfirmasi
        $this->travel(11)->minutes();
        $this->as($rina, 'POST', "/cards/$id/nfc/write-confirm", ['session' => $second['session']])->assertStatus(422)->assertJsonPath('error.code', 'nfc_session_invalid');
        $this->travel(25)->hours();
        $this->as($rina, 'POST', "/cards/$id/nfc/write-session")->assertOk();

        // kartu orang lain 404
        $this->as($budi, 'POST', "/cards/$id/nfc/write-session")->assertNotFound();
    }

    public function test_nfc_write_session_rejects_digital_lost_and_paused_cards_and_get_card_never_leaks_the_chip_url(): void
    {
        config(['tapcard.mobile.nfc_write' => true]);
        $rina = $this->makeUser();
        $physical = $this->makeCard(CardStatus::Active, $rina);
        $lost = $this->makeCard(CardStatus::Lost, $rina);
        $paused = $this->makeCard(CardStatus::Paused, $rina);

        $this->as($rina, 'POST', "/cards/{$this->digitalOf($rina)->card_token}/nfc/write-session")->assertStatus(422)->assertJsonPath('error.code', 'card_digital');
        $this->as($rina, 'POST', "/cards/{$lost->card_token}/nfc/write-session")->assertStatus(409)->assertJsonPath('error.code', 'card_not_active');
        $this->as($rina, 'POST', "/cards/{$paused->card_token}/nfc/write-session")->assertStatus(409);
        $this->assertSame(0, AuditLog::where('action', 'card.nfc_write_session')->count());

        $res = $this->as($rina, 'GET', "/cards/{$physical->card_token}")->assertOk()->assertJsonPath('data.nfc.mode', 'write')->assertJsonPath('data.nfc.url', null);
        $this->assertStringEndsWith("/cards/{$physical->card_token}/nfc/write-session", $res->json('data.nfc.write_session_url'));
        $this->assertStringNotContainsString($physical->chipKey(), $res->getContent());
        $this->as($rina, 'GET', "/cards/{$lost->card_token}")->assertJsonPath('data.nfc.mode', 'read_only');
    }

    // ── paket offline ──

    public function test_offline_pack_has_everything_to_show_the_card_and_revalidates_with_etag(): void
    {
        $rina = $this->makeUser();
        $physical = $this->makeCard(CardStatus::Active, $rina);

        $res = $this->as($rina, 'GET', "/cards/{$physical->card_token}/offline")->assertOk()
            ->assertJsonStructure(['data' => ['version', 'id', 'kind', 'serial', 'status', 'usable', 'name', 'visual' => ['orientation', 'front', 'back'],
                'svg' => ['front', 'back'], 'qr' => ['url', 'svg', 'rotates', 'expires_at'], 'vcard', 'share' => ['link', 'text', 'vcard_url'], 'cache_until']]);
        $d = $res->json('data');
        $this->assertSame($physical->serial(), $d['serial']);
        $this->assertTrue($d['usable']);
        $this->assertStringStartsWith('BEGIN:VCARD', $d['vcard']);
        $this->assertStringContainsString('VERSION:3.0', $d['vcard']);
        $this->assertStringContainsString('FN:Rina Saputra', $d['vcard']);
        $this->assertStringStartsWith('<svg', $d['qr']['svg']);
        $this->assertStringStartsWith('<svg', $d['svg']['front']);
        $this->assertStringContainsString("/c/{$physical->card_token}", $d['qr']['url']);
        $this->assertStringContainsString($d['share']['link'], $d['share']['text']);
        $this->assertNull($d['cache_until'], 'QR permanen: tanpa batas simpan');

        $etag = $res->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->as($rina, 'GET', "/cards/{$physical->card_token}/offline", headers: ['If-None-Match' => $etag])->assertStatus(304);

        // perubahan kartu → versi baru, ETag berubah
        $this->as($rina, 'PATCH', "/cards/{$physical->card_token}", ['label' => 'Baru'])->assertOk();
        $after = $this->as($rina, 'GET', "/cards/{$physical->card_token}/offline", headers: ['If-None-Match' => $etag])->assertOk();
        $this->assertNotSame($d['version'], $after->json('data.version'));
        $this->assertSame('Baru', $after->json('data.label'));

        // kartu dijeda: tidak lagi dipakai (tanpa QR/vCard/berbagi)
        $this->as($rina, 'POST', "/cards/{$physical->card_token}/pause")->assertOk();
        $this->as($rina, 'GET', "/cards/{$physical->card_token}/offline")->assertOk()
            ->assertJsonPath('data.usable', false)->assertJsonPath('data.qr', null)->assertJsonPath('data.vcard', null)->assertJsonPath('data.share', null);
    }

    public function test_rotating_digital_pack_reports_expiry_as_cache_until_and_other_users_card_is_404(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi Santoso');
        $digital = $this->digitalOf($rina);

        $d = $this->as($rina, 'GET', "/cards/{$digital->card_token}/offline")->assertOk()->json('data');
        $this->assertSame($d['qr']['expires_at'], $d['cache_until']);
        $this->assertSame($d['qr']['expires_at'] !== null, $d['qr']['rotates']);
        $this->as($budi, 'GET', "/cards/{$digital->card_token}/offline")->assertNotFound();
    }

    public function test_offline_bundle_lists_all_cards_and_supports_since_and_have(): void
    {
        $rina = $this->makeUser();
        $physical = $this->makeCard(CardStatus::Active, $rina);
        $digital = $this->digitalOf($rina);
        $this->makeCard(CardStatus::Active, $this->makeUser('budi@example.com', 'Budi Santoso'));

        $all = $this->as($rina, 'GET', '/offline')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.returned', 2);
        $packs = collect($all->json('data'))->keyBy('id');
        $this->assertEqualsCanonicalizing([$physical->card_token, $digital->card_token], $packs->keys()->all());
        $this->assertEqualsCanonicalizing([$physical->card_token, $digital->card_token], $all->json('meta.ids'));
        $this->assertNotEmpty($packs[$physical->card_token]['version']);

        $future = now()->addDay()->toIso8601String();
        $this->as($rina, 'GET', '/offline?since='.urlencode($future))->assertOk()
            ->assertJsonPath('meta.returned', 0)->assertJsonPath('meta.total', 2)->assertJsonCount(0, 'data');
        $this->assertEqualsCanonicalizing([$physical->card_token, $digital->card_token], $this->as($rina, 'GET', '/offline?since='.urlencode(now()->subYear()->toIso8601String()))->json('meta.ids'));
        $this->as($rina, 'GET', '/offline?since='.urlencode(now()->subYear()->toIso8601String()))->assertJsonPath('meta.returned', 2);
        $this->as($rina, 'GET', '/offline?since=bukan-tanggal')->assertStatus(422);

        $have = $this->as($rina, 'GET', "/offline?have[{$physical->card_token}]=".$packs[$physical->card_token]['version'])->assertOk()->assertJsonPath('meta.returned', 1);
        $this->assertSame($digital->card_token, $have->json('data.0.id'));
    }

    // ── gambar yang dirender server ──

    public function test_qr_svg_is_a_valid_svg_with_etag_and_rotation_aware_cache(): void
    {
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);

        $res = $this->as($rina, 'GET', "/cards/{$card->card_token}/qr.svg")->assertOk();
        $this->assertStringContainsString('image/svg+xml', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=86400', $res->headers->get('Cache-Control'));
        $svg = $res->getContent();
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertTrue((new \DOMDocument)->loadXML($svg), 'SVG berupa XML valid');
        $this->assertStringContainsString('<path', $svg);
        $this->assertStringNotContainsString('currentColor', $svg);
        $this->as($rina, 'GET', "/cards/{$card->card_token}/qr.svg", headers: ['If-None-Match' => $res->headers->get('ETag')])->assertStatus(304);

        // QR digital Free berganti periode: max-age tidak melewati expires_at
        $digital = $this->digitalOf($rina);
        $d = $this->as($rina, 'GET', "/cards/{$digital->card_token}/qr.svg")->assertOk();
        preg_match('/max-age=(\d+)/', $d->headers->get('Cache-Control'), $m);
        $qr = $this->as($rina, 'GET', "/cards/{$digital->card_token}/qr")->json('data');
        if ($qr['expires_at']) {
            $this->assertLessThanOrEqual(now()->diffInSeconds($qr['expires_at'], false) + 1, (int) $m[1]);
        }

        $this->as($rina, 'POST', "/cards/{$card->card_token}/pause")->assertOk();
        $this->as($rina, 'GET', "/cards/{$card->card_token}/qr.svg")->assertStatus(409)->assertJsonPath('error.code', 'card_not_active');
        $this->as($this->makeUser('budi@example.com', 'Budi Santoso'), 'GET', "/cards/{$card->card_token}/qr.svg")->assertNotFound();
    }

    public function test_qr_png_has_png_magic_bytes_and_respects_size_bounds(): void
    {
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);
        $path = "/cards/{$card->card_token}/qr.png";

        $res = $this->as($rina, 'GET', $path)->assertOk();
        $this->assertStringContainsString('image/png', $res->headers->get('Content-Type'));
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($res->getContent(), 0, 8));
        $this->assertSame(512, getimagesizefromstring($res->getContent())[0], 'ukuran bawaan 512 px');

        $this->assertSame([128, 128], array_slice(getimagesizefromstring($this->as($rina, 'GET', $path.'?size=128')->assertOk()->getContent()), 0, 2));
        $this->assertSame(1024, getimagesizefromstring($this->as($rina, 'GET', $path.'?size=1024')->assertOk()->getContent())[0]);
        foreach ([127, 1025, 0, -5, 'abc'] as $bad) {
            $this->as($rina, 'GET', $path.'?size='.$bad)->assertStatus(422);
        }
        $this->as($rina, 'GET', $path, headers: ['If-None-Match' => $res->headers->get('ETag')])->assertStatus(304);
    }

    public function test_generic_qr_renders_only_urls_on_our_own_hosts(): void
    {
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);

        $svg = $this->as($rina, 'GET', '/qr.svg?data='.urlencode($card->qrUrl()))->assertOk();
        $this->assertStringContainsString('image/svg+xml', $svg->headers->get('Content-Type'));
        $this->assertStringStartsWith('<svg', $svg->getContent());
        $png = $this->as($rina, 'GET', '/qr.png?size=256&data='.urlencode($card->qrUrl()))->assertOk();
        $this->assertSame("\x89PNG", substr($png->getContent(), 0, 4));
        $this->assertSame(256, getimagesizefromstring($png->getContent())[0]);

        foreach (['https://evil.example/c/abc', 'https://'.parse_url(config('tapcard.resolver_url'), PHP_URL_HOST).'.evil.example/', 'javascript:alert(1)', 'tc-abcd-efgh', 'ftp://'.parse_url(config('tapcard.resolver_url'), PHP_URL_HOST).'/x'] as $foreign) {
            $this->as($rina, 'GET', '/qr.svg?data='.urlencode($foreign))->assertStatus(422)->assertJsonPath('error.code', 'qr_host_not_allowed');
            $this->as($rina, 'GET', '/qr.png?data='.urlencode($foreign))->assertStatus(422)->assertJsonPath('error.code', 'qr_host_not_allowed');
        }
        $this->as($rina, 'GET', '/qr.svg')->assertStatus(422);
        $this->as($rina, 'GET', '/qr.svg?data='.urlencode($card->qrUrl().str_repeat('a', 400)))->assertStatus(422);
    }

    public function test_card_image_endpoint_returns_valid_svg_and_png_is_reported_unavailable(): void
    {
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);
        $path = "/cards/{$card->card_token}/image";

        $detail = $this->as($rina, 'GET', "/cards/{$card->card_token}")->assertOk()->json('data.render');
        $this->assertStringEndsWith($path.'?side=front', $detail['image_front']);
        $this->assertStringEndsWith($path.'?side=back', $detail['image_back']);
        $this->assertStringEndsWith("/cards/{$card->card_token}/qr.svg", $detail['qr_svg']);
        $this->assertStringEndsWith("/cards/{$card->card_token}/qr.png", $detail['qr_png']);

        foreach (['front', 'back'] as $side) {
            $res = $this->as($rina, 'GET', "$path?side=$side")->assertOk();
            $this->assertStringContainsString('image/svg+xml', $res->headers->get('Content-Type'));
            $this->assertStringStartsWith('<svg', $res->getContent());
            $this->assertTrue((new \DOMDocument)->loadXML($res->getContent()), "sisi $side: XML valid");
            $this->assertStringContainsString('viewBox="0 0 85.6 54"', $res->getContent());
        }
        $res = $this->as($rina, 'GET', $path)->assertOk(); // bawaan: depan
        $this->assertStringContainsString('width="856"', $res->getContent());
        $this->assertStringContainsString('width="428"', $this->as($rina, 'GET', "$path?scale=5&format=svg")->assertOk()->getContent());
        $this->assertStringContainsString($card->serial(), $this->as($rina, 'GET', "$path?side=back")->getContent());
        $this->as($rina, 'GET', $path, headers: ['If-None-Match' => $res->headers->get('ETag')])->assertStatus(304);

        // PNG kartu: hanya bila server punya penerjemah SVG (Imagick+SVG / rsvg-convert); selain itu 501 dan aplikasi memakai SVG
        if (SvgRasterizer::available()) {
            $png = $this->as($rina, 'GET', "$path?format=png")->assertOk();
            $this->assertStringStartsWith('PNG', $png->getContent());
        } else {
            $this->as($rina, 'GET', "$path?format=png")->assertStatus(501)->assertJsonPath('error.code', 'png_unavailable');
        }
        $this->as($rina, 'GET', "$path?side=left")->assertStatus(422);
        $this->as($rina, 'GET', "$path?scale=100")->assertStatus(422);
        $this->as($this->makeUser('budi@example.com', 'Budi Santoso'), 'GET', $path)->assertNotFound();

        $digital = $this->digitalOf($rina);
        $this->assertTrue((new \DOMDocument)->loadXML($this->as($rina, 'GET', "/cards/{$digital->card_token}/image?side=back")->assertOk()->getContent()));
    }

    // ── OpenAPI ──

    public function test_openapi_json_is_served_without_auth_and_documents_every_mobile_v1_route(): void
    {
        $this->app['auth']->forgetGuards();
        $res = $this->getJson($this->url('/openapi.json'))->assertOk();
        $this->assertStringContainsString('application/json', $res->headers->get('Content-Type'));
        $this->assertNotEmpty($res->headers->get('ETag'));
        $this->getJson($this->url('/openapi.json'), ['If-None-Match' => $res->headers->get('ETag')])->assertStatus(304);

        $spec = json_decode($res->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertStringStartsWith('3.1', $spec['openapi']);
        $this->assertArrayHasKey('bearerAuth', $spec['components']['securitySchemes']);
        $this->assertNotEmpty($spec['info']['title']);

        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (preg_match('~(?:^|/)(api/mobile/v1(?:/.*)?)$~', $route->uri(), $m)) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $routes['/'.$m[1]][strtolower($method)] = $route->getName();
                }
            }
        }
        $this->assertGreaterThan(20, count($routes), 'rute /api/mobile/v1 terbaca');
        foreach ($routes as $path => $methods) {
            $this->assertArrayHasKey($path, $spec['paths'], "$path belum ada di docs/mobile/openapi.json");
            foreach (array_keys($methods) as $method) {
                $this->assertArrayHasKey($method, $spec['paths'][$path], strtoupper($method)." $path belum didokumentasikan");
            }
        }
        // sebaliknya: tidak ada jalur v1 di spec yang tidak punya rute
        foreach (array_keys($spec['paths']) as $path) {
            if (str_starts_with($path, '/api/mobile/v1')) {
                $this->assertArrayHasKey($path, $routes, "$path ada di spec tetapi tidak punya rute");
            }
        }

        $yaml = (string) file_get_contents(base_path('docs/mobile/openapi.yaml'));
        $this->assertStringContainsString('openapi: "3.1', $yaml);
        $this->assertSame(count($spec['paths']), preg_match_all('~^  /api/[^\n]*:$~m', $yaml), 'salinan YAML sinkron dengan JSON (jalankan php docs/mobile/json-to-yaml.php)');
    }

    public function test_card_svg_can_embed_its_fonts_and_the_pack_and_manifest_list_them_with_hashes(): void
    {
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);
        $path = "/cards/{$card->card_token}";

        $plain = $this->as($rina, 'GET', "$path/image?side=back")->assertOk()->getContent();
        $embedded = $this->as($rina, 'GET', "$path/image?side=back&embed_fonts=1")->assertOk()->getContent();
        $this->assertStringNotContainsString('data:font/woff2;base64,', $plain);
        $this->assertStringContainsString('data:font/woff2;base64,', $embedded, 'font tertanam: tampil persis tanpa jaringan');
        $this->assertTrue((new \DOMDocument)->loadXML($embedded));
        $this->assertGreaterThan(strlen($plain), strlen($embedded));

        $pack = $this->as($rina, 'GET', "$path/offline")->assertOk()->json('data');
        $this->assertNotEmpty($pack['fonts'], 'paket menyebut font yang dipakai kartu');
        foreach ($pack['fonts'] as $f) {
            $this->assertSame(['family', 'weight', 'format', 'url', 'bytes', 'sha256'], array_keys($f));
            $this->assertSame(hash_file('sha256', public_path('fonts/'.basename($f['url']))), $f['sha256']);
        }
        $this->assertStringContainsString('data:font/woff2;base64,', $this->as($rina, 'GET', "$path/offline?embed_fonts=1")->json('data.svg.back'));

        $manifest = $this->as($rina, 'GET', '/fonts')->assertOk();
        $all = $manifest->json('data');
        $this->assertGreaterThanOrEqual(count($pack['fonts']), count($all));
        $this->assertContains('Syne', array_column($all, 'family'));
        $this->as($rina, 'GET', '/fonts', headers: ['If-None-Match' => $manifest->headers->get('ETag')])->assertStatus(304);
    }

    public function test_write_confirm_binds_the_chip_uid_once_and_rejects_a_different_or_duplicate_chip(): void
    {
        config(['tapcard.mobile.nfc_write' => true, 'tapcard.mobile.nfc_write_per_day' => 20]);
        $rina = $this->makeUser();
        $card = $this->makeCard(CardStatus::Active, $rina);
        $other = $this->makeCard(CardStatus::Active, $rina);
        $id = $card->card_token;
        $session = fn (string $cardId) => $this->as($rina, 'POST', "/cards/$cardId/nfc/write-session")->assertOk()->json('data.session');
        $confirm = fn (string $cardId, array $body) => $this->as($rina, 'POST', "/cards/$cardId/nfc/write-confirm", $body);

        $this->assertNull($this->reload($card)->chip_uid_hash);
        $confirm($id, ['session' => $session($id), 'uid' => '04:A1:B2:C3:D4:E5:F6'])->assertOk()->assertJsonPath('data.uid', 'bound');
        $this->assertNotNull($this->reload($card)->chip_uid_hash);

        $confirm($id, ['session' => $session($id), 'uid' => '04A1B2C3D4E5F6'])->assertOk()->assertJsonPath('data.uid', 'same'); // format berbeda, chip sama
        $confirm($id, ['session' => $session($id)])->assertOk()->assertJsonPath('data.uid', null); // tanpa uid: seperti dulu
        $confirm($id, ['session' => $session($id), 'uid' => '04FFFFFFFFFFFF'])->assertStatus(409)->assertJsonPath('error.code', 'uid_mismatch');
        $confirm($other->card_token, ['session' => $session($other->card_token), 'uid' => '04A1B2C3D4E5F6'])->assertStatus(409)->assertJsonPath('error.code', 'uid_duplicate');
        $confirm($other->card_token, ['session' => $session($other->card_token), 'uid' => '0412'])->assertStatus(422)->assertJsonPath('error.code', 'uid_invalid');
        $this->assertNull($this->reload($other)->chip_uid_hash, 'penolakan tidak mengikat apa pun');
    }
}
