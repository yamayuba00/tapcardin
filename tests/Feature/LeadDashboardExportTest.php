<?php

namespace Tests\Feature;

use App\Authz\PlanFeatures;
use App\Jobs\ExportLeadDashboard;
use App\Models\DataExport;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Queues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ekspor dashboard lead: XLSX/CSV, rentang maks. 2 bulan, antrean `exports`, cakupan izin, unduh privat & kedaluwarsa. */
class LeadDashboardExportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private User $rina;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->rina = $this->makeUser();
        $tenant = Tenant::find($this->rina->personal_tenant_id);
        $tenant->update(['plan_id' => Plan::where('key', 'digital_pro')->value('id')]);
    }

    private function api(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $data);
    }

    private function lead(string $name, array $extra = []): array
    {
        return $this->api('POST', '/leads', ['name' => $name] + $extra)->assertCreated()->json('data');
    }

    private function range(int $daysBack = 29): array
    {
        return ['from' => now('Asia/Jakarta')->subDays($daysBack)->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()];
    }

    /** Baca isi zip (tanpa ext-zip): nama entri → isi. */
    private function unzip(string $bytes): array
    {
        $eocd = strrpos($bytes, "PK\x05\x06");
        $n = unpack('v', substr($bytes, $eocd + 10, 2))[1];
        $pos = unpack('V', substr($bytes, $eocd + 16, 4))[1];
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $h = unpack('Vsig/vvm/vvn/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/velen/vclen/vdisk/vint/Vext/Voff', substr($bytes, $pos, 46));
            $name = substr($bytes, $pos + 46, $h['nlen']);
            $l = unpack('vnlen/velen', substr($bytes, $h['off'] + 26, 4));
            $raw = substr($bytes, $h['off'] + 30 + $l['nlen'] + $l['elen'], $h['csize']);
            $out[$name] = $h['method'] === 8 ? gzinflate($raw) : $raw;
            $this->assertSame($h['crc'], crc32($out[$name]), "crc $name");
            $pos += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
        }

        return $out;
    }

    public function test_xlsx_report_is_built_on_the_exports_queue_and_downloadable_by_owner_only(): void
    {
        Queue::fake();
        $this->actingAs($this->rina);
        $id = $this->api('POST', '/leads/dashboard/exports', ['format' => 'xlsx'] + $this->range())->assertStatus(202)->assertJsonPath('data.status', 'queued')->json('data.id');
        Queue::assertPushed(ExportLeadDashboard::class, fn ($j) => $j->queue === Queues::EXPORTS && $j->connection === Queues::LONG);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lead.exported']);
    }

    public function test_job_produces_valid_xlsx_with_summary_and_scoped_leads_then_download(): void
    {
        $this->actingAs($this->rina);
        $this->lead('Andi =HYPERLINK("x")', ['company' => 'PT <A> & B']);
        $this->lead('Budi');
        $this->actingAs($this->makeUser('lain@example.com', 'Lain'));
        $this->lead('Bukan milik Rina');

        $this->actingAs($this->rina);
        $id = $this->api('POST', '/leads/dashboard/exports', ['format' => 'xlsx'] + $this->range())->assertStatus(202)->json('data.id'); // antrean sync di tes
        $list = $this->api('GET', '/leads/dashboard/exports')->assertOk()->json('data');
        $this->assertSame([$id, 'ready'], [$list[0]['id'], $list[0]['status']]);
        $this->assertSame(2, $list[0]['rows']);

        $res = $this->get($this->host('app', $list[0]['download_url']))->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('ringkasan-lead_', $res->headers->get('Content-Disposition'));
        $files = $this->unzip($res->streamedContent());
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $files);
        $wb = $files['xl/workbook.xml'];
        foreach (['Ringkasan', 'Lead per hari', 'Daftar lead'] as $sheet) {
            $this->assertStringContainsString('name="'.$sheet.'"', $wb);
        }
        foreach ($files as $name => $xml) {
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertNotFalse(simplexml_load_string($xml), "$name harus XML valid");
            }
        }
        $all = implode('', $files);
        $this->assertStringContainsString('Andi =HYPERLINK', $all, 'teks apa adanya (inline string, bukan rumus)');
        $this->assertStringContainsString('PT &lt;A&gt; &amp; B', $all, 'XML di-escape');
        $this->assertStringNotContainsString('Bukan milik Rina', $all, 'hanya lead dalam cakupan izin');

        // pengguna lain tidak bisa mengunduh
        $this->actingAs($this->makeUser('intip@example.com', 'Intip'));
        $this->get($this->host('app', $list[0]['download_url']))->assertNotFound();
    }

    public function test_csv_lists_leads_only_and_neutralises_formulas(): void
    {
        $this->actingAs($this->rina);
        $this->lead('=cmd|calc', ['company' => '+SUM(1)']);
        $this->lead('Citra');
        $id = $this->api('POST', '/leads/dashboard/exports', ['format' => 'csv'] + $this->range())->assertStatus(202)->json('data.id');
        $url = $this->api('GET', '/leads/dashboard/exports')->json('data.0.download_url');
        $csv = $this->get($this->host('app', $url))->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF".'Nama,Perusahaan', $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->assertStringContainsString("'+SUM(1)", $csv);
        $this->assertStringContainsString('Citra', $csv);
        $this->assertSame($id, DataExport::first()->id);
    }

    public function test_date_range_is_limited_to_two_months_and_validated(): void
    {
        Queue::fake();
        $this->actingAs($this->rina);
        $today = now('Asia/Jakarta');
        $post = fn (array $d) => $this->api('POST', '/leads/dashboard/exports', $d);

        $post(['format' => 'xlsx', 'from' => $today->copy()->subMonths(2)->toDateString(), 'to' => $today->toDateString()])
            ->assertStatus(422)->assertJsonPath('error.fields.to.0', fn ($m) => str_contains($m, 'maksimal 2 bulan'));
        $post(['format' => 'xlsx', 'from' => $today->copy()->subMonths(3)->toDateString(), 'to' => $today->toDateString()])->assertStatus(422);
        $post(['format' => 'xlsx', 'from' => $today->toDateString(), 'to' => $today->copy()->addDay()->toDateString()])->assertStatus(422); // masa depan
        $post(['format' => 'xlsx', 'from' => $today->toDateString(), 'to' => $today->copy()->subDay()->toDateString()])->assertStatus(422); // terbalik
        $post(['format' => 'pdf'] + $this->range())->assertStatus(422);
        $post(['format' => 'xlsx', 'from' => '2020-01-01', 'to' => '2020-01-31'])->assertStatus(422); // terlalu lama
        $post(['format' => 'xlsx', 'from' => 'besok', 'to' => 'lusa'])->assertStatus(422);

        // tepat di bawah 2 bulan masih boleh
        $from = $today->copy()->subMonths(2)->addDay();
        $post(['format' => 'xlsx', 'from' => $from->toDateString(), 'to' => $today->toDateString()])->assertStatus(202);
        Queue::assertPushed(ExportLeadDashboard::class, 1);
    }

    public function test_only_one_active_report_per_user_and_expired_files_are_gone(): void
    {
        Queue::fake();
        $this->actingAs($this->rina);
        $this->api('POST', '/leads/dashboard/exports', ['format' => 'xlsx'] + $this->range())->assertStatus(202);
        $this->api('POST', '/leads/dashboard/exports', ['format' => 'csv'] + $this->range())->assertStatus(409)->assertJsonPath('error.code', 'export_in_progress');

        $e = DataExport::first();
        Storage::disk('local')->put('exports/leads/x.xlsx', 'data');
        $e->update(['status' => 'ready', 'path' => 'exports/leads/x.xlsx', 'expires_at' => now()->subMinute()]);
        $this->api('GET', '/leads/dashboard/exports')->assertJsonPath('data.0.status', 'expired')->assertJsonPath('data.0.download_url', null);
        $this->get($this->host('app', "/api/leads/dashboard/exports/{$e->id}/download"))->assertNotFound();

        $this->artisan('tapcard:prune')->assertSuccessful();
        $this->assertSame(0, DataExport::count());
        Storage::disk('local')->assertMissing('exports/leads/x.xlsx');
    }

    public function test_plan_without_lead_summary_cannot_export(): void
    {
        $plan = Plan::where('key', 'digital_pro')->first();
        $plan->update(['features' => array_merge($plan->features ?? [], ['lead_summary' => false])]);
        PlanFeatures::forget(Tenant::find($this->rina->personal_tenant_id));
        $this->actingAs($this->rina);
        $res = $this->api('POST', '/leads/dashboard/exports', ['format' => 'xlsx'] + $this->range());
        $this->assertContains($res->status(), [402, 403]);
        $this->assertSame(0, DataExport::count());
    }
}
