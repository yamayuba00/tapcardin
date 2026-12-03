<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saat pembayaran dilaporkan gateway (payment_returned_at) tetapi kabar lunas tak kunjung datang, staf diberi tahu sekali.
        Schema::table('invoices', fn (Blueprint $t) => $t->timestamp('unconfirmed_alerted_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('unconfirmed_alerted_at'));
    }
};
