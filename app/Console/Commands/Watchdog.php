<?php

namespace App\Console\Commands;

use App\Support\Ops\Beat;
use App\Support\PlatformAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Penjaga di LUAR scheduler — dijalankan cron sistem tiap menit (deploy/cron/tapcard-watchdog), jadi tetap hidup
 * walau supervisor/scheduler mati. Bila scheduler/worker/Reverb mati: kirim email alarm (maks. 1x per 30 menit) dan
 * hentikan ping ke HEARTBEAT_URL (layanan dead-man's-switch seperti healthchecks.io akan mengalarm lewat kanalnya sendiri,
 * termasuk bila server ini mati total).
 */
class Watchdog extends Command
{
    protected $signature = 'tapcard:watchdog';

    protected $description = 'Periksa scheduler, worker & Reverb dari luar scheduler; ping HEARTBEAT_URL bila sehat';

    public function handle(): int
    {
        $bad = collect(Beat::checks())->reject(fn ($c) => $c['ok']);
        $url = (string) config('tapcard.ops.heartbeat_url');

        if ($bad->isEmpty()) {
            if ($url !== '') {
                rescue(fn () => Http::timeout(5)->get($url), report: false);
            }
            $this->line('Sehat.');

            return self::SUCCESS;
        }

        $this->error('Bermasalah: '.$bad->pluck('label')->join(', '));
        if ($url !== '') {
            rescue(fn () => Http::timeout(5)->get(rtrim($url, '/').'/fail'), report: false);
        }
        if (Cache::add('ops:watchdog:alerted', 1, 1800)) {
            PlatformAlerts::email('system_alert', ['checks' => $bad->values()->all(), 'reminder' => false, 'url' => PlatformAlerts::panelUrl('/system')]);
        }

        return self::FAILURE;
    }
}
