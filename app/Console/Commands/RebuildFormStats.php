<?php

namespace App\Console\Commands;

use App\Jobs\RebuildFormStats as RebuildJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Antrekan hitung ulang ringkasan jawaban formulir bio (satu formulir, atau semua) ke antrean low. */
class RebuildFormStats extends Command
{
    protected $signature = 'tapcard:form-stats {form? : ID publik blok formulir; kosong = semua}';

    protected $description = 'Hitung ulang ringkasan jawaban formulir bio (antrean low)';

    public function handle(): int
    {
        $keys = $this->argument('form') ? collect([(string) $this->argument('form')])
            : DB::table('form_submissions')->whereNotNull('form_key')->distinct()->pluck('form_key');
        $keys->each(fn ($k) => RebuildJob::dispatch($k));
        $this->info($keys->count().' formulir diantrekan untuk dihitung ulang.');

        return self::SUCCESS;
    }
}
