<?php

namespace App\Support;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketMessage;
use App\Support\Tickets\TicketDesk;

/** Bentuk JSON tiket yang sama untuk app (pengguna) dan panel (staf). Catatan internal hanya untuk staf. */
final class TicketPresenter
{
    public static function summary(Ticket $t): array
    {
        $last = $t->latestMessage;

        return [
            'id' => $t->id,
            'number' => TicketDesk::number($t),
            'subject' => $t->subject,
            'category' => $t->category,
            'reference' => $t->reference,
            'status' => $t->status,
            'priority' => $t->priority,
            'priority_support' => $t->priority_support,
            'overdue' => $t->overdue(),
            'due_at' => $t->due_at,
            'assignee' => $t->assignee ? ['id' => $t->assignee->public_id, 'name' => $t->assignee->name] : null,
            'user' => ['name' => $t->user?->name, 'email' => $t->user?->email],
            'messages_count' => $t->messages_count ?? null,
            'preview' => str($last?->body ?? $t->description)->limit(110)->toString(),
            'staff_replied' => (bool) $last?->staff_id,
            'rating' => $t->rating,
            'created_at' => $t->created_at,
            'updated_at' => $t->updated_at,
        ];
    }

    public static function detail(Ticket $t, bool $staff = false): array
    {
        $t->loadMissing('user', 'assignee', 'attachments', 'events', 'messages.user', 'messages.staff', 'messages.attachments');
        $messages = $t->messages->when(! $staff, fn ($c) => $c->where('internal', false));

        return [
            ...self::summary($t),
            'description' => $t->description,
            'attachments' => $t->attachments->whereNull('message_id')->map(self::file(...))->values(),
            'first_response_at' => $t->first_response_at,
            'closed_at' => $t->closed_at,
            'closed_reason' => $t->closed_reason,
            'rating_comment' => $t->rating_comment,
            'rated_at' => $t->rated_at,
            'messages' => $messages->map(fn (TicketMessage $m) => [
                'id' => $m->id,
                'body' => $m->body,
                'internal' => $m->internal,
                'is_staff' => (bool) $m->staff_id,
                'author' => $m->staff_id ? ($m->staff?->name ?? 'Tim TapCard') : ($m->user?->name ?? 'Pengguna'),
                'attachments' => $m->attachments->map(self::file(...))->values(),
                'created_at' => $m->created_at,
            ])->values(),
            'events' => $t->events->map(fn ($e) => [
                'id' => $e->id, 'type' => $e->type, 'actor' => $e->actor_name, 'actor_type' => $e->actor_type, 'data' => $e->data, 'created_at' => $e->created_at,
            ])->values(),
        ];
    }

    private static function file(TicketAttachment $a): array
    {
        return ['id' => $a->id, 'name' => $a->name, 'mime' => $a->mime, 'size' => $a->size];
    }
}
