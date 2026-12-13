<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Actions\Cards\ActivateCard;
use App\Actions\Cards\ChangeCardStatus;
use App\Enums\CardStatus;
use App\Exceptions\ApiError;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Models\Card;
use App\Models\Tenant;
use App\Support\Mobile\MobileCards;
use App\Support\Mobile\MobileResponse;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Aksi kartu dari HP — membungkus Action yang sama dengan web (ChangeCardStatus, ActivateCard): aturan transisi, izin,
 * riwayat status, audit, webhook, dan penguncian kode aktivasi identik. Kartu orang lain = 404. Semua aksi idempoten:
 * mengulang aksi yang sudah berlaku mengembalikan kartu yang sama (200), bukan galat. Balasan = bentuk GET /cards/{id}.
 */
class CardActionController extends WorkspaceController
{
    public function __construct(private readonly ChangeCardStatus $status) {}

    /** POST /cards/{id}/lost — lapor hilang (kartu fisik). Kartu digital tidak bisa hilang: jeda saja. */
    public function lost(Request $request, string $id): JsonResponse
    {
        $card = $this->held($id);
        $this->access()->authorize('cards.manage.own', 'cards.status.*');
        if ($card->isDigital()) {
            throw new ApiError('card_digital', 'Kartu digital tidak bisa dilaporkan hilang. Jeda saja bila perlu.', 422);
        }
        $this->move($card, CardStatus::Lost, 'Dilaporkan hilang');

        return $this->respond($request, $card);
    }

    /** POST /cards/{id}/found — kartu hilang ditemukan: aktif lagi (alur web: hilang → aktif). */
    public function found(Request $request, string $id): JsonResponse
    {
        $card = $this->held($id);
        $this->access()->authorize('cards.manage.own', 'cards.status.*');
        if ($card->status !== CardStatus::Lost && $card->status !== CardStatus::Active) {
            throw new ApiError('card_not_lost', 'Kartu ini tidak sedang dilaporkan hilang.', 409);
        }
        $this->move($card, CardStatus::Active, 'Diaktifkan kembali');

        return $this->respond($request, $card);
    }

    /** POST /cards/{id}/pause — jeda kartu (profil tidak tampil saat di-tap/scan). */
    public function pause(Request $request, string $id): JsonResponse
    {
        $card = $this->held($id);
        $this->access()->authorize('cards.manage.own', 'cards.status.*');
        $this->move($card, CardStatus::Paused, 'Dijeda pemilik');

        return $this->respond($request, $card);
    }

    /** POST /cards/{id}/resume — aktifkan kartu yang dijeda. Kartu hilang memakai /found. */
    public function resume(Request $request, string $id): JsonResponse
    {
        $card = $this->held($id);
        $this->access()->authorize('cards.manage.own', 'cards.status.*');
        if ($card->status === CardStatus::Lost) {
            throw new ApiError('card_lost', 'Kartu ini dilaporkan hilang. Gunakan "ditemukan" untuk mengaktifkannya kembali.', 409);
        }
        $this->move($card, CardStatus::Active, 'Diaktifkan kembali');

        return $this->respond($request, $card);
    }

    /** PATCH /cards/{id} {label} — hanya nama panggilan kartu (satu-satunya bidang yang disunting pemilik di web). */
    public function update(Request $request, string $id): JsonResponse
    {
        $card = $this->held($id);
        $data = $request->validate(['label' => ['present', 'nullable', 'string', 'max:40']]);
        $label = isset($data['label']) ? trim($data['label']) : null;
        $card->update(['label' => $label === '' ? null : $label]);
        ChangeCardStatus::forget($card);

        return $this->respond($request, $card);
    }

    /**
     * POST /cards/{id}/activate {code?} — aktifkan kartu fisik yang dipegang ({id} = token kartu di QR/NFC). Pembeli tidak perlu kode;
     * selain itu kode aktivasi 8 karakter dari kemasan (5 salah = terkunci 1 jam). Aktivasi ulang kartu milik sendiri = 200 tanpa efek.
     */
    public function activate(Request $request, string $id, ActivateCard $activate): JsonResponse
    {
        $data = $request->validate(['code' => ['nullable', 'string', 'max:20']]);
        $user = $this->user();
        $existing = Card::acrossTenants()->where('card_token', $id)->first();
        if ($existing && $existing->status === CardStatus::Active && $existing->holder_user_id === $user->id) {
            return $this->respond($request, $existing, extra: ['already_active' => true]);
        }

        return $this->respond($request, $activate->handle($id, $user, $data['code'] ?? null), 200, ['already_active' => false]);
    }

    private function held(string $id): Card
    {
        return MobileCards::find($this->user(), $id);
    }

    /** Pindahkan status; sudah di tujuan = tidak ada yang dilakukan (idempoten), termasuk bila permintaan kembar menang lebih dulu. */
    private function move(Card $card, CardStatus $to, string $reason): void
    {
        if ($card->status === $to) {
            return;
        }
        try {
            $this->status->handle($card, $to, $reason);
        } catch (ApiError $e) {
            if ($e->errorCode === 'invalid_transition' && $card->fresh()?->status === $to) {
                return;
            }
            throw $e;
        }
    }

    /** Kartu segar → bentuk GET /cards/{id}. Dibaca di workspace pemilik kartu (aktivasi kartu perusahaan pindah tenant). */
    private function respond(Request $request, Card $card, int $status = 200, array $extra = []): JsonResponse
    {
        $fresh = Card::acrossTenants()->with(['profile', 'design'])->findOrFail($card->id);
        $tenant = $fresh->tenant_id ? Tenant::find($fresh->tenant_id) : null;
        $detail = fn () => MobileCards::detail($fresh);
        $data = $tenant ? app(CurrentTenant::class)->run($tenant, $detail) : $detail();

        return MobileResponse::json($request, $data, $extra, $status);
    }
}
