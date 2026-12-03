<?php

namespace App\Http\Controllers\Platform;

use App\Models\ClientError;
use App\Support\Audit;
use App\Support\ClientErrors;
use App\Support\Http\Table;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Panel → Error aplikasi: error JavaScript dari browser pengguna dan staf, dikelompokkan. Lihat: dashboard.ops, tutup: system.manage. */
class ClientErrorController extends PlatformController
{
    /** POST /api/client-errors — laporan dari browser staf sendiri. */
    public function store(Request $request): Response
    {
        ClientErrors::record($request, 'panel');

        return response()->noContent();
    }

    public function index(Request $request): JsonResponse
    {
        $this->can('dashboard.ops');
        $q = ClientError::query()
            ->when($request->query('status') === 'open', fn ($w) => $w->whereNull('resolved_at'))
            ->when($request->query('status') === 'resolved', fn ($w) => $w->whereNotNull('resolved_at'))
            ->when($request->query('app'), fn ($w, $a) => $w->where('app', $a));

        return Table::json(
            Table::paginate($q, $request, ['last_seen_at' => 'last_seen_at', 'count' => 'count', 'first_seen_at' => 'first_seen_at'], '-last_seen_at', ['message', 'path'], 25),
            fn (ClientError $e) => [
                'id' => $e->id, 'app' => $e->app, 'message' => $e->message, 'stack' => $e->stack, 'path' => $e->path, 'user_agent' => $e->user_agent, 'count' => $e->count,
                'first_seen_at' => self::dt($e->first_seen_at), 'last_seen_at' => self::dt($e->last_seen_at), 'resolved_at' => self::dt($e->resolved_at),
            ],
            $request
        );
    }

    public function resolve(ClientError $error): JsonResponse
    {
        $this->can('system.manage');
        $error->update(['resolved_at' => now()]);
        Audit::platform('system.client_error_resolved', $error, null, ['message' => $error->message, 'path' => $error->path]);

        return $this->ok(['id' => $error->id, 'resolved_at' => self::dt($error->resolved_at)]);
    }
}
