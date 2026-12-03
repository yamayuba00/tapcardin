<?php

namespace App\Support\Tickets;

use App\Mail\NotificationMail;
use App\Models\RolePermission;
use App\Models\StaffAccount;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketEvent;
use App\Models\TicketMessage;
use App\Support\Notify;
use App\Support\PlatformAlerts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** Aturan bersama tiket dukungan: target respons (SLA), riwayat, lampiran, dan notifikasi ke staf & pengguna. */
final class TicketDesk
{
    /** Target respons pertama dalam jam; paket dengan dukungan prioritas dihitung separuhnya. */
    public static function slaHours(string $priority, bool $prioritySupport): float
    {
        $h = (float) (config('tapcard.tickets.sla_hours')[$priority] ?? 24);

        return $prioritySupport ? max(1, $h / 2) : $h;
    }

    public static function dueFrom(Ticket $t): Carbon
    {
        return now()->addMinutes((int) (self::slaHours($t->priority, $t->priority_support) * 60));
    }

    public static function event(Ticket $t, string $actorType, ?string $actor, string $type, array $data = []): void
    {
        TicketEvent::create(['ticket_id' => $t->id, 'actor_type' => $actorType, 'actor_name' => $actor, 'type' => $type, 'data' => $data ?: null]);
    }

    /** Aturan validasi lampiran (maks. 1 MB per file, jenis gambar/PDF). */
    public static function attachmentRules(): array
    {
        $c = config('tapcard.tickets');

        return [
            'attachments' => ['sometimes', 'array', 'max:'.$c['attachment_max_files']],
            'attachments.*' => ['file', 'max:'.$c['attachment_max_kb'], 'mimes:'.implode(',', $c['attachment_mimes'])],
        ];
    }

    /** @param  array<int,UploadedFile>  $files */
    public static function storeAttachments(Ticket $t, ?TicketMessage $m, array $files): void
    {
        foreach ($files as $f) {
            $ext = strtolower($f->guessExtension() ?: $f->getClientOriginalExtension());
            $path = $t->id.'/'.now()->format('Ym').'/'.bin2hex(random_bytes(10)).'.'.$ext;
            Storage::disk('ticket')->put($path, file_get_contents($f->getRealPath()));
            TicketAttachment::create([
                'ticket_id' => $t->id, 'message_id' => $m?->id, 'path' => $path,
                'name' => str($f->getClientOriginalName())->limit(120, '')->toString(),
                'mime' => $f->getMimeType() ?: 'application/octet-stream', 'size' => $f->getSize(),
            ]);
        }
    }

    /** Staf aktif dengan izin tiket; bila tiket sudah ditugaskan, hanya penanggung jawabnya. */
    public static function staffFor(Ticket $t): Collection
    {
        if ($t->assignee_staff_id) {
            return StaffAccount::where('id', $t->assignee_staff_id)->where('status', 'active')->get();
        }
        $roles = RolePermission::where('permission_key', 'platform.tickets.manage')->pluck('role_id');

        return StaffAccount::where('status', 'active')->whereIn('role_id', $roles)->get();
    }

    public static function mailStaff(Ticket $t, string $type, array $data): void
    {
        $base = PlatformAlerts::panelUrl();
        foreach (self::staffFor($t) as $s) {
            rescue(fn () => Mail::to($s->email, $s->name)->queue(new NotificationMail($type, $data + ['ticket_id' => $t->id, 'ticket_subject' => $t->subject], $s->name, $base)), report: true);
        }
    }

    /** Notifikasi in-app + email (sesuai preferensi) ke pemilik tiket. */
    public static function notifyUser(Ticket $t, string $type, array $data = []): void
    {
        $t->loadMissing('user');
        Notify::user($t->user_id, $t->user->personal_tenant_id, $type, $data + ['ticket_id' => $t->id, 'ticket_subject' => $t->subject, 'number' => self::number($t)]);
    }

    public static function number(Ticket $t): string
    {
        return 'TC-'.str_pad((string) $t->id, 5, '0', STR_PAD_LEFT);
    }

    /** Menutup tiket (pengguna / staf / otomatis) lengkap dengan riwayat. */
    public static function close(Ticket $t, string $by, ?string $actor): void
    {
        $t->update(['status' => 'closed', 'closed_at' => now(), 'closed_reason' => $by, 'due_at' => null]);
        self::event($t, $by === 'auto' ? 'system' : $by, $actor, 'closed', ['by' => $by]);
    }

    public static function reopen(Ticket $t, string $by, ?string $actor): void
    {
        $t->update(['status' => 'open', 'closed_at' => null, 'closed_reason' => null, 'due_at' => self::dueFrom($t)]);
        self::event($t, $by, $actor, 'reopened');
    }
}
