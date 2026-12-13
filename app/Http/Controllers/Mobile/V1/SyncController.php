<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Actions\Leads\CaptureScan;
use App\Exceptions\ApiError;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Models\Notification;
use App\Support\Mobile\MobileResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/mobile/v1/sync — antrean offline: maks. 50 butir `{client_id, type: scan_save|read, payload}`.
 * Idempoten per (pengguna, client_id): butir sukses disimpan di `mobile_sync_receipts`; kirim ulang mengembalikan hasil lama
 * (`replayed: true`) tanpa mengulang efeknya. Butir gagal tidak disimpan, jadi boleh dicoba lagi. Satu butir gagal tidak menggagalkan yang lain.
 */
class SyncController extends WorkspaceController
{
    public const MAX_ITEMS = 50;

    private bool $canSaveLeads = false;

    public function store(Request $request): JsonResponse
    {
        $items = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.client_id' => ['required', 'string', 'max:64'],
            'items.*.type' => ['required', Rule::in(['scan_save', 'read'])],
            'items.*.payload' => ['present', 'array'],
        ])['items'];

        $userId = $this->user()->id;
        // izin dicek sekali di awal: konteks workspace bisa bergeser selama butir sebelumnya diproses
        $this->canSaveLeads = $this->access()->has('leads.edit.*');
        $results = [];
        foreach ($items as $item) {
            $key = ['user_id' => $userId, 'client_id' => $item['client_id']];
            if ($row = DB::table('mobile_sync_receipts')->where($key)->first()) {
                $results[] = ['client_id' => $item['client_id'], 'type' => $row->type, 'replayed' => true] + (array) json_decode($row->result, true);

                continue;
            }
            try {
                $result = $this->run($item, $request);
                DB::table('mobile_sync_receipts')->insertOrIgnore($key + ['type' => $item['type'], 'result' => json_encode($result), 'created_at' => now()]);
                $results[] = ['client_id' => $item['client_id'], 'type' => $item['type'], 'replayed' => false] + $result;
            } catch (ApiError $e) {
                $results[] = ['client_id' => $item['client_id'], 'type' => $item['type'], 'replayed' => false, 'status' => 'error',
                    'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]];
            } catch (ValidationException $e) {
                $results[] = ['client_id' => $item['client_id'], 'type' => $item['type'], 'replayed' => false, 'status' => 'error',
                    'error' => ['code' => 'validation_failed', 'message' => collect($e->errors())->flatten()->first(), 'fields' => $e->errors()]];
            }
        }

        return MobileResponse::json($request, ['results' => $results]);
    }

    /** @return array{status:string, result:array} */
    private function run(array $item, Request $request): array
    {
        return match ($item['type']) {
            'scan_save' => $this->scanSave($item, $request),
            'read' => $this->read($item['payload']),
        };
    }

    private function scanSave(array $item, Request $request): array
    {
        if (! $this->canSaveLeads) {
            throw new ApiError('forbidden', 'Anda tidak punya izin untuk menyimpan koneksi.', 403);
        }
        $data = Validator::make($item['payload'], [
            'value' => ['required', 'string', 'max:500'],
            'name' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:2000'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:30'],
        ])->validate();
        $r = app(CaptureScan::class)->handle($this->user(), $data + ['client_id' => $item['client_id']], $request);

        return ['status' => ($r['data']['duplicate'] ?? false) ? 'duplicate' : 'ok', 'result' => $r['data']];
    }

    private function read(array $payload): array
    {
        $ids = Validator::make($payload, ['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['integer']])->validate()['ids'] ?? null;
        $n = Notification::inbox($this->user()->id, $this->tenant()->id)->whereNull('read_at')
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))->update(['read_at' => now()]);

        return ['status' => 'ok', 'result' => ['updated' => $n]];
    }
}
