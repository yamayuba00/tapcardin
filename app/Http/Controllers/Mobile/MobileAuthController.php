<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\Auth\CardLogin;
use App\Actions\Auth\LoginUser;
use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Models\MobileToken;
use App\Models\User;
use App\Support\Mobile\MobileAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Autentikasi aplikasi native (tanpa cookie). Masuk lewat kartu NFC + kode akun atau Google (id_token dari SDK native),
 * lalu seluruh /api/* dipakai dengan `Authorization: Bearer`. Satu token = satu perangkat; bisa dicabut dari daftar perangkat.
 */
class MobileAuthController extends Controller
{
    /** GET /api/mobile/config — tanpa login: versi minimum, fitur, dan metode masuk. */
    public function config(): JsonResponse
    {
        return response()->json(['data' => [
            'min_version' => config('tapcard.mobile.min_version') ?: null,
            'latest_version' => config('tapcard.mobile.latest_version') ?: null,
            'login' => ['card' => true, 'google' => (bool) $this->googleAudiences()],
            'token_ttl_days' => MobileAuth::TTL_DAYS,
        ]])->header('Cache-Control', 'public, max-age=300');
    }

    /** POST /api/mobile/login/card {token, key|uid, code, device_name?, platform?} — kartu NFC + kode akun 6 angka. */
    public function card(Request $request, CardLogin $card): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[0-9A-Za-z]{10}$/'],
            'uid' => ['nullable', 'required_without:key', 'string', 'max:40'],
            'key' => ['nullable', 'required_without:uid', 'string', 'regex:/^[0-9a-f]{12}$/'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'device_name' => ['nullable', 'string', 'max:80'],
            'platform' => ['nullable', 'in:ios,android'],
        ], ['token.regex' => 'Kartu ini bukan kartu TapCard.', 'key.regex' => 'Kartu ini bukan kartu TapCard.', 'code.regex' => 'Kode akun terdiri dari 6 angka.']);

        return $this->issue($card->handle($data['token'], $data['uid'] ?? null, $data['key'] ?? null, $data['code']), $request);
    }

    /** POST /api/mobile/login/google {id_token, device_name?, platform?} — id_token dari Google Sign-In di aplikasi. */
    public function google(Request $request, LoginUser $login): JsonResponse
    {
        $data = $request->validate(['id_token' => ['required', 'string', 'max:4096'], 'device_name' => ['nullable', 'string', 'max:80'], 'platform' => ['nullable', 'in:ios,android']]);
        $audiences = $this->googleAudiences();
        abort_unless($audiences, 404);

        $res = Http::timeout(8)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $data['id_token']]);
        $claims = $res->successful() ? (array) $res->json() : [];
        $ok = $claims
            && in_array($claims['aud'] ?? null, $audiences, true)
            && in_array($claims['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            && filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && ! empty($claims['email']) && ! empty($claims['sub'])
            && (int) ($claims['exp'] ?? 0) > time();
        if (! $ok) {
            throw ValidationException::withMessages(['id_token' => 'Login Google tidak valid. Coba lagi.']);
        }
        $user = $login->userFor($claims['email'], $claims['name'] ?? null, $claims['sub']);

        return $this->issue($user, $request);
    }

    /** POST /api/mobile/logout — mencabut token perangkat ini. */
    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('mobile_token')?->update(['revoked_at' => now()]);

        return response()->json(null, 204);
    }

    /** GET /api/mobile/devices — perangkat aktif milik pengguna ("keluar dari semua perangkat"). */
    public function devices(Request $request): JsonResponse
    {
        $current = $request->attributes->get('mobile_token')?->id;

        return response()->json(['data' => MobileToken::where('user_id', $request->user()->id)->whereNull('revoked_at')->where('expires_at', '>', now())
            ->orderByDesc('last_used_at')->get()->map(fn (MobileToken $t) => [
                'id' => $t->id, 'device_id' => $t->device_id, 'device_name' => $t->device_name, 'platform' => $t->platform, 'app_version' => $t->app_version,
                'last_used_at' => $t->last_used_at?->toIso8601String(), 'current' => $t->id === $current, 'push' => $t->push_token !== null,
            ])->all()]);
    }

    /** DELETE /api/mobile/devices/{id} (atau `all` = semua kecuali perangkat ini). */
    public function revoke(Request $request, string $id): JsonResponse
    {
        $q = MobileToken::where('user_id', $request->user()->id)->whereNull('revoked_at');
        $current = $request->attributes->get('mobile_token')?->id;
        $id === 'all' ? $q->when($current, fn ($w) => $w->where('id', '!=', $current)) : $q->whereKey((int) $id);
        $n = $q->update(['revoked_at' => now()]);
        abort_if($id !== 'all' && $n === 0, 404);

        return response()->json(['data' => ['revoked' => $n]]);
    }

    /** POST /api/mobile/push-token {token, platform: fcm|apns} — token push perangkat ini (satu per perangkat). */
    public function push(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255'], 'platform' => ['required', 'in:fcm,apns']]);
        $row = $request->attributes->get('mobile_token') ?? throw new ApiError('token_required', 'Endpoint ini hanya untuk aplikasi (bearer token).', 400);
        // satu token push hanya milik satu perangkat (login ulang di HP yang sama tidak menggandakan)
        MobileToken::where('push_token', $data['token'])->whereKeyNot($row->id)->update(['push_token' => null, 'push_platform' => null]);
        $row->update(['push_token' => $data['token'], 'push_platform' => $data['platform']]);

        return response()->json(null, 204);
    }

    private function issue(User $user, Request $request): JsonResponse
    {
        if ($user->isBlocked()) {
            throw ValidationException::withMessages(['email' => 'Akun ini diblokir. Hubungi support TapCard.']);
        }
        $user->forceFill(['last_login_at' => now()])->save();
        ['token' => $token, 'row' => $row] = MobileAuth::issue($user, $request->input('device_name'), $request->input('platform'), $request->header('X-App-Version'), MobileAuth::deviceId($request));

        return response()->json(['data' => [
            'token' => $token, 'expires_at' => $row->expires_at->toIso8601String(),
            'user' => ['id' => $user->public_id, 'name' => $user->name, 'email' => $user->email],
        ]])->header('Cache-Control', 'no-store');
    }

    /** Client ID Google yang sah: web (GOOGLE_CLIENT_ID) + iOS/Android (TAPCARD_MOBILE_GOOGLE_CLIENT_IDS, dipisah koma). */
    private function googleAudiences(): array
    {
        return array_values(array_filter([config('services.google.client_id'), ...(array) config('tapcard.mobile.google_client_ids')]));
    }
}
