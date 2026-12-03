<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Saklar pemesanan kartu fisik dari panel: ditutup → semua pintu pemesanan menolak (503), kartu digital & baca tidak terpengaruh. */
class CardOrderingSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function panel(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('panel', "/api$path"), $data);
    }

    private function app_(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $data);
    }

    public function test_closing_card_ordering_blocks_every_ordering_entry_point_but_not_reading(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $this->app_('GET', '/me')->assertJsonPath('data.features.card_ordering.open', true);
        $this->assertNotSame(503, $this->app_('POST', '/cart', [])->status(), 'terbuka: sampai ke validasi');

        $this->actingAs($this->makeStaff('platform_owner', 'order-owner@tapcard.test', 'Owner'), 'staff');
        $this->panel('PUT', '/system/card-ordering', ['open' => false, 'message' => 'Belum siap produksi'])
            ->assertOk()->assertJsonPath('data.card_ordering.open', false)->assertJsonPath('data.card_ordering.message', 'Belum siap produksi');

        $this->actingAs($rina);
        $this->app_('GET', '/me')->assertJsonPath('data.features.card_ordering.open', false)->assertJsonPath('data.features.card_ordering.message', 'Belum siap produksi');
        foreach ([['POST', '/cart'], ['POST', '/checkouts'], ['POST', '/orders']] as [$m, $path]) {
            $this->app_($m, $path, [])->assertStatus(503)->assertJsonPath('error.code', 'card_ordering_closed')->assertJsonPath('error.message', 'Belum siap produksi');
        }
        $this->app_('POST', '/checkouts/XXXXXXXXXXXXXXXXXXXXXXXXXX/pay')->assertStatus(503)->assertJsonPath('error.code', 'card_ordering_closed');
        // membaca tetap jalan
        $this->app_('GET', '/orders/catalog')->assertOk();
        $this->app_('GET', '/orders')->assertOk();

        // dibuka lagi → tidak 503
        $this->actingAs($this->makeStaff('platform_admin', 'order-admin@tapcard.test', 'Admin'), 'staff');
        $this->panel('PUT', '/system/card-ordering', ['open' => true])->assertForbidden(); // admin platform tidak punya system.manage
        $this->actingAs($this->makeStaff('platform_owner', 'order-owner2@tapcard.test', 'Owner 2'), 'staff');
        $this->panel('PUT', '/system/card-ordering', ['open' => true])->assertOk()->assertJsonPath('data.card_ordering.open', true);
        $this->actingAs($rina);
        $this->assertNotSame(503, $this->app_('POST', '/cart', [])->status());
    }

    public function test_default_message_is_used_when_none_given(): void
    {
        $this->actingAs($this->makeStaff('platform_owner', 'order-owner@tapcard.test', 'Owner'), 'staff');
        $this->panel('PUT', '/system/card-ordering', ['open' => false])->assertOk();
        $this->assertStringContainsString('Kartu digital online', (string) $this->panel('GET', '/system')->json('data.card_ordering.message'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.card_ordering']);
    }
}
