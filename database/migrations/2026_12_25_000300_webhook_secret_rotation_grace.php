<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rotasi rahasia webhook tanpa putus: rahasia lama tetap menandatangani (berdampingan) sampai batas waktu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_endpoints', function (Blueprint $t) {
            $t->text('previous_secret')->nullable();
            $t->timestampTz('previous_secret_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('webhook_endpoints', function (Blueprint $t) {
            $t->dropColumn(['previous_secret', 'previous_secret_expires_at']);
        });
    }
};
