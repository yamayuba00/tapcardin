<?php

namespace App\Jobs;

use App\Authz\Access;
use App\Models\DataExport;
use App\Models\User;
use App\Support\Export\XlsxWriter;
use App\Support\Leads\DashboardData;
use App\Support\Queues;
use App\Tenancy\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Antrean `exports` (worker sendiri, koneksi `long`): laporan dashboard lead untuk rentang tanggal (maks. 2 bulan) sebagai
 * XLSX (ringkasan + semua grafik + daftar lead) atau CSV (daftar lead). Dihitung dengan cakupan izin lead peminta, disimpan
 * privat 24 jam. Status dibaca halaman lewat polling (data_exports.status: queued → running → ready | failed).
 */
class ExportLeadDashboard implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public const MAX_ROWS = 20000;

    public const KIND = 'lead_dashboard';

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $tenantId, public int $exportId)
    {
        $this->onConnection(Queues::LONG)->onQueue(Queues::EXPORTS);
    }

    public function handle(): void
    {
        $this->enterTenant();
        $export = DataExport::find($this->exportId);
        if (! $export || $export->status !== 'queued') {
            return;
        }
        $export->update(['status' => 'running']);
        $tmp = null;
        try {
            $user = User::findOrFail($export->user_id);
            $ctx = app(Access::class)->context($user);
            if (! array_filter(array_keys($ctx['perms']), fn ($p) => str_starts_with($p, 'leads.view.'))) {
                throw new \RuntimeException('Izin melihat lead sudah tidak ada.');
            }
            $tz = $user->timezone ?: 'Asia/Jakarta';
            $p = $export->params;
            $from = Carbon::parse($p['from'], $tz)->startOfDay()->utc();
            $to = Carbon::parse($p['to'], $tz)->addDay()->startOfDay()->utc(); // eksklusif
            $days = (int) round($from->diffInDays($to));
            $data = new DashboardData($user, $ctx);

            $ext = $export->type === 'csv' ? 'csv' : 'xlsx';
            $path = "exports/leads/{$this->tenantId}/{$export->id}.$ext";
            $tmp = tempnam(sys_get_temp_dir(), 'exp');
            $rows = 0;
            $leadRows = function () use ($data, $from, $to, $tz, &$rows) {
                $q = $data->leads()->with(['stage', 'assignee'])->where('connections.created_at', '>=', $from)->where('connections.created_at', '<', $to);
                foreach ($q->lazyById(500, 'connections.id', 'id') as $c) {
                    if ($rows >= self::MAX_ROWS) {
                        return;
                    }
                    $rows++;
                    $at = fn ($v) => $v ? Carbon::parse($v)->setTimezone($tz)->format('Y-m-d H:i') : null;
                    yield [
                        $c->name, $c->company, $c->job_title, $c->email, $c->phone_e164 ?? $c->phone, $c->stage?->name, $c->outcome,
                        DashboardData::SOURCE_LABELS[$c->source?->value] ?? $c->source?->value, implode(', ', $c->tags ?? []),
                        $c->value_amount !== null ? (int) $c->value_amount : null, $c->assignee?->name,
                        $at($c->created_at), $at($c->last_activity_at), $at($c->next_followup_at), $c->note ? mb_substr($c->note, 0, 500) : null,
                    ];
                }
            };
            $leadHeaders = ['Nama', 'Perusahaan', 'Jabatan', 'Email', 'Telepon', 'Tahap', 'Hasil', 'Sumber', 'Tag', 'Nilai (Rp)', 'Penanggung jawab', 'Dibuat', 'Aktivitas terakhir', 'Follow-up berikutnya', 'Catatan'];

            if ($ext === 'csv') {
                $fh = fopen($tmp, 'wb');
                fwrite($fh, "\xEF\xBB\xBF");
                fputcsv($fh, $leadHeaders, escape: '');
                foreach ($leadRows() as $r) {
                    fputcsv($fh, array_map(self::csvSafe(...), $r), escape: '');
                }
                fclose($fh);
            } else {
                $w = new XlsxWriter;
                $this->summarySheets($w, $data, $from, $to, $tz, $days, $p);
                $w->addSheet('Daftar lead', $leadHeaders, $leadRows());
                $w->save($tmp);
            }

            Storage::disk('local')->put($path, fopen($tmp, 'rb'));
            $export->update(['status' => 'ready', 'path' => $path, 'bytes' => filesize($tmp), 'row_count' => $rows,
                'finished_at' => now(), 'expires_at' => now()->addDay(), 'error' => null]);
        } catch (Throwable $e) {
            report($e);
            $export->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 240), 'finished_at' => now()]);
        } finally {
            if ($tmp) {
                \unlink($tmp);
            }
        }
    }

    public function failed(?Throwable $e): void
    {
        DataExport::whereKey($this->exportId)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error' => 'Pembuatan laporan dihentikan: '.mb_substr((string) $e?->getMessage(), 0, 180), 'finished_at' => now()]);
    }

    /** Sheet ringkasan + satu sheet per grafik. */
    private function summarySheets(XlsxWriter $w, DashboardData $data, Carbon $from, Carbon $to, string $tz, int $days, array $p): void
    {
        $prev = $from->copy()->subDays($days);
        $get = fn (string $id) => $data->widget($id, $from, $prev, $tz, $days, $to);
        $rp = fn ($n) => (int) $n;

        $total = $get('kpi_total');
        $new = $get('kpi_new');
        $won = $get('kpi_won_rate');
        $fu = $get('kpi_followup');
        $val = $get('kpi_value');
        $resp = $get('kpi_response');
        $w->addSheet('Ringkasan', ['Metrik', 'Nilai', 'Keterangan'], [
            ['Periode', $p['from'].' s/d '.$p['to'], $days.' hari'],
            ['Lead aktif (saat ini)', $total['value'], $total['hint']],
            ['Lead baru', $new['value'], 'Periode sebelumnya: '.$new['previous'].($new['delta'] !== null ? ' ('.$new['delta'].'%)' : '')],
            ['Rasio menang (%)', $won['value'], $won['won'].' menang · '.$won['lost'].' kalah'],
            ['Follow-up terlambat (saat ini)', $fu['overdue'], null],
            ['Follow-up hari ini (saat ini)', $fu['today'], null],
            ['Nilai pipeline terbuka (Rp)', $rp($val['value']), null],
            ['Nilai menang di periode (Rp)', $rp($val['won']), null],
            ['Respons pertama (menit, rata-rata)', $resp['minutes'], ($resp['rate'] ?? 0).'% dari '.$resp['total'].' lead baru sudah dihubungi'],
        ]);
        $w->addSheet('Lead per hari', ['Tanggal', 'Lead baru'], array_map(fn ($r) => [$r['date'], $r['value']], $get('new_by_day')['series']));
        foreach (['by_stage' => 'Per tahap (terbuka)', 'by_source' => 'Per sumber', 'by_card' => 'Per kartu', 'by_event' => 'Per event',
            'lost_reasons' => 'Alasan kalah', 'top_tags' => 'Tag teratas', 'by_assignee' => 'Per penanggung jawab'] as $id => $title) {
            $bars = $get($id)['bars'];
            if ($bars) {
                $w->addSheet($title, ['Label', 'Jumlah'], array_map(fn ($b) => [$b['label'], $b['value']], $bars));
            }
        }
    }

    /** Cegah injeksi rumus saat CSV dibuka di spreadsheet: sel teks berawalan = + - \ (atau tab/CR) diberi tanda petik. */
    public static function csvSafe(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && preg_match('/^[=+@\t\r-]/', $v) ? "'".$v : $v;
    }
}
