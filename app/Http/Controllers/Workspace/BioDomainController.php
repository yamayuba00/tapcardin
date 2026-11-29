<?php

namespace App\Http\Controllers\Workspace;

use App\Enums\TenantType;
use App\Exceptions\ApiError;
use App\Jobs\VerifyDomain;
use App\Models\Card;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Support\Audit;
use App\Support\Billing\DigitalTiers;
use App\Support\Billing\PlanGate;
use App\Support\Domains\BioDomains;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Domain sendiri bio link (Pro+, workspace personal): satu domain → profil publik satu kartu. Alur sama dengan domain
 * kustom perusahaan: tambah → pasang TXT `_tapcard.{domain}` + CNAME ke `tap.{base}` → Periksa (antrean) → aktif.
 * Sertifikat TLS terbit otomatis saat kunjungan pertama (Caddy on-demand, /internal/caddy-ask).
 */
class BioDomainController extends WorkspaceController
{
    /** GET /api/bio-domain */
    public function show(): JsonResponse
    {
        $tenant = $this->tenant();
        $d = $this->current();

        return response()->json(['data' => [
            'domain' => $d ? $this->present($d) : null,
            'available' => $tenant->type === TenantType::Personal,
            'allowed' => $tenant->type === TenantType::Personal && PlanGate::allows($tenant, 'bio_domain'),
            'unlock' => DigitalTiers::unlockFeature('bio_domain'),
            'cards' => $this->cards()->map(fn (Card $c) => ['token' => $c->card_token, 'label' => $c->label ?: 'Kartu '.$c->formattedShortCode(), 'digital' => $c->isDigital()])->values(),
            'target' => 'tap.'.config('tapcard.base_domain'),
        ]]);
    }

    /** POST /api/bio-domain {domain, card} */
    public function store(Request $request): JsonResponse
    {
        $tenant = $this->gate();
        $data = $request->validate(['domain' => ['required', 'string', 'max:190'], 'card' => ['required', 'string', 'size:10']]);
        $domain = BioDomains::normalize($data['domain']);
        $request->merge(['domain' => $domain])->validate([
            'domain' => ['regex:/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', Rule::unique('tenant_domains', 'domain')],
        ], ['domain.regex' => 'Tulis nama domain saja, mis. kartu.namaanda.com.', 'domain.unique' => 'Domain ini sudah dipakai.']);
        if (BioDomains::reserved($domain)) {
            throw ValidationException::withMessages(['domain' => 'Domain TapCard tidak bisa dipakai sebagai domain sendiri.']);
        }
        if ($this->current()) {
            throw new ApiError('bio_domain_exists', 'Anda sudah punya domain sendiri. Hapus dulu untuk mengganti.', 409);
        }
        $card = $this->card($data['card']);
        $d = TenantDomain::create(['tenant_id' => $tenant->id, 'card_id' => $card->id, 'domain' => $domain, 'verify_token' => Str::random(32), 'created_by' => null]);
        BioDomains::forget($domain);
        Audit::tenant($tenant->id, 'bio_domain.added', $d, null, ['domain' => $domain]);

        return response()->json(['data' => $this->present($d->fresh())], 201);
    }

    /** PATCH /api/bio-domain {card} — ganti kartu yang disajikan. */
    public function update(Request $request): JsonResponse
    {
        $this->gate();
        $d = $this->current() ?? abort(404);
        $card = $this->card($request->validate(['card' => ['required', 'string', 'size:10']])['card']);
        $d->update(['card_id' => $card->id]);
        BioDomains::forget($d->domain);

        return response()->json(['data' => $this->present($d->fresh())]);
    }

    /** POST /api/bio-domain/verify — cek TXT di antrean (202); hasilnya muncul saat halaman memuat ulang. */
    public function verify(): JsonResponse
    {
        $this->gate();
        $d = $this->current() ?? abort(404);
        Cache::put(VerifyDomain::checkingKey($d->id), true, 120);
        VerifyDomain::dispatch($d->id);

        return response()->json(['data' => $this->present($d->fresh())], 202);
    }

    /** DELETE /api/bio-domain — selalu boleh (juga setelah paket turun). */
    public function destroy(): JsonResponse
    {
        $this->owner();
        $d = $this->current() ?? abort(404);
        BioDomains::forget($d->domain);
        Audit::tenant($this->tenant()->id, 'bio_domain.removed', $d, ['domain' => $d->domain]);
        $d->delete();

        return response()->json(null, 204);
    }

    private function owner(): void
    {
        abort_unless($this->tenant()->owner_user_id === $this->user()->id, 403);
    }

    private function gate(): Tenant
    {
        $this->owner();
        $tenant = $this->tenant();
        if ($tenant->type !== TenantType::Personal) {
            throw new ApiError('bio_domain_company', 'Workspace perusahaan memakai Domain kustom workspace (diatur bersama tim TapCard).', 403);
        }
        PlanGate::require($tenant, 'bio_domain');

        return $tenant;
    }

    /** Domain bio milik workspace ini (isolasi tenant eksplisit: tenant_domains tidak memakai TenantScope). */
    private function current(): ?TenantDomain
    {
        return TenantDomain::where('tenant_id', $this->tenant()->id)->whereNotNull('card_id')->first();
    }

    /** @return Collection<int, Card> */
    private function cards(): Collection
    {
        return Card::where('holder_user_id', $this->user()->id)->whereIn('status', ['active', 'paused', 'lost'])->orderBy('id')->get();
    }

    private function card(string $token): Card
    {
        return $this->cards()->firstWhere('card_token', $token)
            ?? throw ValidationException::withMessages(['card' => 'Pilih kartu Anda yang aktif.']);
    }

    private function present(TenantDomain $d): array
    {
        $tenant = $this->tenant();
        $card = Card::find($d->card_id);

        return [
            'domain' => $d->domain,
            'status' => $d->status,
            'serving' => $d->status === 'active' && BioDomains::allowed($tenant),
            'plan_lost' => ! PlanGate::allows($tenant, 'bio_domain'),
            'checking' => Cache::has(VerifyDomain::checkingKey($d->id)),
            'url' => 'https://'.$d->domain,
            'card' => $card ? ['token' => $card->card_token, 'label' => $card->label ?: 'Kartu '.$card->formattedShortCode(), 'url' => $card->resolverUrl()] : null,
            'dns' => [
                ['type' => 'TXT', 'name' => $d->txtName(), 'value' => $d->txtValue(), 'purpose' => 'Bukti kepemilikan domain'],
                ['type' => 'CNAME', 'name' => $d->domain, 'value' => 'tap.'.config('tapcard.base_domain'), 'purpose' => 'Arahkan domain ke TapCard'],
            ],
            'verified_at' => $d->verified_at?->toIso8601String(),
            'last_checked_at' => $d->last_checked_at?->toIso8601String(),
            'last_error' => $d->last_error,
        ];
    }
}
