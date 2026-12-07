<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Support\Webhooks\Webhooks;
use App\Support\Webhooks\WebhookSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Antrean `webhooks` (worker sendiri): kirim satu delivery; gagal → dilepas ulang ke antrean sesuai jeda Webhooks::BACKOFF. */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = WebhookSender::MAX_ATTEMPTS + 1;

    public int $timeout = 20;

    public function __construct(public int $deliveryId)
    {
        $this->onQueue(Webhooks::QUEUE);
    }

    public function handle(WebhookSender $sender): void
    {
        $d = WebhookDelivery::acrossTenants()->with(['endpoint' => fn ($q) => $q->withoutGlobalScopes()])->find($this->deliveryId);
        if (! $d || in_array($d->status, ['success', 'failed'], true)) {
            return;
        }
        // pemutus sirkuit: penerima sedang mati → jangan menghabiskan worker bersama (5 dtk per percobaan × ribuan event);
        // antre ulang setelah jeda sebagai job BARU (percobaan job ini tidak terpakai). Hanya untuk delivery yang masih muda.
        $ep = $d->endpoint;
        if ($ep && $ep->is_active && $d->type !== 'ping' && $ep->failure_count >= Webhooks::BREAKER_AT
            && $ep->last_failure_at?->gt(now()->subSeconds(Webhooks::BREAKER_COOLDOWN))
            && $d->created_at?->gt(now()->subHours(Webhooks::BREAKER_MAX_AGE_HOURS))) {
            self::dispatch($d->id)->delay(now()->addSeconds(Webhooks::BREAKER_COOLDOWN));

            return;
        }
        // satu pengirim per delivery: job ganda (antrean dipulihkan, kirim ulang bersamaan) tidak boleh mengirim dua kali
        $lock = Cache::lock('webhook:send:'.$this->deliveryId, 30);
        if (! $lock->get()) {
            $this->release(10);

            return;
        }
        try {
            // status bisa berubah selagi menunggu kunci (pengirim lain sudah selesai)
            if (in_array(WebhookDelivery::acrossTenants()->whereKey($d->id)->value('status'), ['success', 'failed'], true)) {
                return;
            }
            $d->attempts = (int) WebhookDelivery::acrossTenants()->whereKey($d->id)->value('attempts');
            if ($delay = $sender->attempt($d)) {
                $this->release($delay);
            }
        } finally {
            $lock->release();
        }
    }

    /** Worker mati / waktu habis berulang: tandai gagal agar tidak menggantung "menunggu" selamanya. */
    public function failed(?Throwable $e): void
    {
        WebhookDelivery::acrossTenants()->whereKey($this->deliveryId)->whereNotIn('status', ['success', 'failed'])
            ->update(['status' => 'failed', 'error' => 'Pengiriman dihentikan: '.mb_substr((string) $e?->getMessage(), 0, 200), 'next_retry_at' => null]);
    }
}
