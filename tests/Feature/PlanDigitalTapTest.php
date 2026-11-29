<?php

namespace Tests\Feature;

use App\Authz\PlanFeatures;
use App\Models\Card;
use App\Models\Plan;
use App\Support\TapQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Paket perorangan: Gratis 1 kartu aktif; tap kartu digital tanpa kuota di semua paket (kuota hanya kartu perusahaan). */
class PlanDigitalTapTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_free_plan_allows_one_active_card(): void
    {
        $this->assertSame(1, Plan::where('key', 'personal_free')->value('limits')['cards_active'] ?? null);
    }

    public function test_digital_card_has_no_quota_on_any_plan(): void
    {
        foreach (['personal_free', 'digital_basic', 'digital_pro', 'personal_pro'] as $key) {
            $user = $this->makeUser("u-$key@example.com");
            $tenant = $user->personalTenant;
            $tenant->update(['plan_id' => Plan::where('key', $key)->value('id')]);
            PlanFeatures::forget($tenant);
            $card = Card::acrossTenants()->where(['holder_user_id' => $user->id, 'form' => 'digital'])->firstOrFail();
            $this->assertNull($card->tap_quota, "kartu digital baru tanpa kuota ($key)");
            $this->assertNull(TapQuota::of($card)['quota']);
            $this->assertFalse(TapQuota::of($card)['exhausted']);
        }
    }
}
