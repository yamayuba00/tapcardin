<?php

use App\Models\Card;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

/**
 * Token kartu untuk tes e2e (CI & lokal) setelah db:seed + DummyAccountSeeder → baris `E2E_CARD=… E2E_OTHER_CARD=…`.
 *   eval "$(php scripts/e2e-tokens.php)"   (atau tulis ke $GITHUB_ENV)
 * E2E_CARD = kartu aktif milik Rina (akun demo); E2E_OTHER_CARD = kartu aktif orang lain (kosong bila tidak ada → tes scan dilewati).
 */
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (app()->isProduction()) {
    fwrite(STDERR, "Menolak: APP_ENV=production.\n");
    exit(1);
}
$demo = User::where('email', 'demo@tapcard.test')->first();
$mine = $demo ? Card::acrossTenants()->where('status', 'active')->where('holder_user_id', $demo->id)->whereNotNull('profile_id')->value('card_token') : null;
if (! $mine) {
    fwrite(STDERR, "Kartu aktif akun demo tidak ditemukan. Jalankan: php artisan db:seed --class=DummyAccountSeeder\n");
    exit(1);
}
$other = Card::acrossTenants()->where('status', 'active')->whereNotNull('profile_id')->where('card_token', '!=', $mine)
    ->where(fn ($q) => $q->whereNull('holder_user_id')->orWhere('holder_user_id', '!=', $demo->id))->value('card_token');
echo "E2E_CARD=$mine\n";
echo 'E2E_OTHER_CARD='.($other ?? '')."\n";
