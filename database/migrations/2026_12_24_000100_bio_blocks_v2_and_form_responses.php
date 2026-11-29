<?php

use App\Support\Bio\FormStats;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Blok bio baru: judul bagian, grid, gambar, galeri, sosial, produk, peta, FAQ, testimoni, hitung mundur.
 * 2. Jawaban formulir bio sebagai tabel jawaban per formulir: form_submissions mendapat `form_key` (ID publik blok,
 *    tetap ada walau blok dihapus), `answers_by_id` (JSONB berkunci ID pertanyaan — tahan terhadap ubah pertanyaan,
 *    indeks GIN jsonb_path_ops untuk filter pilihan), nama & kontak pengirim (cari/urut cepat).
 * 3. Ringkasan siap pakai ("OLAP ringan" di Postgres): jumlah per formulir per hari & per pertanyaan/pilihan,
 *    diperbarui di transaksi yang sama saat jawaban masuk — halaman Jawaban tidak pernah menghitung dari semua baris.
 */
return new class extends Migration
{
    private const OLD = "'save_contact','contacts','button','text','video','divider','form'";

    public function up(): void
    {
        DB::statement('ALTER TABLE bio_blocks DROP CONSTRAINT bio_blocks_type_chk');
        DB::statement('ALTER TABLE bio_blocks ADD CONSTRAINT bio_blocks_type_chk CHECK (type IN ('.self::OLD.
            ",'heading','grid','image','gallery','social','product','map','faq','testimonial','countdown'))");

        Schema::table('form_submissions', function (Blueprint $t) {
            $t->char('form_key', 26)->nullable();
            $t->jsonb('answers_by_id')->default('{}'); // {fieldId: string | string[]}
            $t->string('respondent_name', 120)->nullable();
            $t->string('respondent_contact', 190)->nullable(); // WhatsApp (E.164) atau email
            $t->index(['form_key', 'created_at']);
        });
        DB::statement('CREATE INDEX form_submissions_answers_gin ON form_submissions USING gin (answers_by_id jsonb_path_ops)');

        Schema::create('form_response_daily', function (Blueprint $t) {
            $t->foreignId('tenant_id')->constrained();
            $t->char('form_key', 26);
            $t->date('day'); // tanggal Asia/Jakarta
            $t->unsignedInteger('responses')->default(0);
            $t->primary(['form_key', 'day']);
            $t->index('tenant_id');
        });
        Schema::create('form_response_stats', function (Blueprint $t) {
            $t->foreignId('tenant_id')->constrained();
            $t->char('form_key', 26);
            $t->string('field_id', 12);
            $t->string('value', 60)->default(''); // '' = jumlah yang menjawab pertanyaan ini; selain itu = pilihan
            $t->string('label', 80)->default(''); // label pertanyaan terakhir (kolom "dihapus" tetap punya nama)
            $t->unsignedInteger('responses')->default(0);
            $t->primary(['form_key', 'field_id', 'value']);
            $t->index('tenant_id');
        });

        // data lama: isi form_key, nama/kontak, dan jawaban berkunci ID (dicocokkan dari label pertanyaan saat ini)
        DB::table('form_submissions as s')->join('bio_blocks as b', 'b.id', '=', 's.bio_block_id')
            ->select('s.id', 's.answers', 'b.public_id', 'b.data')->orderBy('s.id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $r) {
                    $fields = json_decode($r->data, true)['fields'] ?? [];
                    DB::table('form_submissions')->where('id', $r->id)->update(FormStats::legacyColumns(json_decode($r->answers, true) ?? [], $fields) + ['form_key' => $r->public_id]);
                }
            });
        DB::table('form_submissions')->whereNotNull('form_key')->distinct()->pluck('form_key')->each(fn ($k) => FormStats::rebuild($k));
    }

    public function down(): void
    {
        Schema::dropIfExists('form_response_stats');
        Schema::dropIfExists('form_response_daily');
        DB::statement('DROP INDEX IF EXISTS form_submissions_answers_gin');
        Schema::table('form_submissions', function (Blueprint $t) {
            $t->dropIndex(['form_key', 'created_at']);
            $t->dropColumn(['form_key', 'answers_by_id', 'respondent_name', 'respondent_contact']);
        });
        DB::table('bio_blocks')->whereNotIn('type', ['save_contact', 'contacts', 'button', 'text', 'video', 'divider', 'form'])->delete();
        DB::statement('ALTER TABLE bio_blocks DROP CONSTRAINT bio_blocks_type_chk');
        DB::statement('ALTER TABLE bio_blocks ADD CONSTRAINT bio_blocks_type_chk CHECK (type IN ('.self::OLD.'))');
    }
};
