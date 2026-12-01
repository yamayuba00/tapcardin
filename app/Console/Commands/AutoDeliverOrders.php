<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Console\Command;

/** Pesanan yang sudah dikirim lebih dari `tapcard.orders.auto_deliver_days` hari tanpa konfirmasi pemesan ditandai diterima. */
class AutoDeliverOrders extends Command
{
    protected $signature = 'tapcard:orders-autodeliver';

    protected $description = 'Tandai diterima otomatis pesanan yang lama berstatus dikirim';

    public function handle(): int
    {
        $days = (int) config('tapcard.orders.auto_deliver_days', 10);
        $n = 0;

        Order::withoutGlobalScopes()->where('status', 'shipped')->where('shipped_at', '<', now()->subDays($days))->orderBy('id')
            ->each(function (Order $o) use (&$n) {
                $o->update(['status' => 'delivered', 'delivered_at' => now()]);
                if ($o->user_id) {
                    Notify::user($o->user_id, $o->tenant_id, 'order_status', [
                        'id' => $o->public_id, 'number' => $o->number, 'status' => 'delivered', 'label' => $o->label(), 'tracking' => $o->tracking_number,
                    ]);
                }
                Audit::tenant($o->tenant_id, 'order.delivered', $o, null, ['by' => 'auto']);
                $n++;
            });

        $this->info("{$n} pesanan ditandai diterima otomatis.");

        return self::SUCCESS;
    }
}
