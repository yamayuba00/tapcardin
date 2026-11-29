<?php

namespace Tests;

use App\Actions\Auth\RegisterUser;
use App\Authz\PlanFeatures;
use App\Enums\BatchStatus;
use App\Enums\CardStatus;
use App\Models\Batch;
use App\Models\Card;
use App\Models\Plan;
use App\Models\Profile;
use App\Models\Role;
use App\Models\StaffAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Altcha;
use App\Support\Base62;
use App\Support\Crockford;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantScope;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    public const ACTIVATION_CODE = '7K2M9QXP';

    /**
     * TEST_CLOCK=2026-11-08T01:30:00+07:00 → semua tes berjalan pada jam itu. CI menjalankan seluruh tes sekali lagi di
     * jam rawan (00.00–07.00 WIB: tanggal WIB sudah berganti, tanggal UTC belum) agar bug zona waktu ketahuan.
     */
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tap_api.key' => 'test-api-key']);
        $this->withHeader('X-Tap-Key', 'test-api-key');
        if ($clock = getenv('TEST_CLOCK')) {
            $this->travelTo(Carbon::parse($clock));
        }
        // relasi yang dimuat malas di dalam daftar (N+1) langsung menggagalkan tes
        Model::preventLazyLoading();
    }

    protected function host(string $sub, string $path = '/'): string
    {
        return "http://$sub.localhost".$path;
    }

    /** Selesaikan challenge ALTCHA sungguhan (seperti widget di browser) → payload base64 untuk field `altcha`. */
    protected function altcha(): string
    {
        $c = Altcha::challenge();
        for ($n = 0; $n <= 0xFFFFFF; $n++) {
            $key = Altcha::derive($c['parameters'], $n);
            if (str_starts_with($key, $c['parameters']['keyPrefix'])) {
                return base64_encode(json_encode(['challenge' => $c, 'solution' => ['counter' => $n, 'derivedKey' => $key, 'time' => 1]]));
            }
        }
        $this->fail('Challenge ALTCHA tidak terpecahkan.');
    }

    protected function makeUser(string $email = 'rina@example.com', string $name = 'Rina Saputra'): User
    {
        return app(RegisterUser::class)->handle($email, $name);
    }

    /** Pindahkan workspace personal pengguna ke paket lain (mis. digital_pro = semua fitur kartu digital). */
    protected function onPlan(User $user, string $key): User
    {
        $tenant = Tenant::withoutGlobalScopes()->findOrFail($user->personal_tenant_id);
        $tenant->update(['plan_id' => Plan::where('key', $key)->value('id')]);
        PlanFeatures::forget($tenant);
        $user->unsetRelation('personalTenant'); // pengguna yang sama dipakai actingAs antar-permintaan

        return $user;
    }

    /** Akun staf panel (tabel staff_accounts, terpisah dari pengguna). */
    protected function makeStaff(string $role = 'platform_owner', string $email = 'staf@tapcard.test', string $name = 'Staf', array $extra = []): StaffAccount
    {
        return StaffAccount::create([
            'email' => $email, 'name' => $name, 'role_id' => Role::system($role)->id, 'status' => 'active', 'last_reverified_at' => now(), ...$extra,
        ]);
    }

    /** Staf memakai guard `staff`, pengguna guard `web`; guard lain dikosongkan agar satu langkah tes = satu identitas. */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $guard ??= $user instanceof StaffAccount ? 'staff' : 'web';
        $this->app['auth']->guard($guard === 'staff' ? 'web' : 'staff')->forgetUser();

        return parent::actingAs($user, $guard);
    }

    protected function profileOf(User $user): Profile
    {
        return Profile::withoutGlobalScope(TenantScope::class)->where('user_id', $user->id)->orderBy('id')->firstOrFail();
    }

    /** Kartu dalam status tertentu; `active` otomatis dipasang ke profil pertama pemegang. */
    protected function makeCard(CardStatus $status = CardStatus::Unclaimed, ?User $holder = null, ?User $buyer = null): Card
    {
        $batch = Batch::create([
            'code' => 'T'.Base62::random(6), 'status' => BatchStatus::TokensGenerated, 'chip_type' => 'ntag213',
            'quantity' => 1,
        ]);
        $tenantId = $holder?->personal_tenant_id ?? $buyer?->personal_tenant_id;

        $card = Card::create([
            'card_token' => Base62::random(10),
            'short_code' => Crockford::random(8),
            'status' => $status,
            'chip_type' => 'ntag213',
            'activation_code_hash' => Hash::make(self::ACTIVATION_CODE),
            'tenant_id' => $tenantId,
            'holder_user_id' => $status === CardStatus::Active || $status === CardStatus::Paused || $status === CardStatus::Lost ? $holder?->id : null,
            'assigned_user_id' => $buyer?->id,
            'profile_id' => $holder && in_array($status, [CardStatus::Active, CardStatus::Paused, CardStatus::Lost], true) ? $this->profileOf($holder)->id : null,
            'batch_id' => $batch->id,
            'sequence' => 1,
            'encoded_at' => now(),
            'qc_passed_at' => now(),
            'lost_at' => $status === CardStatus::Lost ? now() : null,
        ]);

        return $card;
    }

    protected function inTenantOf(User $user, callable $fn): mixed
    {
        return app(CurrentTenant::class)->run($user->personalTenant, $fn);
    }
}
