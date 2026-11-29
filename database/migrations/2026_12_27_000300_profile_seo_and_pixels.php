<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pixel & SEO bio link (Pro+): judul, deskripsi, & gambar pratinjau tautan + ID Meta Pixel / Google Analytics 4.
 * Hanya ID yang disimpan (CHECK regex di database juga) — snippet resmi dimuat aplikasi sendiri dengan nonce CSP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $t) {
            $t->string('seo_title', 70)->nullable();
            $t->string('seo_description', 200)->nullable();
            $t->string('seo_image_path', 120)->nullable();
            $t->string('meta_pixel_id', 16)->nullable();
            $t->string('ga4_id', 14)->nullable();
        });
        DB::statement("ALTER TABLE profiles ADD CONSTRAINT profiles_meta_pixel_chk CHECK (meta_pixel_id IS NULL OR meta_pixel_id ~ '^[0-9]{15,16}$')");
        DB::statement("ALTER TABLE profiles ADD CONSTRAINT profiles_ga4_chk CHECK (ga4_id IS NULL OR ga4_id ~ '^G-[A-Z0-9]{6,12}$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE profiles DROP CONSTRAINT IF EXISTS profiles_meta_pixel_chk');
        DB::statement('ALTER TABLE profiles DROP CONSTRAINT IF EXISTS profiles_ga4_chk');
        Schema::table('profiles', fn (Blueprint $t) => $t->dropColumn(['seo_title', 'seo_description', 'seo_image_path', 'meta_pixel_id', 'ga4_id']));
    }
};
