<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Maintenance dari panel: hanya domain utama yang jatuh; subdomain, webhook pembayaran, dan health check tetap berjalan. */
class MainDomainMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function setMaintenance(array $body)
    {
        return $this->json('PUT', $this->host('panel', '/api/system/maintenance'), $body);
    }

    public function test_maintenance_only_takes_down_the_main_domain(): void
    {
        $this->actingAs($this->makeStaff('platform_owner', 'maint-owner@tapcard.test', 'Owner'), 'staff');
        $this->assertSame(200, $this->get('http://localhost/')->status(), 'normal sebelum diaktifkan');

        $this->setMaintenance(['enabled' => true, 'message' => 'Upgrade database', 'until' => now()->addHour()->toIso8601String()])
            ->assertOk()->assertJsonPath('data.maintenance.active', true);

        // domain utama: halaman maintenance 503 (HTML) / JSON 503 untuk API
        $this->get('http://localhost/')->assertStatus(503)->assertSee('Upgrade database')->assertSee('Perkiraan selesai')->assertHeader('Retry-After');
        $this->json('GET', 'http://localhost/api/showcase')->assertStatus(503)->assertJsonPath('error.code', 'maintenance');
        $this->get('http://www.localhost/')->assertStatus(503);

        // subdomain, webhook di domain utama, dan health check tidak terpengaruh
        $this->assertSame(200, $this->get($this->host('app', '/login'))->status());
        $this->assertSame(200, $this->get($this->host('panel', '/login'))->status());
        $this->json('POST', 'http://localhost/webhooks/payment', ['x' => 1])->assertStatus(400); // sampai ke controller, bukan 503
        $this->get('http://localhost/up')->assertOk();
        // robots.txt & sitemap tetap 200: 5xx di robots.txt dibaca crawler sebagai "semua dilarang"
        $this->get('http://localhost/robots.txt')->assertOk()->assertSee('User-agent');
        $this->get('http://localhost/sitemap.xml')->assertOk();
    }

    public function test_maintenance_ends_by_itself_and_can_be_switched_off(): void
    {
        $this->actingAs($this->makeStaff('platform_owner', 'maint-owner@tapcard.test', 'Owner'), 'staff');
        $this->setMaintenance(['enabled' => true, 'until' => now()->addMinutes(30)->toIso8601String()])->assertOk();
        $this->get('http://localhost/')->assertStatus(503)->assertSee('pemeliharaan');

        $this->travel(31)->minutes(); // lewat waktu selesai → kembali normal tanpa disentuh
        $this->assertSame(200, $this->get('http://localhost/')->status());
        $this->travelBack();

        $this->setMaintenance(['enabled' => true])->assertOk();
        $this->get('http://localhost/')->assertStatus(503);
        $this->setMaintenance(['enabled' => false])->assertOk()->assertJsonPath('data.maintenance.active', false);
        $this->assertSame(200, $this->get('http://localhost/')->status());
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.maintenance']);
    }

    public function test_only_staff_with_system_permission_can_change_it_and_end_time_must_be_future(): void
    {
        $this->actingAs($this->makeStaff('support', 'cs@tapcard.test', 'CS'), 'staff');
        $this->setMaintenance(['enabled' => true])->assertForbidden();
        $this->assertSame(200, $this->get('http://localhost/')->status());

        $this->actingAs($this->makeStaff('platform_owner', 'maint-owner@tapcard.test', 'Owner'), 'staff');
        $this->setMaintenance(['enabled' => true, 'until' => now()->subHour()->toIso8601String()])->assertStatus(422);
    }
}
