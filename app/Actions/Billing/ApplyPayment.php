<?php

namespace App\Actions\Billing;

use App\Authz\PlanFeatures;
use App\Models\Card;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentEvent;
use App\Models\PaymentReview;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Services\Payment\PaymentNotification;
use App\Services\Payment\PaymentService;
use App\Support\Audit;
use App\Support\Billing\DigitalTiers;
use App\Support\CardPeriod;
use App\Support\Notify;
use App\Support\OrderRisk;
use App\Support\Production\PrintSchedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Satu jalur untuk semua notifikasi pembayaran (webhook gateway & simulator):
 *  1. simpan event mentah — unik (provider, external_id), jadi webhook ganda tidak diproses dua kali;
 *  2. tolak bila signature salah, nominal beda, atau invoice tidak bisa dibayar — nominal beda / referensi tak dikenal /
 *     dibayar setelah dibatalkan masuk antrean "pembayaran perlu tinjauan" (PaymentReview), bukan hilang diam-diam;
 *  3. lunas → invoice `paid`, langganan aktif/diperpanjang, paket workspace diganti, notifikasi & audit.
 */
final class ApplyPayment
{
    /** @return string hasil: paid | ignored | duplicate | rejected | pending | failed */
    public function handle(PaymentNotification $e): string
    {
        // referensi dari gateway = public_id invoice (order_id); kabar internal memakai nomor invoice
        $invoice = Invoice::acrossTenants()->where(fn ($q) => $q->where('number', $e->invoiceRef)->orWhere('public_id', $e->invoiceRef))->first();
        // "lunas" tanpa nominal tidak pernah dipercaya begitu saja: tanya nominal & status ke gateway (di luar transaksi)
        $confirmedAmount = null;
        if ($e->status === PaymentNotification::PAID && $e->amount === null && $e->signatureValid && $invoice) {
            $c = PaymentService::gatewayFor($invoice->payment_provider)?->fetchStatus($invoice);
            $confirmedAmount = $c?->status === PaymentNotification::PAID ? $c->amount : null;
        }

        return DB::transaction(function () use ($e, $invoice, $confirmedAmount) {
            $event = PaymentEvent::firstOrCreate(
                ['provider' => $e->provider, 'external_id' => $e->externalId],
                ['tenant_id' => $invoice?->tenant_id, 'invoice_id' => $invoice?->id, 'type' => $e->status,
                    'amount' => $e->amount, 'payload' => $e->payload, 'signature_valid' => $e->signatureValid],
            );
            if (! $event->wasRecentlyCreated) {
                return 'duplicate';
            }
            if (! $e->signatureValid) {
                return 'rejected'; // tidak terverifikasi: tidak pernah melunasi apa pun (status ditanyakan ulang ke gateway)
            }
            if (! $invoice) {
                // kabar bertanda tangan sah untuk referensi yang tidak kami kenal → uang mungkin sudah masuk: jangan diam
                if ($e->status === PaymentNotification::PAID) {
                    PaymentReview::open($event, null, 'unknown_invoice', null, $e->amount, "Pembayaran masuk untuk referensi “{$e->invoiceRef}” yang tidak ditemukan.");
                }

                return 'rejected';
            }
            $invoice = Invoice::acrossTenants()->whereKey($invoice->id)->lockForUpdate()->first();
            if ($invoice->status === 'paid') {
                // pembayaran KEDUA lewat link lain untuk invoice yang sudah lunas → uang masuk dua kali: tinjau & kembalikan
                if ($e->status === PaymentNotification::PAID && $e->paymentRef && $invoice->payment_ref && $e->paymentRef !== $invoice->payment_ref) {
                    PaymentReview::open($event, $invoice, 'duplicate_payment', (int) $invoice->total, $e->amount ?? (int) $invoice->total,
                        "Invoice {$invoice->number} dibayar lagi lewat pembayaran {$e->paymentRef} padahal sudah lunas. Dana kedua perlu dikembalikan.");

                    return 'rejected';
                }

                return 'ignored';
            }
            if ($e->status === PaymentNotification::PENDING) {
                return 'pending';
            }
            if ($e->status === PaymentNotification::FAILED) {
                $event->update(['processed_at' => now()]);

                return 'failed'; // invoice tetap terbuka; pengguna bisa mencoba metode lain
            }
            $amount = $e->amount ?? $confirmedAmount;
            if ($amount === null) {
                // gateway tidak menyebut nominal & tidak bisa dikonfirmasi → jangan aktifkan apa pun, staf yang memastikan
                PaymentReview::open($event, $invoice, 'amount_missing', (int) $invoice->total, null,
                    "Invoice {$invoice->number}: kabar lunas tanpa nominal dan status tidak bisa dikonfirmasi ke gateway.");

                return 'rejected';
            }
            if ($amount !== (int) $invoice->total) {
                // nominal tidak cocok → jangan aktifkan paket / pesanan, tetapi masukkan ke antrean tinjauan (bisa berarti uang sudah masuk)
                PaymentReview::open($event, $invoice, 'amount_mismatch', (int) $invoice->total, $amount,
                    "Invoice {$invoice->number}: diterima Rp ".number_format($amount, 0, ',', '.').', seharusnya Rp '.number_format((int) $invoice->total, 0, ',', '.').'.');

                return 'rejected';
            }

            $wasVoid = $invoice->status === 'void';
            // langganan dibatalkan lalu tetap dibayar setelah invoice penggantinya lunas → tagihan dobel: tinjau, jangan aktifkan diam-diam
            if ($wasVoid && $invoice->type === 'subscription' && Invoice::acrossTenants()->where('tenant_id', $invoice->tenant_id)
                ->where('type', 'subscription')->where('status', 'paid')->whereKeyNot($invoice->id)->where('paid_at', '>=', $invoice->created_at)->exists()) {
                $invoice->update(['status' => 'paid', 'paid_at' => now(), 'payment_method' => $e->method]);
                $event->update(['processed_at' => now()]);
                PaymentReview::open($event, $invoice, 'paid_after_cancel', (int) $invoice->total, $amount,
                    "Invoice {$invoice->number} dibayar setelah dibatalkan, padahal invoice pengganti sudah lunas. Paket tidak diubah; dana perlu dikembalikan.");

                return 'rejected';
            }
            $invoice->update(['status' => 'paid', 'paid_at' => now(), 'payment_method' => $e->method]
                + ($e->paymentRef && $e->paymentRef !== $invoice->payment_ref ? ['payment_ref' => $e->paymentRef] : []));
            $event->update(['processed_at' => now()]);

            if ($invoice->type === 'order') {
                $this->orderPaid($invoice, $event, $wasVoid);
                $this->redeem($invoice); // kode promo pesanan dihitung terpakai saat lunas

                return 'paid';
            }
            if ($invoice->type === 'topup') {
                $this->topupPaid($invoice, $event);

                return 'paid';
            }
            if ($invoice->type === 'card_renewal') {
                $this->cardRenewalPaid($invoice);

                return 'paid';
            }

            $previous = Subscription::acrossTenants()->where('tenant_id', $invoice->tenant_id)->value('plan_id');
            $sub = $this->activate($invoice);
            $invoice->update(['subscription_id' => $sub->id]);
            $this->redeem($invoice);

            Audit::tenant($invoice->tenant_id, 'billing.paid', $invoice, null, ['number' => $invoice->number, 'total' => $invoice->total, 'plan' => $sub->plan_id]);
            $data = ['id' => $invoice->public_id, 'number' => $invoice->number, 'plan' => $invoice->plan?->name,
                'period' => PaymentService::periodLabel($invoice->cycle), 'until' => $sub->current_period_end->toIso8601String()];
            // tagihan perpanjangan otomatis tidak punya user_id → pemilik workspace yang diberi kabar
            $to = $invoice->user_id ?? Tenant::whereKey($invoice->tenant_id)->value('owner_user_id');
            if ($to) {
                Notify::user($to, $invoice->tenant_id, 'invoice_paid', $data);
                if ($previous && $previous !== $invoice->plan_id && ($from = Plan::find($previous)) && DigitalTiers::successor($from)?->id === $invoice->plan_id) {
                    Notify::user($to, $invoice->tenant_id, 'plan_changed', ['plan' => $invoice->plan?->name, 'from' => $from->name,
                        'reason' => 'successor', 'period' => $data['period'], 'until' => $data['until']]);
                }
            }

            return 'paid';
        });
    }

    /** Pesanan kartu/lanyard lunas → antre produksi; staf memulai produksi dari panel → Pesanan. */
    private function orderPaid(Invoice $invoice, PaymentEvent $event, bool $wasVoid): void
    {
        $order = Order::withoutGlobalScopes()->whereKey($invoice->order_id)->lockForUpdate()->first();
        if (! $order || $order->status !== 'pending_payment') {
            // dibayar setelah pesanan dibatalkan / invoice dibatalkan → uang ada di kami: masuk antrean tinjauan, lalu diajukan refund
            PaymentReview::open($event, $invoice, 'paid_after_cancel', (int) $invoice->total, (int) $invoice->total,
                "Invoice {$invoice->number} dibayar".($wasVoid ? ' setelah dibatalkan' : '').', padahal pesanan '.($order ? "berstatus “{$order->label()}”" : 'tidak ditemukan').'. Dana perlu dikembalikan ke pembayar.');

            return;
        }
        $order->update(['status' => 'paid', 'paid_at' => now()]);
        // estimasi cetak dihitung dari tanggal lunas lalu disimpan (tidak berubah walau kapasitas diubah kemudian)
        PrintSchedule::commit($order);
        // tinjau dulu sebelum produksi bila ada tanda risiko (nilai besar, akun baru, alamat berulang, kata terlarang)
        $risk = OrderRisk::assess($order);
        $order->update(['risk_score' => $risk['score'], 'risk_flags' => $risk['flags'], 'review_status' => $risk['flags'] ? 'pending' : 'none']);
        Audit::tenant($order->tenant_id, 'order.paid', $order, null, ['number' => $order->number, 'total' => $order->total, 'invoice' => $invoice->number, 'risk' => $risk['score']]);
        if ($order->user_id) {
            Notify::user($order->user_id, $order->tenant_id, 'order_status', ['id' => $order->public_id, 'number' => $order->number, 'status' => 'paid', 'label' => $order->label()]);
        }
    }

    /** Perpanjangan masa pakai: dari akhir masa bila masih dalam tenggang, selain itu dari sekarang. */
    private function cardRenewalPaid(Invoice $invoice): void
    {
        $s = $invoice->billing_snapshot;
        $card = Card::withoutGlobalScopes()->whereKey((int) $s['card_id'])->lockForUpdate()->first();
        if ($card === null) {
            return;
        }
        $wasExpired = $card->valid_until === null || CardPeriod::expired($card->valid_until, now());
        $from = CardPeriod::renewalBase($card->valid_until, now());
        $until = $from->addMonths((int) $s['months']);
        $card->forceFill(['valid_until' => $until])->save();
        // kartu perusahaan: periode baru (sudah lewat tenggang) → kuota tap & pemakaian di-reset;
        // perpanjangan dini / dalam masa → kuota ditambah, pemakaian berjalan tidak direset
        if (Tenant::withoutGlobalScopes()->whereKey($card->tenant_id)->where('type', 'company')->exists()) {
            $quota = (int) config('tapcard.company_card.tap_quota');
            $card->forceFill($wasExpired
                ? ['tap_used' => 0, 'tap_quota' => $quota]
                : ['tap_quota' => ($card->tap_quota ?? $card->tap_used) + $quota])->save();
        }
        Cache::forget("card:{$card->card_token}");
        $invoice->update(['billing_snapshot' => $s + ['period_from' => $from->toIso8601String(), 'period_until' => $until->toIso8601String()]]);
        Audit::tenant($invoice->tenant_id, 'card.renewed', $invoice, null, ['number' => $invoice->number, 'total' => $invoice->total, 'until' => $until->toDateString()]);
        if ($invoice->user_id) {
            Notify::user($invoice->user_id, $invoice->tenant_id, 'card_renewed', ['card' => $card->card_token, 'label' => $s['label'] ?? null, 'until' => $until->toIso8601String()]);
        }
    }

    /**
     * Tambahan tap kartu digital sudah dihapus (kartu digital tanpa kuota). Invoice lama yang ternyata dibayar →
     * uang sudah masuk tetapi tidak ada yang diaktifkan: masuk antrean tinjauan agar staf mengembalikan dananya.
     */
    private function topupPaid(Invoice $invoice, PaymentEvent $event): void
    {
        PaymentReview::open($event, $invoice, 'paid_after_cancel', (int) $invoice->total, (int) $invoice->total,
            "Invoice {$invoice->number} (tambahan tap kartu digital) dibayar, padahal kuota tap sudah dihapus. Dana perlu dikembalikan.");
        Audit::tenant($invoice->tenant_id, 'billing.topup_paid', $invoice, null, ['number' => $invoice->number, 'total' => $invoice->total, 'refund' => true]);
    }

    private function activate(Invoice $invoice): Subscription
    {
        $tenant = Tenant::findOrFail($invoice->tenant_id);
        $plan = Plan::findOrFail($invoice->plan_id);
        $months = PaymentService::CYCLES[$invoice->cycle] ?? 1;
        $sub = Subscription::acrossTenants()->where('tenant_id', $tenant->id)->lockForUpdate()->first();

        // paket sama (atau paket lama → penerusnya, mis. Personal Pro → Pro) & masih berjalan → diperpanjang dari akhir
        // periode; selain itu mulai sekarang. Akhir periode: +3 / +12 bulan tanpa meluap ke bulan berikutnya (29 Nov → 28 Feb).
        $same = $sub && ($sub->plan_id === $plan->id || DigitalTiers::successor(Plan::find($sub->plan_id))?->id === $plan->id);
        $extend = $same && in_array($sub->status, ['active', 'trialing', 'past_due'], true) && $sub->current_period_end->isFuture();
        $start = $extend ? $sub->current_period_start : now();
        $end = ($extend ? $sub->current_period_end : now())->copy()->addMonthsNoOverflow($months);

        $attrs = [
            'plan_id' => $plan->id, 'cycle' => $invoice->cycle, 'status' => 'active', 'current_period_start' => $start,
            'current_period_end' => $end, 'grace_until' => null, 'cancel_at_period_end' => false, 'cancelled_at' => null,
        ];
        $sub ? $sub->update($attrs) : $sub = Subscription::create(['tenant_id' => $tenant->id] + $attrs);

        $tenant->update(['plan_id' => $plan->id, 'status' => $tenant->status->value === 'past_due' ? 'active' : $tenant->status->value]);
        PlanFeatures::forget($tenant);

        return $sub;
    }

    /** Voucher dihitung terpakai hanya saat invoice lunas (1x per workspace: unique voucher_id+tenant_id). */
    private function redeem(Invoice $invoice): void
    {
        if (! $invoice->voucher_id) {
            return;
        }
        $r = VoucherRedemption::firstOrCreate(['voucher_id' => $invoice->voucher_id, 'tenant_id' => $invoice->tenant_id],
            ['invoice_id' => $invoice->id, 'amount' => (int) $invoice->discount]);
        if (! $r->wasRecentlyCreated) {
            return;
        }
        // atomik: dua pembayaran bersamaan tidak bisa melewati kuota (update bersyarat, bukan baca-lalu-tulis)
        $ok = Voucher::whereKey($invoice->voucher_id)
            ->where(fn ($q) => $q->whereNull('max_redemptions')->orWhereColumn('redeemed_count', '<', 'max_redemptions'))
            ->increment('redeemed_count');
        if (! $ok) {
            // pembayaran sudah masuk dengan harga diskon → tetap dihormati, tetapi staf diberi tahu kuota terlampaui
            Voucher::whereKey($invoice->voucher_id)->increment('redeemed_count');
            Audit::platform('voucher.over_quota', $invoice, null, ['voucher' => $invoice->voucher_id, 'invoice' => $invoice->number]);
        }
    }
}
