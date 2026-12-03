<?php

namespace Tests\Feature;

use App\Enums\TenantType;
use App\Models\Connection;
use App\Models\LeadStage;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PUT /api/leads/bulk — tag, tahap, dan hapus massal; izin diperiksa per lead. */
class LeadBulkActionsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private Tenant $org;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->makeUser('owner@majujaya.id', 'Owner MJ');
        $this->member = $this->makeUser('budi@majujaya.id', 'Budi');
        $this->org = Tenant::create([
            'type' => TenantType::Company, 'name' => 'Maju Jaya', 'slug' => 'majujaya', 'owner_user_id' => $this->owner->id,
            'status' => 'active', 'plan_id' => Plan::where('key', 'business')->value('id'), 'settings' => Tenant::DEFAULT_SETTINGS,
        ]);
        app(CurrentTenant::class)->run($this->org, function () {
            foreach (LeadStage::DEFAULTS as $i => $s) {
                LeadStage::create([...$s, 'sort' => $i]);
            }
            TenantMember::create(['user_id' => $this->owner->id, 'role_id' => Role::system('owner')->id, 'status' => 'active']);
            TenantMember::create(['user_id' => $this->member->id, 'role_id' => Role::system('member')->id, 'status' => 'active']);
        });
    }

    private function api(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('majujaya', "/api$path"), $data);
    }

    private function lead(string $name): string
    {
        return $this->api('POST', '/leads', ['name' => $name, 'email' => strtolower($name).'@contoh.com'])->assertCreated()->json('data.id');
    }

    private function row(string $id): ?Connection
    {
        return Connection::withoutGlobalScope(TenantScope::class)->where('public_id', $id)->first();
    }

    public function test_tags_stage_and_delete_in_bulk(): void
    {
        $this->actingAs($this->owner);
        $a = $this->lead('Aaa');
        $b = $this->lead('Bbb');

        $this->api('PUT', '/leads/bulk', ['ids' => [$a, $b], 'action' => 'tag_add', 'tags' => ['vip', 'event']])
            ->assertOk()->assertJsonPath('data.updated', 2)->assertJsonPath('data.skipped', 0);
        $this->assertEqualsCanonicalizing(['vip', 'event'], $this->row($a)->tags);

        $this->api('PUT', '/leads/bulk', ['ids' => [$a], 'action' => 'tag_remove', 'tags' => ['event']])->assertOk();
        $this->assertSame(['vip'], $this->row($a)->tags);
        $this->assertEqualsCanonicalizing(['vip', 'event'], $this->row($b)->tags);

        $stage = LeadStage::withoutGlobalScope(TenantScope::class)->where('tenant_id', $this->org->id)->where('kind', 'won')->first();
        $this->api('PUT', '/leads/bulk', ['ids' => [$a, $b], 'action' => 'stage', 'stage_id' => $stage->public_id])->assertOk()->assertJsonPath('data.updated', 2);
        $this->assertSame($stage->id, $this->row($a)->stage_id);
        $this->assertDatabaseHas('lead_activities', ['connection_id' => $this->row($a)->id, 'type' => 'stage_changed']);
        $this->api('PUT', '/leads/bulk', ['ids' => [$a], 'action' => 'stage', 'stage_id' => $stage->public_id])->assertOk()->assertJsonPath('data.updated', 1); // sudah di tahap itu: tidak error

        $this->api('PUT', '/leads/bulk', ['ids' => [$a, $b], 'action' => 'delete'])->assertOk()->assertJsonPath('data.updated', 2);
        $this->assertNull($this->row($a));
        $this->assertDatabaseHas('audit_logs', ['action' => 'lead.deleted']);
    }

    public function test_validation_and_permissions(): void
    {
        $this->actingAs($this->owner);
        $a = $this->lead('Ccc');
        $this->api('PUT', '/leads/bulk', ['ids' => [$a], 'action' => 'boom'])->assertUnprocessable();
        $this->api('PUT', '/leads/bulk', ['ids' => [$a], 'action' => 'tag_add'])->assertUnprocessable();
        $this->api('PUT', '/leads/bulk', ['ids' => array_fill(0, 101, $a), 'action' => 'delete'])->assertUnprocessable();
        $this->api('PUT', '/leads/bulk', ['ids' => ['01ZZZZZZZZZZZZZZZZZZZZZZZZ'], 'action' => 'delete'])->assertNotFound();

        // anggota biasa tidak boleh menghapus, dan tidak bisa mengubah lead milik orang lain
        $this->actingAs($this->member);
        $this->api('PUT', '/leads/bulk', ['ids' => [$a], 'action' => 'delete'])->assertForbidden();
        $r = $this->api('PUT', '/leads/bulk', ['ids' => [$a], 'action' => 'tag_add', 'tags' => ['x']]);
        $this->assertContains($r->status(), [200, 404]);
        $this->assertNotContains('x', $this->row($a)->tags ?? []);
    }
}
