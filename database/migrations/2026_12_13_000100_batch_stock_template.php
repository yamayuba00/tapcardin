<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // stok jual langsung memilih salah satu dari 3 desain bawaan (TemplateLibrary::STOCK), bukan desain Studio
        Schema::table('batches', fn (Blueprint $t) => $t->string('stock_template', 24)->nullable()->after('design_id'));
    }

    public function down(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->dropColumn('stock_template'));
    }
};
