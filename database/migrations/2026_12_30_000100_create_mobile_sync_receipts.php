<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Struk antrean offline aplikasi native (POST /api/mobile/v1/sync): satu baris per client_id sukses, agar kirim ulang
        // butir yang sama mengembalikan hasil lama dan tidak mengulang efeknya (idempotensi tahan restart cache).
        Schema::create('mobile_sync_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('client_id', 64);
            $t->string('type', 16);
            $t->jsonb('result');
            $t->timestamp('created_at');
            $t->unique(['user_id', 'client_id']);
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_sync_receipts');
    }
};
