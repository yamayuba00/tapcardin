<?php

namespace App\Jobs;

use App\Support\Analytics\CardDims;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Antrean `low`: simpan klik mentah (ramping) + perbarui ringkasan harian `click` (analitik lanjutan). */
class RecordBioClick implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public function __construct(public int $tenantId, public int $cardId, public string $target, public string $at)
    {
        $this->onQueue(Queues::LOW);
    }

    public function handle(): void
    {
        $at = Carbon::parse($this->at);
        DB::transaction(function () use ($at) {
            DB::table('bio_clicks')->insert(['tenant_id' => $this->tenantId, 'card_id' => $this->cardId, 'target' => mb_substr($this->target, 0, 30), 'created_at' => $at]);
            CardDims::add($this->tenantId, $this->cardId, $at, ['click' => $this->target]);
        });
    }
}
