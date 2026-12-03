<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** data_exports dipakai juga untuk laporan terjadwal di antrean: jenis, parameter (rentang tanggal), galat, ukuran. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_exports', function (Blueprint $t) {
            $t->string('kind', 30)->default('account');
            $t->jsonb('params')->nullable();
            $t->string('error', 255)->nullable();
            $t->unsignedBigInteger('bytes')->nullable();
            $t->unsignedInteger('row_count')->nullable();
            $t->timestampTz('finished_at')->nullable();
            $t->index(['user_id', 'kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('data_exports', function (Blueprint $t) {
            $t->dropIndex(['user_id', 'kind', 'created_at']);
            $t->dropColumn(['kind', 'params', 'error', 'bytes', 'row_count', 'finished_at']);
        });
    }
};
