<?php

namespace App\Http\Controllers\Workspace;

use App\Mail\NotificationMail;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Http\Table;
use App\Support\Notify;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class TicketController extends WorkspaceController
{
    public function create(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
        ]);

        $ticket = Ticket::create([
            'user_id' => $this->user()->id,
            'subject' => $data['subject'],
            'description' => $data['description'],
            'priority' => $data['priority'],
            'status' => 'open',
        ]);

        // Notify admin/support team of new ticket
        $admins = \App\Models\User::whereHas('memberships', function ($q) {
            $q->where('role', 'admin')->orWhere('role', 'staff');
        })->get();

        foreach ($admins as $admin) {
            Mail::queue(new NotificationMail(
                'ticket_created',
                [
                    'ticket_id' => $ticket->id,
                    'ticket_subject' => $ticket->subject,
                    'user_name' => $this->user()->name,
                    'user_email' => $this->user()->email,
                ],
                $admin->name,
                config('app.url'),
                null
            ));
        }

        return response()->json(['data' => self::detail($ticket)], 201);
    }

    public function list(Request $request): JsonResponse
    {
        $q = Ticket::query()
            ->where('user_id', $this->user()->id)
            ->with('assignee')
            ->when($request->query('status'), fn ($w, $s) => $w->where('status', $s));

        return Table::json(
            Table::paginate($q, $request, ['created_at' => 'created_at', 'subject' => 'subject'], '-created_at', ['subject'], 10),
            fn (Ticket $t) => self::summary($t),
            $request
        );
    }

    public function show(Ticket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        return response()->json(['data' => self::detail($ticket)]);
    }

    public function addMessage(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('update', $ticket);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $this->user()->id,
            'body' => $data['body'],
        ]);

        // Notify: if user replied, notify staff; if staff replied, notify user
        if ($this->user()->id === $ticket->user_id) {
            // User replied, notify assigned staff
            if ($ticket->assignee_user_id) {
                Mail::queue(new NotificationMail(
                    'ticket_reply_from_user',
                    [
                        'ticket_id' => $ticket->id,
                        'ticket_subject' => $ticket->subject,
                        'user_name' => $this->user()->name,
                        'message_body' => substr($data['body'], 0, 200),
                    ],
                    $ticket->assignee->name,
                    config('app.url'),
                    null
                ));
            }
        } else {
            // Staff replied, notify user
            Mail::queue(new NotificationMail(
                'ticket_reply_from_staff',
                [
                    'ticket_id' => $ticket->id,
                    'ticket_subject' => $ticket->subject,
                    'staff_name' => $this->user()->name,
                    'message_body' => substr($data['body'], 0, 200),
                ],
                $ticket->user->name,
                config('app.url'),
                null
            ));
        }

        return response()->json(['data' => [
            'id' => $message->id,
            'body' => $message->body,
            'user_id' => $message->user_id,
            'created_at' => $message->created_at,
        ]], 201);
    }

    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        $this->access()->authorize('admin');

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'closed'])],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high'])],
            'assignee_user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
        ]);

        $oldStatus = $ticket->status;
        $ticket->update($data);

        // Notify user of status change
        if (isset($data['status']) && $data['status'] !== $oldStatus) {
            Mail::queue(new NotificationMail(
                'ticket_status_changed',
                [
                    'ticket_id' => $ticket->id,
                    'ticket_subject' => $ticket->subject,
                    'old_status' => $oldStatus,
                    'new_status' => $data['status'],
                ],
                $ticket->user->name,
                config('app.url'),
                null
            ));
        }

        return response()->json(['data' => self::detail($ticket)]);
    }

    public static function summary(Ticket $t): array
    {
        $lastMessage = $t->messages()->latest()->first();

        return [
            'id' => $t->id,
            'subject' => $t->subject,
            'status' => $t->status,
            'priority' => $t->priority,
            'assignee' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name, 'email' => $t->assignee->email] : null,
            'created_at' => $t->created_at,
            'updated_at' => $t->updated_at,
            'last_message_preview' => $lastMessage ? substr($lastMessage->body, 0, 100) : null,
        ];
    }

    public static function detail(Ticket $t): array
    {
        return [
            'id' => $t->id,
            'subject' => $t->subject,
            'description' => $t->description,
            'status' => $t->status,
            'priority' => $t->priority,
            'user' => ['id' => $t->user->id, 'name' => $t->user->name, 'email' => $t->user->email],
            'assignee' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name, 'email' => $t->assignee->email] : null,
            'created_at' => $t->created_at,
            'updated_at' => $t->updated_at,
            'messages' => $t->messages->map(fn (TicketMessage $m) => [
                'id' => $m->id,
                'body' => $m->body,
                'user' => ['id' => $m->user->id, 'name' => $m->user->name, 'email' => $m->user->email],
                'created_at' => $m->created_at,
            ]),
        ];
    }
}
