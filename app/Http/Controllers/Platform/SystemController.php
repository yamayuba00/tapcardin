<?php

namespace App\Http\Controllers\Platform;

use App\Authz\PlatformAccess;
use App\Console\Commands\Health;
use App\Models\PlatformSetting;
use App\Support\Audit;
use App\Support\CardOrdering;
use App\Support\SiteMaintenance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
            'can_manage' => $access->has('system.manage'),
        ]);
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
