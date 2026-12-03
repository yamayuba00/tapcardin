<?php

namespace App\Http\Controllers\Platform;

use App\Authz\PlatformAccess;
use App\Console\Commands\Health;
use App\Models\ClientError;
use App\Models\PaymentEvent;
use App\Models\PaymentReview;
use App\Models\PlatformSetting;
use App\Models\Ticket;
use App\Support\Audit;
use App\Support\CardOrdering;
use App\Support\SiteMaintenance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** PL-16 — kesehatan sistem (ambang Redis TRD §3.2) & pengaturan umum. */
class SystemController extends PlatformController
{
    public function show(PlatformAccess $access): JsonResponse
    {
        $this->can('dashboard.ops');

        return $this->ok([
            'health' => Health::collect(),
            'settings' => [
                'brand_name' => PlatformSetting::get('brand.name', 'TapCard'),
                'support_email' => PlatformSetting::get('support.email', ''),
                'support_whatsapp' => PlatformSetting::get('support.whatsapp', ''),
            ],
            'maintenance' => SiteMaintenance::state() + ['active' => SiteMaintenance::active() !== null, 'domain' => config('tapcard.base_domain')],
            'card_ordering' => CardOrdering::state(),
            'ops' => self::ops(),
            'can_manage' => $access->has('system.manage'),
        ]);
    }

    /** Ringkasan operasional: hal-hal yang diam-diam bisa macet dan perlu dilihat staf. */
    private static function ops(): array
    {
        return [
            'payments_unconfirmed' => PaymentReview::where('kind', 'unconfirmed')->where('status', 'open')->count(),
            'reviews_open' => PaymentReview::where('status', 'open')->count(),
            'webhook_unverified_24h' => PaymentEvent::where('signature_valid', false)->where('type', '!=', 'unconfirmed')->where('created_at', '>=', now()->subDay())->count(),
            'failed_jobs' => (int) rescue(fn () => DB::table('failed_jobs')->count(), 0, false),
            'tickets_overdue' => Ticket::where('status', '!=', 'closed')->where('due_at', '<', now())->count(),
            'client_errors_24h' => ClientError::whereNull('resolved_at')->where('last_seen_at', '>=', now()->subDay())->count(),
        ];
    }

    /** Buka/tutup pemesanan kartu fisik (keranjang, checkout, pesanan baru, bayar pesanan). Kartu digital tidak terpengaruh. */
    public function cardOrdering(Request $request, PlatformAccess $access): JsonResponse
    {
        $this->can('system.manage');
        $data = $request->validate(['open' => ['required', 'boolean'], 'message' => ['nullable', 'string', 'max:300']]);
        $before = CardOrdering::state();
        $after = CardOrdering::save((bool) $data['open'], $data['message'] ?? null, auth('staff')->id());
        Audit::platform('system.card_ordering', PlatformSetting::findOrNew(CardOrdering::KEY), $before, $after);

        return $this->show($access);
    }

    /** Maintenance domain utama saja ({base}); subdomain (app., panel., workspace, webhook) tetap berjalan. */
    public function maintenance(Request $request, PlatformAccess $access): JsonResponse
    {
        $this->can('system.manage');
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:300'],
            'until' => ['nullable', 'date', 'after:now'],
        ], ['until.after' => 'Waktu selesai harus di masa depan.']);
        $before = SiteMaintenance::state();
        $after = SiteMaintenance::save((bool) $data['enabled'], $data['message'] ?? null, $data['until'] ?? null, auth('staff')->id());
        Audit::platform('system.maintenance', PlatformSetting::findOrNew(SiteMaintenance::KEY), $before, $after);

        return $this->show($access);
    }

    public function settings(Request $request, PlatformAccess $access): JsonResponse
    {
        $this->can('system.manage');
        $data = $request->validate([
            'brand_name' => ['required', 'string', 'max:60'],
            'support_email' => ['nullable', 'email'],
            'support_whatsapp' => ['nullable', 'string', 'max:32'],
        ]);
        foreach (['brand.name' => 'brand_name', 'support.email' => 'support_email', 'support.whatsapp' => 'support_whatsapp'] as $key => $field) {
            PlatformSetting::put($key, $data[$field] ?? null, auth()->id());
        }
        Audit::platform('system.settings_updated', PlatformSetting::find('brand.name'), null, $data);

        return $this->show($access);
    }
}
