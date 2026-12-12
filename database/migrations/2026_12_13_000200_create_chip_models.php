<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // master seri chip: harga beli (modal) & harga jual langsung bisa diatur, seri baru bisa ditambah tanpa kode
        Schema::create('chip_models', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->string('key', 16)->unique();
            $t->string('name', 60);
            $t->unsignedInteger('unit_cost')->default(0);      // Rp per chip (modal)
            $t->unsignedInteger('direct_price')->nullable();   // Rp per kartu jual langsung; null = belum ditentukan
            $t->integer('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
        });
        foreach ([['ntag213', 'NTAG213', true], ['ntag215', 'NTAG215', true], ['ntag216', 'NTAG216', true], ['ntag424', 'NTAG424 DNA', false]] as $i => [$key, $name, $active]) {
            DB::table('chip_models')->insert(['public_id' => (string) Str::ulid(), 'key' => $key, 'name' => $name, 'sort' => $i, 'is_active' => $active, 'created_at' => now(), 'updated_at' => now()]);
        }

        // seri tidak lagi dibatasi tiga/empat nilai tetap: daftar sahnya ada di master
        DB::statement('ALTER TABLE cards DROP CONSTRAINT IF EXISTS cards_chip_chk');
        DB::statement('ALTER TABLE card_products DROP CONSTRAINT IF EXISTS card_products_chip_chk');
        DB::statement('ALTER TABLE batches DROP CONSTRAINT IF EXISTS batches_chip_chk');

        // harga pada saat batch dibuat (perubahan harga di master tidak mengubah batch lama)
        Schema::table('batches', function (Blueprint $t) {
            $t->unsignedInteger('unit_cost')->nullable();
            $t->unsignedInteger('unit_price')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('batches', fn (Blueprint $t) => $t->dropColumn(['unit_cost', 'unit_price']));
        Schema::dropIfExists('chip_models');
    }
};
