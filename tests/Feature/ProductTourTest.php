<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Status tur produk disimpan di server per pengguna (bukan di browser). */
class ProductTourTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function api(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $data);
    }

    public function test_tour_state_is_empty_then_saved_skipped_done_and_reset(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $rina->update(['preferences' => ['theme' => 'dark']]);

        $this->assertSame([], $this->api('GET', '/me')->assertOk()->json('data.tour'), 'pengguna baru: belum pernah melihat tur');

        $this->api('PUT', '/me/tour', ['tour' => 'dashboard', 'status' => 'skipped'])->assertOk()->assertJsonPath('data.dashboard.status', 'skipped');
        $this->api('GET', '/me')->assertJsonPath('data.tour.dashboard.status', 'skipped');
        $this->api('PUT', '/me/tour', ['tour' => 'dashboard', 'status' => 'done'])->assertOk()->assertJsonPath('data.dashboard.status', 'done');
        $this->assertNotNull($this->api('GET', '/me')->json('data.tour.dashboard.at'));

        // "Ulangi tur" menghapus status; preferensi lain tidak ikut hilang
        $this->api('PUT', '/me/tour', ['tour' => 'dashboard', 'status' => 'reset'])->assertOk();
        $this->assertSame([], $this->api('GET', '/me')->json('data.tour'));
        $this->assertSame('dark', $rina->fresh()->preferences['theme']);
    }

    public function test_tour_state_is_per_user_and_validated(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi');
        $this->actingAs($rina);
        $this->api('PUT', '/me/tour', ['tour' => 'dashboard', 'status' => 'done'])->assertOk();

        $this->actingAs($budi);
        $this->assertSame([], $this->api('GET', '/me')->json('data.tour'), 'status satu pengguna tidak bocor ke yang lain');
        $this->api('PUT', '/me/tour', ['tour' => 'tur-lain', 'status' => 'done'])->assertStatus(422);
        $this->api('PUT', '/me/tour', ['tour' => 'dashboard', 'status' => 'mungkin'])->assertStatus(422);
    }
}
