<?php

namespace Tests\Feature;

use App\Actions\Cards\ActivateCard;
use App\Enums\CardStatus;
use App\Enums\TenantType;
use App\Models\Card;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\CardPeriod;
use App\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Kartu fisik perusahaan: masa pakai 6 bulan dari aktivasi, tap tanpa batas, aman saat perpanjang. */
class CompanyCardPeriodTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private Tenant $org;

    private User $budi;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->makeUser('owner@majujaya.id', 'Owner MJ');
        $this->org = Tenant::create([
            'type' => TenantType::Company, 'name' => 'Maju Jaya', 'slug' => 'majujaya', 'owner_user_id' => $this->owner->id,
            'status' => 'active', 'plan_id' => Plan::where('key', 'business')->value('id'), 'settings' => Tenant::DEFAULT_SETTINGS,
        ]);
        $this->budi = $this->makeUser('budi@majujaya.id', 'Budi');
        app(CurrentTenant::class)->run($this->org, fn () => TenantMember::create(['user_id' => $this->owner->id, 'role_id' => Role::system('owner')->id, 'status' => 'active']));
        app(CurrentTenant::class)->run($this->org, fn () => TenantMember::create(['user_id' => $this->budi->id, 'role_id' => Role::system('member')->id, 'status' => 'active']));
    }

    /** kartu fisik perusahaan milik Budi (aktif, atau siap diaktifkan) */
    private function companyCard(CardStatus $status, ?int $validDays = null, array $extra = []): Card
    {
        $card = $this->makeCard($status === CardStatus::Active ? CardStatus::Active : CardStatus::Unclaimed, $status === CardStatus::Active ? $this->budi : null);
        $card->forceFill([
            'tenant_id' => $this->org->id, 'form' => Card::PHYSICAL, 'assigned_user_id' => $this->budi->id,
            'valid_until' => $validDays === null ? null : now()->addDays($validDays)->startOfSecond(),
        ] + $extra)->save();

        return $card->fresh();
    }

    public function test_activation_starts_six_month_period_without_tap_quota(): void
    {
        $card = $this->companyCard(CardStatus::Unclaimed);

        app(ActivateCard::class)->handle($card->card_token, $this->budi);

        $card->refresh();
        $this->assertSame(CardStatus::Active, $card->status);
        $this->assertEqualsWithDelta(now()->addMonths(CardPeriod::months())->timestamp, $card->valid_until->timestamp, 120);
        $this->assertNull($card->tap_quota, 'kartu perusahaan tanpa kuota tap');
    }

    public function test_early_renewal_extends_from_end_of_period(): void
    {
        $card = $this->companyCard(CardStatus::Active, 60);
        $end = $card->valid_until;

        $this->renew($card);

        $card->refresh();
        $this->assertEqualsWithDelta($end->addMonths(CardPeriod::months())->timestamp, $card->valid_until->timestamp, 120);
        $this->assertNull($card->tap_quota, 'perpanjangan tidak mengisi kuota tap');
    }

    public function test_renewal_after_expiry_starts_fresh_period(): void
    {
        $card = $this->companyCard(CardStatus::Active, -20);

        $this->renew($card);

        $card->refresh();
        $this->assertEqualsWithDelta(now()->addMonths(CardPeriod::months())->timestamp, $card->valid_until->timestamp, 120);
        $this->assertNull($card->tap_quota);
    }

    public function test_company_card_taps_are_never_blocked(): void
    {
        // data lama: kuota "habis" sebelum kuota dihapus
        $card = $this->companyCard(CardStatus::Active, 60, ['tap_quota' => 6000, 'tap_used' => 6000, 'tap_quota_alert' => 100]);
        $m = require base_path('database/migrations/2026_12_26_000100_unlimited_taps_and_one_profile.php');
        $m->up();
        $card->refresh();
        $this->assertSame([null, 0, 0], [$card->tap_quota, (int) $card->tap_used, (int) $card->tap_quota_alert]);
        $this->assertNotNull($card->valid_until, 'masa pakai tidak disentuh migrasi');

        foreach (range(1, 30) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.'.$i])->getJson($this->host('tap', "/api/c/{$card->card_token}"))
                ->assertOk()->assertJsonPath('data.state', 'profile');
        }
        $this->assertSame(30, DB::table('taps')->where('card_id', $card->id)->count(), 'semua tap tercatat');
    }

    private function renew(Card $card): void
    {
        $this->actingAs($this->budi);
        $invoiceId = $this->json('POST', $this->host('majujaya', "/api/cards/{$card->card_token}/renew"))->assertCreated()->json('data.invoice.id');
        $this->actingAs($this->owner);
        $this->postJson($this->host('majujaya', "/api/billing/invoices/{$invoiceId}/simulate"), ['result' => 'paid', 'method' => 'QRIS'])->assertOk();
    }
}
