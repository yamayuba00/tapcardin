<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Indeks untuk urutan daftar panel/workspace yang paling sering dibuka (tiket, audit, event pembayaran). */
return new class extends Migration
{
    private const INDEXES = [
        'tickets_status_updated_idx' => 'tickets (status, updated_at DESC)',
        'tickets_user_updated_idx' => 'tickets (user_id, updated_at DESC)',
        'audit_logs_created_idx' => 'audit_logs (created_at DESC)',
        'payment_events_created_idx' => 'payment_events (created_at DESC)',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $def) {
            DB::statement("CREATE INDEX IF NOT EXISTS $name ON $def");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("DROP INDEX IF EXISTS $name");
        }
    }
};
