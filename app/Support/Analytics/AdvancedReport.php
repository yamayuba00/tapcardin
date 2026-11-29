<?php

namespace App\Support\Analytics;

use App\Models\BioBlock;
use App\Models\CardDailyDim;
use App\Models\ProfileField;
use App\Support\Contacts\ContactTypes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Laporan analitik lanjutan dari `card_daily_dims` saja (tanpa memindai taps/bio_clicks mentah). Dipakai API JSON
 * dan ekspor CSV. Semua query lewat model ber-TenantScope, dibatasi ke kartu yang boleh dilihat pengguna.
 */
final class AdvancedReport
{
    public const SOCIAL = ['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn',
        'x' => 'X', 'threads' => 'Threads', 'github' => 'GitHub', 'telegram' => 'Telegram', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'website' => 'Situs web'];

    /** @param  list<int>  $cardIds */
    public function __construct(public readonly array $cardIds, public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    private function rows()
    {
        return CardDailyDim::query()->whereIn('card_id', $this->cardIds ?: [0])
            ->whereBetween('date', [$this->from->toDateString(), $this->to->toDateString()]);
    }

    public function summary(): array
    {
        $byDim = $this->rows()->selectRaw('dim, key, sum(n) as n')->groupBy('dim', 'key')->get()->groupBy('dim')
            ->map(fn (Collection $g) => $g->sortByDesc('n')->mapWithKeys(fn ($r) => [$r->key => (int) $r->n]));
        $daily = $this->rows()->whereIn('dim', ['channel', 'click'])->selectRaw('date::text as d, dim, sum(n) as n')->groupBy('d', 'dim')->get();
        $series = [];
        for ($d = $this->from; $d->lte($this->to); $d = $d->addDay()) {
            $k = $d->toDateString();
            $series[] = ['date' => $k, 'value' => (int) $daily->where('d', $k)->where('dim', 'channel')->sum('n'), 'clicks' => (int) $daily->where('d', $k)->where('dim', 'click')->sum('n')];
        }
        $top = fn (string $dim, int $limit = 10) => ($byDim[$dim] ?? collect())->take($limit)->all();
        $clicks = ($byDim['click'] ?? collect());
        $labels = $this->labels($clicks->keys()->all());

        return [
            'from' => $this->from->toDateString(), 'to' => $this->to->toDateString(),
            'totals' => ['visits' => (int) ($byDim['channel'] ?? collect())->sum(), 'clicks' => (int) $clicks->sum()],
            'series' => $series,
            'channels' => $top('channel'), 'devices' => $top('device'), 'cities' => $top('city'),
            'utm_source' => $top('utm_source'), 'utm_medium' => $top('utm_medium'), 'utm_campaign' => $top('utm_campaign'),
            'clicks' => $clicks->take(20)->map(fn ($n, $k) => ['target' => $k, 'n' => $n] + ($labels[$k] ?? ['label' => 'Blok dihapus', 'type' => null]))->values()->all(),
        ];
    }

    /** Baris CSV: tanggal, kartu, dimensi, kunci, jumlah. @return \Generator<array> */
    public function rowsForExport(array $cardLabels): \Generator
    {
        $labels = null;
        foreach ($this->rows()->orderBy('date')->orderBy('card_id')->orderBy('dim')->orderBy('key')->cursor() as $r) {
            if ($r->dim === 'click') {
                $labels ??= $this->labels($this->rows()->where('dim', 'click')->distinct()->pluck('key')->all());
            }
            yield [$r->date->toDateString(), $cardLabels[$r->card_id] ?? '', $r->dim, $r->dim === 'click' ? (($labels[$r->key]['label'] ?? 'Blok dihapus').' ('.$r->key.')') : $r->key, $r->n];
        }
    }

    /**
     * Nama yang mudah dibaca untuk setiap target klik dari blok/kontak saat ini.
     *
     * @param  list<string>  $targets
     * @return array<string, array{label:string, type:?string}>
     */
    public function labels(array $targets): array
    {
        $blockIds = [];
        $fieldIds = [];
        foreach ($targets as $t) {
            str_starts_with($t, 'f:') ? $fieldIds[] = substr($t, 2) : $blockIds[] = explode(':', $t)[0];
        }
        $blocks = $blockIds ? BioBlock::whereIn('public_id', array_unique($blockIds))->get(['public_id', 'type', 'data'])->keyBy('public_id') : collect();
        $fields = $fieldIds ? ProfileField::whereIn('public_id', array_unique($fieldIds))->get(['public_id', 'type', 'label'])->keyBy('public_id') : collect();
        $out = [];
        foreach ($targets as $t) {
            if (str_starts_with($t, 'f:')) {
                $f = $fields[substr($t, 2)] ?? null;
                $out[$t] = $f ? ['label' => $f->label ?: (ContactTypes::get($f->type)['label'] ?? $f->type), 'type' => 'contact'] : ['label' => 'Kontak dihapus', 'type' => 'contact'];

                continue;
            }
            [$id, $i] = array_pad(explode(':', $t, 2), 2, null);
            $b = $blocks[$id] ?? null;
            if (! $b) {
                continue;
            }
            $d = $b->data ?? [];
            $item = $i === null ? null : ($d['items'][(int) $i] ?? null);
            $label = match ($b->type) {
                'button' => $d['label'] ?? 'Tombol',
                'image' => ($d['alt'] ?? '') ?: 'Gambar',
                'map' => ($d['label'] ?? '') ?: 'Peta',
                'grid' => $item['label'] ?? 'Petak',
                'social' => self::SOCIAL[$item['network'] ?? ''] ?? 'Media sosial',
                'product' => $item['name'] ?? 'Produk',
                default => $b->type,
            };
            $out[$t] = ['label' => (string) $label, 'type' => $b->type];
        }

        return $out;
    }
}
