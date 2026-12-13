<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Http\Controllers\Workspace\WorkspaceController;
use App\Support\Mobile\MobileCards;
use App\Support\Mobile\MobileFonts;
use App\Support\Mobile\MobileOffline;
use App\Support\Mobile\MobileResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Paket offline kartu (lihat MobileOffline): GET /cards/{id}/offline dan GET /offline (semua kartu). Keduanya ber-ETag → 304. */
class OfflineController extends WorkspaceController
{
    public function show(Request $request, string $id): JsonResponse
    {
        return MobileResponse::json($request, MobileOffline::pack(MobileCards::find($this->user(), $id), $this->user(), $request->boolean('embed_fonts')));
    }

    /** GET /fonts — manifest font (url, ukuran, sha256) untuk dibundel/di-cache aplikasi. */
    public function fonts(Request $request): JsonResponse
    {
        return MobileResponse::json($request, MobileFonts::manifest());
    }

    /**
     * GET /offline[?since=ISO8601][&have[ID]=version] — paket semua kartu pengguna. `since`: hanya kartu yang berubah setelah waktu itu
     * (murah: kartu lain tidak dirender); `have[ID]=version`: lewati kartu yang versinya sudah dimiliki aplikasi. `meta.ids` selalu memuat
     * SEMUA kartu aktif pengguna, jadi kartu yang hilang dari daftar itu harus dihapus dari cache aplikasi.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['since' => ['nullable', 'date'], 'have' => ['nullable', 'array'], 'have.*' => ['string', 'max:64']]);
        $since = isset($data['since']) ? Carbon::parse($data['since']) : null;
        $have = $data['have'] ?? [];
        $user = $this->user();
        $cards = MobileCards::mine($user)->get();

        $packs = [];
        foreach ($cards as $card) {
            if ($since && Carbon::parse(MobileOffline::updatedAt($card))->lte($since)) {
                continue;
            }
            $pack = MobileOffline::pack($card, $user, $request->boolean('embed_fonts'));
            if (($have[$card->card_token] ?? null) === $pack['version']) {
                continue;
            }
            $packs[] = $pack;
        }

        return MobileResponse::json($request, $packs, [
            'ids' => $cards->pluck('card_token')->values()->all(), 'total' => $cards->count(), 'returned' => count($packs),
            'since' => $since?->toIso8601String(), 'server_time' => now()->toIso8601String(),
        ]);
    }
}
