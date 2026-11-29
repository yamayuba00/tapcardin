<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Models\Card;
use App\Models\Tap;
use App\Models\User;
use App\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Pro+: analitik lanjutan — klik per blok lewat redirect server, sumber kunjungan, UTM, ringkasan harian, CSV. */
class ProPlusAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    /** @return array{0: User, 1: Card, 2: array} */
    private function owner(string $plan = 'digital_proplus', string $email = 'rina@example.com'): array
    {
        $rina = $this->onPlan($this->makeUser($email), $plan);
        $card = $this->makeCard(CardStatus::Active, $rina);
        $id = $this->profileOf($rina)->public_id;
        $page = $this->actingAs($rina)->getJson($this->host('app', "/api/profiles/$id/pages"))->json('data.0');
        $blocks = $this->putJson($this->host('app', "/api/profiles/$id/pages/{$page['id']}"), ['name' => 'Utama', 'theme' => $page['theme'], 'blocks' => [
            ['type' => 'button', 'data' => ['label' => '=HYPERLINK("http://evil")', 'url' => 'https://contoh.id/katalog']],
            ['type' => 'social', 'data' => ['items' => [['network' => 'instagram', 'value' => 'rina.id']]]],
            ['type' => 'button', 'data' => ['label' => 'Nanti', 'url' => 'https://contoh.id'], 'show_from' => $plan === 'digital_proplus' ? '2099-01-01T00:00' : null],
        ]])->assertOk()->json('data.blocks');

        return [$rina, $card, $blocks];
    }

    public function test_clicks_go_through_server_redirect_and_are_counted_once_per_visitor(): void
    {
        [, $card, $blocks] = $this->owner();
        $public = $this->withHeader('User-Agent', self::PHONE)->getJson($this->host('tap', "/api/c/{$card->card_token}"))->json('data.profile.blocks');
        $this->assertSame('https://contoh.id/katalog', $public[0]['url']);
        $this->assertStringEndsWith("/c/{$card->card_token}/b/{$blocks[0]['id']}", $public[0]['go']);
        $this->assertStringEndsWith("/c/{$card->card_token}/b/{$blocks[1]['id']}/0", $public[1]['items'][0]['go']);

        $this->withHeader('User-Agent', self::PHONE)->get($this->host('tap', "/c/{$card->card_token}/b/{$blocks[0]['id']}"))->assertRedirect('https://contoh.id/katalog');
        $this->withHeader('User-Agent', self::PHONE)->get($this->host('tap', "/c/{$card->card_token}/b/{$blocks[0]['id']}"))->assertRedirect();
        $this->withHeader('User-Agent', self::PHONE)->get($this->host('tap', "/c/{$card->card_token}/b/{$blocks[1]['id']}/0"))->assertRedirect('https://www.instagram.com/rina.id');
        $this->withHeader('User-Agent', 'WhatsApp/2.23')->get($this->host('tap', "/c/{$card->card_token}/b/{$blocks[0]['id']}"))->assertRedirect();
        // tujuan dari blok tersimpan saja: butir tidak ada / blok di luar jadwal / bukan blok tautan → 404
        $this->get($this->host('tap', "/c/{$card->card_token}/b/{$blocks[1]['id']}/5"))->assertNotFound();
        $this->get($this->host('tap', "/c/{$card->card_token}/b/{$blocks[2]['id']}"))->assertNotFound();
        $this->get($this->host('tap', "/c/{$card->card_token}/b/{$blocks[0]['id']}/0"))->assertNotFound();

        $clicks = DB::table('card_daily_dims')->where('dim', 'click')->pluck('n', 'key')->all();
        $this->assertSame([$blocks[0]['id'] => 1, $blocks[1]['id'].':0' => 1], $clicks, 'dedupe per pengunjung, bot tidak dihitung');
        $this->assertSame(2, DB::table('bio_clicks')->count());
        $this->assertSame(['id', 'tenant_id', 'card_id', 'target', 'created_at'], array_keys((array) DB::table('bio_clicks')->first()), 'klik mentah tanpa IP / user agent');
    }

    public function test_visits_record_source_and_sanitized_utm_into_daily_rollups(): void
    {
        [, $card] = $this->owner();
        $this->withHeader('User-Agent', self::PHONE)
            ->get($this->host('tap', "/c/{$card->card_token}?src=qr&utm_source=%3Cscript%3Ealert(1)%3C/script%3E&utm_medium=%27%22%3E%3Cimg%20onerror%3D1%3E&utm_campaign=Promo%20Desember"))
            ->assertOk();
        $tap = Tap::withoutGlobalScope(TenantScope::class)->firstOrFail();
        $this->assertSame(['qr', 'scriptalert1script', 'img onerror1', 'promo desember'], [$tap->channel, $tap->utm_source, $tap->utm_medium, $tap->utm_campaign]);
        $dims = DB::table('card_daily_dims')->where('card_id', $card->id)->get()->mapWithKeys(fn ($r) => ["$r->dim=$r->key" => $r->n])->all();
        $this->assertSame(1, $dims['channel=qr']);
        $this->assertSame(1, $dims['device=ios']);
        $this->assertSame(1, $dims['utm_source=scriptalert1script']);
        $this->assertSame(1, $dims['utm_campaign=promo desember']);

        // refresh oleh pengunjung yang sama tidak menambah (dedupe tap), bot tidak dihitung
        $this->withHeader('User-Agent', self::PHONE)->get($this->host('tap', "/c/{$card->card_token}?src=qr"));
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get($this->host('tap', "/c/{$card->card_token}?src=link"));
        $this->assertSame(1, (int) DB::table('card_daily_dims')->where('dim', 'channel')->sum('n'));

        // chip (?k=) = nfc; kartu fisik tanpa penanda = nfc; kartu digital tanpa penanda = langsung
        $this->withHeader('User-Agent', self::PHONE.' B')->get($this->host('tap', "/c/{$card->card_token}?k=abcdefabcdef"));
        $digital = Card::acrossTenants()->where('tenant_id', $card->tenant_id)->where('form', Card::DIGITAL)->firstOrFail();
        $this->withHeader('User-Agent', self::PHONE.' C')->get($this->host('tap', "/c/{$digital->card_token}"));
        $this->assertSame(1, (int) DB::table('card_daily_dims')->where(['card_id' => $card->id, 'dim' => 'channel', 'key' => 'nfc'])->value('n'));
        $this->assertSame(1, (int) DB::table('card_daily_dims')->where(['card_id' => $digital->id, 'dim' => 'channel', 'key' => 'direct'])->value('n'));
    }

    public function test_report_is_pro_plus_reads_rollups_filters_dates_and_exports_safe_csv(): void
    {
        [$pro] = $this->owner('digital_pro', 'pro@example.com');
        $this->actingAs($pro)->getJson($this->host('app', '/api/analytics/advanced'))->assertForbidden()
            ->assertJsonPath('error.code', 'plan_feature')->assertJsonPath('error.unlock.name', 'Pro+');
        $this->getJson($this->host('app', '/api/analytics/advanced.csv'))->assertForbidden();

        [$rina, $card, $blocks] = $this->owner();
        $this->travelTo(now('Asia/Jakarta')->setTime(12, 0));
        $this->withHeader('User-Agent', self::PHONE)->get($this->host('tap', "/c/{$card->card_token}?src=link&utm_source=%3Dcmd%7C"));
        $this->withHeader('User-Agent', self::PHONE)->get($this->host('tap', "/c/{$card->card_token}/b/{$blocks[0]['id']}"));
        // data lama (di luar rentang) & milik workspace lain tidak ikut
        DB::table('card_daily_dims')->insert(['card_id' => $card->id, 'tenant_id' => $card->tenant_id, 'date' => now('Asia/Jakarta')->subDays(40)->toDateString(), 'dim' => 'channel', 'key' => 'qr', 'n' => 99]);
        [, $other] = $this->owner('digital_proplus', 'budi@example.com');
        DB::table('card_daily_dims')->insert(['card_id' => $other->id, 'tenant_id' => $other->tenant_id, 'date' => now('Asia/Jakarta')->toDateString(), 'dim' => 'channel', 'key' => 'qr', 'n' => 7]);

        $r = $this->actingAs($rina)->getJson($this->host('app', '/api/analytics/advanced'))->assertOk()->json('data');
        $this->assertSame(['visits' => 1, 'clicks' => 1], $r['totals']);
        $this->assertSame(['link' => 1], $r['channels']);
        $this->assertSame(['cmd' => 1], $r['utm_source'], 'karakter formula dibuang dari UTM');
        $this->assertSame('=HYPERLINK("http://evil")', $r['clicks'][0]['label']);
        $this->assertSame('button', $r['clicks'][0]['type']);
        $this->assertCount(30, $r['series']);

        $old = $this->getJson($this->host('app', '/api/analytics/advanced?from='.now('Asia/Jakarta')->subDays(45)->toDateString().'&to='.now('Asia/Jakarta')->subDays(35)->toDateString()))->json('data');
        $this->assertSame(99, $old['totals']['visits']);
        $this->getJson($this->host('app', '/api/analytics/advanced?from=kemarin'))->assertStatus(422);
        $this->assertSame(0, $this->getJson($this->host('app', "/api/analytics/advanced?card={$other->card_token}"))->json('data.totals.visits'), 'kartu workspace lain tidak terbaca');

        $csv = $this->get($this->host('app', '/api/analytics/advanced.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Tanggal,Kartu,Dimensi,Nilai,Jumlah', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'sel CSV diawali = diberi petik satu');
        $this->assertStringNotContainsString(',=', $csv);
        $this->assertStringNotContainsString(',"=', $csv);
    }
}
