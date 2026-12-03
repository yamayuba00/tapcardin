<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\PaymentEvent;
use App\Models\PaymentReview;
use App\Support\PlatformAlerts;
use Illuminate\Console\Command;

/**
 * Pembayaran macet: pengguna sudah kembali dari gateway (payment_returned_at) tetapi kabar lunas belum juga masuk setelah
 * `payment.stuck_after_minutes`. Dibuka satu tinjauan di antrean keuangan + satu email ringkasan ke pemilik platform,
 * sekali per invoice. Tinjauan menutup sendiri begitu invoice lunas (ApplyPayment).
 */
class StuckPayments extends Command
{
    protected $signature = 'tapcard:payments-stuck';

    protected $description = 'Tandai pembayaran yang sudah dibayar di gateway tetapi belum terkonfirmasi';

    public function handle(): int
    {
        $minutes = (int) config('payment.stuck_after_minutes', 15);
        $found = [];

        Invoice::acrossTenants()->whereNotNull('payment_returned_at')->whereNull('unconfirmed_alerted_at')
            ->whereIn('status', ['issued', 'overdue'])->where('payment_returned_at', '<', now()->subMinutes($minutes))
            ->orderBy('id')->each(function (Invoice $i) use (&$found) {
                $event = PaymentEvent::firstOrCreate(['provider' => mb_substr((string) ($i->payment_provider ?: 'gateway'), 0, 16), 'external_id' => 'unconfirmed-'.$i->public_id], [
                    'tenant_id' => $i->tenant_id, 'invoice_id' => $i->id, 'type' => 'unconfirmed', 'amount' => (int) $i->total,
                    'payload' => ['returned_at' => $i->payment_returned_at?->toIso8601String(), 'payment_ref' => $i->payment_ref], 'signature_valid' => false, 'processed_at' => now(),
                ]);
                PaymentReview::open($event, $i, 'unconfirmed', (int) $i->total, null,
                    "Invoice {$i->number}: pengguna sudah kembali dari gateway tetapi kabar lunas belum masuk. Cek tab Webhooks di dashboard gateway lalu kirim ulang event; bila uang sudah masuk, tandai lunas manual di Keuangan.");
                $i->update(['unconfirmed_alerted_at' => now()]);
                $found[] = $i->number;
            });

        if ($found) {
            PlatformAlerts::email('payment_stuck', ['count' => count($found), 'numbers' => array_slice($found, 0, 5), 'minutes' => $minutes, 'url' => PlatformAlerts::panelUrl('/approvals')]);
        }
        $this->info(count($found).' pembayaran macet ditandai.');

        return self::SUCCESS;
    }
}
