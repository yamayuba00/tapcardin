<?php

namespace App\Http\Controllers\Workspace;

use App\Exceptions\ApiError;
use App\Jobs\ExportLeadDashboard;
use App\Models\DataExport;
use App\Support\Audit;
use App\Support\Billing\PlanGate;
use App\Support\Leads\DashboardData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dashboard lead yang bisa diatur tiap pengguna: pilih widget, urutan, dan lebar; periode 7/30/90 hari.
 * Semua angka dihitung di server (agregasi SQL) sesuai cakupan izin lead pengguna (visibleTo).
 * Tata letak disimpan di `users.preferences.lead_dashboard`.
 */
class LeadDashboardController extends WorkspaceController
{
    /** id => [judul, jenis, lebar bawaan 1|2] */
    public const WIDGETS = [
        'kpi_total' => ['Lead aktif', 'kpi', 1],
        'kpi_new' => ['Lead baru', 'kpi', 1],
        'kpi_won_rate' => ['Rasio menang', 'kpi', 1],
        'kpi_followup' => ['Follow-up', 'kpi', 1],
        'kpi_value' => ['Nilai pipeline', 'kpi', 1],
        'kpi_response' => ['Respons pertama', 'kpi', 1],
        'new_by_day' => ['Lead baru per hari', 'series', 2],
        'by_stage' => ['Pipeline per tahap', 'bars', 1],
        'by_source' => ['Sumber lead', 'bars', 1],
        'by_card' => ['Lead per kartu', 'bars', 1],
        'by_event' => ['Lead per event', 'bars', 1],
        'lost_reasons' => ['Alasan kalah', 'bars', 1],
        'top_tags' => ['Tag teratas', 'bars', 1],
        'by_assignee' => ['Lead per penanggung jawab', 'bars', 1],
        'overdue_list' => ['Follow-up terlambat', 'list', 1],
        'recent_list' => ['Lead terbaru', 'list', 1],
        'stale_list' => ['Lead diam (7 hari tanpa aktivitas)', 'list', 1],
    ];

    public const DEFAULT_LAYOUT = [
        ['id' => 'kpi_total', 'size' => 1], ['id' => 'kpi_new', 'size' => 1], ['id' => 'kpi_won_rate', 'size' => 1], ['id' => 'kpi_followup', 'size' => 1],
        ['id' => 'new_by_day', 'size' => 2], ['id' => 'by_stage', 'size' => 1], ['id' => 'by_source', 'size' => 1],
        ['id' => 'overdue_list', 'size' => 1], ['id' => 'recent_list', 'size' => 1], ['id' => 'by_card', 'size' => 1], ['id' => 'stale_list', 'size' => 1],
    ];

    public function show(Request $request): JsonResponse
    {
        $this->access()->authorize('leads.view.*');
        PlanGate::require($this->tenant(), 'lead_summary');
        $request->validate(['days' => ['nullable', Rule::in([7, 30, 90])]]);
        $prefs = $this->user()->preferences['lead_dashboard'] ?? [];
        $layout = self::cleanLayout($prefs['widgets'] ?? self::DEFAULT_LAYOUT);
        $days = (int) ($request->query('days') ?? $prefs['days'] ?? 30);

        $tz = $this->user()->timezone ?: 'Asia/Jakarta';
        $from = now($tz)->subDays($days - 1)->startOfDay()->utc(); // binding query tanpa offset → harus UTC
        $prevFrom = (clone $from)->subDays($days);
        $data = [];
        foreach (array_unique(array_column($layout, 'id')) as $id) {
            $data[$id] = $this->widget($id, $from, $prevFrom, $tz, $days);
        }

        return response()->json(['data' => [
            'days' => $days, 'layout' => $layout, 'widgets' => $data,
            'catalog' => collect(self::WIDGETS)->map(fn ($w, $id) => ['id' => $id, 'title' => $w[0], 'kind' => $w[1], 'size' => $w[2]])->values(),
            'default_layout' => self::DEFAULT_LAYOUT,
        ]]);
    }

    /** PUT /api/leads/dashboard/layout {widgets: [{id, size}], days} */
    public function saveLayout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'widgets' => ['required', 'array', 'max:24'],
            'widgets.*.id' => ['required', Rule::in(array_keys(self::WIDGETS))],
            'widgets.*.size' => ['required', Rule::in([1, 2])],
            'days' => ['required', Rule::in([7, 30, 90])],
        ]);
        $u = $this->user();
        $u->update(['preferences' => array_merge($u->preferences ?? [], ['lead_dashboard' => [
            'widgets' => self::cleanLayout($data['widgets']), 'days' => (int) $data['days'],
        ]])]);

        return $this->show($request->merge(['days' => $data['days']]));
    }

    private static function cleanLayout(array $widgets): array
    {
        return collect($widgets)->filter(fn ($w) => isset(self::WIDGETS[$w['id'] ?? '']))
            ->unique('id')->map(fn ($w) => ['id' => $w['id'], 'size' => (int) ($w['size'] ?? 1) === 2 ? 2 : 1])->values()->all();
    }

    /** Rentang ekspor maksimal (bulan kalender, dihitung dari tanggal mulai) dan seberapa jauh ke belakang. */
    public const EXPORT_MAX_MONTHS = 2;

    public const EXPORT_LOOKBACK_MONTHS = 24;

    /**
     * POST /api/leads/dashboard/exports {format: xlsx|csv, from, to} — antre laporan di antrean `exports` (worker sendiri).
     * Rentang tanggal maks. 2 bulan; satu laporan aktif per pengguna; hasil diambil lewat polling lalu unduh.
     */
    public function export(Request $request): JsonResponse
    {
        $this->access()->authorize('leads.view.*');
        PlanGate::require($this->tenant(), 'lead_summary');
        $data = $request->validate([
            'format' => ['required', Rule::in(['xlsx', 'csv'])],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.', 'from.date_format' => 'Tanggal mulai tidak valid.', 'to.date_format' => 'Tanggal akhir tidak valid.']);
        $tz = $this->user()->timezone ?: 'Asia/Jakarta';
        $from = Carbon::parse($data['from'], $tz)->startOfDay();
        $to = Carbon::parse($data['to'], $tz)->startOfDay();
        $fail = fn (string $field, string $msg) => throw new ApiError('validation_failed', $msg, 422, ['fields' => [$field => [$msg]]]);
        if ($to->isFuture()) {
            $fail('to', 'Tanggal akhir tidak boleh di masa depan.');
        }
        if ($to->gte($from->copy()->addMonthsNoOverflow(self::EXPORT_MAX_MONTHS))) {
            $fail('to', 'Rentang maksimal '.self::EXPORT_MAX_MONTHS.' bulan. Pilih rentang yang lebih pendek, atau unduh beberapa kali.');
        }
        if ($from->lt(now($tz)->subMonths(self::EXPORT_LOOKBACK_MONTHS)->startOfDay())) {
            $fail('from', 'Data lebih dari '.self::EXPORT_LOOKBACK_MONTHS.' bulan ke belakang tidak tersedia untuk diunduh.');
        }
        $busy = DataExport::where('user_id', $this->user()->id)->where('kind', ExportLeadDashboard::KIND)
            ->whereIn('status', ['queued', 'running'])->where('created_at', '>=', now()->subMinutes(15))->exists();
        if ($busy) {
            throw new ApiError('export_in_progress', 'Laporan sebelumnya masih disiapkan. Tunggu selesai dulu.', 409);
        }
        $export = DataExport::create([
            'type' => $data['format'], 'kind' => ExportLeadDashboard::KIND, 'user_id' => $this->user()->id, 'tenant_id' => $this->tenant()->id,
            'status' => 'queued', 'params' => ['from' => $data['from'], 'to' => $data['to']],
        ]);
        Audit::tenant($this->tenant()->id, 'lead.exported', $this->tenant(), null, ['format' => $data['format'], 'from' => $data['from'], 'to' => $data['to'], 'source' => 'dashboard']);
        ExportLeadDashboard::dispatch($this->tenant()->id, $export->id)->afterCommit();

        return response()->json(['data' => $this->presentExport($export)], 202);
    }

    /** GET /api/leads/dashboard/exports — 5 laporan terakhir milik pengguna (untuk polling & unduh ulang). */
    public function exports(): JsonResponse
    {
        $this->access()->authorize('leads.view.*');

        return response()->json(['data' => DataExport::where('user_id', $this->user()->id)->where('kind', ExportLeadDashboard::KIND)
            ->latest('id')->limit(5)->get()->map(fn ($e) => $this->presentExport($e))->all()]);
    }

    /** GET /api/leads/dashboard/exports/{id}/download — hanya pemilik; berkas privat, kedaluwarsa 24 jam. */
    public function downloadExport(string $id): StreamedResponse
    {
        $this->access()->authorize('leads.view.*');
        $e = DataExport::where('id', (int) $id)->where('user_id', $this->user()->id)->where('kind', ExportLeadDashboard::KIND)->firstOrFail();
        abort_unless($e->status === 'ready' && $e->path && $e->expires_at?->isFuture() && Storage::disk('local')->exists($e->path), 404);
        $name = 'ringkasan-lead_'.$e->params['from'].'_'.$e->params['to'].'.'.($e->type === 'csv' ? 'csv' : 'xlsx');

        return Storage::disk('local')->download($e->path, $name, ['Content-Type' => $e->type === 'csv' ? 'text/csv; charset=utf-8'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    private function presentExport(DataExport $e): array
    {
        $ready = $e->status === 'ready' && $e->expires_at?->isFuture();

        return [
            'id' => $e->id, 'format' => $e->type, 'status' => $ready || $e->status !== 'ready' ? $e->status : 'expired',
            'from' => $e->params['from'] ?? null, 'to' => $e->params['to'] ?? null, 'rows' => $e->row_count, 'bytes' => $e->bytes,
            'error' => $e->error, 'created_at' => $e->created_at?->toIso8601String(), 'expires_at' => $e->expires_at?->toIso8601String(),
            'download_url' => $ready ? "/api/leads/dashboard/exports/{$e->id}/download" : null,
        ];
    }

    private function data(): DashboardData
    {
        return new DashboardData($this->user(), $this->access()->context());
    }

    private function widget(string $id, $from, $prevFrom, string $tz, int $days): array
    {
        return $this->data()->widget($id, $from, $prevFrom, $tz, $days);
    }
}
