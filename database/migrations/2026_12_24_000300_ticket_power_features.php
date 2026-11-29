<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $t) {
            $t->foreignId('assignee_staff_id')->nullable()->after('user_id')->constrained('staff_accounts')->nullOnDelete();
            $t->boolean('priority_support')->default(false);
            $t->timestamp('due_at')->nullable();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->string('closed_reason', 10)->nullable(); // user | staff | auto
            $t->unsignedSmallInteger('rating')->nullable();
            $t->text('rating_comment')->nullable();
            $t->timestamp('rated_at')->nullable();
            $t->index('assignee_staff_id');
            $t->index('due_at');
        });

        Schema::table('ticket_messages', function (Blueprint $t) {
            $t->boolean('internal')->default(false); // catatan internal staf — tidak terlihat pengguna
        });

        Schema::create('ticket_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('message_id')->nullable()->constrained('ticket_messages')->cascadeOnDelete();
            $t->string('path');
            $t->string('name', 150);
            $t->string('mime', 60);
            $t->unsignedInteger('size');
            $t->timestamps();
            $t->index('ticket_id');
        });

        Schema::create('ticket_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->string('actor_type', 6); // user | staff | system
            $t->string('actor_name', 120)->nullable();
            $t->string('type', 24);
            $t->json('data')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['ticket_id', 'created_at']);
        });

        Schema::create('ticket_macros', function (Blueprint $t) {
            $t->id();
            $t->string('title', 80);
            $t->text('body');
            $t->foreignId('staff_id')->nullable()->constrained('staff_accounts')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_macros');
        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('ticket_attachments');
        Schema::table('ticket_messages', fn (Blueprint $t) => $t->dropColumn('internal'));
        Schema::table('tickets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assignee_staff_id');
            $t->dropColumn(['priority_support', 'due_at', 'first_response_at', 'closed_at', 'closed_reason', 'rating', 'rating_comment', 'rated_at']);
        });
    }
};
