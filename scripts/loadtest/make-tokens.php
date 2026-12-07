<?php

use App\Models\Card;
use Illuminate\Contracts\Console\Kernel;

/**
 * Daftar token kartu aktif untuk uji beban → JSON ke stdout.
 *   php scripts/loadtest/make-tokens.php 200 > scripts/loadtest/tokens.json
 * Hanya untuk staging / lokal: menolak berjalan di APP_ENV=production kecuali --force (jangan menembak kartu pelanggan sungguhan).
 */
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$n = max(1, (int) ($argv[1] ?? 100));
if (app()->isProduction() && ! in_array('--force', $argv, true)) {
    fwrite(STDERR, "Menolak: APP_ENV=production. Pakai database staging, atau tambahkan --force bila Anda yakin.\n");
    exit(1);
}
$tokens = Card::acrossTenants()->where('status', 'active')->whereNotNull('tenant_id')
    ->inRandomOrder()->limit($n)->pluck('card_token')->all();
if (! $tokens) {
    fwrite(STDERR, "Tidak ada kartu aktif. Jalankan seeder (php artisan db:seed) atau aktifkan beberapa kartu dulu.\n");
    exit(1);
}
fwrite(STDERR, count($tokens)." token.\n");
echo json_encode($tokens, JSON_UNESCAPED_SLASHES), "\n";
