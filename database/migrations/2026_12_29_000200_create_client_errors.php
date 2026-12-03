<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Error JavaScript dari browser pengguna & staf, dikelompokkan per sidik jari (pesan + baris pertama stack + path).
        Schema::create('client_errors', function (Blueprint $t) {
            $t->id();
            $t->char('fingerprint', 40)->unique();
            $t->string('app', 8); // app (workspace) | panel
            $t->string('message', 300);
            $t->text('stack')->nullable();
            $t->string('path', 200); // tanpa query & id: /orders/:id
            $t->string('user_agent', 160)->nullable();
            $t->unsignedInteger('count')->default(1);
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at');
            $t->timestamp('resolved_at')->nullable();
            $t->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_errors');
    }
};
