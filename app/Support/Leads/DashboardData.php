<?php

namespace App\Support\Leads;

use App\Http\Resources\Present;
use App\Models\Card;
use App\Models\Connection;
use App\Models\Event;
use App\Models\LeadStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Angka widget dashboard lead untuk SATU pengguna (cakupan izin lead = visibleTo). Dipakai controller dashboard (periode
 * sampai sekarang) dan job ekspor (rentang tanggal bebas: `$to` eksklusif). Tidak membaca request/auth, semua lewat konstruktor.
 */
final class DashboardData
{
    public const SOURCE_LABELS = [
        'exchange_form' => 'Tukar Kontak', 'scan_tapcard' => 'Scan TapCard', 'scan_external' => 'Scan kartu lain',
        'manual' => 'Input manual', 'import' => 'Impor CSV', 'event_checkin' => 'Check-in event', 'saved_from_profile' => 'Simpan dari profil', 'bio_form' => 'Formulir bio link',
    ];

    /** @param array $ctx hasil Access::context($user) */
    public function __construct(private readonly User $user, private readonly array $ctx) {}

    public function leads(): Builder
    {
        return Connection::query()->whereNull('merged_into_id')->visibleTo($this->user, $this->ctx);
    }

    public function widget(string $id, $from, $prevFrom, string $tz, int $days, $to = null): array
    {
        // `$to` (eksklusif, null = sampai sekarang): ekspor rentang tanggal; dashboard biasa tidak memakainya
        $period = fn () => $this->leads()->where('connections.created_at', '>=', $from)->when($to, fn ($q) => $q->where('connections.created_at', '<', $to));
        $closed = fn () => $this->leads()->where('closed_at', '>=', $from)->when($to, fn ($q) => $q->where('closed_at', '<', $to));
        $bars = fn (Builder $q, string $label) => $q->selectRaw("$label as label, count(*) as value")
            ->groupByRaw('1')->orderByDesc('value')->limit(8)->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'key' => (string) $r->label, 'value' => (int) $r->value])->values()->all();

        return match ($id) {
            'kpi_total' => ['value' => $this->leads()->whereNull('closed_at')->count(), 'hint' => $this->leads()->count().' total termasuk selesai'],
            'kpi_new' => (function () use ($period, $from, $prevFrom) {
                $now = $period()->count();
                $prev = $this->leads()->whereBetween('connections.created_at', [$prevFrom, $from])->count();

                return ['value' => $now, 'previous' => $prev, 'delta' => $prev ? (int) round(($now - $prev) / $prev * 100) : null];
            })(),
            'kpi_won_rate' => (function () use ($closed) {
                $r = $closed()
                    ->selectRaw("count(*) filter (where outcome = 'won') as won, count(*) filter (where outcome = 'lost') as lost")->first();
                $closed = $r->won + $r->lost;

                return ['value' => $closed ? (int) round($r->won / $closed * 100) : null, 'won' => (int) $r->won, 'lost' => (int) $r->lost];
            })(),
            'kpi_followup' => [
                'overdue' => $this->leads()->whereNull('closed_at')->where('next_followup_at', '<', now())->count(),
                'today' => $this->leads()->whereNull('closed_at')->whereBetween('next_followup_at', [now(), now($tz)->endOfDay()->utc()])->count(),
            ],
            'kpi_value' => [
                'value' => (int) $this->leads()->whereNull('closed_at')->sum('value_amount'),
                'won' => (int) $closed()->where('outcome', 'won')->sum('value_amount'),
            ],
            'new_by_day' => (function () use ($period, $tz, $days, $to) {
                $rows = $period()->selectRaw('(connections.created_at at time zone ?)::date as d, count(*) as n', [$tz])
                    ->groupBy('d')->pluck('n', 'd');
                $out = [];
                for ($i = $days - 1; $i >= 0; $i--) {
                    $d = ($to ? $to->copy()->setTimezone($tz)->subDay() : now($tz))->subDays($i)->toDateString();
                    $out[] = ['date' => $d, 'value' => (int) ($rows[$d] ?? 0)];
                }

                return ['series' => $out];
            })(),
            'by_stage' => (function () {
                $counts = $this->leads()->whereNull('closed_at')->selectRaw('stage_id, count(*) as n')->groupBy('stage_id')->pluck('n', 'stage_id');

                return ['bars' => LeadStage::orderBy('sort')->where('kind', 'open')->get()
                    ->map(fn ($s) => ['label' => $s->name, 'key' => $s->public_id, 'value' => (int) ($counts[$s->id] ?? 0)])->values()->all()];
            })(),
            'by_source' => ['bars' => collect($bars($period(), 'source'))
                ->map(fn ($b) => ['label' => self::SOURCE_LABELS[$b['label']] ?? $b['label'], 'key' => $b['key'], 'value' => $b['value']])->all()],
            // kartu yang menghasilkan lead (kartu yang di-tap/di-scan saat lead masuk), dengan nama pemegangnya
            'by_card' => (function () use ($period) {
                $counts = $period()->whereNotNull('connections.card_id')->selectRaw('connections.card_id as cid, count(*) as n')
                    ->groupBy('connections.card_id')->orderByDesc('n')->limit(8)->pluck('n', 'cid');
                $cards = Card::withoutGlobalScopes()->with('holder:id,name')->whereIn('id', $counts->keys())->get()->keyBy('id');

                return ['bars' => $counts->map(function ($n, $id) use ($cards) {
                    $c = $cards[$id] ?? null;
                    $name = $c ? ($c->label ?: 'Kartu '.$c->formattedShortCode()) : '—';

                    return ['label' => $c?->holder ? "$name · {$c->holder->name}" : $name, 'key' => $c?->card_token, 'value' => (int) $n];
                })->values()->all()];
            })(),
            'by_event' => (function () use ($period) {
                // tanpa join: kolom `team_id` events akan bentrok dengan filter cakupan lead tim
                $counts = $period()->whereNotNull('event_id')->selectRaw('event_id, count(*) as n')->groupBy('event_id')
                    ->orderByDesc('n')->limit(8)->pluck('n', 'event_id');
                $events = Event::whereIn('id', $counts->keys())->get(['id', 'public_id', 'name'])->keyBy('id');

                return ['bars' => $counts->map(fn ($n, $id) => ['label' => $events[$id]->name ?? '—', 'key' => $events[$id]->public_id ?? null, 'value' => (int) $n])->values()->all()];
            })(),
            'lost_reasons' => ['bars' => $bars($closed()->where('outcome', 'lost')->whereNotNull('lost_reason'), 'lost_reason')],
            'top_tags' => ['bars' => DB::query()->fromSub($period()->selectRaw('unnest(tags) as tag'), 't')
                ->selectRaw('tag as label, count(*) as value')->groupBy('tag')->orderByDesc('value')->limit(8)->get()
                ->map(fn ($r) => ['label' => $r->label, 'key' => $r->label, 'value' => (int) $r->value])->all()],
            'overdue_list' => (function () {
                $q = $this->leads()->whereNull('closed_at')->where('next_followup_at', '<', now());

                return ['rows' => (clone $q)->with(['stage', 'assignee'])->orderBy('next_followup_at')->limit(5)->get()->map(fn ($c) => Present::connection($c))->all(), 'total' => $q->count()];
            })(),
            'recent_list' => ['rows' => $this->leads()->with(['stage', 'assignee'])->latest('connections.created_at')->limit(5)->get()
                ->map(fn ($c) => Present::connection($c))->all(), 'total' => $this->leads()->count()],
            // lead terbuka yang tidak disentuh 7 hari (atau tak pernah): kandidat follow-up berikutnya
            'stale_list' => (function () {
                $q = $this->leads()->whereNull('closed_at')
                    ->whereRaw('coalesce(connections.last_activity_at, connections.created_at) < ?', [now()->subDays(7)]);

                return ['rows' => (clone $q)->with(['stage', 'assignee'])->orderByRaw('coalesce(connections.last_activity_at, connections.created_at)')->limit(5)->get()
                    ->map(fn ($c) => Present::connection($c) + ['idle_days' => (int) abs(now()->diffInDays($c->last_activity_at ?? $c->created_at))])->all(), 'total' => $q->count()];
            })(),
            // rata-rata waktu dari lead masuk sampai aktivitas pertama (menit) + porsi lead baru yang sudah dihubungi
            'kpi_response' => (function () use ($period) {
                $r = $period()->selectRaw(
                    'count(*) as total, count(first_activity_at) as contacted, avg(extract(epoch from (first_activity_at - connections.created_at)) / 60) filter (where first_activity_at >= connections.created_at) as avg_min'
                )->first();

                return ['minutes' => $r->avg_min === null ? null : (int) round($r->avg_min), 'contacted' => (int) $r->contacted, 'total' => (int) $r->total,
                    'rate' => $r->total ? (int) round($r->contacted / $r->total * 100) : null];
            })(),
            'by_assignee' => (function () {
                $counts = $this->leads()->whereNull('closed_at')->selectRaw('connections.assignee_user_id as uid, count(*) as n')
                    ->groupBy('connections.assignee_user_id')->orderByDesc('n')->limit(8)->pluck('n', 'uid');
                $names = User::whereIn('id', $counts->keys()->filter())->pluck('name', 'id');

                return ['bars' => $counts->map(fn ($n, $uid) => ['label' => $uid ? ($names[$uid] ?? '—') : 'Belum ditugaskan', 'key' => null, 'value' => (int) $n])->values()->all()];
            })(),
        };
    }
}
