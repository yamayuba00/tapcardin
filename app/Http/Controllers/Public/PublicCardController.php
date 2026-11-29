<?php

namespace App\Http\Controllers\Public;

use App\Actions\Cards\CardView;
use App\Actions\Cards\ShareQr;
use App\Actions\Events\EventForCard;
use App\Actions\Leads\CreateConnection;
use App\Enums\CardStatus;
use App\Enums\LeadSource;
use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SpaController;
use App\Jobs\RecordBioClick;
use App\Models\Card;
use App\Models\ProductEvent;
use App\Models\ProfileField;
use App\Models\Tap;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Bio\BioBlocks;
use App\Support\CardPeriod;
use App\Support\Contacts\ContactTypes;
use App\Support\Contacts\ContactValue;
use App\Support\Crockford;
use App\Support\Hasher;
use App\Support\Phone;
use App\Support\Qr\SvgRenderer;
use App\Support\UserAgent;
use App\Support\VCard;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PublicCardController extends Controller
{
    /**
     * GET /c/{token}/vcard — tombol "Simpan ke Kontak HP": vCard 3.0 inline (TRD §10.1). iOS langsung menampilkan
     * layar "Kontak Baru"; Android hanya bisa lewat file .vcf (Chrome memaksa CATEGORY_BROWSABLE, form kontak bawaan
     * tidak bisa dibuka dari web) — halaman profil menampilkan petunjuk dulu sebelum mengunduh.
     */
    public function vcard(Request $request, string $token): Response
    {
        $view = self::activeView($token);
        $p = $view->profile;

        $vcard = (new VCard($p['display_name']))->org($p['company'])->title($p['title']);
        foreach ($view->fields as $f) {
            if (! $f['in_vcard']) {
                continue;
            }
            $type = ContactTypes::get($f['type']);
            if (! $type) {
                continue;
            }
            match ($type['vcard']) {
                'tel' => $vcard->phone($f['value'], str_starts_with($f['type'], 'whatsapp') ? 'CELL,WHATSAPP' : 'CELL'),
                'email' => $vcard->email($f['value']),
                'url', 'social' => $vcard->url(ContactValue::href($type, $f['value'], $f['meta'] ?? []) ?? $f['value']),
                'adr' => $vcard->address($f['value']),
                default => null,
            };
        }
        $vcard->note('Profil: '.config('tapcard.resolver_url').'/c/'.$view->token);
        if ($p['vcard_photo_path'] && Storage::disk('public')->exists($p['vcard_photo_path'])) {
            $vcard->photoJpeg(Storage::disk('public')->get($p['vcard_photo_path']));
        }

        $this->markSavedContact($request, $view);

        return response($vcard->render(), 200, [
            'Content-Type' => 'text/vcard; charset=utf-8',
            'Content-Disposition' => $vcard->contentDisposition(),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** POST /api/c/{token}/connect — Tukar Kontak → lead (AFD F-08, BSD §8.4 contoh). */
    public function connect(Request $request, string $token, CurrentTenant $current, CreateConnection $create): JsonResponse
    {
        $view = self::activeView($token);
        abort_unless($view->profile['show_exchange_form'] ?? false, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'whatsapp' => ['nullable', 'string', 'max:32', 'required_without:email'],
            'email' => ['nullable', 'email:rfc', 'max:190', 'required_without:whatsapp'],
            'company' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'consent' => ['accepted'],
            'website' => ['nullable', 'string'],  // honeypot
            't' => ['nullable', 'string'],        // waktu render form (terenkripsi)
        ], [
            'whatsapp.required_without' => 'Isi WhatsApp atau email.',
            'email.required_without' => 'Isi WhatsApp atau email.',
            'consent.accepted' => 'Centang persetujuan untuk melanjutkan.',
        ]);

        if ($data['whatsapp'] ?? null) {
            if (! Phone::toE164($data['whatsapp'])) {
                return response()->json(['error' => ['code' => 'validation_failed', 'message' => 'Nomor WhatsApp belum valid.', 'fields' => ['whatsapp' => 'Nomor WhatsApp belum valid.']]], 422);
            }
        }

        // Spam → sukses palsu tanpa menyimpan agar bot tidak belajar (AFD F-08).
        if (! empty($data['website']) || self::tooFast($data['t'] ?? null)) {
            return response()->json(['data' => ['status' => 'sent']], 201);
        }

        $tenant = Tenant::findOrFail($view->tenantId);
        $current->run($tenant, function () use ($create, $data, $view, $tenant) {
            $eventId = EventForCard::at($tenant->id, $view->cardId, $view->holderUserId, now())?->id;
            try {
                $create->handle([
                    'name' => $data['name'],
                    'phone' => $data['whatsapp'] ?? null,
                    'email' => $data['email'] ?? null,
                    'company' => $data['company'] ?? null,
                    'note' => $data['note'] ?? null,
                    'consent' => true,
                ], LeadSource::ExchangeForm, $view->holderUserId, ['card_id' => $view->cardId, 'event_id' => $eventId]);
            } catch (ApiError $e) {
                // Batas paket pemilik tidak boleh membuat pengunjung gagal; cukup dicatat sebagai peringatan.
                Log::warning('Tukar Kontak tidak disimpan: '.$e->getMessage(), ['tenant_id' => $tenant->id, 'code' => $e->errorCode]);
            }
            ProductEvent::record('connect_submitted', $tenant->id, null, ['card' => $view->token]);
        });

        return response()->json(['data' => ['status' => 'sent']], 201);
    }

    /** GET /c/{token}/l/{field} — redirect tautan + hitung klik. */
    public function link(Request $request, string $token, string $field): RedirectResponse
    {
        $view = self::activeView($token);
        $f = collect($view->fields)->firstWhere('id', $field);
        abort_if($f === null, 404);

        ProfileField::withoutGlobalScope(TenantScope::class)->where('public_id', $field)->increment('click_count');
        self::recordClick($request, $view, 'f:'.$field);

        $type = ContactTypes::get($f['type']);
        $target = $type ? ContactValue::href($type, $f['value'], $f['meta'] ?? []) : null;
        abort_if($target === null, 404); // salin/teks saja: tidak ada tujuan

        return redirect()->away($target);
    }

    /**
     * GET /c/{token}/b/{block}/{item?} — klik tombol / petak / ikon sosial / produk / peta di bio link → tujuan blok itu
     * (dibaca dari blok tersimpan yang sedang tampil, bukan dari parameter) + catat klik untuk analitik lanjutan.
     */
    public function block(Request $request, string $token, string $block, ?string $item = null): RedirectResponse
    {
        $view = self::activeView($token);
        $b = collect($view->liveBlocks() ?? [])->firstWhere('id', $block);
        abort_if($b === null, 404);
        $p = BioBlocks::present($b['id'], $b['type'], $b['data']);
        $i = $item === null ? null : (int) $item;
        $target = match ($b['type']) {
            'button', 'image' => $i === null ? ($p['url'] ?? null) : null,
            'map' => $i === null ? ($p['open_url'] ?? null) : null,
            'grid', 'social' => $i === null ? null : ($p['items'][$i]['url'] ?? null),
            'product' => $i === null ? null : ($p['items'][$i]['order_url'] ?? null),
            default => null,
        };
        abort_if(! is_string($target) || ! preg_match('#^(https?://|mailto:|tel:)#i', $target), 404);
        self::recordClick($request, $view, $i === null ? $block : "$block:$i");

        return redirect()->away($target);
    }

    /** Klik dihitung sekali per pengunjung per tujuan per 30 menit; bot & pratinjau link diabaikan (sama dengan tap). */
    private static function recordClick(Request $request, CardView $view, string $target): void
    {
        if (! $view->tenantId || UserAgent::isBot($request->userAgent())) {
            return;
        }
        $seen = 'click:seen:'.$view->cardId.':'.$target.':'.Hasher::ip($request->ip().'|'.$request->userAgent());
        if (Cache::add($seen, 1, now()->addMinutes(30))) {
            RecordBioClick::dispatch($view->tenantId, $view->cardId, $target, now()->toIso8601String());
        }
    }

    /** SVG QR kartu (dipakai layar QC & preview). Kartu digital Free: QR periode berjalan, jadi cache singkat. */
    public function qr(string $token): Response
    {
        $card = Card::acrossTenants()->where('card_token', $token)->firstOrFail();
        // kartu hilang, dijeda, atau dicabut: QR tidak ditampilkan sama sekali (kartu belum diaktifkan tetap bisa dipindai untuk aktivasi)
        abort_if(in_array($card->status, [CardStatus::Lost, CardStatus::Paused, CardStatus::Revoked], true) || CardPeriod::expired($card->valid_until), 404);
        $rotating = ShareQr::rotationDays($card) !== null;

        return response(SvgRenderer::forUrl(ShareQr::url($card)), 200, [
            'Content-Type' => 'image/svg+xml', 'Cache-Control' => $rotating ? 'private, max-age=300' : 'public, max-age=300',
        ]);
    }

    /** POST /api/shortcode — kode pendek 8 karakter → token kartu (P-06). */
    public function shortCode(Request $request): JsonResponse
    {
        $code = Crockford::normalize((string) $request->input('code'));
        $token = Crockford::isValid($code)
            ? Cache::remember("short:$code", 86400, fn () => Card::acrossTenants()->where('short_code', $code)->value('card_token'))
            : null;
        if (! $token) {
            throw new ApiError('shortcode_unknown', 'Kode belum dikenali. Periksa lagi 8 karakter di kartu.', 404);
        }

        return response()->json(['data' => ['token' => $token]]);
    }

    /** GET /api/handle/{handle} — tautan profil personal (WS-07): kartu aktif terbaru pengguna. */
    public function handle(string $handle): JsonResponse
    {
        $token = self::tokenForHandle($handle);
        if (! $token) {
            throw new ApiError('handle_unknown', 'Profil tidak ditemukan.', 404);
        }

        return response()->json(['data' => ['token' => $token]]);
    }

    /** GET tap.{base}/@{handle} — tautan pendek yang mudah diingat & dibagikan → bio kartu (dicatat sebagai `link`). */
    public function handleRedirect(string $handle, SpaController $spa): Response|RedirectResponse
    {
        $token = self::tokenForHandle($handle);

        // tidak dikenal → shell SPA (halaman "Profil tidak ditemukan") dengan status 404, bukan halaman error polos
        return $token ? redirect('/c/'.$token.'?src=link', 302) : $spa->render([], null, 404);
    }

    private static function tokenForHandle(string $handle): ?string
    {
        $user = User::where('handle', strtolower($handle))->whereNull('blocked_at')->first();

        return $user ? Card::forHandle($user)?->card_token : null;
    }

    /** Kartu aktif dengan profil (resolver publik); dipakai juga oleh PublicFormController. */
    public static function activeView(string $token): CardView
    {
        $view = CardView::cached($token);
        abort_if($view === null || $view->status !== 'active' || $view->profile === null || $view->tenantSuspended || $view->expired(), 404);

        return $view;
    }

    /** Tandai tap terakhir pengunjung ini sebagai "simpan kontak" (metrik PRD §6). */
    private function markSavedContact(Request $request, CardView $view): void
    {
        $visitor = Hasher::visitor($request->ip(), $request->userAgent(), now('Asia/Jakarta')->toDateString());
        Tap::withoutGlobalScope(TenantScope::class)
            ->where('card_id', $view->cardId)->where('visitor_hash', $visitor)
            ->where('created_at', '>', now()->subHours(6))
            ->orderByDesc('created_at')->limit(1)
            ->get()->each(fn (Tap $t) => Tap::withoutGlobalScope(TenantScope::class)
            ->where('id', $t->id)->where('created_at', $t->created_at)->update(['saved_contact' => true]));
        ProductEvent::record('vcard_downloaded', $view->tenantId, null, ['card' => $view->token]);
    }

    /** Kiriman < 2 detik setelah form dirender dianggap bot (TRD §11). */
    public static function tooFast(?string $t): bool
    {
        try {
            return $t === null || (time() - (int) Crypt::decryptString($t)) < 2;
        } catch (Throwable) {
            return true;
        }
    }
}
