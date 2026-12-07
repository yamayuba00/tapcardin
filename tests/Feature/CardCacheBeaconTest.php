<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Jobs\RecordTap;
use App\Models\Card;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Mode cache halaman kartu (CARD_CACHE_TTL): HTML publik boleh di-cache, tap dicatat beacon; kasus lain tetap dicatat di server. */
class CardCacheBeaconTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function shell(Card $card, string $ua = 'HP-A', string $query = '')
    {
        return $this->get($this->host('tap', "/c/{$card->card_token}$query"), ['User-Agent' => $ua]);
    }

    private function hit(Card $card, string $ua = 'HP-A', string $query = '')
    {
        return $this->post($this->host('tap', "/api/c/{$card->card_token}/hit$query"), [], ['User-Agent' => $ua]);
    }

    public function test_default_mode_keeps_recording_in_the_shell_and_never_caches(): void
    {
        Queue::fake();
        config(['tapcard.card_cache.ttl' => 0]);
        $card = $this->makeCard(CardStatus::Active, $this->makeUser());

        $res = $this->shell($card)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString('"beacon":true', $res->getContent());
        Queue::assertPushed(RecordTap::class, 1);
    }

    public function test_cache_mode_serves_public_html_without_recording_and_flags_beacon(): void
    {
        Queue::fake();
        config(['tapcard.card_cache.ttl' => 60, 'tapcard.card_cache.swr' => 20]);
        $card = $this->makeCard(CardStatus::Active, $this->makeUser());

        $res = $this->shell($card, query: '?src=qr')->assertOk();
        $cc = (string) $res->headers->get('Cache-Control');
        foreach (['public', 'max-age=0', 's-maxage=60', 'stale-while-revalidate=20'] as $directive) {
            $this->assertStringContainsString($directive, $cc);
        }
        $this->assertStringNotContainsString('private', $cc);
        $this->assertStringNotContainsString('no-store', $cc);
        $this->assertStringContainsString('"beacon":true', $res->getContent());
        $this->assertEmpty(array_filter($res->headers->getCookies(), fn ($c) => $c->getName() === config('session.cookie')), 'tanpa cookie sesi → aman di-cache');
        Queue::assertNothingPushed();
    }

    public function test_beacon_records_the_tap_with_source_and_utm_and_dedupes(): void
    {
        Queue::fake();
        $card = $this->makeCard(CardStatus::Active, $this->makeUser());

        $this->hit($card, 'HP-A', '?src=qr&utm_source=ig&utm_campaign=expo&k=1')->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
        Queue::assertPushed(RecordTap::class, function (RecordTap $j) use ($card) {
            return $j->cardId === $card->id && $j->ctx->source === 'qr' && $j->ctx->utmSource === 'ig' && $j->ctx->utmCampaign === 'expo';
        });
        // pengunjung sama (IP+browser) dalam jendela dedup → tidak dicatat lagi
        $this->hit($card, 'HP-A', '?src=qr')->assertNoContent();
        Queue::assertPushed(RecordTap::class, 1);
        // perangkat lain tercatat
        $this->hit($card, 'HP-B')->assertNoContent();
        Queue::assertPushed(RecordTap::class, 2);
    }

    public function test_beacon_ignores_bots_unknown_tokens_and_never_leaks_state(): void
    {
        Queue::fake();
        $card = $this->makeCard(CardStatus::Active, $this->makeUser());
        $this->hit($card, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->assertNoContent();
        $this->post($this->host('tap', '/api/c/ZZZZZZZZZZ/hit'), [], ['User-Agent' => 'HP-A'])->assertNoContent();
        $revoked = $this->makeCard(CardStatus::Revoked, $this->makeUser('lain@example.com', 'Lain'));
        $this->hit($revoked)->assertNoContent();
        Queue::assertNothingPushed();
    }

    public function test_lost_inactive_and_unknown_cards_are_not_cached_and_still_record_on_the_server(): void
    {
        Queue::fake();
        config(['tapcard.card_cache.ttl' => 60]);
        $lost = $this->makeCard(CardStatus::Lost, $this->makeUser());

        $res = $this->shell($lost)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString('"beacon":true', $res->getContent());
        Queue::assertPushed(RecordTap::class, 1); // peringatan "kartu hilang di-tap" tidak boleh bergantung pada cache/beacon

        $this->shell(new Card(['card_token' => 'ZZZZZZZZZZ']))->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_pages_with_pixels_are_never_cached(): void
    {
        Queue::fake();
        config(['tapcard.card_cache.ttl' => 60]);
        $rina = $this->onPlan($this->makeUser(), 'digital_proplus');
        $card = $this->makeCard(CardStatus::Active, $rina);
        $id = $this->profileOf($rina)->public_id;
        $this->actingAs($rina)->patchJson($this->host('app', "/api/profiles/$id"), ['meta_pixel_id' => '123456789012345'])->assertOk();
        Cache::forget('card:'.$card->card_token);

        $res = $this->shell($card, 'HP-Z')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString('"beacon":true', $res->getContent());
        $this->assertStringContainsString('fbq(', $res->getContent());
        Queue::assertPushed(RecordTap::class, 1);
    }
}
