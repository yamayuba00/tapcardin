<?php

namespace Tests\Feature;

use App\Authz\PlanFeatures;
use App\Enums\CardStatus;
use App\Http\Controllers\Workspace\FormResponseController;
use App\Models\Card;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Bio\BioBlocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Blok bio baru (grid, gambar, galeri, sosial, produk, peta, FAQ, testimoni, hitung mundur), unggah gambar, aturan paket, dan tabel jawaban formulir. */
class BioBlocksV2Test extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const XSS = '<img src=x onerror=alert(1)><script>alert(1)</script>';

    private const IMG = ['path' => '2026/12/abcdefghijklmnopqrstuvwxyz012345.webp', 'w' => 1200, 'h' => 800];

    /** @return array{0: User, 1: Card, 2: string, 3: array} */
    private function setup1(): array
    {
        $rina = $this->onPlan($this->makeUser(), 'digital_pro'); // semua blok; aturan paket diuji terpisah
        $card = $this->makeCard(CardStatus::Active, $rina);
        $id = $this->profileOf($rina)->public_id;
        $page = $this->actingAs($rina)->getJson($this->host('app', "/api/profiles/$id/pages"))->json('data.0');

        return [$rina, $card, $id, $page];
    }

    private function save(string $id, array $page, array $blocks)
    {
        return $this->putJson($this->host('app', "/api/profiles/$id/pages/{$page['id']}"), ['name' => 'Utama', 'theme' => $page['theme'], 'blocks' => $blocks]);
    }

    private function rejects($res, string $key): void
    {
        $res->assertStatus(422);
        $this->assertArrayHasKey($key, $res->json('error.fields') ?? [], (string) $res->getContent());
    }

    public function test_new_blocks_validate_and_render_publicly_with_server_built_urls(): void
    {
        [, $card, $id, $page] = $this->setup1();
        $blocks = [
            ['type' => 'heading', 'data' => ['text' => self::XSS, 'size' => 'lg']],
            ['type' => 'grid', 'data' => ['columns' => 3, 'items' => [['label' => 'Katalog', 'url' => 'contoh.com/katalog', 'icon' => 'store'], ['label' => 'Telp', 'url' => 'tel:+62812000111', 'icon' => 'evil']]]],
            ['type' => 'image', 'data' => ['image' => self::IMG + ['url' => 'https://evil.test/x.svg'], 'alt' => self::XSS]],
            ['type' => 'gallery', 'data' => ['items' => [self::IMG, self::IMG]]],
            ['type' => 'social', 'data' => ['items' => [['network' => 'instagram', 'value' => '@contoh.toko'], ['network' => 'whatsapp', 'value' => '0812-0000-1111'], ['network' => 'website', 'value' => 'contoh.com']]]],
            ['type' => 'product', 'data' => ['whatsapp' => '081200001111', 'message' => 'Halo, saya mau pesan {produk} & ongkir?', 'items' => [['name' => 'Kopi <b>Gayo</b>', 'price' => '85000', 'image' => self::IMG], ['name' => 'Teh', 'price' => '']]]],
            ['type' => 'map', 'data' => ['address' => 'Jl. Contoh No. 1, Bandung" onload="x', 'label' => 'Toko']],
            ['type' => 'faq', 'data' => ['items' => [['q' => self::XSS, 'a' => 'Ya.']]]],
            ['type' => 'testimonial', 'data' => ['items' => [['name' => 'Budi', 'role' => 'Pelanggan', 'quote' => self::XSS]]]],
            ['type' => 'countdown', 'data' => ['label' => 'Promo', 'target' => '2027-01-15T19:30']],
            ['type' => 'pricing', 'data' => ['items' => [['name' => self::XSS, 'price' => '150000', 'unit' => '/jam'], ['name' => 'Konsultasi', 'price' => '']]]],
            ['type' => 'hours', 'data' => ['note' => 'Tutup tanggal merah', 'days' => array_merge(array_fill(0, 6, ['closed' => false, 'open' => '09:00', 'close' => '17:00']), [['closed' => true]])]],
        ];
        $saved = $this->save($id, $page, $blocks)->assertOk()->json('data.blocks');
        $this->assertSame(self::XSS, $saved[0]['data']['text'], 'teks disimpan apa adanya, dirender sebagai teks');
        $this->assertSame('https://contoh.com/katalog', $saved[1]['data']['items'][0]['url']);
        $this->assertSame('link', $saved[1]['data']['items'][1]['icon'], 'ikon di luar daftar → bawaan');
        $this->assertEquals(self::IMG, array_intersect_key($saved[2]['data']['image'], self::IMG));
        $this->assertStringNotContainsString('evil.test', json_encode($saved[2]), 'URL gambar dari klien diabaikan');
        $this->assertSame(['https://www.instagram.com/contoh.toko', 'https://wa.me/6281200001111', 'https://contoh.com'], array_column($saved[4]['data']['items'], 'url'));

        $pub = collect($this->getJson($this->host('tap', "/api/c/{$card->card_token}"))->assertOk()->json('data.profile.blocks'))->keyBy('type');
        $this->assertStringEndsWith('/bio/2026/12/abcdefghijklmnopqrstuvwxyz012345.webp', $pub['image']['image']['url']);
        $this->assertSame([1200, 800], [$pub['image']['image']['w'], $pub['image']['image']['h']]);
        $this->assertCount(2, $pub['gallery']['items']);
        $this->assertSame('https://wa.me/6281200001111?text='.rawurlencode('Halo, saya mau pesan Kopi <b>Gayo</b> & ongkir? (Rp85.000)'), $pub['product']['items'][0]['order_url']);
        $this->assertNull($pub['product']['items'][1]['price']);
        $this->assertSame('https://www.google.com/maps?q='.rawurlencode('Jl. Contoh No. 1, Bandung" onload="x').'&output=embed', $pub['map']['embed_url']);
        $this->assertStringNotContainsString('"', $pub['map']['embed_url']);
        $this->assertSame('2027-01-15T19:30:00+07:00', $pub['countdown']['target']);
        $this->assertSame(self::XSS, $pub['faq']['items'][0]['q']);
        $this->assertArrayNotHasKey('whatsapp', $pub['product'], 'nomor mentah tidak perlu ikut');
        $csp = $this->get($this->host('tap', "/c/{$card->card_token}"))->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://www.google.com', (string) $csp);
    }

    public function test_dangerous_urls_and_bad_values_are_rejected(): void
    {
        [, , $id, $page] = $this->setup1();
        foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)', 'JaVaScRiPt:alert(1)'] as $bad) {
            $this->rejects($this->save($id, $page, [['type' => 'grid', 'data' => ['items' => [['label' => 'A', 'url' => $bad], ['label' => 'B', 'url' => 'contoh.com']]]]]), 'blocks.0.data.items.0.url');
            $this->rejects($this->save($id, $page, [['type' => 'image', 'data' => ['image' => self::IMG, 'url' => $bad]]]), 'blocks.0.data.url');
            $this->rejects($this->save($id, $page, [['type' => 'social', 'data' => ['items' => [['network' => 'website', 'value' => $bad]]]]]), 'blocks.0.data.items.0.value');
            $this->rejects($this->save($id, $page, [['type' => 'button', 'data' => ['label' => 'X', 'url' => $bad]]]), 'blocks.0.data.url');
        }
        $this->rejects($this->save($id, $page, [['type' => 'social', 'data' => ['items' => [['network' => 'instagram', 'value' => self::XSS]]]]]), 'blocks.0.data.items.0.value');
        $this->rejects($this->save($id, $page, [['type' => 'social', 'data' => ['items' => [['network' => 'myspace', 'value' => 'x']]]]]), 'blocks.0.data.items.0.network');
        // gambar hanya path disk bio
        foreach (['https://evil.test/a.png', '../../.env', '2026/12/abc.svg', 'javascript:alert(1)'] as $path) {
            $this->rejects($this->save($id, $page, [['type' => 'image', 'data' => ['image' => ['path' => $path, 'w' => 1, 'h' => 1]]]]), 'blocks.0.data.image');
        }
        $this->rejects($this->save($id, $page, [['type' => 'gallery', 'data' => ['items' => array_fill(0, 11, self::IMG)]]]), 'blocks.0.data.items');
        $this->rejects($this->save($id, $page, [['type' => 'grid', 'data' => ['items' => [['label' => 'A', 'url' => 'a.com']]]]]), 'blocks.0.data.items');
        $this->rejects($this->save($id, $page, [['type' => 'product', 'data' => ['whatsapp' => 'abc', 'items' => [['name' => 'A']]]]]), 'blocks.0.data.whatsapp');
        $this->rejects($this->save($id, $page, [['type' => 'product', 'data' => ['whatsapp' => '0812000011', 'items' => [['name' => 'A', 'price' => '1e5']]]]]), 'blocks.0.data.items.0.price');
        $this->rejects($this->save($id, $page, [['type' => 'map', 'data' => ['address' => '']]]), 'blocks.0.data.address');
        foreach (['2027-02-30T10:00', 'besok', '2027-01-01', '<script>', '2027-01-01T25:00'] as $bad) {
            $this->rejects($this->save($id, $page, [['type' => 'countdown', 'data' => ['target' => $bad]]]), 'blocks.0.data.target');
        }
        $this->rejects($this->save($id, $page, [['type' => 'faq', 'data' => ['items' => [['q' => 'Tanya', 'a' => ' ']]]]]), 'blocks.0.data.items.0.a');
        $this->rejects($this->save($id, $page, [['type' => 'testimonial', 'data' => ['items' => [['name' => '', 'quote' => 'x']]]]]), 'blocks.0.data.items.0.name');
        $this->rejects($this->save($id, $page, [['type' => 'heading', 'data' => ['text' => '']]]), 'blocks.0.data.text');
        $this->rejects($this->save($id, $page, [['type' => 'pricing', 'data' => ['items' => [['name' => 'A', 'price' => '1e5']]]]]), 'blocks.0.data.items.0.price');
        $this->rejects($this->save($id, $page, [['type' => 'hours', 'data' => ['days' => [['closed' => false, 'open' => '09:00', 'close' => '17:00']]]]]), 'blocks.0.data.days');
        $this->rejects($this->save($id, $page, [['type' => 'hours', 'data' => ['days' => array_fill(0, 7, ['closed' => false, 'open' => '25:00', 'close' => '17:00'])]]]), 'blocks.0.data.days.0');
    }

    public function test_image_upload_accepts_real_images_only_and_reencodes(): void
    {
        Storage::fake('bio');
        [, , $id] = $this->setup1();
        $url = $this->host('app', "/api/profiles/$id/bio-images");

        $res = $this->post($url, ['image' => UploadedFile::fake()->image('foto.png', 2400, 1200)], ['Accept' => 'application/json'])->assertCreated();
        $this->assertMatchesRegularExpression('#^\d{4}/\d{2}/[a-z0-9]{32}\.webp$#', $res->json('data.path'));
        $this->assertSame([1600, 800], [$res->json('data.w'), $res->json('data.h')], 'diperkecil ke 1600 px, rasio tetap');
        $this->assertSame([480, 960], $res->json('data.v'), 'versi kecil untuk srcset');
        foreach ([480, 960] as $side) {
            Storage::disk('bio')->assertExists(BioBlocks::variantPath($res->json('data.path'), $side));
        }
        Storage::disk('bio')->assertExists($res->json('data.path'));
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer(Storage::disk('bio')->get($res->json('data.path'))));

        $svg = UploadedFile::fake()->createWithContent('x.png', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>');
        $html = UploadedFile::fake()->createWithContent('x.png', '<html><body><script>alert(1)</script></body></html>');
        $gifPng = UploadedFile::fake()->createWithContent('x.png', base64_decode('R0lGODlhAQABAAAAACwAAAAAAQABAAA='));
        foreach ([$svg, $html, $gifPng] as $file) {
            $this->rejects($this->post($url, ['image' => $file], ['Accept' => 'application/json']), 'image');
        }
        $this->assertCount(3, Storage::disk('bio')->allFiles(), 'gambar utama + 2 versi kecil; file ditolak tidak tersimpan');

        // bukan pemilik profil → 404
        $other = $this->makeUser('lain@example.com', 'Lain');
        $this->makeCard(CardStatus::Active, $other);
        $this->actingAs($other)->post($url, ['image' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_plan_rules_gate_blocks_forms_export_and_theme_for_digital_cards(): void
    {
        [$rina, $card, $id, $page] = $this->setup1();
        // profil pertama = profil kartu digital (makeUser) → batas paket kartu digital berlaku
        $tenant = Tenant::find($card->tenant_id);
        $tenant->update(['limit_overrides' => ['bio_blocks' => ['save_contact', 'contacts', 'button', 'text', 'form'], 'bio_forms' => 1, 'bio_form_export' => false, 'bio_theme_custom' => false, 'bio_upgrade_label' => 'Digital 49rb']]);
        PlanFeatures::forget($tenant);

        // petunjuk menyebut paket termurah yang dijual yang membuka fitur itu (bukan sekadar label paket berikutnya)
        $this->getJson($this->host('app', "/api/profiles/$id/pages"))->assertJsonPath('meta.plan.forms', 1)->assertJsonPath('meta.plan.upgrade', 'Digital 49rb')
            ->assertJsonPath('meta.plan.unlock.blocks.faq', ['key' => 'digital_bisnis', 'name' => 'Bisnis'])
            ->assertJsonPath('meta.plan.unlock.blocks.image', ['key' => 'digital_basic', 'name' => 'Basic'])
            ->assertJsonPath('meta.plan.unlock.forms', ['key' => 'digital_bisnis', 'name' => 'Bisnis'])
            ->assertJsonPath('meta.plan.unlock.form_export', ['key' => 'digital_bisnis', 'name' => 'Bisnis'])
            ->assertJsonPath('meta.plan.unlock.theme_custom', ['key' => 'digital_pro', 'name' => 'Pro']);
        $res = $this->save($id, $page, [['type' => 'faq', 'data' => ['items' => [['q' => 'A', 'a' => 'B']]]]]);
        $this->rejects($res, 'blocks.0.type');
        $this->assertStringContainsString('paket Bisnis', $res->json('error.fields')['blocks.0.type'][0]);
        $form = ['type' => 'form', 'data' => ['label' => 'Tanya', 'fields' => []]];
        $this->rejects($this->save($id, $page, [$form, $form]), 'blocks.1.type');
        $saved = $this->save($id, $page, [$form])->assertOk()->json('data.blocks.0');
        $this->rejects($this->putJson($this->host('app', "/api/profiles/$id/pages/{$page['id']}"), ['name' => 'Utama', 'theme' => ['accent' => 'coral-300'], 'blocks' => []]), 'theme.accent');

        $this->getJson($this->host('app', "/api/forms/{$saved['id']}"))->assertOk()->assertJsonPath('data.can_export', false);
        $this->get($this->host('app', "/api/forms/{$saved['id']}/responses.csv"))->assertForbidden();

        // tanpa kartu digital aktif (kartu fisik saja): semua fitur bio
        Card::acrossTenants()->where(['holder_user_id' => $rina->id, 'form' => Card::DIGITAL])->update(['status' => 'revoked']);
        $this->getJson($this->host('app', "/api/profiles/$id/pages"))->assertJsonPath('meta.plan.blocks', null)->assertJsonPath('meta.plan.form_export', true);
    }

    public function test_responses_table_is_dynamic_filtered_sorted_and_exported_safely(): void
    {
        [$rina, $card, $id, $page] = $this->setup1();
        $form = ['type' => 'form', 'data' => ['label' => 'Kolaborasi', 'contact' => 'both', 'fields' => [
            ['type' => 'text', 'label' => 'Brand'],
            ['type' => 'select', 'label' => 'Jenis', 'options' => ['Endorse', 'Review']],
            ['type' => 'multi', 'label' => 'Platform', 'options' => ['TikTok', 'Instagram']],
            ['type' => 'number', 'label' => 'Budget'],
        ]]];
        $f = $this->save($id, $page, [$form])->assertOk()->json('data.blocks.0');
        [$brand, $jenis, $plat, $budget] = array_column($f['data']['fields'], 'id');
        $send = fn (string $name, array $answers) => $this->postJson($this->host('tap', "/api/c/{$card->card_token}/forms/{$f['id']}"), [
            'name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'@example.com', 'answers' => $answers, 'consent' => true, 't' => Crypt::encryptString((string) (time() - 10)),
        ])->assertCreated();
        $send('Ani', [$brand => '=HYPERLINK("http://evil.test","klik")', $jenis => 'Endorse', $plat => ['TikTok', 'Instagram'], $budget => '900']);
        $send('Budi', [$brand => self::XSS, $jenis => 'Review', $plat => ['Instagram'], $budget => '15000']);
        $send('Citra', [$jenis => 'Endorse', $budget => '120,5']);

        // ringkasan dari tabel rollup (bukan memindai jawaban)
        $this->assertSame(3, (int) DB::table('form_response_daily')->where('form_key', $f['id'])->sum('responses'));
        $show = $this->getJson($this->host('app', "/api/forms/{$f['id']}"))->assertOk()->json('data');
        $this->assertSame(3, $show['summary']['total']);
        $this->assertSame(3, $show['summary']['last7']);
        $this->assertSame(['Endorse' => 2, 'Review' => 1], $show['summary']['fields'][$jenis]['options']);
        $this->assertSame(2, $show['summary']['fields'][$plat]['options']['Instagram']);
        $this->assertSame(['Brand', 'Jenis', 'Platform', 'Budget'], array_column($show['columns'], 'label'));

        $list = fn (array $q = []) => $this->getJson($this->host('app', "/api/forms/{$f['id']}/responses?".http_build_query($q)))->assertOk();
        $this->assertSame(3, $list()->json('meta.total'));
        $this->assertSame(['Ani', 'Citra'], array_column($list(['opt' => [$jenis => 'Endorse'], 'sort' => 'name'])->json('data'), 'name'));
        $this->assertSame(['Ani', 'Budi'], array_column($list(['opt' => [$plat => 'Instagram'], 'sort' => 'name'])->json('data'), 'name'));
        $this->assertSame(3, $list(['opt' => [$jenis => "Endorse' OR 1=1 --"]])->json('meta.total'), 'nilai di luar pilihan diabaikan');
        $this->assertSame(3, $list(['opt' => ["x') OR true --" => 'Endorse']])->json('meta.total'), 'ID di luar formulir diabaikan');
        $this->assertSame(['Citra', 'Ani', 'Budi'], array_column($list(['sort' => "f_$budget"])->json('data'), 'name'), 'angka diurutkan numerik');
        $this->assertSame(['Budi'], array_column($list(['q' => 'script'])->json('data'), 'name'));
        $this->assertSame(self::XSS, $list(['q' => 'Budi'])->json("data.0.answers.$brand"), 'jawaban dikembalikan sebagai data teks');
        $this->assertSame(0, $list(['from' => now()->addDays(2)->toDateString()])->json('meta.total'));
        $this->assertSame(3, $list(['sort' => 'DROP TABLE'])->json('meta.total'), 'urutan di luar daftar putih → bawaan');

        // pertanyaan dihapus → kolom "(pertanyaan dihapus)" karena punya jawaban; jawaban lama tetap per ID
        $f['data']['fields'] = array_values(array_filter($f['data']['fields'], fn ($q) => $q['id'] !== $brand));
        $this->save($id, $page, [['id' => $f['id'], 'type' => 'form', 'data' => $f['data']]])->assertOk();
        $cols = $this->getJson($this->host('app', "/api/forms/{$f['id']}"))->json('data.columns');
        $this->assertSame('Brand (pertanyaan dihapus)', end($cols)['label']);
        $this->assertTrue(end($cols)['removed']);

        $csv = $this->get($this->host('app', "/api/forms/{$f['id']}/responses.csv?sort=name"))->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $csv->headers->get('Content-Disposition'));
        $body = $csv->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK(", $body, 'formula CSV dinetralkan');
        $this->assertStringNotContainsString(',=HYPERLINK', $body);
        $this->assertSame("'-5", FormResponseController::cell('-5'));
        $this->assertSame("'@SUM(A1)", FormResponseController::cell('@SUM(A1)'));
        $this->assertSame('Aman', FormResponseController::cell('Aman'));

        // koneksi & notifikasi tetap dibuat
        $this->assertSame(3, DB::table('connections')->where('source', 'bio_form')->count());

        // pengguna tenant lain tidak bisa melihat
        $other = $this->makeUser('lain@example.com', 'Lain');
        $this->makeCard(CardStatus::Active, $other);
        $this->actingAs($other)->getJson($this->host('app', "/api/forms/{$f['id']}"))->assertNotFound();
        $this->getJson($this->host('app', "/api/forms/{$f['id']}/responses"))->assertNotFound();
        $this->getJson($this->host('app', "/api/cards/{$card->card_token}/forms"))->assertNotFound();
        $this->actingAs($rina)->getJson($this->host('app', "/api/cards/{$card->card_token}/forms"))->assertOk()->assertJsonPath('data.0.total', 3);
    }
}
