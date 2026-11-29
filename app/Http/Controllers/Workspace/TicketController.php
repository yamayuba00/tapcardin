<?php

namespace App\Http\Controllers\Workspace;

use App\Models\Card;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Support\Http\Table;
use App\Support\TicketPresenter;
use App\Support\Tickets\TicketDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tiket dukungan milik pengguna: buat (dengan lampiran), lihat, balas, tutup / buka kembali, beri rating. Staf menjawab dari panel. */
class TicketController extends WorkspaceController
{
    public function create(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:5', 'max:150'],
            'category' => ['required', Rule::in(Ticket::CATEGORIES)],
            'reference' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
            ...TicketDesk::attachmentRules(),
        ]);

        $ticket = new Ticket(collect($data)->only(['subject', 'category', 'reference', 'description', 'priority'])->all());
        $ticket->user_id = $this->user()->id;
        $ticket->status = 'open';
        $ticket->priority_support = (bool) ($this->tenant()->plan?->features['priority_support'] ?? false);
        $ticket->due_at = TicketDesk::dueFrom($ticket);
        $ticket->save();

        TicketDesk::storeAttachments($ticket, null, $request->file('attachments', []));
        TicketDesk::event($ticket, 'user', $this->user()->name, 'created');
        TicketDesk::mailStaff($ticket, 'ticket_created', ['user_name' => $this->user()->name, 'user_email' => $this->user()->email]);

        return response()->json(['data' => TicketPresenter::detail($ticket)], 201);
    }

    public function list(Request $request): JsonResponse
    {
        $q = Ticket::query()
            ->where('user_id', $this->user()->id)
            ->with(['user', 'assignee', 'latestMessage'])
            ->withCount(['messages' => fn ($m) => $m->where('internal', false)])
            ->when($request->query('status'), fn ($w, $s) => $w->where('status', $s));

        return Table::json(
            Table::paginate($q, $request, ['created_at' => 'created_at', 'updated_at' => 'updated_at', 'subject' => 'subject'], '-updated_at', ['subject', 'description'], 10),
            fn (Ticket $t) => TicketPresenter::summary($t),
            $request
        );
    }

    /** Pesanan & kartu terbaru di workspace ini — pilihan "referensi" pada form tiket baru. */
    public function references(): JsonResponse
    {
        $orders = Order::latest()->limit(10)->get()->map(fn ($o) => [
            'value' => $o->number, 'label' => "Pesanan {$o->number} · ".(Order::LABELS[$o->status] ?? $o->status), 'group' => 'Pesanan',
        ]);
        $cards = Card::latest()->limit(10)->get()->map(fn ($c) => [
            'value' => 'Kartu '.($c->label ?: substr((string) $c->card_token, 0, 8)), 'label' => 'Kartu '.($c->label ?: substr((string) $c->card_token, 0, 8)).' · '.($c->form === 'digital' ? 'digital' : 'fisik'), 'group' => 'Kartu',
        ]);

        return response()->json(['data' => $orders->concat($cards)->values()]);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);

        return response()->json(['data' => TicketPresenter::detail($ticket)]);
    }

    /** Membalas tiket yang sudah ditutup membukanya kembali. */
    public function addMessage(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('update', $ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], ...TicketDesk::attachmentRules()]);

        $message = TicketMessage::create(['ticket_id' => $ticket->id, 'user_id' => $this->user()->id, 'body' => $data['body']]);
        TicketDesk::storeAttachments($ticket, $message, $request->file('attachments', []));

        if ($ticket->status === 'closed') {
            TicketDesk::reopen($ticket, 'user', $this->user()->name);
        } else {
            $ticket->update(['status' => 'open', 'due_at' => TicketDesk::dueFrom($ticket)]);
        }
        TicketDesk::mailStaff($ticket, 'ticket_reply_from_user', ['user_name' => $this->user()->name, 'message_body' => str($data['body'])->limit(200)->toString()]);

        return response()->json(['data' => TicketPresenter::detail($ticket->fresh())], 201);
    }

    /** Pemilik hanya boleh menutup tiket atau membukanya kembali. */
    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('update', $ticket);
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'closed'])]]);

        if ($data['status'] === 'closed' && $ticket->status !== 'closed') {
            TicketDesk::close($ticket, 'user', $this->user()->name);
        } elseif ($data['status'] === 'open' && $ticket->status === 'closed') {
            TicketDesk::reopen($ticket, 'user', $this->user()->name);
        }

        return response()->json(['data' => TicketPresenter::detail($ticket->fresh())]);
    }

    /** Penilaian layanan setelah tiket selesai — satu kali. */
    public function rate(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('update', $ticket);
        abort_unless($ticket->status === 'closed' && $ticket->rating === null, 422, 'Tiket belum selesai atau sudah dinilai.');
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);

        $ticket->update(['rating' => $data['rating'], 'rating_comment' => $data['comment'] ?? null, 'rated_at' => now()]);
        TicketDesk::event($ticket, 'user', $this->user()->name, 'rated', ['rating' => $data['rating']]);

        return response()->json(['data' => TicketPresenter::detail($ticket->fresh())]);
    }

    public function attachment(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($attachment->ticket_id === $ticket->id, 404);
        abort_if($attachment->message_id && \App\Models\TicketMessage::whereKey($attachment->message_id)->where('internal', true)->exists(), 404);

        return Storage::disk('ticket')->download($attachment->path, $attachment->name);
    }
}
