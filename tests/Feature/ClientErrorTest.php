<?php

namespace Tests\Feature;

use App\Models\ClientError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Laporan error JavaScript dari browser: dikelompokkan, tanpa data pribadi, dilihat & ditutup staf, dan terbuka lagi bila muncul kembali. */
class ClientErrorTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function report(array $over = [], string $host = 'app')
    {
        return $this->json('POST', $this->host($host, '/api/client-errors'), $over + [
            'message' => "TypeError: Cannot read properties of undefined (reading 'name')",
            'stack' => "TypeError: x\n    at render (https://app.tapco.id/assets/Orders-abc.js:1:100)",
            'path' => '/orders/01M8S4G9P14PADJ33GKNB621TC?paid=1&order_id=01M8S1J0WCHRPSNQHCTF50FMD9',
        ]);
    }

    public function test_errors_are_grouped_and_stripped_of_ids_and_query(): void
    {
        $this->actingAs($this->makeUser());
        $this->report()->assertNoContent();
        $this->report(['path' => '/orders/01M8S4G9P14PADJ33GKNB620AA'])->assertNoContent(); // id lain, error sama → satu kelompok
        $this->report(['message' => 'ReferenceError: foo is not defined'])->assertNoContent(); // error lain

        $this->assertSame(2, ClientError::count());
        $e = ClientError::where('message', 'like', 'TypeError%')->firstOrFail();
        $this->assertSame([2, '/orders/:id', 'app'], [$e->count, $e->path, $e->app]);
        $this->assertStringNotContainsString('app.tapco.id', (string) $e->stack, 'host dibuang dari stack');
        $this->assertStringNotContainsString('paid=1', $e->path);

        $this->report(['message' => ''])->assertStatus(422); // wajib ada pesan
    }

    public function test_staff_see_errors_and_reopen_on_regression_but_only_system_staff_can_resolve(): void
    {
        $this->actingAs($this->makeUser());
        $this->report();
        $id = ClientError::firstOrFail()->id;

        $this->actingAs($this->makeStaff('support', 'cs-err@tapcard.test', 'CS'), 'staff');
        $this->json('GET', $this->host('panel', '/api/client-errors?status=open'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.count', 1);
        $this->json('POST', $this->host('panel', "/api/client-errors/$id/resolve"))->assertForbidden(); // support tak punya system.manage

        $this->actingAs($this->makeStaff('platform_owner', 'owner-err@tapcard.test', 'Owner'), 'staff');
        $this->json('POST', $this->host('panel', "/api/client-errors/$id/resolve"))->assertOk();
        $this->json('GET', $this->host('panel', '/api/client-errors?status=open'))->assertJsonPath('meta.total', 0);
        $this->json('GET', $this->host('panel', '/api/client-errors?status=resolved'))->assertJsonPath('meta.total', 1);

        // muncul lagi → dibuka kembali
        $this->actingAs($this->makeUser('baru@example.com', 'Baru'));
        $this->report();
        $this->actingAs($this->makeStaff('platform_owner', 'owner-err2@tapcard.test', 'Owner 2'), 'staff');
        $this->json('GET', $this->host('panel', '/api/client-errors?status=open'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.count', 2);
    }

    public function test_panel_errors_are_labelled_and_system_summary_counts_them(): void
    {
        $this->actingAs($this->makeStaff('platform_owner', 'owner-err@tapcard.test', 'Owner'), 'staff');
        $this->report(['message' => 'Error di panel'], 'panel')->assertNoContent();
        $this->assertSame('panel', ClientError::firstOrFail()->app);

        $ops = $this->json('GET', $this->host('panel', '/api/system'))->assertOk()->json('data.ops');
        $this->assertSame(1, $ops['client_errors_24h']);
        $this->assertSame(['payments_unconfirmed', 'reviews_open', 'webhook_unverified_24h', 'failed_jobs', 'tickets_overdue', 'client_errors_24h'], array_keys($ops));
    }
}
