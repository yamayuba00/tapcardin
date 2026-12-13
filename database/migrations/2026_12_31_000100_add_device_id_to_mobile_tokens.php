<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ID perangkat yang dibuat aplikasi (header X-Device-Id): dipakai daftar perangkat & batas laju per perangkat.
        Schema::table('mobile_tokens', function (Blueprint $t) {
            $t->string('device_id', 64)->nullable()->after('device_name');
        });
    }

    public function down(): void
    {
        Schema::table('mobile_tokens', function (Blueprint $t) {
            $t->dropColumn('device_id');
        });
    }
};
