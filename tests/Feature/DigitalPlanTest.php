<?php

namespace Tests\Feature;

use App\Actions\Auth\DeleteAccount;
use App\Actions\Auth\LoginUser;
use App\Enums\CardStatus;
use App\Models\Card;
use App\Models\Connection;
use App\Models\Profile;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kartu digital (tanpa kuota tap, 1 bio link, fitur mengikuti paket) & skema hapus akun. */
class DigitalPlanTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $ip = 1;

    private function digitalOf(User $user): Card
    {
        return Card::acrossTenants()->where(['holder_user_id' => $user->id, 'form' => 'digital'])->firstOrFail();
    }

    /** Kunjungan dari pengunjung berbeda (IP lain) → lolos dedupe, dihitung sebagai tap. */
    private function visit(Card $card)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.'.$this->ip++])->getJson($this->host('tap', "/api/c/{$card->card_token}"));
    }

    private function api(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $data);
    }

    public function test_digital_card_profile_always_opens_without_quota_or_quota_emails(): void
    {
        $rina = $this->makeUser();
        $card = $this->digitalOf($rina);
        $this->assertNull($card->tap_quota, 'kartu digital tanpa kuota tap');
        // data lama sebelum migrasi: kuota "habis" tidak lagi menahan profil
        $card->update(['tap_quota' => 10, 'tap_used' => 10, 'tap_quota_alert' => 100]);
        foreach (range(1, 5) as $_) {
            $this->visit($card)->assertJsonPath('data.state', 'profile');
        }
        $this->assertSame(5, DB::table('taps')->where('card_id', $card->id)->count(), 'tap unik tetap dicatat untuk statistik');
        $this->assertSame(0, DB::table('notifications')->where(['user_id' => $rina->id, 'type' => 'tap_quota'])->count());

        // kunjungan ulang pengunjung yang sama tetap di-dedupe, bot tidak dihitung
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])->getJson($this->host('tap', "/api/c/{$card->card_token}"))->assertJsonPath('data.state', 'profile');
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9', 'HTTP_USER_AGENT' => 'facebookexternalhit/1.1'])->getJson($this->host('tap', "/api/c/{$card->card_token}"));
        $this->assertSame(5, DB::table('taps')->where('card_id', $card->id)->count());
    }

    public function test_migration_unblocks_digital_cards_and_voids_open_topups(): void
    {
        $rina = $this->makeUser();
        $card = $this->digitalOf($rina);
        $card->update(['tap_quota' => 1500, 'tap_used' => 1500, 'tap_quota_alert' => 100]);
        $company = $this->makeCard(CardStatus::Active, $this->makeUser('lain@example.com'));
        $company->update(['tap_quota' => 6000, 'tap_used' => 10]);
        $inv = DB::table('invoices')->insertGetId(['public_id' => (string) Str::ulid(), 'tenant_id' => $rina->personal_tenant_id,
            'number' => 'INV/T/1', 'type' => 'topup', 'status' => 'issued', 'subtotal' => 70000, 'total' => 70000, 'lines' => '[]',
            'billing_snapshot' => json_encode(['card_id' => $card->id, 'taps' => 2000]), 'created_at' => now(), 'updated_at' => now()]);

        $m = require base_path('database/migrations/2026_12_25_000100_digital_card_pricing.php');
        $m->up();

        $this->assertSame([null, 0], [$card->fresh()->tap_quota, $card->fresh()->tap_quota_alert]);
        $this->assertSame(6000, $company->fresh()->tap_quota, 'kuota kartu fisik tidak disentuh');
        $this->assertSame('void', DB::table('invoices')->where('id', $inv)->value('status'));
        $this->visit($card)->assertJsonPath('data.state', 'profile');
    }

    public function test_physical_card_has_no_tap_quota(): void
    {
        $card = $this->makeCard(CardStatus::Active, $this->makeUser());
        $this->assertNull($card->fresh()->tap_quota);
        $this->visit($card)->assertJsonPath('data.state', 'profile');
        $this->visit($card)->assertJsonPath('data.state', 'profile');
        $this->assertSame(0, $card->fresh()->tap_used, 'kuota hanya untuk kartu digital');
    }

    public function test_tap_topup_is_no_longer_sold(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $s = $this->api('GET', '/me/settings')->assertOk()->json('data');
        $this->assertArrayNotHasKey('topup', $s['digital_card']);
        $this->assertArrayNotHasKey('taps', $s['digital_card']);
        $this->assertSame(1, $s['digital_card']['bio_pages']['limit']);
        $this->assertArrayNotHasKey('tap_quota', $s['notification_types']);
        $this->api('POST', '/billing/tap-topup')->assertNotFound();
    }

    public function test_digital_card_gets_one_bio_link_physical_gets_three(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $digital = Profile::acrossTenants()->find($this->digitalOf($rina)->profile_id);
        $this->api('GET', "/profiles/{$digital->public_id}/pages")->assertJsonPath('meta.limit', 1);
        $this->api('POST', "/profiles/{$digital->public_id}/pages", ['name' => 'Pameran'])->assertJsonPath('error.code', 'bio_page_limit');

        $physical = Profile::acrossTenants()->create(['tenant_id' => $rina->personal_tenant_id, 'user_id' => $rina->id, 'label' => 'Fisik', 'display_name' => 'Rina']);
        $this->makeCard(CardStatus::Active, $rina)->update(['profile_id' => $physical->id]); // 1 kartu = 1 profil
        $this->api('GET', "/profiles/{$physical->public_id}/pages")->assertJsonPath('meta.limit', 3);
        $this->api('POST', "/profiles/{$physical->public_id}/pages", ['name' => 'Pameran'])->assertCreated();
        $this->api('POST', "/profiles/{$physical->public_id}/pages", ['name' => 'Personal'])->assertCreated();
        $this->api('POST', "/profiles/{$physical->public_id}/pages", ['name' => 'Lagi'])->assertJsonPath('error.code', 'bio_page_limit');
    }

    public function test_deleted_account_releases_identity_and_signing_up_again_starts_fresh(): void
    {
        $rina = $this->makeUser();
        $rina->update(['handle' => 'rina']);
        $old = $this->digitalOf($rina);
        $this->actingAs($rina)->deleteJson($this->host('app', '/api/me'), ['confirm_email' => 'rina@example.com'])->assertOk();

        $gone = User::withTrashed()->find($rina->id);
        $this->assertSoftDeleted($gone);
        $this->assertSame(["deleted-{$rina->id}@invalid", null], [$gone->email, $gone->handle]);
        $this->assertSame(CardStatus::Revoked, $old->fresh()->status);
        $this->assertSame('pending_deletion', Tenant::find($rina->personal_tenant_id)->status->value);

        // daftar lagi dengan email yang sama → akun baru yang kosong, bukan yang lama
        // (login memakai sesi request terakhir — host app., bukan tap. yang tanpa sesi)
        $again = app(LoginUser::class)->byEmail('rina@example.com', 'Rina Baru');
        $this->getJson($this->host('tap', "/api/c/{$old->card_token}"))->assertJsonPath('data.reason', 'revoked');
        $this->assertNotSame($rina->id, $again->id);
        $this->assertNotSame($rina->personal_tenant_id, $again->personal_tenant_id);
        $this->assertSame(0, Connection::acrossTenants()->where('tenant_id', $again->personal_tenant_id)->count());
        $this->assertNotSame($old->id, $this->digitalOf($again)->id);
        $this->assertSame(0, (int) $this->digitalOf($again)->tap_used, 'kartu digital baru, pemakaian mulai dari awal');
    }

    public function test_purge_after_retention_deletes_personal_data_but_keeps_history(): void
    {
        $rina = $this->makeUser();
        $card = $this->digitalOf($rina);
        $this->visit($card);
        Connection::acrossTenants()->create(['tenant_id' => $rina->personal_tenant_id, 'name' => 'Budi', 'email' => 'budi@example.com', 'source' => 'manual',
            'stage_id' => DB::table('lead_stages')->where('tenant_id', $rina->personal_tenant_id)->value('id')]);
        $tapCount = DB::table('taps')->where('card_id', $card->id)->count();
        $this->assertGreaterThan(0, $tapCount);

        app(DeleteAccount::class)->handle($rina);
        Artisan::call('tapcard:prune');
        $this->assertSame(1, Profile::acrossTenants()->where('user_id', $rina->id)->count(), 'belum 30 hari: data masih ada');

        DB::table('users')->where('id', $rina->id)->update(['deleted_at' => now()->subDays(31)]);
        Artisan::call('tapcard:prune');

        $this->assertSame(0, Profile::acrossTenants()->where('user_id', $rina->id)->count());
        $this->assertSame(0, Connection::acrossTenants()->where('tenant_id', $rina->personal_tenant_id)->count());
        $this->assertSame('Pengguna dihapus', DB::table('users')->where('id', $rina->id)->value('name'));
        $this->assertSame('deleted', DB::table('tenants')->where('id', $rina->personal_tenant_id)->value('status'));
        // riwayat: kartu (dicabut) & tap tetap ada, tanpa identitas
        $this->assertSame('revoked', DB::table('cards')->where('id', $card->id)->value('status'));
        $this->assertSame($tapCount, DB::table('taps')->where('card_id', $card->id)->whereNull('holder_user_id')->count());
    }

    public function test_owner_of_company_workspace_must_hand_it_over_before_deleting(): void
    {
        $rina = $this->makeUser();
        Tenant::create(['type' => 'company', 'name' => 'PT Maju', 'slug' => 'maju', 'owner_user_id' => $rina->id, 'status' => 'active', 'plan_id' => DB::table('plans')->where('key', 'starter')->value('id'), 'settings' => Tenant::DEFAULT_SETTINGS]);
        $this->actingAs($rina)->deleteJson($this->host('app', '/api/me'), ['confirm_email' => 'rina@example.com'])->assertJsonPath('error.code', 'owns_workspace');
        $this->assertNotSoftDeleted($rina);
    }
}
