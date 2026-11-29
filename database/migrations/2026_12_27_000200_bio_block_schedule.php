<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Jadwal tampil blok bio (Pro+): blok hanya dikirim ke pengunjung di antara show_from dan show_until (null = tanpa batas). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bio_blocks', function (Blueprint $t) {
            $t->timestampTz('show_from')->nullable();
            $t->timestampTz('show_until')->nullable();
        });
        DB::statement('ALTER TABLE bio_blocks ADD CONSTRAINT bio_blocks_schedule_chk CHECK (show_from IS NULL OR show_until IS NULL OR show_until > show_from)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bio_blocks DROP CONSTRAINT IF EXISTS bio_blocks_schedule_chk');
        Schema::table('bio_blocks', fn (Blueprint $t) => $t->dropColumn(['show_from', 'show_until']));
    }
};
