<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->dropColumn(['tap_quota', 'tap_used', 'tap_quota_alert']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->unsignedInteger('tap_quota')->nullable();
            $table->unsignedInteger('tap_used')->default(0);
            $table->boolean('tap_quota_alert')->default(false);
        });
    }
};
