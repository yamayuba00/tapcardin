<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Blok bio baru: daftar harga (pricing) dan jam buka (hours). */
return new class extends Migration
{
    private const BASE = "'save_contact','contacts','button','text','video','divider','form','heading','grid','image','gallery','social','product','map','faq','testimonial','countdown'";

    public function up(): void
    {
        DB::statement('ALTER TABLE bio_blocks DROP CONSTRAINT bio_blocks_type_chk');
        DB::statement('ALTER TABLE bio_blocks ADD CONSTRAINT bio_blocks_type_chk CHECK (type IN ('.self::BASE.",'pricing','hours'))");
    }

    public function down(): void
    {
        DB::table('bio_blocks')->whereIn('type', ['pricing', 'hours'])->delete();
        DB::statement('ALTER TABLE bio_blocks DROP CONSTRAINT bio_blocks_type_chk');
        DB::statement('ALTER TABLE bio_blocks ADD CONSTRAINT bio_blocks_type_chk CHECK (type IN ('.self::BASE.'))');
    }
};
