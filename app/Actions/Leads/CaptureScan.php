<?php

namespace App\Actions\Leads;

use App\Actions\Cards\CardView;
use App\Enums\LeadSource;
use App\Enums\TapSource;
use App\Exceptions\ApiError;
use App\Http\Resources\Present;
use App\Jobs\RecordTap;
use App\Jobs\TapContext;
use App\Models\Card;
use App\Models\Connection;
use App\Models\ProductEvent;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\Crockford;
use App\Support\Notify;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Mode Reader (AFD F-09): pemilik menyimpan kartu orang lain yang dibaca lewat NFC, kamera QR, atau kode pendek.
 *  - kartu TapCard aktif → koneksi `scan_tapcard` diisi dari bio kartu itu + pemiliknya diberi tahu ("{Nama} menyimpan Anda");
 *  - URL/teks lain → koneksi `scan_external` dengan nama yang diketik pengguna.
 * Dipakai `POST /api/scans` (web) dan `/api/mobile/v1/scan/save` & `/sync` (aplikasi native). Idempoten dengan `client_id` (7 hari).
 */
final class CaptureScan
{
    public function __construct(private readonly CreateConnection $create, private readonly CurrentTenant $current) {}

    /**
     * @param  array{value:string, name?:?string, note?:?string, tags?:?array, client_id?:?string}  $data  sudah divalidasi
     * @return array{status:int, data:array}
     */
    public function handle(User $user, array $data, Request $request): array
    {
        $tenantId = $this->current->require()->id;
        $doneKey = ($data['client_id'] ?? null) ? 'scan:done:'.$tenantId.':'.$data['client_id'] : null;
        if ($doneKey && ($known = Cache::get($doneKey)) && ($seen = Connection::where('public_id', $known)->first())) {
            return ['status' => 200, 'data' => ['kind' => 'replay', 'duplicate' => true, 'connection' => Present::connection($seen->load('stage'))]];
        }
        $refs = ['event_id' => $this->activeEventId($user)];
        $view = ($token = self::tokenFrom($data['value'])) ? CardView::cached($token) : null;

        if ($view) {
            if ($view->holderUserId === $user->id) {
                throw new ApiError('own_card', 'Ini kartu Anda sendiri.');
            }
            if ($view->status !== 'active' || ! $view->profile || $view->tenantSuspended) {
                throw new ApiError('card_inactive', 'Kartu ini sedang tidak aktif, jadi datanya tidak bisa disimpan.');
            }
            $p = $view->profile;
            ['connection' => $c, 'duplicate' => $dup] = $this->create->handle([
                'name' => $p['display_name'], 'company' => $p['company'], 'job_title' => $p['title'],
                'email' => $view->primary('email')['value'] ?? null,
                'phone' => $view->primary('phone', 'whatsapp')['value'] ?? null,
                'note' => $data['note'] ?? null, 'tags' => $data['tags'] ?? [],
                'external_url' => config('tapcard.resolver_url').'/c/'.$view->token,
            ], LeadSource::ScanTapcard, $user->id, $refs + [
                'counterpart_user_id' => $view->holderUserId, 'counterpart_card_id' => $view->cardId,
            ]);
            if ($view->tenantId) {
                RecordTap::dispatch($view->tenantId, $view->cardId, TapContext::fromRequest($request, source: TapSource::App));
            }
            if (! $dup && $view->holderUserId) {
                Notify::user($view->holderUserId, $view->tenantId, 'saved_back', [
                    'name' => $user->name, 'card' => $this->myCardToken($user), 'by' => $user->public_id,
                ]);
            }
            ProductEvent::record('scan_completed', $tenantId, $user->id, ['kind' => 'tapcard']);

            $doneKey && Cache::put($doneKey, $c->public_id, now()->addDays(7));

            return ['status' => $dup ? 200 : 201, 'data' => [
                'kind' => 'tapcard', 'duplicate' => $dup, 'connection' => Present::connection($c->load('stage')),
            ]];
        }

        if ($token) {
            throw new ApiError('card_not_found', 'Kartu TapCard ini tidak dikenal. Periksa kodenya lagi.', 404);
        }
        // Bukan TapCard: simpan apa adanya, nama wajib diisi pengguna (AFD F-09 cabang EXT)
        if (empty($data['name'])) {
            throw new ApiError('name_required', 'Ini bukan kartu TapCard. Isi nama orangnya untuk menyimpan sebagai koneksi.', 422, ['external' => true]);
        }
        $url = filter_var($data['value'], FILTER_VALIDATE_URL) ? $data['value'] : null;
        ['connection' => $c, 'duplicate' => $dup] = $this->create->handle([
            'name' => $data['name'], 'external_url' => $url,
            'note' => trim(($url ? '' : "Hasil scan: {$data['value']}\n").($data['note'] ?? '')) ?: null,
            'tags' => $data['tags'] ?? [],
        ], LeadSource::ScanExternal, $user->id, $refs);
        ProductEvent::record('scan_completed', $tenantId, $user->id, ['kind' => 'external']);

        $doneKey && Cache::put($doneKey, $c->public_id, now()->addDays(7));

        return ['status' => 201, 'data' => [
            'kind' => 'external', 'duplicate' => $dup, 'connection' => Present::connection($c->load('stage')),
        ]];
    }

    /** Token kartu dari URL TapCard (`/c/{token}`), token polos, atau kode pendek (`TC·7K2M-9QXP`). */
    public static function tokenFrom(string $value): ?string
    {
        $v = trim($value);
        $host = parse_url(config('tapcard.resolver_url'), PHP_URL_HOST);
        if (preg_match('#^https?://([^/:]+)(?::\d+)?/c/([0-9A-Za-z]{10})(?:[/?\#]|$)#', $v, $m)) {
            return strcasecmp($m[1], $host) === 0 ? $m[2] : null;
        }
        if (preg_match('/^[0-9A-Za-z]{10}$/', $v) && preg_match('/[a-z]/', $v)) {
            return $v; // token base62 (punya huruf kecil, jadi tidak tertukar dengan kode pendek)
        }
        $code = Crockford::normalize($v);
        if (strlen($code) === 8) {
            return Card::acrossTenants()->where('short_code', $code)->value('card_token');
        }

        return null;
    }

    private function activeEventId(User $user): ?int
    {
        $m = TenantMember::where('user_id', $user->id)->where('status', 'active')->first();

        return $m?->active_event_until?->isFuture() ? $m->active_event_id : null;
    }

    /** Kartu aktif pemindai (untuk tombol Simpan balik di pihak lain). */
    private function myCardToken(User $user): ?string
    {
        return Card::acrossTenants()->where('holder_user_id', $user->id)->where('status', 'active')
            ->orderBy('activated_at')->value('card_token');
    }
}
