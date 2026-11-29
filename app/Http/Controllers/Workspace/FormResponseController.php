<?php

namespace App\Http\Controllers\Workspace;

use App\Exceptions\ApiError;
use App\Models\BioBlock;
use App\Models\BioPage;
use App\Models\Card;
use App\Models\FormSubmission;
use App\Models\Profile;
use App\Support\Audit;
use App\Support\Bio\BioBlocks;
use App\Support\Bio\BioPlan;
use App\Support\Bio\FormStats;
use App\Support\Http\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Jawaban formulir bio link per formulir (blok `form`). Kolom tabel dibangkitkan dari pertanyaan formulir saat ini
 * (berkunci ID), ditambah pertanyaan yang sudah dihapus tetapi masih punya jawaban (dari ringkasan, bukan memindai
 * jawaban). Cari, filter pilihan & rentang tanggal, urut, halaman, dan ekspor CSV semuanya di server; filter JSONB
 * memakai parameter terikat dan hanya ID pertanyaan/pilihan dari daftar putih formulir.
 *
 * Akses: pemilik profil kartu, atau yang boleh melihat semua koneksi (leads.view.all) / mengedit semua profil.
 */
class FormResponseController extends WorkspaceController
{
    /** GET /api/cards/{token}/forms — formulir di semua bio link kartu ini + jumlah jawaban (dari ringkasan). */
    public function forms(string $token): JsonResponse
    {
        $card = Card::where('card_token', $token)->firstOrFail();
        abort_unless($card->profile_id, 404);
        $this->allowed(Profile::findOrFail($card->profile_id));
        $pages = BioPage::where('profile_id', $card->profile_id)->with(['blocks' => fn ($q) => $q->where('type', 'form')])->orderBy('id')->get();
        $keys = $pages->flatMap(fn ($p) => $p->blocks->pluck('public_id'))->all();
        $totals = DB::table('form_response_daily')->whereIn('form_key', $keys)->groupBy('form_key')
            ->selectRaw('form_key, sum(responses) as total, max(day) as last_day')->get()->keyBy('form_key');

        return response()->json(['data' => $pages->flatMap(fn (BioPage $p) => $p->blocks->map(fn (BioBlock $b) => [
            'id' => $b->public_id,
            'title' => $b->data['title'] ?? $b->data['label'] ?? 'Formulir',
            'page' => ['id' => $p->public_id, 'name' => $p->name, 'is_active' => $p->is_active],
            'questions' => count($b->data['fields'] ?? []),
            'total' => (int) ($totals[$b->public_id]->total ?? 0),
            'last_day' => $totals[$b->public_id]->last_day ?? null,
        ]))->values()]);
    }

    /** GET /api/forms/{form} — info formulir, kolom, filter yang tersedia, dan ringkasan. */
    public function show(string $form): JsonResponse
    {
        [$block, $card, $profile] = $this->form($form);

        return response()->json(['data' => [
            'id' => $block->public_id,
            'title' => $block->data['title'] ?? $block->data['label'],
            'page' => $block->page?->name,
            'card' => $card ? ['token' => $card->card_token, 'label' => $card->label ?: 'Kartu '.$card->formattedShortCode()] : null,
            'columns' => $this->columns($block),
            'can_export' => $this->access()->has('leads.export.*') && BioPlan::rules($profile)['form_export'],
            'upgrade' => BioPlan::label($rules = BioPlan::rules($profile), 'form_export'),
            'unlock' => $rules['unlock']['form_export'],
            'summary' => FormStats::summary($block->public_id),
        ]]);
    }

    /** GET /api/forms/{form}/responses — tabel jawaban (server-side). */
    public function index(Request $request, string $form): JsonResponse
    {
        [$block] = $this->form($form);
        $q = $this->query($request, $block)->with('connection:id,public_id');

        return Table::json(Table::paginate($q, $request, $this->sorts($block), '-created_at'), fn (FormSubmission $s) => [
            'id' => $s->public_id,
            'name' => $s->respondent_name,
            'contact' => $s->respondent_contact,
            'answers' => (object) ($s->answers_by_id ?? []),
            'connection_id' => $s->connection?->public_id,
            'created_at' => $s->created_at?->toIso8601String(),
        ], $request);
    }

    /** GET /api/forms/{form}/responses.csv — ekspor sesuai filter yang sama, di-stream per 500 baris. */
    public function export(Request $request, string $form): StreamedResponse
    {
        [$block, , $profile] = $this->form($form);
        $this->access()->authorize('leads.export.*');
        if (! ($rules = BioPlan::rules($profile))['form_export']) {
            throw new ApiError('plan_feature', 'Ekspor CSV jawaban tersedia di paket '.BioPlan::label($rules, 'form_export').'.', 403);
        }
        $columns = $this->columns($block);
        $q = $this->query($request, $block);
        [$key, $dir] = Table::sort($request, $this->sorts($block), '-created_at');
        $sort = $this->sorts($block)[$key];
        is_string($sort) ? $q->orderByRaw("$sort $dir nulls last") : $sort($q, $dir);
        Audit::tenant($this->tenant()->id, 'bio_form.exported', $this->tenant(), null, ['form' => $block->public_id]);
        $name = 'jawaban-'.Str::slug($block->data['title'] ?? 'formulir').'-'.now('Asia/Jakarta')->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($q, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            fputcsv($out, array_map([self::class, 'cell'], ['Waktu', 'Nama', 'Kontak', ...array_column($columns, 'label')]), escape: '');
            $q->lazyById(500, 'form_submissions.id')->each(function (FormSubmission $s) use ($out, $columns) {
                $a = $s->answers_by_id ?? [];
                fputcsv($out, array_map([self::class, 'cell'], [
                    $s->created_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'), $s->respondent_name, $s->respondent_contact,
                    ...array_map(fn ($c) => is_array($a[$c['id']] ?? null) ? implode(', ', $a[$c['id']]) : ($a[$c['id']] ?? ''), $columns),
                ]), escape: '');
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** Cegah formula CSV: sel yang diawali = + - @ tab atau CR diberi awalan petik satu. */
    public static function cell(mixed $v): string
    {
        $v = (string) ($v ?? '');

        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }

    /** Pertanyaan saat ini + pertanyaan terhapus yang masih punya jawaban (dari ringkasan). */
    private function columns(BioBlock $block): array
    {
        $fields = $block->data['fields'] ?? [];
        $current = array_map(fn ($f) => [
            'id' => $f['id'], 'label' => $f['label'], 'type' => $f['type'], 'options' => $f['options'] ?? null, 'removed' => false,
        ], $fields);
        $ids = array_column($fields, 'id');
        $removed = DB::table('form_response_stats')->where('form_key', $block->public_id)->where('value', '')->where('responses', '>', 0)
            ->whereNotIn('field_id', $ids ?: [''])->orderBy('field_id')->get(['field_id', 'label'])
            ->map(fn ($r) => ['id' => $r->field_id, 'label' => ($r->label ?: 'Pertanyaan').' (pertanyaan dihapus)', 'type' => 'text', 'options' => null, 'removed' => true])->all();

        return [...$current, ...$removed];
    }

    /** Urutan: waktu, nama, kontak, atau jawaban satu pertanyaan saat ini (`f_{id}`). */
    private function sorts(BioBlock $block): array
    {
        $sorts = ['created_at' => 'form_submissions.created_at', 'name' => 'form_submissions.respondent_name', 'contact' => 'form_submissions.respondent_contact'];
        foreach ($block->data['fields'] ?? [] as $f) {
            $id = $f['id'];
            $sorts["f_$id"] = $f['type'] === 'number'
                ? fn (Builder $q, string $dir) => $q->orderByRaw("NULLIF(replace(answers_by_id->>?, ',', '.'), '')::numeric $dir nulls last", [$id])
                : fn (Builder $q, string $dir) => $q->orderByRaw("answers_by_id->>? $dir nulls last", [$id]);
        }

        return $sorts;
    }

    private function query(Request $request, BioBlock $block): Builder
    {
        $q = FormSubmission::query()->where('form_key', $block->public_id);
        if (($s = trim((string) $request->query('q'))) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_substr($s, 0, 100)).'%';
            $q->where(fn ($w) => $w->where('respondent_name', 'ilike', $like)->orWhere('respondent_contact', 'ilike', $like)
                ->orWhereRaw('answers_by_id::text ilike ?', [$like]));
        }
        // filter pilihan: ?opt[idPertanyaan]=Pilihan — hanya pertanyaan pilihan & nilai yang memang ada di formulir
        $fields = collect($block->data['fields'] ?? [])->keyBy('id');
        foreach ((array) $request->query('opt', []) as $id => $value) {
            $f = $fields[$id] ?? null;
            if (! $f || ! in_array($f['type'], ['select', 'multi'], true) || ! is_string($value) || ! in_array($value, $f['options'] ?? [], true)) {
                continue;
            }
            $q->whereRaw('answers_by_id @> ?::jsonb', [json_encode([(string) $id => $f['type'] === 'multi' ? [$value] : $value])]);
        }
        $day = fn (string $k) => is_string($v = $request->query($k)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::createFromFormat('!Y-m-d', $v, BioBlocks::TIMEZONE) : null;
        if ($from = $day('from')) {
            $q->where('form_submissions.created_at', '>=', $from->utc());
        }
        if ($to = $day('to')) {
            $q->where('form_submissions.created_at', '<', $to->addDay()->utc());
        }

        return $q;
    }

    /** @return array{0: BioBlock, 1: ?Card, 2: Profile} */
    private function form(string $id): array
    {
        abort_unless(preg_match('/^[0-9A-Z]{26}$/', $id), 404);
        $block = BioBlock::where('public_id', $id)->where('type', 'form')->with('page')->firstOrFail();
        $profile = Profile::findOrFail($block->page->profile_id);
        $this->allowed($profile);

        return [$block, Card::where('profile_id', $profile->id)->orderByDesc('id')->first(), $profile];
    }

    private function allowed(Profile $profile): void
    {
        $a = $this->access();
        abort_unless($profile->user_id === $this->user()->id || $a->has('leads.view.all') || $a->has('profiles.edit.all'), 404);
    }
}
