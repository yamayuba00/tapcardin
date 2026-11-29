<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Pro+: Meta Pixel / GA4 (ID saja, snippet resmi + CSP sempit) dan SEO pratinjau tautan (selalu di-escape). */
class ProPlusSeoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const XSS = '<script>alert(1)</script>\'"><img src=x onerror=alert(1)>';

    public function test_pixel_and_seo_are_pro_plus_only_and_ids_are_strict(): void
    {
        $rina = $this->onPlan($this->makeUser(), 'digital_pro');
        $id = $this->profileOf($rina)->public_id;
        $patch = fn (array $body) => $this->actingAs($rina)->patchJson($this->host('app', "/api/profiles/$id"), $body);

        $patch(['meta_pixel_id' => '123456789012345'])->assertForbidden()->assertJsonPath('error.code', 'plan_feature')
            ->assertJsonPath('error.unlock.key', 'digital_proplus');
        $patch(['seo_title' => 'Judul'])->assertForbidden();
        $patch(['seo_title' => null, 'meta_pixel_id' => null, 'ga4_id' => ''])->assertOk(); // mengosongkan selalu boleh

        $this->onPlan($rina, 'digital_proplus');
        foreach (['<script>alert(1)</script>', '\'"><img src=x onerror=alert(1)>', '12345', '1234567890123456789', '12345678901234a'] as $bad) {
            $patch(['meta_pixel_id' => $bad])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['meta_pixel_id']]]);
        }
        foreach (['<script>', 'G-12', 'UA-12345-1', 'G-ABC123"><img onerror=1>', 'GTM-ABC1234'] as $bad) {
            $patch(['ga4_id' => $bad])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['ga4_id']]]);
        }
        $patch(['seo_image' => 'https://evil.example/x.png'])->assertStatus(422);
        $patch(['seo_image' => '../../etc/passwd'])->assertStatus(422);

        $saved = $patch(['meta_pixel_id' => ' 123456789012345 ', 'ga4_id' => 'g-abc123xyz9', 'seo_title' => self::XSS, 'seo_description' => "Deskripsi\n".self::XSS])
            ->assertOk()->json('data');
        $this->assertSame(['123456789012345', 'G-ABC123XYZ9', self::XSS], [$saved['meta_pixel_id'], $saved['ga4_id'], $saved['seo_title']]);
        $this->assertStringNotContainsString("\n", $saved['seo_description']);
    }

    public function test_public_page_renders_escaped_meta_official_snippets_and_narrow_csp(): void
    {
        $rina = $this->onPlan($this->makeUser(), 'digital_proplus');
        $card = $this->makeCard(CardStatus::Active, $rina);
        $id = $this->profileOf($rina)->public_id;
        $this->actingAs($rina)->patchJson($this->host('app', "/api/profiles/$id"), [
            'meta_pixel_id' => '123456789012345', 'ga4_id' => 'G-ABC123XYZ9', 'seo_title' => self::XSS, 'seo_description' => 'Desk '.self::XSS,
        ])->assertOk();

        $res = $this->get($this->host('tap', "/c/{$card->card_token}"))->assertOk();
        $html = $res->getContent();
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('<title>&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('property="og:description" content="Desk &lt;script&gt;', $html);
        $this->assertStringContainsString('https://www.googletagmanager.com/gtag/js?id=G-ABC123XYZ9', $html);
        $this->assertStringContainsString("fbq('init',\"123456789012345\")", $html);
        preg_match('/<script nonce="([^"]+)">window\.dataLayer/', $html, $m);
        $this->assertNotEmpty($m[1] ?? null, 'snippet inline memakai nonce CSP');

        $csp = $res->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("'nonce-{$m[1]}'", $csp);
        $this->assertMatchesRegularExpression('#script-src [^;]*https://www\.googletagmanager\.com[^;]*https://connect\.facebook\.net|script-src [^;]*https://connect\.facebook\.net[^;]*https://www\.googletagmanager\.com#', $csp);
        $this->assertMatchesRegularExpression('#connect-src [^;]*https://www\.google-analytics\.com#', $csp);
        $this->assertMatchesRegularExpression('#img-src [^;]*https://www\.facebook\.com#', $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('*.facebook', $csp);

        // API JSON: judul tab = teks biasa
        $this->assertSame(self::XSS, $this->getJson($this->host('tap', "/api/c/{$card->card_token}"))->json('data.profile.page_title'));

        // halaman lain (tanpa pixel) & aplikasi: CSP tetap sempit
        $plain = $this->get($this->host('app', '/dashboard'));
        $this->assertStringNotContainsString('googletagmanager', (string) $plain->headers->get('Content-Security-Policy'));

        // paket turun → snippet & SEO sendiri berhenti (setelah cache kartu diperbarui)
        $this->onPlan($rina, 'digital_pro');
        Cache::forget("card:{$card->card_token}");
        $down = $this->get($this->host('tap', "/c/{$card->card_token}"));
        $this->assertStringNotContainsString('googletagmanager', $down->getContent());
        $this->assertStringNotContainsString('googletagmanager', (string) $down->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('<title>Rina Saputra', $down->getContent());
    }
}
