<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ticket extends Model
{
    public const CATEGORIES = ['card', 'order', 'billing', 'account', 'bio', 'other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'priority_support' => 'boolean',
            'due_at' => 'datetime', 'first_response_at' => 'datetime', 'closed_at' => 'datetime', 'rated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'assignee_staff_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('created_at')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** Pesan terakhir yang terlihat pengguna — untuk pratinjau daftar & penanda "sudah dibalas staf". */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(TicketMessage::class)->where('internal', false)->latestOfMany();
    }

    /** Lewat target respons & belum ditutup. */
    public function overdue(): bool
    {
        return $this->status !== 'closed' && $this->due_at !== null && $this->due_at->isPast();
    }
}
