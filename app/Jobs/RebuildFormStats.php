<?php

namespace App\Jobs;

use App\Support\Bio\FormStats;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Hitung ulang ringkasan satu formulir bio dari baris jawaban (perbaikan data) — berat, jadi antrean low. */
class RebuildFormStats implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public string $formKey)
    {
        $this->onConnection(Queues::LONG)->onQueue(Queues::LOW);
    }

    public function handle(): void
    {
        FormStats::rebuild($this->formKey);
    }
}
