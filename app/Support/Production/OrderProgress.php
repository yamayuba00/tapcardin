<?php

namespace App\Support\Production;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Card;
use App\Models\Order;
use App\Models\OrderItem;

/**
 * Status pembuatan pesanan untuk pemesan: tahap besar pesanan, posisi antrian, dan tahap tiap item
 * (kartu mengikuti status batch + hitungan kartu ter-encode/QC; lanyard diproduksi vendor).
 */
final class OrderProgress
{
    private const CARD_STEPS = ['queued' => 'Antre produksi', 'printing' => 'Cetak', 'encoding' => 'Encode NFC', 'qc' => 'Cek mutu (QC)', 'ready' => 'Siap kirim'];

    private const LANYARD_STEPS = ['queued' => 'Antre produksi', 'vendor' => 'Diproduksi vendor', 'ready' => 'Siap kirim'];

    private const STAGES = [
        'pending_payment' => 'Menunggu pembayaran', 'review' => 'Ditinjau tim', 'queued' => 'Antre produksi',
        'in_production' => 'Sedang diproduksi', 'shipped' => 'Dalam pengiriman', 'delivered' => 'Selesai diterima', 'cancelled' => 'Dibatalkan',
    ];

    /** @return array{stage:string,stage_label:string,queue:?array,items:list<array>} */
    public static function for(Order $o): array
    {
        $o->loadMissing(['items.cardProduct', 'items.lanyardHardware']);
        $ids = $o->items->pluck('id');
        $batches = Batch::withoutGlobalScopes()->whereIn('order_item_id', $ids)->get()->keyBy('order_item_id');
        $cards = Card::withoutGlobalScopes()->whereIn('order_item_id', $ids)->groupBy('order_item_id')
            ->selectRaw('order_item_id, count(*) as total, count(encoded_at) as encoded, count(qc_passed_at) as qc, count(shipped_at) as shipped, count(activated_at) as activated')
            ->get()->keyBy('order_item_id');

        $stage = match (true) {
            $o->status === 'paid' && $o->review_status === 'pending' => 'review',
            default => $o->status === 'paid' ? 'queued' : $o->status,
        };

        return [
            'stage' => $stage,
            'stage_label' => self::STAGES[$stage] ?? $stage,
            'queue' => $o->status === 'paid' ? self::queue($o) : null,
            'items' => $o->items->map(fn (OrderItem $i) => self::item($o, $i, $batches[$i->id] ?? null, $cards[$i->id] ?? null))->values()->all(),
        ];
    }

    /** Posisi antrian: pesanan lunas lebih awal yang belum dikirim (dihitung hanya selama menunggu produksi). */
    private static function queue(Order $o): array
    {
        $ahead = Order::withoutGlobalScopes()->whereIn('status', ['paid', 'in_production'])->whereKeyNot($o->id)
            ->where('paid_at', '<', $o->paid_at ?? now())->count();

        return ['ahead' => $ahead, 'position' => $ahead + 1];
    }

    private static function item(Order $o, OrderItem $i, ?Batch $b, ?object $c): array
    {
        $steps = $i->kind === 'lanyard' ? self::LANYARD_STEPS : self::CARD_STEPS;
        $keys = array_keys($steps);
        $current = match (true) {
            in_array($o->status, ['shipped', 'delivered'], true) => count($keys), // semua selesai
            in_array($o->status, ['pending_payment', 'cancelled'], true) => -1,
            $i->kind === 'lanyard' => $o->status === 'in_production' ? 1 : 0,
            default => match ($b?->status) {
                BatchStatus::SentToPrint => 1,
                BatchStatus::Printed, BatchStatus::Encoding => 2,
                BatchStatus::Qc => 3,
                BatchStatus::Completed => 4,
                default => 0, // belum ada batch / token baru dibuat
            },
        };
        $snap = (array) $i->design_snapshot;

        return [
            'id' => $i->public_id,
            'kind' => $i->kind,
            'label' => $i->label,
            'quantity' => $i->quantity,
            'unit_price' => $i->unit_price,
            'total' => $i->total,
            'spec' => $i->kind === 'lanyard'
                ? array_values(array_filter([isset($snap['width_mm']) ? $snap['width_mm'].' mm' : null, $i->print_sides ? $i->print_sides.' sisi' : null, $i->lanyardHardware?->name]))
                : array_values(array_filter([$i->cardProduct?->name, ($snap['orientation'] ?? null) === 'portrait' ? 'Potret' : 'Lanskap', ! empty($snap['lanyard']) ? 'Lubang lanyard' : null])),
            'stage_label' => $current < 0 ? 'Menunggu pembayaran' : ($current >= count($keys) ? 'Selesai diproduksi' : $steps[$keys[$current]]),
            'steps' => collect($keys)->map(fn ($k, $n) => [
                'key' => $k, 'label' => $steps[$k], 'state' => $current > $n ? 'done' : ($current === $n ? 'current' : 'todo'),
            ])->values()->all(),
            'batch' => $b ? ['code' => $b->code, 'status_label' => $b->status->label()] : null,
            'cards' => $c ? [
                'total' => (int) $c->total, 'encoded' => (int) $c->encoded, 'qc_passed' => (int) $c->qc, 'shipped' => (int) $c->shipped, 'activated' => (int) $c->activated,
            ] : null,
            'vendor' => $i->kind === 'lanyard',
        ];
    }
}
