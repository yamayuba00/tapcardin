<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Domain sendiri untuk bio link (Pro+, workspace personal): baris tenant_domains dengan card_id terisi menyajikan profil
 * publik kartu itu (bukan workspace). Alur verifikasi TXT `_tapcard.{domain}` sama dengan domain kustom perusahaan.
 * Maksimal satu domain bio per workspace.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_domains', function (Blueprint $t) {
            $t->foreignId('card_id')->nullable()->constrained('cards')->cascadeOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX tenant_domains_one_bio_per_tenant ON tenant_domains (tenant_id) WHERE card_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tenant_domains_one_bio_per_tenant');
        Schema::table('tenant_domains', fn (Blueprint $t) => $t->dropConstrainedForeignId('card_id'));
    }
};
