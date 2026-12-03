<?php

namespace App\Jobs;

use App\Support\Ops\Beat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Dikirim scheduler tiap menit; saat worker memprosesnya, detak worker diperbarui (dibaca tapcard:health). */
class WorkerBeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct()
    {
        $this->onQueue('critical');
    }

    public function handle(): void
    {
        Beat::stamp(Beat::WORKER);
    }
}
