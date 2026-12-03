<?php

namespace App\Support\Ops;

use Illuminate\Support\Facades\Cache;

/**
 * Detak proses latar: scheduler (tiap menit lewat Schedule::call) dan worker antrean (job WorkerBeat). Dibaca oleh
 * tapcard:health & tapcard:watchdog — detak yang basi = proses itu mati atau macet.
 */
final class Beat
{
    public const SCHEDULER = 'ops:beat:scheduler';

    public const WORKER = 'ops:beat:worker';

    public static function stamp(string $key): void
    {
        Cache::put($key, now()->timestamp, 3600);
    }

    /** Detik sejak detak terakhir; null = belum pernah. */
    public static function age(string $key): ?int
    {
        $at = Cache::get($key);

        return $at ? max(0, now()->timestamp - (int) $at) : null;
    }

    /** Pantauan hanya di produksi (atau OPS_WATCH=true) — lokal & tes tidak menjalankan scheduler/worker terus-menerus. */
    public static function watching(): bool
    {
        return (bool) config('tapcard.ops.watch');
    }

    /**
     * Pemeriksaan proses: scheduler, worker antrean, Reverb. Kosong bila pantauan mati.
     *
     * @return list<array{label:string,value:string,ok:bool,hint?:string}>
     */
    public static function checks(): array
    {
        if (! self::watching()) {
            return [];
        }
        $age = fn (string $k) => self::age($k);
        $fmt = fn (?int $s) => $s === null ? 'belum pernah berdetak' : ($s < 120 ? "$s detik lalu" : round($s / 60).' menit lalu');
        $sch = $age(self::SCHEDULER);
        $wrk = $age(self::WORKER);
        $checks = [
            ['label' => 'Scheduler', 'value' => $fmt($sch), 'ok' => $sch !== null && $sch < 180,
                'hint' => 'Pastikan program tapcard-schedule hidup: supervisorctl status && supervisorctl restart tapcard-schedule'],
            ['label' => 'Worker antrean', 'value' => $fmt($wrk), 'ok' => $wrk !== null && $wrk < 300,
                'hint' => 'Pastikan program tapcard-queue hidup: supervisorctl restart tapcard-queue:*'],
        ];
        $reverb = self::reverbReachable();
        if ($reverb !== null) {
            $checks[] = ['label' => 'Reverb (realtime)', 'value' => $reverb ? 'menerima koneksi' : 'tidak merespons', 'ok' => $reverb,
                'hint' => 'supervisorctl restart tapcard-reverb'];
        }

        return $checks;
    }

    /** null = Reverb tidak dipakai (tanpa kunci aplikasi). */
    private static function reverbReachable(): ?bool
    {
        if (! config('reverb.apps.apps.0.key')) {
            return null;
        }
        $host = (string) (config('reverb.servers.reverb.host') ?: '127.0.0.1');
        $host = in_array($host, ['0.0.0.0', '::'], true) ? '127.0.0.1' : $host;
        $sock = @fsockopen($host, (int) config('reverb.servers.reverb.port', 8080), $errno, $err, 1.5);
        if ($sock) {
            fclose($sock);

            return true;
        }

        return false;
    }
}
