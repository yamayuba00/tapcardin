<?php

namespace App\Http\Controllers\Workspace;

use App\Authz\PlanFeatures;
use App\Models\Card;
use App\Models\Connection;
use App\Models\ProfileField;
use App\Support\Analytics\AdvancedReport;
use App\Support\Audit;
use App\Support\Billing\PlanGate;
use App\Support\TapStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** U-08 / AN-01 — per kartu: tap per hari, pengunjung unik, sumber, simpan kontak, klik tautan, kota. */
class AnalyticsController extends WorkspaceController
{
    public function cards(Request $request): JsonResponse
    {
        $this->access()->authorize('analytics.view.*');
        $retention = PlanFeatures::limit($this->tenant(), 'analytics_days') ?? 730;
        $days = min((int) $request->query('days', 30), $retention, 365);
        $days = max($days, 1);
        $from = now('Asia/Jakarta')->subDays($days - 1)->startOfDay();
        $uid = $this->user()->id;
        $all = $this->access()->has('analytics.view.all');

        $cardIds = $request->query('card') ? Card::where('card_token', $request->query('card'))->pluck('id')->all() : null;
        $stats = TapStats::range($from, $all ? null : $uid, $cardIds);

        $byDay = $stats['days'];
        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = now('Asia/Jakarta')->subDays($i)->toDateString();
            $series[] = ['date' => $d, 'value' => $byDay[$d]['taps'] ?? 0, 'unique' => $byDay[$d]['unique'] ?? 0];
        }

        $cards = Card::query()->when(! $all, fn ($q) => $q->where('holder_user_id', $uid))
            ->whereIn('status', ['active', 'paused', 'lost'])->get(['id', 'card_token', 'label', 'short_code', 'profile_id']);
        $perCard = $stats['cards'];
        $clicks = ProfileField::whereIn('profile_id', $cards->pluck('profile_id')->filter())
            ->where('click_count', '>', 0)->orderByDesc('click_count')->limit(8)->get(['label', 'type', 'click_count']);

        return response()->json(['data' => [
            'days' => $days,
            'retention_days' => PlanFeatures::limit($this->tenant(), 'analytics_days'),
            'totals' => [
                'taps' => array_sum(array_column($byDay, 'taps')),
                'visitors' => array_sum(array_column($byDay, 'unique')),
                'saved' => array_sum(array_column($byDay, 'saved')),
                'connections' => Connection::where('created_at', '>=', $from)->when(! $all, fn ($q) => $q->where('assignee_user_id', $uid))->count(),
            ],
            'series' => $series,
            'sources' => TapStats::top($stats['sources']),
            'devices' => TapStats::top($stats['devices']),
            'cities' => TapStats::top($stats['cities']),
            'cards' => $cards->map(fn ($c) => ['token' => $c->card_token, 'label' => $c->label ?: $c->formattedShortCode(), 'taps' => (int) ($perCard[$c->id] ?? 0)])->sortByDesc('taps')->values(),
            'links' => $clicks->map(fn ($f) => ['label' => $f->label, 'type' => $f->type, 'clicks' => $f->click_count]),
        ]]);
    }

    /**
     * GET /api/analytics/advanced?from=&to=&card= — analitik lanjutan (Pro+): sumber kunjungan, UTM, kota, perangkat,
     * klik per tombol/blok. Hanya membaca ringkasan harian card_daily_dims.
     */
    public function advanced(Request $request): JsonResponse
    {
        [$report, $cards] = $this->advancedReport($request);

        return response()->json(['data' => $report->summary() + [
            'cards' => $cards->map(fn (Card $c) => ['token' => $c->card_token, 'label' => $c->label ?: $c->formattedShortCode()])->values(),
            'retention_days' => PlanFeatures::limit($this->tenant(), 'analytics_days'),
        ]]);
    }

    /** GET /api/analytics/advanced.csv — ringkasan harian per kartu per dimensi (streamed, aman dari formula CSV). */
    public function advancedExport(Request $request): StreamedResponse
    {
        [$report, $cards] = $this->advancedReport($request);
        $labels = $cards->mapWithKeys(fn (Card $c) => [$c->id => $c->label ?: $c->formattedShortCode()])->all();
        Audit::tenant($this->tenant()->id, 'analytics.exported', $this->tenant(), null, ['from' => $report->from->toDateString(), 'to' => $report->to->toDateString()]);
        $name = 'analitik-'.$report->from->format('Ymd').'-'.$report->to->format('Ymd').'.csv';
        $dims = ['channel' => 'Sumber', 'device' => 'Perangkat', 'city' => 'Kota', 'utm_source' => 'utm_source', 'utm_medium' => 'utm_medium', 'utm_campaign' => 'utm_campaign', 'click' => 'Klik'];

        return response()->streamDownload(function () use ($report, $labels, $dims) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Tanggal', 'Kartu', 'Dimensi', 'Nilai', 'Jumlah'], escape: '');
            foreach ($report->rowsForExport($labels) as $row) {
                $row[2] = $dims[$row[2]] ?? $row[2];
                fputcsv($out, array_map([FormResponseController::class, 'cell'], $row), escape: '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** @return array{0: AdvancedReport, 1: Collection} */
    private function advancedReport(Request $request): array
    {
        $this->access()->authorize('analytics.view.*');
        PlanGate::require($this->tenant(), 'advanced_analytics');
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'card' => ['nullable', 'string', 'max:10'],
        ]);
        $tz = 'Asia/Jakarta';
        $retention = min(PlanFeatures::limit($this->tenant(), 'analytics_days') ?? 366, 366);
        $today = CarbonImmutable::now($tz)->startOfDay();
        $earliest = $today->subDays($retention - 1);
        $to = isset($data['to']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $tz) : $today;
        $from = isset($data['from']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $tz) : $to->subDays(29);
        $to = $to->min($today);
        $from = $from->max($earliest)->min($to);

        $all = $this->access()->has('analytics.view.all');
        $cards = Card::query()->when(! $all, fn ($q) => $q->where('holder_user_id', $this->user()->id))
            ->whereIn('status', ['active', 'paused', 'lost'])->orderBy('id')->get(['id', 'card_token', 'label', 'short_code']);
        $ids = ($data['card'] ?? null) ? $cards->where('card_token', $data['card'])->pluck('id')->all() : $cards->pluck('id')->all();

        return [new AdvancedReport($ids, $from, $to), $cards];
    }
}
