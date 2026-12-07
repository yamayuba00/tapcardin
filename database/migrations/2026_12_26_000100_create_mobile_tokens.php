<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Token login aplikasi native (bearer). Yang disimpan hanya hash SHA-256; satu baris = satu perangkat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->string('device_name', 80)->nullable();
            $t->string('platform', 10)->nullable(); // ios | android
            $t->string('app_version', 20)->nullable();
            $t->string('push_token', 255)->nullable();
            $t->string('push_platform', 10)->nullable(); // fcm | apns
            $t->timestampTz('last_used_at')->nullable();
            $t->timestampTz('expires_at');
            $t->timestampTz('revoked_at')->nullable();
            $t->timestampsTz();
            $t->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_tokens');
    }
};
