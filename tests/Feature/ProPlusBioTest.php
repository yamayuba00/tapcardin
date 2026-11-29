<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Mail\FormAutoReply;
use App\Models\Card;
use App\Models\EmailUnsubscribe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Pro+: jadwal tampil blok (ditegakkan server) & balasan otomatis formulir (email teks biasa, dibatasi). */
class ProPlusBioTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public const XSS = '<script>alert(1)</script>\'"><img src=x onerror=alert(1)>';

    /** @return array{0: User, 1: Card, 2: callable} pemilik, kartu aktif, simpan(blocks) */
    private function owner(string $plan = 'digital_proplus', string $email = 'rina@example.com'): array
    {
        $rina = $this->onPlan($this->makeUser($email), $plan);
        $card = $this->makeCard(CardStatus::Active, $rina);
        $id = $this->profileOf($rina)->public_id;
        $page = $this->actingAs($rina)->getJson($this->host('app', "/api/profiles/$id/pages"))->json('data.0');
        $save = fn (array $blocks) => $this->actingAs($rina)->putJson($this->host('app', "/api/profiles/$id/pages/{$page['id']}"),
            ['name' => 'Utama', 'theme' => $page['theme'], 'blocks' => $blocks]);

        return [$rina, $card, $save];
    }

    private function publicBlocks(Card $card): array
    {
        return $this->getJson($this->host('tap', "/api/c/{$card->card_token}"))->json('data.profile.blocks');
    }

    private function submit(Card $card, string $block, array $body)
    {
        return $this->postJson($this->host('tap', "/api/c/{$card->card_token}/forms/$block"), $body + [
            'consent' => true, 't' => Crypt::encryptString((string) (time() - 10)),
        ]);
    }

    public function test_block_schedule_is_enforced_on_the_public_page_and_gated_to_pro_plus(): void
    {
        $this->travelTo('2026-12-10 10:00:00'); // 17.00 WIB
        [, , $save] = $this->owner('digital_pro', 'pro@example.com');
        $promo = ['type' => 'button', 'data' => ['label' => 'Promo', 'url' => 'https://contoh.id'], 'show_from' => '2026-12-12T09:00'];
        $this->assertStringContainsString('Pro+', $save([$promo])->assertStatus(422)->json('error.fields')['blocks.0.show_from'][0]);

        [, $card, $save] = $this->owner();
        $bad = $save([['type' => 'text', 'data' => ['body' => 'x'], 'show_from' => '2026-12-10T18:00', 'show_until' => '2026-12-10T17:00']])->assertStatus(422);
        $this->assertArrayHasKey('blocks.0.show_until', $bad->json('error.fields'));
        $save([['type' => 'text', 'data' => ['body' => 'x'], 'show_from' => '2026-13-40T99:00']])->assertStatus(422);

        $blocks = $save([
            ['type' => 'button', 'data' => ['label' => 'Selalu', 'url' => 'https://contoh.id']],
            ['type' => 'button', 'data' => ['label' => 'Nanti', 'url' => 'https://contoh.id'], 'show_from' => '2026-12-12T09:00'],
            ['type' => 'button', 'data' => ['label' => 'Sekarang', 'url' => 'https://contoh.id'], 'show_from' => '2026-12-10T16:00', 'show_until' => '2026-12-10T18:00'],
            ['type' => 'form', 'data' => ['label' => 'Daftar', 'contact' => 'email', 'fields' => []], 'show_until' => '2026-12-09T23:59'],
        ])->assertOk()->json('data.blocks');
        $this->assertSame(['2026-12-12T09:00', null], [$blocks[1]['show_from'], $blocks[1]['show_until']], 'disimpan & dikembalikan dalam WIB');

        $this->assertSame(['Selalu', 'Sekarang'], array_column($this->publicBlocks($card), 'label'), 'blok di luar jadwal tidak dikirim');
        $this->submit($card, $blocks[3]['id'], ['name' => 'Budi', 'email' => 'budi@contoh.id'])->assertNotFound();

        $this->travelTo('2026-12-12 02:00:00'); // 09.00 WIB
        $this->assertSame(['Selalu', 'Nanti'], array_column($this->publicBlocks($card), 'label'), 'cache kartu tidak menahan jadwal');
    }

    public function test_schedule_kept_after_downgrade_but_cannot_be_changed(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        [$rina, $card, $save] = $this->owner();
        $b = $save([['type' => 'button', 'data' => ['label' => 'Nanti', 'url' => 'https://contoh.id'], 'show_from' => '2026-12-12T09:00']])->json('data.blocks.0');
        $this->onPlan($rina, 'digital_pro');
        $same = ['id' => $b['id'], 'type' => 'button', 'data' => $b['data'], 'show_from' => '2026-12-12T09:00'];
        $save([$same])->assertOk();
        $this->assertSame([], $this->publicBlocks($card), 'jadwal tersimpan tetap berlaku');
        $save([['show_from' => '2026-12-13T09:00'] + $same])->assertStatus(422);
        $save([['show_from' => null] + $same])->assertOk(); // menghapus jadwal selalu boleh
        Cache::forget("card:{$card->card_token}");
        $this->assertCount(1, $this->publicBlocks($card));
    }

    public function test_form_autoreply_goes_once_per_address_per_day_only_to_the_submitter(): void
    {
        Mail::fake();
        [, , $save] = $this->owner('digital_pro', 'pro@example.com');
        $reply = ['enabled' => true, 'subject' => 'Terima kasih', 'body' => 'Halo'];
        $this->assertStringContainsString('Pro+', $save([['type' => 'form', 'data' => ['label' => 'Tanya', 'fields' => [], 'autoreply' => $reply]]])
            ->assertStatus(422)->json('error.fields')['blocks.0.data.autoreply'][0]);

        [, $card, $save] = $this->owner();
        $wa = $save([['type' => 'form', 'data' => ['label' => 'Tanya', 'contact' => 'whatsapp', 'fields' => [], 'autoreply' => $reply]]])->assertStatus(422);
        $this->assertArrayHasKey('blocks.0.data.autoreply.enabled', $wa->json('error.fields'));
        $save([['type' => 'form', 'data' => ['label' => 'Tanya', 'fields' => [], 'autoreply' => ['enabled' => true, 'subject' => '', 'body' => '']]]])->assertStatus(422);

        $form = $save([['type' => 'form', 'data' => ['label' => 'Tanya', 'title' => 'Konsultasi', 'fields' => [],
            'autoreply' => ['enabled' => true, 'subject' => "Terima kasih\r\nBcc: korban@contoh.id ".self::XSS, 'body' => 'Baris satu '.self::XSS."\nBaris dua\n\nParagraf dua"]]]])
            ->assertOk()->json('data.blocks.0');
        $this->assertStringNotContainsString("\n", $form['data']['autoreply']['subject'], 'subjek satu baris (tanpa header injection)');
        $this->assertArrayNotHasKey('autoreply', $this->publicBlocks($card)[0], 'isi balasan tidak dikirim ke pengunjung');

        $this->submit($card, $form['id'], ['name' => 'Sari', 'email' => 'Sari@Contoh.id'])->assertCreated();
        $this->submit($card, $form['id'], ['name' => 'Sari', 'email' => 'sari@contoh.id'])->assertCreated();
        $this->submit($card, $form['id'], ['name' => 'Tanpa email', 'whatsapp' => '081234567890'])->assertCreated();
        EmailUnsubscribe::create(['email' => 'stop@contoh.id']);
        $this->submit($card, $form['id'], ['name' => 'Stop', 'email' => 'stop@contoh.id'])->assertCreated();
        $this->submit($card, $form['id'], ['name' => 'Bot', 'email' => 'bot@contoh.id', 'website' => 'spam'])->assertCreated();

        Mail::assertQueued(FormAutoReply::class, 1);
        Mail::assertQueued(FormAutoReply::class, function (FormAutoReply $m) {
            $html = $m->render();
            $this->assertStringNotContainsString('<script>alert', $html);
            $this->assertStringNotContainsString('<img src=x', $html);
            $this->assertStringContainsString('&lt;script&gt;', $html);
            $this->assertStringContainsString('Baris satu', $html);
            $this->assertStringContainsString('Anda menerima email ini karena mengisi formulir', $html);
            $this->assertSame('notify', $m->queue);

            return $m->hasTo('sari@contoh.id') && $m->ownerName === 'Rina Saputra' && str_contains($m->envelope()->from->name, 'Rina Saputra');
        });

        // besok boleh lagi
        $this->travel(1)->days();
        $this->submit($card, $form['id'], ['name' => 'Sari', 'email' => 'sari@contoh.id'])->assertCreated();
        Mail::assertQueued(FormAutoReply::class, 2);
    }

    public function test_autoreply_is_rate_limited_per_ip_and_stops_after_downgrade(): void
    {
        Mail::fake();
        [$rina, $card, $save] = $this->owner();
        $form = $save([['type' => 'form', 'data' => ['label' => 'Tanya', 'fields' => [], 'autoreply' => ['enabled' => true, 'subject' => 'Hai', 'body' => 'Terima kasih']]]])->json('data.blocks.0');
        foreach (range(1, 8) as $i) {
            $this->submit($card, $form['id'], ['name' => "Orang $i", 'email' => "orang$i@contoh.id"]);
        }
        Mail::assertQueued(FormAutoReply::class, 5);

        $this->onPlan($rina, 'digital_pro');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
        $this->submit($card, $form['id'], ['name' => 'Lain', 'email' => 'lain@contoh.id'])->assertCreated();
        Mail::assertQueued(FormAutoReply::class, 5);
    }
}
