<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_messages', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->change();
            $t->foreignId('staff_id')->nullable()->after('user_id')->constrained('staff_accounts')->nullOnDelete();
        });
        Schema::table('tickets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assignee_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', fn (Blueprint $t) => $t->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete());
        Schema::table('ticket_messages', fn (Blueprint $t) => $t->dropConstrainedForeignId('staff_id'));
    }
};
