<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Authz\PlanFeatures;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Models\Connection;
use App\Models\Notification;
use App\Support\Mobile\MobileResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Kotak masuk (notifikasi) & koneksi terbaru, berkursor `before` (id), tanpa hitung total. */
class InboxController extends WorkspaceController
{
    /** GET /inbox?before=&limit=1..50 */
    public function index(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->query('limit', 30), 1), 50);
        $q = Notification::inbox($this->user()->id, $this->tenant()->id);
        $rows = (clone $q)->when($request->query('before'), fn ($w, $b) => $w->where('id', '<', (int) $b))
            ->orderByDesc('id')->limit($limit + 1)->get(['id', 'type', 'data', 'read_at', 'created_at']);
        $more = $rows->count() > $limit;
        $page = $rows->take($limit);

        return MobileResponse::json($request, $page->map(fn ($n) => $n->present())->values()->all(), [
            'unread' => (clone $q)->whereNull('read_at')->count(), 'has_more' => $more, 'next_cursor' => $more ? $page->last()->id : null,
        ]);
    }

    /** POST /inbox/read {ids?: int[]} — tanpa ids = tandai semua dibaca. */
    public function read(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'] ?? null;
        $n = Notification::inbox($this->user()->id, $this->tenant()->id)->whereNull('read_at')
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))->update(['read_at' => now()]);

        return MobileResponse::json($request, ['updated' => $n]);
    }

    /** GET /connections?before=&limit=1..50 — koneksi/lead terbaru, bidang ringan (detail lewat GET /api/leads/{id}). */
    public function connections(Request $request): JsonResponse
    {
        $this->access()->authorize('leads.view.*');
        $limit = min(max((int) $request->query('limit', 30), 1), 50);
        $rows = Connection::query()->whereNull('merged_into_id')->visibleTo($this->user(), $this->access()->context())
            ->withinPlan(PlanFeatures::limit($this->tenant(), 'connections'))->with('stage')
            ->when($request->query('before'), fn ($w, $b) => $w->where('connections.id', '<', (int) $b))
            ->orderByDesc('connections.id')->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $page = $rows->take($limit);

        return MobileResponse::json($request, $page->map(fn (Connection $c) => [
            'id' => $c->public_id, 'name' => $c->name, 'company' => $c->company, 'job_title' => $c->job_title,
            'email' => $c->email, 'phone' => $c->phone_e164 ?? $c->phone, 'source' => $c->source->value,
            'stage' => $c->stage?->name, 'created_at' => $c->created_at?->toIso8601String(),
        ])->values()->all(), ['has_more' => $more, 'next_cursor' => $more ? $page->last()->id : null]);
    }
}
