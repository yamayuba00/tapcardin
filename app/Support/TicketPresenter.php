<?php

namespace App\Support;

use App\Models\Ticket;
use App\Models\TicketMessage;

/** Bentuk JSON tiket yang sama untuk app (pengguna) dan panel (staf). */
final class TicketPresenter
{
    public static function summary(Ticket $t): array
    {
        $last = $t->latestMessage;

        return [
            'id' => $t->id,
            'number' => 'TC-'.str_pad((string) $t->id, 5, '0', STR_PAD_LEFT),
            'subject' => $t->subject,
            'category' => $t->category,
            'reference' => $t->reference,
            'status' => $t->status,
            'priority' => $t->priority,
            'user' => ['name' => $t->user?->name, 'email' => $t->user?->email],
            'messages_count' => $t->messages_count ?? null,
            'preview' => str($last?->body ?? $t->description)->limit(110)->toString(),
            'staff_replied' => (bool) $last?->staff_id,
            'created_at' => $t->created_at,
            'updated_at' => $t->updated_at,
        ];
    }

    public static function detail(Ticket $t): array
    {
        $t->loadMissing('user', 'messages.user', 'messages.staff');

        return [
            ...self::summary($t),
            'description' => $t->description,
            'first_reply_at' => $t->messages->firstWhere('staff_id', '!=', null)?->created_at,
            'messages' => $t->messages->map(fn (TicketMessage $m) => [
                'id' => $m->id,
                'body' => $m->body,
                'is_staff' => (bool) $m->staff_id,
                'author' => $m->staff_id ? ($m->staff?->name ?? 'Tim TapCard') : ($m->user?->name ?? 'Pengguna'),
                'created_at' => $m->created_at,
            ])->values(),
        ];
    }
}
