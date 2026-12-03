<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 10 kueri paling memakan waktu dari pg_stat_statements. Aktifkan sekali di server:
 *   postgresql.conf → shared_preload_libraries = 'pg_stat_statements' (restart), lalu CREATE EXTENSION pg_stat_statements;
 * Lalu `EXPLAIN (ANALYZE, BUFFERS)` kueri teratas untuk memutuskan indeks.
 */
class SlowQueries extends Command
{
    protected $signature = 'tapcard:slow-queries {--limit=10} {--reset : kosongkan statistik setelah ditampilkan}';

    protected $description = 'Tampilkan kueri paling lambat (butuh pg_stat_statements)';

    public function handle(): int
    {
        $has = DB::selectOne("select 1 as ok from pg_extension where extname = 'pg_stat_statements'");
        if (! $has) {
            $this->warn("pg_stat_statements belum aktif. Tambahkan shared_preload_libraries = 'pg_stat_statements', restart PostgreSQL, lalu: CREATE EXTENSION pg_stat_statements;");

            return self::FAILURE;
        }
        $rows = DB::select('select calls, round(total_exec_time::numeric) as total_ms, round(mean_exec_time::numeric, 1) as mean_ms, rows, left(regexp_replace(query, \'\s+\', \' \', \'g\'), 140) as q
            from pg_stat_statements where dbid = (select oid from pg_database where datname = current_database()) order by total_exec_time desc limit ?', [(int) $this->option('limit')]);
        $this->table(['Panggilan', 'Total ms', 'Rata² ms', 'Baris', 'Kueri'], array_map(fn ($r) => [$r->calls, $r->total_ms, $r->mean_ms, $r->rows, $r->q], $rows));
        if ($this->option('reset')) {
            DB::select('select pg_stat_statements_reset()');
        }

        return self::SUCCESS;
    }
}
