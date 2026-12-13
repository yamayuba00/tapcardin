<?php

namespace App\Support\Mobile;

use App\Actions\Cards\CardView;
use App\Actions\Leads\CaptureScan;
use App\Exceptions\ApiError;
use App\Models\User;
use App\Support\Contacts\ContactTypes;
use Illuminate\Support\Facades\Storage;

/**
 * Pratinjau kartu orang lain yang baru dibaca aplikasi (URL / token / kode TC-XXXX-XXXX). Hanya membaca CardView
 * (cache resolver) — TIDAK mencatat tap dan tidak menyimpan apa pun; menyimpan lewat `scan/save` (CaptureScan).
 */
final class ScanPreview
{
    public static function of(string $value, User $user): array
    {
        $token = CaptureScan::tokenFrom($value);
        if ($token === null) {
            $url = filter_var(trim($value), FILTER_VALIDATE_URL) ? trim($value) : null;

            return ['kind' => 'external', 'saveable' => true, 'needs_name' => true, 'value' => $value, 'url' => $url];
        }
        $view = CardView::cached($token) ?? throw new ApiError('card_not_found', 'Kartu TapCard ini tidak dikenal. Periksa kodenya lagi.', 404);

        $own = $view->holderUserId === $user->id;
        $live = $view->status === 'active' && $view->profile !== null && ! $view->tenantSuspended && ! $view->expired();
        $base = ['kind' => 'tapcard', 'token' => $view->token, 'tap_url' => config('tapcard.resolver_url').'/c/'.$view->token,
            'own_card' => $own, 'saveable' => $live && ! $own];
        if (! $live) {
            return $base + ['state' => 'inactive', 'preview' => null];
        }
        $p = $view->profile;

        return $base + ['state' => 'profile', 'preview' => [
            'name' => $p['display_name'], 'title' => $p['title'], 'company' => $p['company'], 'bio' => $p['bio'],
            'avatar_url' => $p['avatar_path'] ? Storage::disk('public')->url($p['avatar_path']) : null,
            // hanya bidang yang memang tampil di halaman publik kartu itu (is_visible) dan bukan gambar
            'contacts' => array_values(array_map(
                fn ($f) => ['type' => $f['type'], 'label' => $f['label'], 'value' => $f['value']],
                array_filter($view->fields, fn ($f) => ($t = ContactTypes::get($f['type'])) && $t['action'] !== 'image'),
            )),
        ]];
    }
}
