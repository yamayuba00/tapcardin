<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Enums\CardStatus;
use App\Exceptions\ApiError;
use App\Http\Controllers\Workspace\WorkspaceController;
use App\Models\ProductEvent;
use App\Support\Mobile\MobileCards;
use App\Support\Mobile\MobileResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kartu pengguna (digital & fisik) untuk aplikasi native. Hanya kartu yang DIPEGANG pengguna; kartu orang lain = 404. */
class CardController extends WorkspaceController
{
    public function index(Request $request): JsonResponse
    {
        return MobileResponse::json($request, MobileCards::mine($this->user())->get()->map(fn ($c) => MobileCards::summary($c))->values()->all());
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return MobileResponse::json($request, MobileCards::detail(MobileCards::find($this->user(), $id)));
    }

    /** GET /cards/{id}/qr — QR yang berlaku sekarang (kartu digital Free berganti tiap periode: lihat `expires_at`). */
    public function qr(Request $request, string $id): JsonResponse
    {
        return MobileResponse::json($request, MobileCards::qr($this->activeCard($id)));
    }

    /** POST /cards/{id}/share {channel?} — target berbagi + catat peristiwa `card_shared` (sama dengan web). */
    public function share(Request $request, string $id): JsonResponse
    {
        $card = $this->activeCard($id);
        $data = $request->validate(['channel' => ['nullable', Rule::in(['copy', 'whatsapp', 'telegram', 'email', 'sms', 'linkedin', 'x', 'facebook', 'native', 'native_file', 'download', 'qr'])]]);
        ProductEvent::record('card_shared', $card->tenant_id, $this->user()->id, ['channel' => $data['channel'] ?? 'native', 'form' => $card->form, 'via' => 'mobile']);

        $link = MobileCards::link($card);
        $name = $card->profile?->display_name ?: $this->user()->name;
        $text = MobileCards::shareText($card, $this->user());
        $qr = MobileCards::qr($card);

        return MobileResponse::json($request, [
            'link' => $link,
            'qr' => ['url' => $qr['url'], 'payload' => $qr['payload'], 'expires_at' => $qr['expires_at']],
            'vcard_url' => $card->resolverUrl().'/vcard',
            'text' => $text,
            'whatsapp_url' => 'https://wa.me/?text='.rawurlencode($text),
            'sms_url' => 'sms:?&body='.rawurlencode($text),
            'email_url' => 'mailto:?subject='.rawurlencode("Kartu nama digital $name").'&body='.rawurlencode($text),
        ]);
    }

    /** Kartu yang bisa dibagikan: harus aktif (kartu dijeda/hilang tidak membuka profil). */
    private function activeCard(string $id)
    {
        $card = MobileCards::find($this->user(), $id);
        if ($card->status !== CardStatus::Active) {
            throw new ApiError('card_not_active', 'Kartu ini tidak aktif, jadi tidak bisa dibagikan.', 409);
        }

        return $card;
    }
}
