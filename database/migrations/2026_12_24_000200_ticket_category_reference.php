<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $t) {
            $t->string('category', 20)->default('other')->after('subject');
            $t->string('reference', 60)->nullable()->after('category');
            $t->index('category');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $t) {
            $t->dropIndex(['category']);
            $t->dropColumn(['category', 'reference']);
        });
    }
};
