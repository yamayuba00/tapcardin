<?php

namespace App\Http\Controllers\Workspace;

use App\Actions\Leads\CaptureScan;
use App\Models\Card;
use App\Models\Connection;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * U-10 / AFD F-09 — Mode Reader: pemilik membaca kartu orang lain lewat NFC, kamera QR, atau kode pendek.
 *  - kartu TapCard aktif → koneksi `scan_tapcard` diisi dari bio kartu itu + pemiliknya diberi tahu
 *    "{Nama} menyimpan Anda" dan bisa **Simpan balik** sekali ketuk;
 *  - URL/teks lain (kartu NFC/QR merek lain) → koneksi `scan_external` dengan nama yang diketik pengguna.
 * Logikanya di App\Actions\Leads\CaptureScan (dipakai juga API aplikasi native).
 */
class ScanController extends WorkspaceController
{
    public function store(Request $request, CaptureScan $capture): JsonResponse
    {
        $this->access()->authorize('leads.edit.*');
        $data = $request->validate([
            'value' => ['required', 'string', 'max:500'], // URL dari NFC/QR, kode pendek, atau token
            'name' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:2000'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:30'],
            'client_id' => ['nullable', 'string', 'max:64'], // id dari antrean offline: kirim ulang yang sama tidak membuat koneksi/aktivitas ganda
        ]);
        $r = $capture->handle($this->user(), $data, $request);

        return response()->json(['data' => $r['data']], $r['status']);
    }

    /** GET /api/scans/inbound — orang yang menyimpan saya lewat Mode Reader (30 hari), untuk "Simpan balik". */
    public function inbound(): JsonResponse
    {
        $rows = Notification::where('user_id', $this->user()->id)->where('type', 'saved_back')
            ->where('created_at', '>=', now()->subDays(30))->latest()->limit(20)->get();
        $savedBack = Connection::whereNull('merged_into_id')->where('captured_by_user_id', $this->user()->id)
            ->whereIn('counterpart_card_id', Card::acrossTenants()->whereIn('card_token', $rows->pluck('data.card')->filter())->select('id'))
            ->with('counterpartCard')->get()->pluck('counterpartCard.card_token')->filter()->all();

        return response()->json(['data' => $rows->map(fn ($n) => [
            'name' => $n->data['name'] ?? '—', 'card' => $n->data['card'] ?? null,
            'at' => $n->created_at->toIso8601String(),
            'saved_back' => in_array($n->data['card'] ?? null, $savedBack, true),
        ])->unique('card')->values()]);
    }

    /** Token kartu dari URL TapCard (`/c/{token}`), token polos, atau kode pendek (`TC·7K2M-9QXP`). */
    public static function tokenFrom(string $value): ?string
    {
        return CaptureScan::tokenFrom($value);
    }
}
