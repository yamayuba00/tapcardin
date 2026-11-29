<?php

namespace App\Http\Controllers\Workspace;

use App\Models\Ticket;
use App\Support\Http\Table;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTicketController extends WorkspaceController
{
    public function list(Request $request): JsonResponse
    {
        $this->access()->authorize('admin');

        $q = Ticket::query()
            ->with('user', 'assignee')
            ->withCount('messages')
            ->when($request->query('status'), fn ($w, $s) => $w->where('status', $s))
            ->when($request->query('assignee'), fn ($w, $a) => $a === 'me' ? $w->where('assignee_user_id', $this->user()->id) : $w->where('assignee_user_id', $a));

        return Table::json(
            Table::paginate($q, $request, ['created_at' => 'created_at', 'subject' => 'subject', 'priority' => 'priority'], '-created_at', ['subject'], 20),
            fn (Ticket $t) => [
                'id' => $t->id,
                'subject' => $t->subject,
                'status' => $t->status,
                'priority' => $t->priority,
                'user' => ['id' => $t->user->id, 'name' => $t->user->name, 'email' => $t->user->email],
                'assignee' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name] : null,
                'messages_count' => $t->messages_count,
                'created_at' => $t->created_at,
                'updated_at' => $t->updated_at,
            ],
            $request
        );
    }

    public function dashboard(): JsonResponse
    {
        $this->access()->authorize('admin');
        $userId = $this->user()->id;

        return response()->json(['data' => [
            'open_count' => Ticket::where('status', 'open')->count(),
            'assigned_to_me' => Ticket::where('assignee_user_id', $userId)->where('status', '!=', 'closed')->count(),
            'closed_this_week' => Ticket::where('status', 'closed')
                ->where('updated_at', '>=', now()->startOfWeek())
                ->count(),
        ]]);
    }
}
