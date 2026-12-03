<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // jenis tinjauan baru: dibayar di gateway tetapi belum terkonfirmasi (tapcard:payments-stuck)
        DB::statement('ALTER TABLE payment_reviews DROP CONSTRAINT IF EXISTS payment_reviews_kind_chk');
        DB::statement("ALTER TABLE payment_reviews ADD CONSTRAINT payment_reviews_kind_chk CHECK (kind IN ('amount_mismatch','unknown_invoice','paid_after_cancel','duplicate_payment','amount_missing','unconfirmed'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM payment_reviews WHERE kind = 'unconfirmed'");
        DB::statement('ALTER TABLE payment_reviews DROP CONSTRAINT IF EXISTS payment_reviews_kind_chk');
        DB::statement("ALTER TABLE payment_reviews ADD CONSTRAINT payment_reviews_kind_chk CHECK (kind IN ('amount_mismatch','unknown_invoice','paid_after_cancel','duplicate_payment','amount_missing'))");
    }
};
