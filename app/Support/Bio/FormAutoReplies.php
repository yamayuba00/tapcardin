<?php

namespace App\Support\Bio;

use App\Actions\Cards\CardView;
use App\Mail\FormAutoReply;
use App\Models\EmailUnsubscribe;
use App\Models\Tenant;
use App\Support\Billing\PlanGate;
use App\Support\Hasher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Kirim balasan otomatis formulir (Pro+) — hanya ke email yang diisi pengunjung, maks. sekali per alamat per formulir
 * per hari (WIB), tidak pernah tanpa email / ke alamat yang sudah berhenti berlangganan, dan dibatasi per IP & per
 * workspace agar formulir tidak bisa dipakai untuk membanjiri kotak masuk orang lain.
 */
final class FormAutoReplies
{
    public const PER_IP_HOUR = 5;

    public const PER_TENANT_DAY = 300;

    /** @return bool true bila email diantrekan */
    public static function send(Tenant $tenant, CardView $view, array $form, ?string $email, ?string $name, string $ip, string $pageUrl): bool
    {
        $reply = $form['data']['autoreply'] ?? null;
        $email = $email ? mb_strtolower(trim($email)) : '';
        if (! ($reply['enabled'] ?? false) || $email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! PlanGate::allows($tenant, 'form_autoreply') || EmailUnsubscribe::has($email)) {
            return false;
        }
        $ipKey = 'autoreply-ip:'.Hasher::ip($ip);
        $tenantKey = 'autoreply-tenant:'.$tenant->id;
        if (RateLimiter::tooManyAttempts($ipKey, self::PER_IP_HOUR) || RateLimiter::tooManyAttempts($tenantKey, self::PER_TENANT_DAY)) {
            return false;
        }
        $today = now(BioBlocks::TIMEZONE);
        if (! Cache::add('autoreply:'.$form['id'].':'.hash('sha256', $email).':'.$today->toDateString(), 1, $today->copy()->endOfDay())) {
            return false; // alamat ini sudah dibalas hari ini untuk formulir ini
        }
        RateLimiter::hit($ipKey, 3600);
        RateLimiter::hit($tenantKey, 86400);

        Mail::to($email)->queue(new FormAutoReply(
            email: $email,
            ownerName: (string) ($view->profile['display_name'] ?? 'TapCard'),
            replySubject: $reply['subject'],
            replyBody: $reply['body'],
            formTitle: (string) ($form['data']['title'] ?? 'Formulir'),
            pageUrl: $pageUrl,
            respondentName: $name ? mb_substr($name, 0, 120) : null,
        ));

        return true;
    }
}
