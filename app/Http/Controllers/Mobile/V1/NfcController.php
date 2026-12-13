<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Enums\CardStatus;
use App\Exceptions\ApiError;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Models\AuditLog;
use App\Models\Card;
use App\Support\Audit;
use App\Support\Hasher;
use App\Support\Mobile\MobileCards;
use App\Support\Mobile\MobileResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Tulis chip NFC dari HP, dengan pengaman: fitur harus menyala (`tapcard.mobile.nfc_write`), kartu fisik AKTIF milik pemegang,
 * paling banyak `nfc_write_per_day` sesi per kartu per 24 jam, dan tiap sesi diaudit (`card.nfc_write_session`). URL berkunci chip
 * (`?k=`) hanya dilepas di write-session. Sesi = token bertanda tangan tanpa penyimpanan (berlaku 10 menit); konfirmasi diaudit
 * (`card.nfc_write_confirmed`) dan idempoten. UID chip opsional: bila dikirim dan kartu belum punya UID, diikat (lihat bindUid).
 */
class NfcController extends WorkspaceController
{
    private const TTL_MINUTES = 10;

    /** POST /cards/{id}/nfc/write-session */
    public function writeSession(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $card = $this->writable($id);
        $cap = max(1, (int) config('tapcard.mobile.nfc_write_per_day'));

        $out = Cache::lock('mobile:nfc-cap:'.$card->id, 10)->block(5, function () use ($card, $cap, $request) {
            $used = $this->sessionsSince($card);
            if ($used >= $cap) {
                throw new ApiError('nfc_write_limit', "Batas tulis chip tercapai ($cap kali per 24 jam untuk kartu ini). Coba lagi nanti.", 429, ['limit' => $cap]);
            }
            $nonce = Str::random(12);
            $expires = now()->addMinutes(self::TTL_MINUTES);
            Audit::tenant($card->tenant_id, 'card.nfc_write_session', $card, null, ['nonce' => $nonce, 'device_id' => $request->attributes->get('device_id')]);

            return [$this->sign($card, $nonce, $expires->getTimestamp()), $expires, $cap - $used - 1];
        });
        [$session, $expires, $remaining] = $out;

        return MobileResponse::json($request, [
            'url' => $card->chipUrl(), 'key_included' => true, 'expires_at' => $expires->toIso8601String(), 'session' => $session,
        ], ['remaining_today' => $remaining, 'limit_per_day' => $cap], 200);
    }

    /**
     * POST /cards/{id}/nfc/write-confirm {session, uid?} — aplikasi memberi tahu chip sudah ditulis & diverifikasi.
     * `uid` (hex dari chip, opsional): bila kartu belum punya UID tercatat, UID diikat ke kartu (sama dengan stasiun encode) agar
     * kartu hanya sah dengan chip itu; bila sudah tercatat dan BERBEDA → 409 `uid_mismatch` (chip bukan milik kartu ini).
     */
    public function writeConfirm(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $card = $this->writable($id);
        $data = $request->validate(['session' => ['required', 'string', 'max:200'], 'uid' => ['nullable', 'string', 'max:40']]);
        $nonce = $this->verify($card, $data['session']);
        $bound = isset($data['uid']) ? $this->bindUid($card, $data['uid']) : null;

        $already = AuditLog::where('action', 'card.nfc_write_confirmed')->where('subject_type', 'Card')->where('subject_id', $card->id)
            ->where('created_at', '>=', now()->subDay())->get()->contains(fn ($row) => ($row->after['nonce'] ?? null) === $nonce);
        if (! $already) {
            Audit::tenant($card->tenant_id, 'card.nfc_write_confirmed', $card, null, ['nonce' => $nonce, 'device_id' => $request->attributes->get('device_id'), 'uid_bound' => $bound === 'bound']);
        }

        return MobileResponse::json($request, ['confirmed' => true, 'already_confirmed' => $already, 'uid' => $bound]);
    }

    /** @return 'bound'|'same' 'bound' = UID baru diikat; 'same' = sudah tercatat dan cocok. */
    private function bindUid(Card $card, string $raw): string
    {
        $uid = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $raw));
        if (strlen($uid) < 8) {
            throw new ApiError('uid_invalid', 'UID chip tidak terbaca.', 422);
        }
        $hash = Hasher::uid($uid);
        if ($card->chip_uid_hash) {
            if (! hash_equals((string) $card->chip_uid_hash, $hash)) {
                throw new ApiError('uid_mismatch', 'Chip ini berbeda dari chip yang tercatat untuk kartu ini. Hubungi dukungan bila chip diganti.', 409);
            }

            return 'same';
        }
        if (Card::acrossTenants()->where('chip_uid_hash', $hash)->where('id', '!=', $card->id)->exists()) {
            throw new ApiError('uid_duplicate', 'Chip ini sudah tercatat untuk kartu lain.', 409);
        }
        $card->forceFill(['chip_uid_hash' => $hash, 'chip_uid_enc' => Crypt::encryptString($uid), 'encoded_at' => $card->encoded_at ?? now()])->save();

        return 'bound';
    }

    private function ensureEnabled(): void
    {
        if (! config('tapcard.mobile.nfc_write')) {
            throw new ApiError('nfc_write_disabled', 'Menulis chip dari aplikasi belum diaktifkan.', 403);
        }
    }

    /** Kartu fisik aktif milik pemegang (hilang/dijeda/dicabut ditolak). */
    private function writable(string $id): Card
    {
        $card = MobileCards::find($this->user(), $id);
        if ($card->isDigital()) {
            throw new ApiError('card_digital', 'Kartu digital tidak punya chip NFC.', 422);
        }
        if ($card->status !== CardStatus::Active) {
            throw new ApiError('card_not_active', 'Hanya kartu yang aktif yang bisa ditulis ke chip.', 409);
        }

        return $card;
    }

    private function sessionsSince(Card $card): int
    {
        return AuditLog::where('action', 'card.nfc_write_session')->where('subject_type', 'Card')->where('subject_id', $card->id)
            ->where('created_at', '>=', now()->subDay())->count();
    }

    private function sign(Card $card, string $nonce, int $exp): string
    {
        $payload = implode('.', [$card->id, $this->user()->id, $exp, $nonce]);

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=').'.'.substr(hash_hmac('sha256', $payload, (string) config('app.key')), 0, 32);
    }

    /** @return string nonce sesi */
    private function verify(Card $card, string $session): string
    {
        $invalid = new ApiError('nfc_session_invalid', 'Sesi tulis NFC tidak valid atau sudah kedaluwarsa. Minta sesi baru.', 422);
        [$b64, $sig] = array_pad(explode('.', $session, 2), 2, '');
        $payload = base64_decode(strtr($b64, '-_', '+/'), true) ?: '';
        if (! hash_equals(substr(hash_hmac('sha256', $payload, (string) config('app.key')), 0, 32), $sig)) {
            throw $invalid;
        }
        $parts = explode('.', $payload);
        if (count($parts) !== 4 || (int) $parts[0] !== $card->id || (int) $parts[1] !== $this->user()->id || (int) $parts[2] < now()->getTimestamp()) {
            throw $invalid;
        }

        return $parts[3];
    }
}
