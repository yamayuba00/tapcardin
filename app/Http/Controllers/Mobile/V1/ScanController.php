<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Actions\Leads\CaptureScan;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Support\Mobile\MobileResponse;
use App\Support\Mobile\ScanPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Aplikasi memindai / men-tap kartu orang lain: pratinjau (tanpa catatan tap) lalu simpan sebagai koneksi. */
class ScanController extends WorkspaceController
{
    /** POST /scan {value} — URL kartu, token, atau kode TC-XXXX-XXXX. Tidak mencatat tap & tidak menyimpan apa pun. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['value' => ['required', 'string', 'max:500']]);

        return MobileResponse::json($request, ScanPreview::of($data['value'], $this->user()));
    }

    /** POST /scan/save {value, name?, note?, tags?, client_id?} — logika sama dengan POST /api/scans (CaptureScan). */
    public function save(Request $request, CaptureScan $capture): JsonResponse
    {
        $this->access()->authorize('leads.edit.*');
        $data = $request->validate([
            'value' => ['required', 'string', 'max:500'],
            'name' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:2000'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:30'],
            'client_id' => ['nullable', 'string', 'max:64'],
        ]);
        $r = $capture->handle($this->user(), $data, $request);

        return MobileResponse::json($request, $r['data'], [], $r['status']);
    }
}
