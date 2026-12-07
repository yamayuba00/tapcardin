<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Mail\NotificationMail;
use App\Models\Batch;
use App\Models\Card;
use App\Models\Design;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StaffAccount;
use App\Models\Subscription;
use App\Models\User;
use App\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Pemesanan kartu fisik & lanyard: pesan → bayar (payment service) → produksi (batch) → kirim → aktivasi. */
class OrderTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function app_(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $data);
    }

    private function panel(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('panel', "/api$path"), $data);
    }

    private function staff(string $role): StaffAccount
    {
        $u = $this->makeStaff($role, "$role@tapcard.test", 'Staf');

        return $u;
    }

    /** Desain kartu & lanyard milik pengguna yang sudah lolos cek cetak. @return array{card:string, lanyard:string} */
    private function designs(User $u): array
    {
        $this->actingAs($u);
        $card = $this->app_('POST', '/designs', ['template' => 'onyx'])->assertCreated()->json('data.id');
        $lanyard = $this->app_('POST', '/designs', ['kind' => 'lanyard'])->assertCreated()->json('data.id');
        Design::withoutGlobalScope(TenantScope::class)->whereIn('public_id', [$card, $lanyard])->update(['validated_at' => now()]);

        return ['card' => $card, 'lanyard' => $lanyard];
    }

    private function order(array $d, array $over = [])
    {
        return $this->app_('POST', '/orders', $over + [
            'items' => [
                ['kind' => 'card', 'design' => $d['card'], 'product' => 'pvc_ntag215', 'quantity' => 2],
                ['kind' => 'lanyard', 'design' => $d['lanyard'], 'quantity' => 50],
            ],
            'shipping' => ['method' => 'regular', 'recipient_name' => 'Rina', 'recipient_phone' => '081234567890', 'address_line' => 'Jl. Sudirman No. 1, RT 02/RW 03', 'district' => 'Tanah Abang', 'city' => 'Jakarta Pusat', 'province' => 'DKI Jakarta', 'postal_code' => '10210'],
        ]);
    }

    public function test_abandoning_the_gateway_voids_the_open_invoice_but_the_order_can_be_paid_again(): void
    {
        $rina = $this->makeUser();
        $id = $this->order($this->designs($rina))->assertCreated()->json('data.order.id');
        $open = fn () => Invoice::withoutGlobalScopes()->whereIn('order_id', Order::withoutGlobalScopes()->where('public_id', $id)->select('id'))->whereIn('status', ['issued', 'overdue'])->count();
        $this->assertSame(1, $open());

        $this->app_('POST', "/orders/$id/abandon-payment", ['reason' => 'nope'])->assertStatus(422);
        $this->app_('POST', "/orders/$id/abandon-payment", ['reason' => 'cancelled'])->assertOk()->assertJsonPath('data.status', 'pending_payment');
        $this->assertSame(0, $open(), 'invoice terbuka langsung batal');
        $this->app_('POST', "/orders/$id/abandon-payment", ['reason' => 'expired'])->assertOk(); // idempoten

        $this->app_('POST', "/orders/$id/pay")->assertOk(); // Bayar membuat invoice baru
        $this->assertSame(1, $open());

        $this->actingAs($this->makeUser('lain@example.com', 'Lain'));
        $this->app_('POST', "/orders/$id/abandon-payment", ['reason' => 'cancelled'])->assertNotFound();
        $this->assertSame(1, $open(), 'pesanan orang lain tidak tersentuh');
    }

    public function test_unpaid_order_gets_reminder_then_is_cancelled_after_three_days(): void
    {
        Mail::fake();
        $rina = $this->makeUser();
        $d = $this->designs($rina);
        $id = $this->order($d)->assertCreated()->json('data.order.id');
        $paid = $this->order($this->designs($rina))->json('data.order.id'); // desain berbeda: desain yang sudah dipesan terkunci
        Order::withoutGlobalScopes()->where('public_id', $paid)->update(['status' => 'paid', 'paid_at' => now()]);
        $order = fn () => Order::withoutGlobalScopes()->where('public_id', $id)->first();
        $types = fn () => DB::table('notifications')->where('user_id', $rina->id)->whereIn('type', ['order_unpaid', 'order_status'])->orderBy('id')->pluck('type')->all();

        $this->travel(47)->hours();
        $this->artisan('tapcard:expire-orders');
        $this->assertSame([], $types(), 'belum waktunya mengingatkan');

        $this->travel(2)->hours();
        $this->artisan('tapcard:expire-orders');
        $this->artisan('tapcard:expire-orders');
        $this->assertSame(['order_unpaid'], $types(), 'pengingat sekali saja');
        $this->assertNotNull($order()->payment_reminded_at);
        Mail::assertQueued(NotificationMail::class, fn ($m) => $m->type === 'order_unpaid' && $m->hasTo('rina@example.com'));

        $this->travel(24)->hours();
        $this->artisan('tapcard:expire-orders')->expectsOutputToContain('1 pesanan dibatalkan');
        $this->assertSame(['cancelled', 'Tidak dibayar dalam 3 hari'], [$order()->status, $order()->cancel_reason]);
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('order_id', $order()->id)->whereIn('status', ['issued', 'overdue'])->count());
        $this->assertSame(['order_unpaid', 'order_status'], $types());
        $this->assertSame('paid', Order::withoutGlobalScopes()->where('public_id', $paid)->value('status'), 'pesanan lunas tidak disentuh');
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.cancelled']);
    }

    public function test_full_flow_order_pay_produce_ship_and_activate(): void
    {
        Storage::fake('local');
        $rina = $this->makeUser();
        $d = $this->designs($rina);

        $o = $this->order($d)->assertCreated()->json('data');
        $this->assertSame('pending_payment', $o['order']['status']);
        $this->assertMatchesRegularExpression('#^ORD/\d{4}/\d{2}/\d{6}$#', $o['order']['number']);
        $this->assertSame(2 * 65000, $o['order']['items'][0]['total'], 'harga kartu dari katalog server');
        $this->assertSame(20000, $o['order']['shipping_fee']);
        $this->assertSame($o['order']['subtotal'] + 20000, $o['order']['total']);
        $this->assertStringEndsWith('/billing/pay/'.Invoice::withoutGlobalScope(TenantScope::class)->where('type', 'order')->value('public_id'), $o['payment_url']);
        $this->assertArrayHasKey('front', $o['order']['items'][0]['design'], 'desain dibekukan sebagai snapshot');

        // bayar lewat jalur yang sama dengan langganan → pesanan dibayar, langganan tidak tersentuh
        $inv = Invoice::withoutGlobalScope(TenantScope::class)->where('type', 'order')->firstOrFail();
        $this->assertSame($o['order']['total'], (int) $inv->total);
        $this->app_('GET', "/billing/invoices/{$inv->public_id}")->assertJsonPath('data.return_to', "/orders/{$o['order']['id']}");
        $this->app_('POST', "/billing/invoices/{$inv->public_id}/simulate", ['result' => 'paid', 'method' => 'QRIS'])->assertJsonPath('data.status', 'paid');
        $this->app_('GET', "/orders/{$o['order']['id']}")->assertJsonPath('data.status', 'paid');
        $this->assertSame(0, Subscription::withoutGlobalScope(TenantScope::class)->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $rina->id, 'type' => 'order_status']);
        $notes = fn () => DB::table('notifications')->where('user_id', $rina->id)->where('type', 'order_status')->count();
        $seen = $notes();
        $this->app_('POST', "/orders/{$o['order']['id']}/cancel")->assertJsonPath('error.code', 'order_not_cancellable');

        // akun baru + nilai besar → bertanda risiko: produksi diblokir sampai ditinjau
        $this->actingAs($this->staff('platform_owner'));
        $this->panel('GET', '/orders?status=paid')->assertOk()->assertJsonPath('meta.total', 1);
        $this->panel('GET', "/orders/{$o['order']['id']}")->assertJsonPath('data.review.status', 'pending')->assertJsonPath('data.review.flags.0.code', 'new_account');
        $this->panel('POST', "/orders/{$o['order']['id']}/production")->assertStatus(409)->assertJsonPath('error.code', 'review_required');
        $this->panel('POST', "/orders/{$o['order']['id']}/review", ['decision' => 'approve', 'note' => 'Desain & alamat wajar'])->assertOk()->assertJsonPath('data.review.status', 'approved');
        $this->assertGreaterThan($seen, $notes(), 'tinjauan disetujui memberi tahu pemesan');
        $seen = $notes();

        // panel: mulai produksi → 1 batch untuk item kartu, masuk workspace pemesan
        $p = $this->panel('POST', "/orders/{$o['order']['id']}/production")->assertOk()->assertJsonPath('data.status', 'in_production')->json('data');
        $this->assertCount(1, $p['batches']);
        $this->assertGreaterThan($seen, $notes(), 'produksi dimulai memberi tahu pemesan');
        $seen = $notes();
        $batch = Batch::where('public_id', $p['batches'][0]['id'])->firstOrFail();
        $this->assertSame([2, $rina->id, $rina->personal_tenant_id], [$batch->quantity, $batch->holder_user_id, $batch->tenant_id]);
        $this->panel('GET', "/batches/{$batch->public_id}")->assertJsonPath('data.order.number', $o['order']['number']);
        $this->panel('POST', "/orders/{$o['order']['id']}/ship", ['courier' => 'JNE'])->assertJsonPath('error.code', 'nothing_to_ship');

        // token → encode → QC → kirim pesanan
        $this->panel('POST', "/batches/{$batch->public_id}/generate")->assertOk();
        $cards = Card::acrossTenants()->where('batch_id', $batch->id)->orderBy('sequence')->get();
        $this->assertSame($p['items'][0]['id'], OrderItem::find($cards[0]->order_item_id)->public_id, 'kartu tertaut ke item pesanan');
        foreach ($cards as $i => $c) {
            $this->panel('POST', "/cards/{$c->card_token}/encoded", ['uid' => '04A1B2C3D4E5F'.$i])->assertOk();
            $this->panel('POST', "/cards/{$c->card_token}/qc", ['nfc_url' => $c->resolverUrl(), 'qr_url' => $c->qrUrl()])->assertJsonPath('data.passed', true);
        }
        // kurir wajib dari daftar; nomor resi dibuat otomatis (input resi dari klien diabaikan)
        $this->panel('POST', "/orders/{$o['order']['id']}/ship", [])->assertJsonPath('error.code', 'courier_required');
        $this->panel('POST', "/orders/{$o['order']['id']}/ship", ['courier' => 'Kurir Palsu'])->assertStatus(422);
        $awb = $this->panel('POST', "/orders/{$o['order']['id']}/ship", ['courier' => 'JNE', 'tracking_number' => 'HACK123'])->assertOk()->assertJsonPath('data.status', 'shipped')
            ->assertJsonPath('data.shipping.courier', 'JNE')->json('data.shipping.tracking_number');
        $this->assertMatchesRegularExpression('/^TCR[0-9]{6}-[A-Z2-9]{6}$/', $awb);
        $this->assertNotSame('HACK123', $awb);
        $this->assertGreaterThan($seen, $notes(), 'dikirim memberi tahu pemesan');
        $seen = $notes();
        $this->assertSame(CardStatus::Unclaimed, $cards[0]->fresh()->status);
        $this->panel('POST', "/orders/{$o['order']['id']}/deliver")->assertOk()->assertJsonPath('data.status', 'delivered');
        $this->assertGreaterThan($seen, $notes(), 'diterima memberi tahu pemesan');

        // pemesan mengaktifkan kartu tanpa kode (dia pembelinya)
        $this->actingAs($rina);
        $this->app_('POST', '/cards/activate', ['token' => $cards[0]->card_token])->assertOk();
        $this->app_('GET', "/orders/{$o['order']['id']}")->assertJsonPath('data.shipping.tracking_number', $awb);
    }

    public function test_tracking_link_comes_only_from_a_configured_https_template(): void
    {
        $rina = $this->makeUser();
        $d = $this->designs($rina);
        $id = $this->order($d)->assertCreated()->json('data.order.id');
        Order::withoutGlobalScopes()->where('public_id', $id)->update(['status' => 'shipped', 'shipped_at' => now(), 'courier' => 'JNE', 'tracking_number' => 'TCR251201-ABC234']);

        $this->app_('GET', "/orders/$id")->assertJsonPath('data.shipping.track_url', null); // templat belum diisi: tidak ditebak
        config(['services.shipping.track_urls' => ['JNE' => 'https://kurir.example/lacak?awb={resi}', 'J&T' => 'http://tidak-aman.example/{resi}']]);
        $this->app_('GET', "/orders/$id")->assertJsonPath('data.shipping.track_url', 'https://kurir.example/lacak?awb=TCR251201-ABC234');
        Order::withoutGlobalScopes()->where('public_id', $id)->update(['courier' => 'J&T']);
        $this->app_('GET', "/orders/$id")->assertJsonPath('data.shipping.track_url', null); // bukan https
    }

    public function test_shipped_orders_are_marked_delivered_automatically_after_the_waiting_period(): void
    {
        $rina = $this->makeUser();
        $d1 = $this->designs($rina);
        $d2 = $this->designs($rina);
        $old = $this->order($d1)->assertCreated()->json('data.order.id');
        $recent = $this->order($d2)->assertCreated()->json('data.order.id');
        Order::withoutGlobalScopes()->where('public_id', $old)->update(['status' => 'shipped', 'shipped_at' => now()->subDays(11), 'courier' => 'JNE', 'tracking_number' => 'TCR1']);
        Order::withoutGlobalScopes()->where('public_id', $recent)->update(['status' => 'shipped', 'shipped_at' => now()->subDays(3), 'courier' => 'JNE', 'tracking_number' => 'TCR2']);

        $this->artisan('tapcard:orders-autodeliver')->expectsOutputToContain('1 pesanan ditandai diterima otomatis')->assertSuccessful();
        $this->assertSame(['delivered', 'shipped'], [
            Order::withoutGlobalScopes()->where('public_id', $old)->value('status'), Order::withoutGlobalScopes()->where('public_id', $recent)->value('status'),
        ]);
        $this->assertNotNull(Order::withoutGlobalScopes()->where('public_id', $old)->value('delivered_at'));
    }

    public function test_ordered_designs_cannot_be_deleted_but_unordered_or_cancelled_ones_can(): void
    {
        $rina = $this->makeUser();
        $d = $this->designs($rina);
        $free = $this->app_('POST', '/designs', ['template' => 'onyx'])->assertCreated()->json('data.id');

        $this->app_('GET', "/designs/{$d['card']}")->assertJsonPath('data.ordered', false);
        $o = $this->order($d)->assertCreated()->json('data.order');

        $this->app_('GET', "/designs/{$d['card']}")->assertJsonPath('data.ordered', true);
        $this->app_('DELETE', "/designs/{$d['card']}")->assertStatus(422)->assertJsonPath('error.code', 'design_ordered');
        $this->app_('DELETE', "/designs/{$d['lanyard']}")->assertStatus(422)->assertJsonPath('error.code', 'design_ordered');
        $this->app_('DELETE', "/designs/$free")->assertNoContent();

        // pesanan dibatalkan → desain bebas dihapus lagi
        $this->app_('POST', "/orders/{$o['id']}/cancel")->assertOk();
        $this->app_('DELETE', "/designs/{$d['card']}")->assertNoContent();
        $this->app_('DELETE', "/designs/{$d['lanyard']}")->assertNoContent();
    }

    public function test_validation_prices_from_server_and_ownership(): void
    {
        $rina = $this->makeUser();
        $d = $this->designs($rina);
        Design::withoutGlobalScope(TenantScope::class)->where('public_id', $d['card'])->update(['validated_at' => null]);
        $this->order($d)->assertJsonPath('error.code', 'design_not_ready');
        Design::withoutGlobalScope(TenantScope::class)->where('public_id', $d['card'])->update(['validated_at' => now()]);

        $this->order($d, ['items' => [['kind' => 'lanyard', 'design' => $d['lanyard'], 'quantity' => 3]], 'shipping' => ['method' => 'pickup']])
            ->assertJsonPath('error.code', 'quantity_too_low');
        // alamat kurang / tidak wajar → galat per kolom
        $res = $this->order($d, ['shipping' => ['method' => 'regular', 'recipient_name' => 'Rina', 'recipient_phone' => '123', 'province' => 'Atlantis', 'address_line' => 'Jl. A', 'postal_code' => '12']])->assertStatus(422);
        $this->assertEqualsCanonicalizing(['shipping.recipient_phone', 'shipping.province', 'shipping.city', 'shipping.district', 'shipping.address_line', 'shipping.postal_code'], array_keys($res->json('error.fields')));
        $pickup = $this->order($d, ['items' => [['kind' => 'card', 'design' => $d['card'], 'product' => 'pvc_ntag215', 'quantity' => 1, 'unit_price' => 1]], 'shipping' => ['method' => 'pickup']])
            ->assertCreated()->json('data.order');
        $this->assertSame(65000, $pickup['total'], 'harga dari klien diabaikan; ambil sendiri tanpa ongkir');

        // desain orang lain tidak bisa dipesan; pesanan orang lain tidak terlihat
        $lain = $this->makeUser('lain@example.com', 'Lain');
        $this->actingAs($lain);
        $this->order($d)->assertNotFound();
        $this->app_('GET', "/orders/{$pickup['id']}")->assertNotFound();
        $this->assertSame(0, $this->app_('GET', '/orders')->json('meta.total'));

        // pemesan membatalkan sebelum bayar → invoice void
        $this->actingAs($rina);
        $this->app_('POST', "/orders/{$pickup['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('void', Invoice::withoutGlobalScope(TenantScope::class)->where('order_id', Order::withoutGlobalScope(TenantScope::class)->where('public_id', $pickup['id'])->value('id'))->value('status'));
    }

    public function test_order_payment_through_link_gateway_returns_to_order_page(): void
    {
        config(['payment.driver' => 'link', 'payment.gateway' => [
            'name' => 'QRIS', 'code' => 'qris', 'api_url' => 'https://pay.test/api/v1', 'api_key' => 'k', 'api_key_header' => 'X-Api-Key',
            'create_path' => '/payments', 'status_path' => '/payments/{id}', 'method' => 'QRIS', 'expires_hours' => 24, 'timeout' => 5,
            'webhook' => ['verify' => 'none'],
        ]]);
        Http::fake([
            'pay.test/api/v1/payments' => Http::response(['payment_id' => 'pay_o1', 'payment_link_url' => 'https://pay.test/link/pay_o1']),
            'pay.test/api/v1/payments/pay_o1' => Http::response(['status' => 'completed', 'amount' => 65000]),
        ]);
        $rina = $this->makeUser();
        $d = $this->designs($rina);
        $o = $this->order($d, ['items' => [['kind' => 'card', 'design' => $d['card'], 'product' => 'pvc_ntag215', 'quantity' => 1]], 'shipping' => ['method' => 'pickup']])
            ->assertCreated()->json('data');
        $this->assertSame('https://pay.test/link/pay_o1', $o['payment_url']);
        Http::assertSent(fn ($r) => str_ends_with((string) ($r['success_return_url'] ?? ''), "/orders/{$o['order']['id']}?paid=1") && $r['amount'] === 65000);

        $this->app_('POST', "/orders/{$o['order']['id']}/check")->assertOk()->assertJsonPath('data.status', 'paid');
    }

    public function test_returning_from_gateway_locks_pay_cancel_and_expiry_until_the_payment_is_confirmed(): void
    {
        config(['payment.driver' => 'link', 'payment.gateway' => [
            'name' => 'QRIS', 'code' => 'qris', 'api_url' => 'https://pay.test/api/v1', 'api_key' => 'k', 'api_key_header' => 'X-Api-Key',
            'create_path' => '/payments', 'status_path' => '/payments/{id}', 'method' => 'QRIS', 'expires_hours' => 1, 'timeout' => 5,
            'webhook' => ['verify' => 'none'],
        ]]);
        Http::fake([
            'pay.test/api/v1/payments' => Http::sequence()
                ->push(['payment_id' => 'pay_lock', 'payment_link_url' => 'https://pay.test/link/pay_lock'])
                ->push(['payment_id' => 'pay_lock2', 'payment_link_url' => 'https://pay.test/link/pay_lock2']),
            'pay.test/api/v1/payments/pay_lock' => Http::response(['status' => 'pending', 'amount' => 65000]), // webhook belum datang
        ]);
        $rina = $this->makeUser();
        $d = $this->designs($rina);
        $o = $this->order($d, ['items' => [['kind' => 'card', 'design' => $d['card'], 'product' => 'pvc_ntag215', 'quantity' => 1]], 'shipping' => ['method' => 'pickup']])
            ->assertCreated()->json('data');
        $id = $o['order']['id'];
        $this->app_('GET', "/orders/$id")->assertJsonPath('data.payment_pending', false);

        // tanpa tanda "kembali dari gateway" tidak ada yang terkunci
        $this->app_('POST', "/orders/$id/check")->assertOk()->assertJsonPath('data.payment_pending', false);
        // kembali dari gateway (?paid=1) tetapi kabar lunas belum masuk → terkunci
        $this->app_('POST', "/orders/$id/check", ['returned' => true])->assertOk()
            ->assertJsonPath('data.status', 'pending_payment')->assertJsonPath('data.payment_pending', true);
        $this->app_('POST', "/orders/$id/pay")->assertStatus(409)->assertJsonPath('error.code', 'payment_processing');
        $this->app_('POST', "/orders/$id/cancel")->assertStatus(409)->assertJsonPath('error.code', 'payment_processing');

        // batas bayar kita lewat: invoice yang menunggu konfirmasi tidak dibatalkan otomatis
        $invoice = Invoice::withoutGlobalScopes()->where('order_id', Order::withoutGlobalScopes()->where('public_id', $id)->value('id'))->firstOrFail();
        $invoice->update(['expires_at' => now()->subMinute()]);
        $this->artisan('tapcard:expire-invoices')->assertSuccessful();
        $this->assertSame('issued', $invoice->fresh()->status);
        $this->app_('POST', "/orders/$id/pay")->assertStatus(409);

        // jendela konfirmasi habis tanpa kabar lunas → kunci lepas, invoice batal, pengguna boleh membayar lagi
        $this->travel(61)->minutes();
        $this->artisan('tapcard:expire-invoices')->assertSuccessful();
        $this->assertSame('void', $invoice->fresh()->status);
        $this->app_('GET', "/orders/$id")->assertJsonPath('data.payment_pending', false);
        $this->app_('POST', "/orders/$id/pay")->assertOk()->assertJsonPath('data.payment_url', 'https://pay.test/link/pay_lock2');
    }

    public function test_ordered_design_is_locked_hidden_from_new_orders_and_unlocks_when_the_order_is_cancelled(): void
    {
        $rina = $this->makeUser();
        $d = $this->designs($rina);
        $o = $this->order($d, ['shipping' => ['method' => 'pickup']])->assertCreated()->json('data');
        $id = $o['order']['id'];

        // terkunci: tidak bisa diedit / diunggah aset / dihapus, dan memuat info pesanannya
        $this->app_('PATCH', "/designs/{$d['card']}", ['name' => 'Ganti nama'])->assertStatus(422)->assertJsonPath('error.code', 'design_ordered');
        $this->app_('DELETE', "/designs/{$d['card']}")->assertStatus(422)->assertJsonPath('error.code', 'design_ordered');
        $this->app_('GET', "/designs/{$d['card']}")->assertJsonPath('data.ordered', true)->assertJsonPath('data.order.id', $id)->assertJsonPath('data.order.number', $o['order']['number']);

        // tidak ditawarkan lagi di pesanan baru, tidak bisa masuk keranjang, dan tidak bisa dipesan ulang
        $ids = collect($this->app_('GET', '/orders/catalog')->json('data.designs'))->pluck('id');
        $this->assertFalse($ids->contains($d['card']) || $ids->contains($d['lanyard']));
        $this->app_('POST', '/cart', ['design' => $d['card'], 'product' => 'pvc_ntag215'])->assertStatus(422)->assertJsonPath('error.code', 'design_ordered');
        $this->order($d, ['shipping' => ['method' => 'pickup']])->assertStatus(422)->assertJsonPath('error.code', 'design_ordered');

        // versi baru lewat gandakan: salinan bebas diedit & bisa dipesan
        $copy = $this->app_('POST', '/designs', ['from' => $d['card'], 'name' => 'Salinan'])->assertCreated()->assertJsonPath('data.ordered', false)->json('data.id');
        $this->app_('PATCH', "/designs/$copy", ['name' => 'Salinan 2'])->assertOk();
        $this->assertTrue(collect($this->app_('GET', '/orders/catalog')->json('data.designs'))->pluck('id')->contains($copy));

        // pesanan dibatalkan → desain terbuka lagi
        $this->app_('POST', "/orders/$id/cancel")->assertOk();
        $this->app_('GET', "/designs/{$d['card']}")->assertJsonPath('data.ordered', false)->assertJsonPath('data.order', null);
        $this->app_('PATCH', "/designs/{$d['card']}", ['name' => 'Boleh diedit'])->assertOk();
    }

    public function test_order_detail_shows_production_queue_and_per_item_progress(): void
    {
        $rina = $this->makeUser();
        $d = $this->designs($rina);
        $o = $this->order($d, ['shipping' => ['method' => 'pickup']])->assertCreated()->json('data');
        $id = $o['order']['id'];

        // belum dibayar: tahap menunggu pembayaran, tanpa antrian
        $this->app_('GET', "/orders/$id")->assertJsonPath('data.production.stage', 'pending_payment')->assertJsonPath('data.production.queue', null)
            ->assertJsonPath('data.production.items.0.steps.0.state', 'todo');

        // lunas: masuk antrian (satu pesanan lunas lebih awal ada di depan)
        $other = $this->order($this->designs($rina), ['shipping' => ['method' => 'pickup']])->assertCreated()->json('data.order.id');
        $mine = Order::withoutGlobalScopes()->where('public_id', $id)->first();
        Order::withoutGlobalScopes()->where('public_id', $other)->update(['status' => 'paid', 'paid_at' => now()->subHour()]);
        $mine->update(['status' => 'paid', 'paid_at' => now()]);
        $res = $this->app_('GET', "/orders/$id")->assertJsonPath('data.production.stage', 'queued')->assertJsonPath('data.production.queue.ahead', 1)->assertJsonPath('data.production.queue.position', 2);
        $this->assertSame('current', $res->json('data.production.items.0.steps.0.state'));
        $this->assertSame('Antre produksi', $res->json('data.production.items.0.stage_label'));

        // produksi berjalan lalu dikirim: semua tahap selesai
        $mine->update(['status' => 'shipped', 'shipped_at' => now(), 'courier' => 'JNE', 'tracking_number' => 'JNE123']);
        $res = $this->app_('GET', "/orders/$id")->assertJsonPath('data.production.stage', 'shipped');
        $this->assertSame('done', collect($res->json('data.production.items.0.steps'))->last()['state']);
        $this->assertSame('JNE123', $res->json('data.shipping.tracking_number'));
    }

    public function test_panel_catalog_manages_card_products_and_shipping(): void
    {
        $this->actingAs($this->staff('platform_owner'));
        $c = $this->panel('GET', '/catalog')->assertOk()->json('data');
        $this->assertSame('pvc_ntag215', $c['card_products'][0]['key']);
        $this->panel('PATCH', "/catalog/card-products/{$c['card_products'][0]['public_id']}", ['price' => 70000])->assertOk();
        $this->panel('PATCH', "/catalog/shipping/{$c['shipping_methods'][0]['public_id']}", ['price' => 25000])->assertOk();
        $this->assertDatabaseHas('card_products', ['key' => 'pvc_ntag215', 'price' => 70000]);
        $this->assertDatabaseHas('shipping_methods', ['key' => 'regular', 'price' => 25000]);
    }
}
