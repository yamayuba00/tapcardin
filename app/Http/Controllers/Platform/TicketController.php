<?php

namespace App\Http\Controllers\Platform;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Http\Table;
use App\Support\Notify;
use App\Support\TicketPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tiket dukungan dari sisi staf (panel): antrean, balas, ubah status & prioritas. Izin `tickets.manage`. */
class TicketController extends PlatformController
{
    public function index(Request $request): JsonResponse
    {
        $this->can('tickets.manage');

        $q = Ticket::query()
            ->with(['user', 'latestMessage'])
            ->withCount('messages')
            ->when($request->query('status'), fn ($w, $s) => $w->where('status', $s))
            ->when($request->query('priority'), fn ($w, $p) => $w->where('priority', $p))
            ->when($request->query('category'), fn ($w, $c) => $w->where('category', $c));

        $sorts = ['created_at' => 'created_at', 'updated_at' => 'updated_at', 'subject' => 'subject', 'priority' => 'priority'];

        return Table::json(
            Table::paginate($q, $request, $sorts, '-updated_at', ['subject'], 20),
            fn (Ticket $t) => TicketPresenter::summary($t),
            $request
        );
    }

    public function counts(): JsonResponse
    {
        $this->can('tickets.manage');

        return $this->ok([
            'open' => Ticket::where('status', 'open')->count(),
            'in_progress' => Ticket::where('status', 'in_progress')->count(),
            'closed' => Ticket::where('status', 'closed')->count(),
        ]);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        $this->can('tickets.manage');

        return $this->ok(TicketPresenter::detail($ticket));
    }

    /** Balasan staf: tiket otomatis berstatus "diproses" dan pengguna menerima email. */
    public function reply(Request $request, Ticket $ticket): JsonResponse
    {
        $this->can('tickets.manage');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        TicketMessage::create(['ticket_id' => $ticket->id, 'staff_id' => auth('staff')->id(), 'body' => $data['body']]);
        if ($ticket->status === 'open') {
            $ticket->update(['status' => 'in_progress']);
        }

        $ticket->loadMissing('user');
        Notify::email($ticket->user->email, $ticket->user->name, 'ticket_reply_from_staff', [
            'ticket_id' => $ticket->id,
            'ticket_subject' => $ticket->subject,
            'staff_name' => auth('staff')->user()->name,
            'message_body' => str($data['body'])->limit(300)->toString(),
        ]);

        return $this->ok(TicketPresenter::detail($ticket->fresh()), 201);
    }

    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        $this->can('tickets.manage');
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'closed'])],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high'])],
        ]);
        $ticket->update($data);

        return $this->ok(TicketPresenter::detail($ticket->fresh()));
    }
}
