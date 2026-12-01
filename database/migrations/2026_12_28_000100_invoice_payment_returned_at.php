<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saat pengguna kembali dari halaman bayar gateway (?paid=1) invoice ditandai "menunggu konfirmasi": bayar ulang,
        // batal, dan pembatalan otomatis ditahan sampai webhook datang (atau jendela konfirmasi habis).
        Schema::table('invoices', fn (Blueprint $t) => $t->timestamp('payment_returned_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('payment_returned_at'));
    }
};
