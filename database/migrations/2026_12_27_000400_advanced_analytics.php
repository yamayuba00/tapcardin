<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Analitik lanjutan (Pro+):
 *  - taps: + channel (nfc | qr | link | code | app | direct) & utm_source/medium/campaign (sudah disaring, ≤ 60 karakter)
 *  - bio_clicks: klik mentah per blok / butir blok / kontak (ramping: tanpa IP, tanpa user agent)
 *  - card_daily_dims: ringkasan harian per kartu per dimensi (channel, device, city, utm_*, click) — diperbarui saat
 *    tap/klik dicatat; halaman analitik hanya membaca tabel ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        // tabel berpartisi: kolom baru ikut ke semua partisi
        DB::statement('ALTER TABLE taps ADD COLUMN channel varchar(8), ADD COLUMN utm_source varchar(60), ADD COLUMN utm_medium varchar(60), ADD COLUMN utm_campaign varchar(60)');

        Schema::create('bio_clicks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('card_id');
            $t->string('target', 30); // ID publik blok, "{blok}:{butir}", atau "f:{ID kontak}"
            $t->timestampTz('created_at')->useCurrent();
            $t->index(['card_id', 'created_at']);
            $t->index(['tenant_id', 'created_at']);
        });

        Schema::create('card_daily_dims', function (Blueprint $t) {
            $t->unsignedBigInteger('card_id');
            $t->date('date');
            $t->string('dim', 12);
            $t->string('key', 80);
            $t->unsignedBigInteger('tenant_id');
            $t->integer('n')->default(0);
            $t->primary(['card_id', 'date', 'dim', 'key']);
            $t->index(['tenant_id', 'date']);
        });
        DB::statement("ALTER TABLE card_daily_dims ADD CONSTRAINT card_daily_dims_dim_chk CHECK (dim IN ('channel','device','city','utm_source','utm_medium','utm_campaign','click'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('card_daily_dims');
        Schema::dropIfExists('bio_clicks');
        DB::statement('ALTER TABLE taps DROP COLUMN IF EXISTS channel, DROP COLUMN IF EXISTS utm_source, DROP COLUMN IF EXISTS utm_medium, DROP COLUMN IF EXISTS utm_campaign');
    }
};
