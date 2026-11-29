<?php

namespace App\Http\Controllers\Workspace;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Http\Table;
use App\Support\TicketPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Tiket dukungan milik pengguna: buat, lihat, balas, tutup / buka kembali. Staf menjawab dari panel. */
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
        ]);

        $ticket = Ticket::create([...$data, 'user_id' => $this->user()->id, 'status' => 'open']);

        return response()->json(['data' => TicketPresenter::detail($ticket)], 201);
    }

    public function list(Request $request): JsonResponse
    {
        $q = Ticket::query()
            ->where('user_id', $this->user()->id)
            ->with(['user', 'latestMessage'])
            ->withCount('messages')
            ->when($request->query('status'), fn ($w, $s) => $w->where('status', $s));

        return Table::json(
            Table::paginate($q, $request, ['created_at' => 'created_at', 'updated_at' => 'updated_at', 'subject' => 'subject'], '-updated_at', ['subject'], 10),
            fn (Ticket $t) => TicketPresenter::summary($t),
            $request
        );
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
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        TicketMessage::create(['ticket_id' => $ticket->id, 'user_id' => $this->user()->id, 'body' => $data['body']]);
        $ticket->update(['status' => 'open']);

        return response()->json(['data' => TicketPresenter::detail($ticket->fresh())], 201);
    }

    /** Pemilik hanya boleh menutup tiket atau membukanya kembali. */
    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('update', $ticket);
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'closed'])]]);
        $ticket->update($data);

        return response()->json(['data' => TicketPresenter::detail($ticket->fresh())]);
    }
}
