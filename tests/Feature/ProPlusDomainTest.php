<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Tap;
use App\Models\TenantDomain;
use App\Models\User;
use App\Support\Dns\DnsResolver;
use App\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/** Pro+: domain sendiri bio link — verifikasi TXT, hanya kartu pemilik yang disajikan, paket turun → kembali ke tautan biasa. */
class ProPlusDomainTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const PHONE = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Mobile Safari/537.36';

    private function dns(array $records): void
    {
        $this->app->instance(DnsResolver::class, new class($records) extends DnsResolver
        {
            public function __construct(private array $records) {}

            public function txt(string $name): array
            {
                return $this->records[$name] ?? [];
            }
        });
    }

    private function digitalCard(User $user): Card
    {
        return Card::acrossTenants()->where('holder_user_id', $user->id)->where('form', Card::DIGITAL)->firstOrFail();
    }

    private function api(string $method, string $path, array $body = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $body);
    }

    public function test_only_pro_plus_personal_owner_can_attach_one_valid_domain(): void
    {
        $rina = $this->onPlan($this->makeUser(), 'digital_pro');
        $card = $this->digitalCard($rina);
        $this->actingAs($rina);
        $this->api('GET', '/bio-domain')->assertOk()->assertJsonPath('data.allowed', false)->assertJsonPath('data.unlock.name', 'Pro+');
        $this->api('POST', '/bio-domain', ['domain' => 'kartu.contoh-anda.id', 'card' => $card->card_token])
            ->assertForbidden()->assertJsonPath('error.code', 'plan_feature')->assertJsonPath('error.unlock.key', 'digital_proplus');

        $this->onPlan($rina, 'digital_proplus');
        foreach (['tap.localhost', 'kartu.localhost', 'localhost', 'contoh', '<script>.com', 'kartu.contoh.id/jalur', '127.0.0.1'] as $bad) {
            $this->api('POST', '/bio-domain', ['domain' => $bad, 'card' => $card->card_token])->assertStatus(422);
        }
        $budi = $this->onPlan($this->makeUser('budi@example.com', 'Budi'), 'digital_proplus');
        $this->api('POST', '/bio-domain', ['domain' => 'kartu.contoh-anda.id', 'card' => $this->digitalCard($budi)->card_token])
            ->assertStatus(422)->assertJsonPath('error.fields.card.0', 'Pilih kartu Anda yang aktif.');

        $d = $this->api('POST', '/bio-domain', ['domain' => 'https://Kartu.Contoh-Anda.id/', 'card' => $card->card_token])->assertCreated()->json('data');
        $this->assertSame(['kartu.contoh-anda.id', 'pending', false], [$d['domain'], $d['status'], $d['serving']]);
        $this->assertSame(['TXT', '_tapcard.kartu.contoh-anda.id'], [$d['dns'][0]['type'], $d['dns'][0]['name']]);
        $this->assertSame(['CNAME', 'tap.localhost'], [$d['dns'][1]['type'], $d['dns'][1]['value']]);
        $this->api('POST', '/bio-domain', ['domain' => 'lain.contoh-anda.id', 'card' => $card->card_token])->assertStatus(409);

        // workspace lain tidak melihat / menghapus domain ini, dan tidak bisa memakai nama yang sama
        $this->actingAs($budi);
        $this->api('GET', '/bio-domain')->assertJsonPath('data.domain', null);
        $this->api('DELETE', '/bio-domain')->assertNotFound();
        $this->api('POST', '/bio-domain', ['domain' => 'kartu.contoh-anda.id', 'card' => $this->digitalCard($budi)->card_token])->assertStatus(422);
        $this->assertSame(1, TenantDomain::count());
    }

    public function test_verified_domain_serves_only_the_owners_card_and_stops_after_downgrade(): void
    {
        $rina = $this->onPlan($this->makeUser(), 'digital_proplus');
        $card = $this->digitalCard($rina);
        $this->actingAs($rina);
        $d = $this->api('POST', '/bio-domain', ['domain' => 'kartu.contoh-anda.id', 'card' => $card->card_token])->json('data');
        $other = $this->digitalCard($this->makeUser('budi@example.com', 'Budi'));
        $site = fn (string $path = '/') => 'http://kartu.contoh-anda.id'.$path;

        // belum terverifikasi: tidak disajikan, diarahkan ke tautan kartu biasa; Caddy tidak menerbitkan sertifikat
        $this->get($site())->assertRedirect("http://tap.localhost/c/{$card->card_token}");
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/internal/caddy-ask?domain=kartu.contoh-anda.id')->assertNotFound();

        $this->dns([]);
        $this->api('POST', '/bio-domain/verify')->assertStatus(202);
        $this->assertSame('pending', TenantDomain::first()->status);
        $this->dns(['_tapcard.kartu.contoh-anda.id' => [$d['dns'][0]['value']]]);
        $this->api('POST', '/bio-domain/verify')->assertStatus(202);
        $this->assertSame('active', TenantDomain::first()->status);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/internal/caddy-ask?domain=kartu.contoh-anda.id')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);

        // akar domain = profil kartu; tautan halaman tetap di domain sendiri; tap tercatat sebagai kunjungan langsung
        $html = $this->withHeader('User-Agent', self::PHONE)->get($site('/?utm_source=ig'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->getContent();
        $this->assertStringContainsString('"bioDomain":{"token":"'.$card->card_token.'"}', $html);
        $this->assertStringContainsString('http:\/\/kartu.contoh-anda.id\/c\/'.$card->card_token.'\/vcard', $html);
        $tap = Tap::withoutGlobalScope(TenantScope::class)->where('card_id', $card->id)->firstOrFail();
        $this->assertSame(['direct', 'ig'], [$tap->channel, $tap->utm_source]);
        $this->get($site("/c/{$card->card_token}"))->assertRedirect('/');
        $this->getJson($site("/api/c/{$card->card_token}"))->assertOk()->assertJsonPath('data.state', 'profile');
        $this->get($site("/c/{$card->card_token}/vcard"))->assertOk()->assertHeader('Content-Type', 'text/vcard; charset=utf-8');
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get($site('/robots.txt'))->getContent());

        // kartu orang lain, rute workspace, dan jalur lain tidak bisa dibuka lewat domain ini
        $this->getJson($site("/api/c/{$other->card_token}"))->assertNotFound();
        $this->get($site("/c/{$other->card_token}"))->assertNotFound();
        $this->getJson($site('/api/me'))->assertNotFound();
        $this->get($site('/dashboard'))->assertNotFound();
        $this->get($site('/k'))->assertNotFound();

        // formulir & Tukar Kontak lewat domain sendiri (same-origin)
        $this->postJson($site("/api/c/{$card->card_token}/connect"), ['name' => 'Sari', 'email' => 'sari@contoh.id', 'consent' => true, 't' => Crypt::encryptString((string) (time() - 10))])->assertCreated();

        // paket turun: domain berhenti (kembali ke tautan biasa) tetapi konfigurasi tetap
        $this->onPlan($rina, 'digital_pro');
        Cache::flush();
        $this->get($site())->assertRedirect("http://tap.localhost/c/{$card->card_token}");
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/internal/caddy-ask?domain=kartu.contoh-anda.id')->assertNotFound();
        $this->assertSame('active', TenantDomain::first()->status);
        $this->actingAs($rina);
        $this->api('GET', '/bio-domain')->assertJsonPath('data.domain.plan_lost', true)->assertJsonPath('data.domain.serving', false);
        $this->api('POST', '/bio-domain/verify')->assertForbidden();

        $this->onPlan($rina, 'digital_proplus');
        Cache::flush();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get($site())->assertOk();
        $this->api('DELETE', '/bio-domain')->assertNoContent();
        Cache::flush();
        $this->get($site())->assertNotFound();
    }
}
