<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Models\Invoice;
use App\Models\PaymentReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Pembayaran yang sudah dibayar di gateway tetapi webhook-nya tak kunjung datang: terdeteksi, diberi tahu sekali, dan bisa dikonfirmasi. */
class StuckPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function useLinkGateway(): void
    {
        config(['payment.driver' => 'link', 'payment.gateway' => [
            'name' => 'Gateway Uji', 'code' => 'qrisgw', 'api_url' => 'https://pay.test/api/v1', 'api_key' => 'key-uji', 'api_key_header' => 'X-Api-Key',
            'create_path' => '/payments', 'status_path' => '/payments/{id}', 'method' => 'QRIS', 'expires_hours' => 1, 'timeout' => 5,
            'webhook' => ['verify' => 'signature', 'secret' => 'whsec_'.base64_encode('rahasia-webhook'), 'tolerance' => 300],
        ]]);
        Http::fake([
            'pay.test/api/v1/payments' => Http::response(['payment_id' => 'pay_stuck', 'payment_link_url' => 'https://pay.test/link/pay_stuck']),
            'pay.test/api/v1/payments/pay_stuck' => Http::response(['status' => 'pending']),
        ]);
    }

    private function api(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $data);
    }

    private function webhook(array $body, string $id)
    {
        $raw = json_encode($body);
        $ts = (string) now()->getTimestamp();
        $sig = 'v1,'.base64_encode(hash_hmac('sha256', "$id.$ts.$raw", 'rahasia-webhook', true));

        return $this->call('POST', 'http://localhost/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_SVIX_ID' => $id, 'HTTP_SVIX_TIMESTAMP' => $ts, 'HTTP_SVIX_SIGNATURE' => $sig,
        ], $raw);
    }

    public function test_unconfirmed_payment_is_flagged_once_and_closes_itself_when_paid(): void
    {
        Mail::fake();
        $this->useLinkGateway();
        $this->makeStaff('platform_owner', 'stuck-owner@tapcard.test', 'Owner');
        $this->actingAs($this->makeUser());
        $c = $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'quarterly'])->assertCreated()->json('data');
        $id = $c['invoice']['id'];

        // belum kembali dari gateway → bukan macet
        $this->artisan('tapcard:payments-stuck')->expectsOutputToContain('0 pembayaran')->assertSuccessful();

        $this->api('POST', "/billing/invoices/$id/check", ['returned' => true])->assertOk();
        $this->travel(10)->minutes();
        $this->artisan('tapcard:payments-stuck')->expectsOutputToContain('0 pembayaran'); // belum 15 menit

        $this->travel(6)->minutes();
        $this->artisan('tapcard:payments-stuck')->expectsOutputToContain('1 pembayaran')->assertSuccessful();
        $review = PaymentReview::where('kind', 'unconfirmed')->firstOrFail();
        $this->assertSame(['open', Invoice::acrossTenants()->where('public_id', $id)->value('id')], [$review->status, $review->invoice_id]);
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->type === 'payment_stuck' && $m->hasTo('stuck-owner@tapcard.test'));

        // tidak mengulang untuk invoice yang sama
        $this->artisan('tapcard:payments-stuck')->expectsOutputToContain('0 pembayaran')->assertSuccessful();
        $this->assertSame(1, PaymentReview::where('kind', 'unconfirmed')->count());

        // webhook lunas akhirnya datang (dikirim ulang) → tinjauan menutup sendiri
        $body = ['type' => 'payment.completed', 'data' => ['payment_id' => 'pay_stuck', 'order_id' => $id, 'amount' => 159000, 'status' => 'completed', 'payment_method' => 'QRIS']];
        $this->webhook($body, 'evt_late')->assertOk()->assertJsonPath('outcome', 'paid');
        $this->assertSame('resolved', $review->fresh()->status);
        $this->assertStringContainsString('Terkonfirmasi otomatis', (string) $review->fresh()->resolution_note);
    }

    public function test_staff_can_mark_an_invoice_paid_even_after_its_payment_window_passed(): void
    {
        $this->useLinkGateway();
        $this->actingAs($this->makeUser());
        $id = $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'quarterly'])->assertCreated()->json('data.invoice.id');
        Invoice::acrossTenants()->where('public_id', $id)->update(['expires_at' => now()->subMinutes(30)]);

        $this->actingAs($this->makeStaff('platform_owner', 'stuck-owner@tapcard.test', 'Owner'), 'staff');
        $this->json('POST', $this->host('panel', "/api/finance/invoices/$id/mark-paid"), ['method' => 'QRIS (gateway)', 'reference' => 'SUMOPOD-REF-0001'])
            ->assertStatus(202); // jadi permintaan persetujuan, tidak ditolak karena batas waktu bayar lewat
    }
}
