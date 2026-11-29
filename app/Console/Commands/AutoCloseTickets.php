<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Support\Tickets\TicketDesk;
use Illuminate\Console\Command;

/** Menutup tiket yang menunggu pengguna (balasan terakhir dari staf) lebih lama dari `tapcard.tickets.autoclose_days`. */
class AutoCloseTickets extends Command
{
    protected $signature = 'tapcard:tickets-autoclose';

    protected $description = 'Tutup otomatis tiket dukungan yang tidak dibalas pengguna';

    public function handle(): int
    {
        $days = (int) config('tapcard.tickets.autoclose_days', 7);
        $closed = 0;

        Ticket::where('status', 'in_progress')->where('updated_at', '<', now()->subDays($days))
            ->with('latestMessage')->each(function (Ticket $t) use (&$closed) {
                if (! $t->latestMessage?->staff_id) {
                    return; // bola ada di tim kami, bukan di pengguna
                }
                TicketDesk::close($t, 'auto', null);
                TicketDesk::notifyUser($t, 'ticket_closed', ['auto' => true]);
                $closed++;
            });

        $this->info("{$closed} tiket ditutup otomatis.");

        return self::SUCCESS;
    }
}
