<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Authz\PlanFeatures;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Models\Connection;
use App\Models\Notification;
use App\Support\Mobile\MobileAuth;
use App\Support\Mobile\MobileCards;
use App\Support\Mobile\MobileResponse;
use App\Support\Push\Fcm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/mobile/v1/bootstrap — satu panggilan saat aplikasi dibuka: pengguna, workspace, versi, fitur, hitungan, daftar kartu. */
class BootstrapController extends WorkspaceController
{
    public function show(Request $request): JsonResponse
    {
        $u = $this->user();
        $t = $this->tenant();
        $version = $request->header('X-App-Version');
        $latest = (string) config('tapcard.mobile.latest_version');
        $canLeads = $this->access()->has('leads.view.*');

        $newLeads = $canLeads
            ? Connection::query()->whereNull('merged_into_id')->visibleTo($u, $this->access()->context())
                ->withinPlan(PlanFeatures::limit($t, 'connections'))->where('connections.created_at', '>=', now()->subDays(7))->count()
            : 0;

        return MobileResponse::json($request, [
            'user' => ['id' => $u->public_id, 'name' => $u->name, 'email' => $u->email, 'handle' => $u->handle],
            'workspace' => ['name' => $t->name, 'type' => $t->type->value, 'slug' => $t->slug, 'plan' => $t->plan?->name],
            'app' => [
                'min_version' => config('tapcard.mobile.min_version') ?: null,
                'latest_version' => $latest ?: null,
                'outdated' => MobileAuth::outdated($version),
                'update_available' => $latest !== '' && $version !== null && preg_match('/^\d+(\.\d+){0,2}/', $version) === 1 && version_compare($version, $latest, '<'),
            ],
            'features' => [
                'push' => Fcm::enabled(),
                'nfc_write' => (bool) config('tapcard.mobile.nfc_write'),
                'dynamic_qr' => PlanFeatures::has($t, 'dynamic_qr'),
                'scan_save' => $this->access()->has('leads.edit.*'),
                'connections' => $canLeads,
            ],
            'device' => ['push_registered' => $request->attributes->get('mobile_token')?->push_token !== null],
            'counts' => [
                'unread_notifications' => Notification::inbox($u->id, $t->id)->whereNull('read_at')->count(),
                'new_leads_7d' => $newLeads,
            ],
            'cards' => MobileCards::mine($u)->get()->map(fn ($c) => MobileCards::summary($c))->values()->all(),
        ], ['server_time' => now()->toIso8601String()]);
    }
}
