<?php

namespace App\Http\Controllers\Platform;

use App\Models\Card;
use App\Models\Order;
use App\Models\RolePermission;
use App\Models\StaffAccount;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketMacro;
use App\Models\TicketMessage;
use App\Support\Http\Table;
use App\Support\TicketPresenter;
use App\Support\Tickets\TicketDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tiket dukungan dari sisi staf (panel): antrean, penugasan, balasan, catatan internal, SLA. Izin `tickets.manage`. */
class TicketController extends PlatformController
{
    public function index(Request $request): JsonResponse
    {
        $this->can('tickets.manage');

        $q = Ticket::query()
            ->with(['user', 'assignee', 'latestMessage'])
            ->withCount(['messages' => fn ($m) => $m->where('internal', false)])
            ->when($request->query('status'), fn ($w, $s) => $w->where('status', $s))
            ->when($request->query('priority'), fn ($w, $p) => $w->where('priority', $p))
            ->when($request->query('category'), fn ($w, $c) => $w->where('category', $c))
            ->when($request->query('overdue'), fn ($w) => $w->where('status', '!=', 'closed')->where('due_at', '<', now()))
            ->when($request->query('assignee'), function ($w, $a) {
                match ($a) {
                    'none' => $w->whereNull('assignee_staff_id'),
                    'me' => $w->where('assignee_staff_id', auth('staff')->id()),
                    default => $w->whereHas('assignee', fn ($s) => $s->where('public_id', $a)),
                };
            });

        $sorts = ['created_at' => 'created_at', 'updated_at' => 'updated_at', 'subject' => 'subject', 'priority' => 'priority', 'due_at' => 'due_at'];

        return Table::json(
            Table::paginate($q, $request, $sorts, '-updated_at', ['subject', 'description'], 20),
            fn (Ticket $t) => TicketPresenter::summary($t),
            $request
        );
    }

    public function counts(): JsonResponse
    {
        $this->can('tickets.manage');
        $active = Ticket::where('status', '!=', 'closed');

        return $this->ok([
            'open' => Ticket::where('status', 'open')->count(),
            'in_progress' => Ticket::where('status', 'in_progress')->count(),
            'closed' => Ticket::where('status', 'closed')->count(),
            'overdue' => (clone $active)->where('due_at', '<', now())->count(),
            'unassigned' => (clone $active)->whereNull('assignee_staff_id')->count(),
            'mine' => (clone $active)->where('assignee_staff_id', auth('staff')->id())->count(),
            'rating_avg' => ($avg = Ticket::whereNotNull('rating')->avg('rating')) ? round((float) $avg, 1) : null,
            'rating_count' => Ticket::whereNotNull('rating')->count(),
        ]);
    }

    /** Staf yang boleh menangani tiket — pilihan penugasan. */
    public function staff(): JsonResponse
    {
        $this->can('tickets.manage');
        $roles = RolePermission::where('permission_key', 'platform.tickets.manage')->pluck('role_id');

        return $this->ok(StaffAccount::where('status', 'active')->whereIn('role_id', $roles)->orderBy('name')->get()
            ->map(fn ($s) => ['id' => $s->public_id, 'name' => $s->name, 'me' => $s->id === auth('staff')->id()])->values());
    }

    public function show(Ticket $ticket): JsonResponse
    {
        $this->can('tickets.manage');

        return $this->ok([...TicketPresenter::detail($ticket, staff: true), 'context' => $this->context($ticket)]);
    }

    /** Balasan ke pengguna (email + notifikasi) atau catatan internal (`internal`) yang hanya terlihat staf. */
    public function reply(Request $request, Ticket $ticket): JsonResponse
    {
        $this->can('tickets.manage');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'internal' => ['sometimes', 'boolean'], ...TicketDesk::attachmentRules()]);
        $internal = (bool) ($data['internal'] ?? false);
        $staff = auth('staff')->user();

        $message = TicketMessage::create(['ticket_id' => $ticket->id, 'staff_id' => $staff->id, 'body' => $data['body'], 'internal' => $internal]);
        TicketDesk::storeAttachments($ticket, $message, $request->file('attachments', []));

        if (! $internal) {
            $changes = ['due_at' => null];
            if (! $ticket->first_response_at) {
                $changes['first_response_at'] = now();
            }
            if ($ticket->status === 'open') {
                $changes['status'] = 'in_progress';
            }
            if (! $ticket->assignee_staff_id) {
                $changes['assignee_staff_id'] = $staff->id;
                TicketDesk::event($ticket, 'staff', $staff->name, 'assigned', ['to' => $staff->name]);
            }
            $ticket->update($changes);
            TicketDesk::notifyUser($ticket, 'ticket_reply_from_staff', ['staff_name' => $staff->name, 'message_body' => str($data['body'])->limit(300)->toString()]);
        }

        return $this->ok([...TicketPresenter::detail($ticket->fresh(), staff: true), 'context' => $this->context($ticket)], 201);
    }

    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        $this->can('tickets.manage');
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'closed'])],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high'])],
            'assignee' => ['sometimes', 'nullable', 'string', 'exists:staff_accounts,public_id'],
        ]);
        $staff = auth('staff')->user();

        if (isset($data['priority']) && $data['priority'] !== $ticket->priority) {
            TicketDesk::event($ticket, 'staff', $staff->name, 'priority', ['from' => $ticket->priority, 'to' => $data['priority']]);
            $ticket->priority = $data['priority'];
            if ($ticket->due_at) {
                $ticket->due_at = TicketDesk::dueFrom($ticket);
            }
            $ticket->save();
        }
        if (array_key_exists('assignee', $data)) {
            $to = $data['assignee'] ? StaffAccount::where('public_id', $data['assignee'])->first() : null;
            if (($to?->id) !== $ticket->assignee_staff_id) {
                $ticket->update(['assignee_staff_id' => $to?->id]);
                TicketDesk::event($ticket, 'staff', $staff->name, 'assigned', ['to' => $to?->name]);
            }
        }
        if (isset($data['status']) && $data['status'] !== $ticket->status) {
            $from = $ticket->status;
            if ($data['status'] === 'closed') {
                TicketDesk::close($ticket, 'staff', $staff->name);
                TicketDesk::notifyUser($ticket, 'ticket_closed', ['auto' => false]);
            } elseif ($from === 'closed') {
                TicketDesk::reopen($ticket, 'staff', $staff->name);
                $ticket->update(['status' => $data['status']]);
            } else {
                $ticket->update(['status' => $data['status']]);
                TicketDesk::event($ticket, 'staff', $staff->name, 'status', ['from' => $from, 'to' => $data['status']]);
            }
        }

        return $this->ok([...TicketPresenter::detail($ticket->fresh(), staff: true), 'context' => $this->context($ticket)]);
    }

    public function attachment(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        $this->can('tickets.manage');
        abort_unless($attachment->ticket_id === $ticket->id, 404);

        return Storage::disk('ticket')->download($attachment->path, $attachment->name);
    }

    /* ---- balasan cepat ---- */

    public function macros(): JsonResponse
    {
        $this->can('tickets.manage');

        return $this->ok(TicketMacro::orderBy('title')->get(['id', 'title', 'body']));
    }

    public function saveMacro(Request $request, ?TicketMacro $macro = null): JsonResponse
    {
        $this->can('tickets.manage');
        $data = $request->validate(['title' => ['required', 'string', 'max:80'], 'body' => ['required', 'string', 'max:5000']]);
        $macro ??= new TicketMacro(['staff_id' => auth('staff')->id()]);
        $macro->fill($data)->save();

        return $this->ok($macro->only('id', 'title', 'body'), $macro->wasRecentlyCreated ? 201 : 200);
    }

    public function deleteMacro(TicketMacro $macro): JsonResponse
    {
        $this->can('tickets.manage');
        $macro->delete();

        return $this->ok();
    }

    /** Konteks akun pengguna agar staf tidak perlu berpindah halaman: paket, kartu, pesanan terakhir, tiket lain. */
    private function context(Ticket $t): array
    {
        $u = $t->user()->with('personalTenant.plan')->first();

        return [
            'user' => ['id' => $u->public_id, 'name' => $u->name, 'email' => $u->email, 'joined_at' => $u->created_at],
            'plan' => $u->personalTenant?->plan?->name,
            'tenant_id' => $u->personalTenant?->public_id,
            'cards' => Card::acrossTenants()->where('holder_user_id', $u->id)->count(),
            'orders' => Order::acrossTenants()->where('user_id', $u->id)->latest()->limit(5)->get()
                ->map(fn ($o) => ['number' => $o->number, 'status' => Order::LABELS[$o->status] ?? $o->status, 'total' => $o->total])->values(),
            'other_tickets' => Ticket::where('user_id', $u->id)->where('id', '!=', $t->id)->latest()->limit(5)->get(['id', 'subject', 'status'])
                ->map(fn ($o) => ['id' => $o->id, 'number' => TicketDesk::number($o), 'subject' => $o->subject, 'status' => $o->status])->values(),
        ];
    }
}
