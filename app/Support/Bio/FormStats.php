<?php

namespace App\Support\Bio;

use App\Models\FormSubmission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan jawaban formulir bio yang sudah dihitung (form_response_daily & form_response_stats). record() dipanggil
 * di transaksi yang sama dengan penyimpanan jawaban (upsert +1, tanpa membaca baris jawaban lain); summary() hanya
 * membaca tabel ringkasan. rebuild() menghitung ulang satu formulir dari nol (migrasi / perintah perbaikan, antrean low).
 */
final class FormStats
{
    /**
     * @param  list<array{id:string, type:string, label:string}>  $fields  pertanyaan formulir saat dikirim
     * @param  array<string, string|list<string>>  $answers  jawaban berkunci ID pertanyaan
     */
    public static function record(int $tenantId, string $formKey, Carbon $at, array $fields, array $answers): void
    {
        DB::statement('INSERT INTO form_response_daily (tenant_id, form_key, day, responses) VALUES (?, ?, ?, 1)
            ON CONFLICT (form_key, day) DO UPDATE SET responses = form_response_daily.responses + 1',
            [$tenantId, $formKey, $at->copy()->timezone(BioBlocks::TIMEZONE)->toDateString()]);
        $rows = [];
        foreach ($fields as $f) {
            if (! array_key_exists($f['id'], $answers)) {
                continue;
            }
            $rows[] = [$f['id'], '', $f['label']];
            if (in_array($f['type'], ['select', 'multi'], true)) {
                foreach ((array) $answers[$f['id']] as $v) {
                    $rows[] = [$f['id'], mb_substr((string) $v, 0, 60), $f['label']];
                }
            }
        }
        self::bump($tenantId, $formKey, $rows);
    }

    /** @param  list<array{0:string,1:string,2:string}>  $rows  [field_id, value, label] masing-masing +$n */
    private static function bump(int $tenantId, string $formKey, array $rows, int $n = 1): void
    {
        foreach (array_chunk($rows, 200) as $chunk) {
            $values = implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?)'));
            $bind = [];
            foreach ($chunk as [$field, $value, $label]) {
                array_push($bind, $tenantId, $formKey, $field, $value, mb_substr($label, 0, 80), $n);
            }
            DB::statement("INSERT INTO form_response_stats (tenant_id, form_key, field_id, value, label, responses) VALUES $values
                ON CONFLICT (form_key, field_id, value) DO UPDATE SET responses = form_response_stats.responses + EXCLUDED.responses, label = EXCLUDED.label", $bind);
        }
    }

    /** Hitung ulang satu formulir dari baris jawaban (berat — hanya untuk migrasi/perbaikan). */
    public static function rebuild(string $formKey): void
    {
        DB::transaction(function () use ($formKey) {
            DB::table('form_response_daily')->where('form_key', $formKey)->delete();
            DB::table('form_response_stats')->where('form_key', $formKey)->delete();
            DB::statement("INSERT INTO form_response_daily (tenant_id, form_key, day, responses)
                SELECT tenant_id, form_key, (created_at AT TIME ZONE 'Asia/Jakarta')::date, count(*) FROM form_submissions
                WHERE form_key = ? GROUP BY tenant_id, form_key, 3", [$formKey]);
            $counts = [];
            $tenantId = null;
            $data = DB::table('bio_blocks')->where('public_id', $formKey)->value('data');
            $current = collect(json_decode((string) $data, true)['fields'] ?? [])->keyBy('id');
            FormSubmission::withoutGlobalScopes()->where('form_key', $formKey)->select(['id', 'tenant_id', 'answers', 'answers_by_id'])
                ->chunkById(500, function ($rows) use (&$counts, &$tenantId, $current) {
                    foreach ($rows as $s) {
                        $tenantId ??= $s->tenant_id;
                        $meta = collect($s->answers)->filter(fn ($a) => isset($a['id']))->keyBy('id');
                        foreach ((array) $s->answers_by_id as $fid => $v) {
                            $label = $current[$fid]['label'] ?? $meta[$fid]['label'] ?? '';
                            $type = $meta[$fid]['type'] ?? $current[$fid]['type'] ?? (is_array($v) ? 'multi' : 'text');
                            $keys = [''];
                            if (in_array($type, ['select', 'multi'], true)) {
                                array_push($keys, ...array_map(fn ($x) => mb_substr((string) $x, 0, 60), (array) $v));
                            }
                            foreach ($keys as $k) {
                                $c = &$counts["$fid\x1f$k"];
                                $c = [$fid, $k, $label ?: ($c[2] ?? ''), ($c[3] ?? 0) + 1];
                                unset($c);
                            }
                        }
                    }
                });
            if ($tenantId !== null) {
                foreach (array_chunk(array_values($counts), 200) as $chunk) {
                    DB::table('form_response_stats')->insert(array_map(fn ($c) => [
                        'tenant_id' => $tenantId, 'form_key' => $formKey, 'field_id' => $c[0], 'value' => $c[1], 'label' => mb_substr($c[2], 0, 80), 'responses' => $c[3],
                    ], $chunk));
                }
            }
        });
    }

    /**
     * Ringkasan untuk header halaman Jawaban: total, 7 & 30 hari terakhir, per hari (30 hari), dan jumlah per pertanyaan/pilihan.
     *
     * @return array{total:int, last7:int, last30:int, days: list<array{day:string, count:int}>, fields: array<string, array{label:string, answered:int, options: array<string,int>}>}
     */
    public static function summary(string $formKey): array
    {
        $today = now(BioBlocks::TIMEZONE)->startOfDay();
        $daily = DB::table('form_response_daily')->where('form_key', $formKey);
        $recent = (clone $daily)->where('day', '>', $today->copy()->subDays(30)->toDateString())->orderBy('day')->pluck('responses', 'day');
        $fields = [];
        foreach (DB::table('form_response_stats')->where('form_key', $formKey)->orderByDesc('responses')->get() as $r) {
            $fields[$r->field_id] ??= ['label' => $r->label, 'answered' => 0, 'options' => []];
            $r->value === '' ? $fields[$r->field_id]['answered'] = (int) $r->responses : $fields[$r->field_id]['options'][$r->value] = (int) $r->responses;
        }
        $since7 = $today->copy()->subDays(6)->toDateString();

        return [
            'total' => (int) (clone $daily)->sum('responses'),
            'last7' => (int) $recent->filter(fn ($n, $day) => $day >= $since7)->sum(),
            'last30' => (int) $recent->sum(),
            'days' => $recent->map(fn ($n, $day) => ['day' => (string) $day, 'count' => (int) $n])->values()->all(),
            'fields' => $fields,
        ];
    }

    /**
     * Kolom baru untuk jawaban lama (sebelum ada answers_by_id): nama & kontak dari label bawaan, jawaban dicocokkan ke ID
     * pertanyaan saat ini lewat label. Jawaban yang labelnya sudah tidak ada tetap tersimpan di `answers`.
     */
    public static function legacyColumns(array $answers, array $fields): array
    {
        $byLabel = collect($fields)->keyBy('label');
        $out = ['answers_by_id' => [], 'respondent_name' => null, 'respondent_contact' => null];
        foreach ($answers as $i => $a) {
            $label = $a['label'] ?? '';
            match (true) {
                $label === 'Nama' && $i === 0 => $out['respondent_name'] = mb_substr((string) $a['value'], 0, 120),
                in_array($label, ['WhatsApp', 'Email'], true) && in_array($a['type'] ?? '', ['phone', 'email'], true) => $out['respondent_contact'] ??= mb_substr((string) $a['value'], 0, 190),
                isset($byLabel[$label]) => $out['answers_by_id'][$byLabel[$label]['id']] = $a['value'],
                default => null,
            };
        }
        $out['answers_by_id'] = json_encode((object) $out['answers_by_id']);

        return $out;
    }
}
