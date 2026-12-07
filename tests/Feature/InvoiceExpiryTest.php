<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Invoice yang dibuat pengguna batal otomatis bila tidak dibayar dalam payment.invoice_ttl_minutes (15 menit). */
class InvoiceExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function api(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $data);
    }

    public function test_unpaid_checkout_expires_after_the_ttl_and_a_new_one_can_be_made(): void
    {
        $this->actingAs($this->makeUser());
        $c = $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'quarterly'])->assertCreated()->json('data.invoice');
        $this->assertEqualsWithDelta(now()->addMinutes(15)->timestamp, strtotime($c['due_at']), 5, 'berlaku 15 menit');
        $this->api('GET', '/billing')->assertJsonPath('data.open_invoice.id', $c['id']);

        $this->travel(14)->minutes();
        $this->artisan('tapcard:expire-invoices')->assertSuccessful();
        $this->assertSame('issued', Invoice::withoutGlobalScope(TenantScope::class)->where('public_id', $c['id'])->value('status'));

        $this->travel(2)->minutes();
        // belum dibatalkan scheduler pun sudah tidak ditawarkan / tidak bisa dibayar
        $this->api('GET', '/billing')->assertJsonPath('data.open_invoice', null);
        $this->api('POST', "/billing/invoices/{$c['id']}/pay")->assertJsonPath('error.code', 'invoice_not_payable');

        $this->artisan('tapcard:expire-invoices')->assertSuccessful();
        $this->assertSame('void', Invoice::withoutGlobalScope(TenantScope::class)->where('public_id', $c['id'])->value('status'));
        $again = $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'quarterly'])->assertCreated()->json('data.invoice.id');
        $this->assertNotSame($c['id'], $again);
    }

    public function test_returning_from_the_gateway_without_paying_voids_the_invoice_right_away(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $c = $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'quarterly'])->assertCreated()->json('data.invoice');
        $row = fn () => Invoice::withoutGlobalScope(TenantScope::class)->where('public_id', $c['id'])->first();

        $this->api('POST', "/billing/invoices/{$c['id']}/abandon", ['reason' => 'bukan-alasan'])->assertStatus(422);
        $this->assertSame('issued', $row()->status);

        $this->api('POST', "/billing/invoices/{$c['id']}/abandon", ['reason' => 'cancelled'])->assertOk()->assertJsonPath('data.status', 'void');
        $this->assertSame('void', $row()->status, 'langsung batal, tanpa menunggu 15 menit');
        $this->api('GET', '/billing')->assertJsonPath('data.open_invoice', null);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.abandoned']);
        $this->api('POST', "/billing/invoices/{$c['id']}/abandon", ['reason' => 'expired'])->assertOk()->assertJsonPath('data.status', 'void'); // idempoten
        $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'quarterly'])->assertCreated(); // bisa membuat tagihan baru
    }

    public function test_abandon_never_touches_paid_confirming_or_other_peoples_invoices(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $paid = $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'quarterly'])->json('data.invoice.id');
        Invoice::withoutGlobalScope(TenantScope::class)->where('public_id', $paid)->update(['status' => 'paid', 'paid_at' => now()]);
        $this->api('POST', "/billing/invoices/$paid/abandon", ['reason' => 'cancelled'])->assertOk()->assertJsonPath('data.status', 'paid');

        // pembayaran sedang dikonfirmasi gateway (pengguna kembali dengan ?paid=1) → jangan dibatalkan oleh tautan ?status=cancelled
        $open = $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'quarterly'])->json('data.invoice.id');
        Invoice::withoutGlobalScope(TenantScope::class)->where('public_id', $open)->update(['payment_ref' => 'pay_1', 'payment_returned_at' => now()]);
        $this->api('POST', "/billing/invoices/$open/abandon", ['reason' => 'cancelled'])->assertOk()->assertJsonPath('data.status', 'issued');

        $this->actingAs($this->makeUser('lain@example.com', 'Lain'));
        $this->api('POST', "/billing/invoices/$open/abandon", ['reason' => 'cancelled'])->assertNotFound();
        $this->assertSame('issued', Invoice::withoutGlobalScope(TenantScope::class)->where('public_id', $open)->value('status'));
    }

    public function test_renewal_invoices_without_user_never_expire_this_way(): void
    {
        $rina = $this->makeUser();
        $inv = Invoice::withoutGlobalScope(TenantScope::class)->create([
            'tenant_id' => $rina->personal_tenant_id, 'number' => 'INV/R/1', 'type' => 'subscription', 'status' => 'issued',
            'lines' => [], 'subtotal' => 159000, 'total' => 159000, 'issued_at' => now(), 'due_at' => now()->addDays(7),
        ]);
        $this->travel(2)->days();
        $this->artisan('tapcard:expire-invoices')->assertSuccessful();
        $this->assertSame('issued', $inv->fresh()->status);
        $this->assertTrue($inv->fresh()->isPayable());
    }
}
