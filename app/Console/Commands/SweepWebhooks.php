<?php

namespace App\Console\Commands;

use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use Illuminate\Console\Command;

/**
 * Jaring pengaman: delivery yang masih "menunggu"/"mengulang" tetapi jobnya hilang (antrean dikosongkan, Redis restart,
 * worker mati di tengah) dikirim ulang ke antrean. Aman dijalankan berulang — DeliverWebhook memakai kunci per delivery
 * dan berhenti bila statusnya sudah selesai.
 */
class SweepWebhooks extends Command
{
    protected $signature = 'tapcard:webhooks-sweep {--minutes=10 : telat berapa menit dianggap macet}';

    protected $description = 'Antrekan ulang pengiriman webhook yang macet';

    public function handle(): int
    {
        $late = now()->subMinutes((int) $this->option('minutes'));
        $stuck = WebhookDelivery::acrossTenants()->whereIn('status', ['pending', 'retrying'])
            ->where(fn ($q) => $q->where('next_retry_at', '<', $late)->orWhere(fn ($w) => $w->whereNull('next_retry_at')->where('created_at', '<', $late)))
            ->orderBy('id')->limit(500)->pluck('id');
        foreach ($stuck as $id) {
            DeliverWebhook::dispatch($id);
        }
        $this->line("Diantrekan ulang: {$stuck->count()}");

        return self::SUCCESS;
    }
}
