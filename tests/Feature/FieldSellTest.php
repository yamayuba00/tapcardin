<?php

namespace Tests\Feature;

use App\Enums\CardStatus;
use App\Models\Batch;
use App\Models\Card;
use App\Models\ChipModel;
use App\Models\StaffAccount;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Jual kartu door-to-door: batch desain seragam, kartu polos ditulis di tempat (encode = lolos QC), ringkasan harian. */
class FieldSellTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function staff(string $email): StaffAccount
    {
        return $this->makeStaff('production', $email, 'Staf');
    }

    private function panel(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('panel', "/api$path"), $data);
    }

    private function batch(bool $uniform, int $qty = 3): Batch
    {
        $id = $this->panel('POST', '/batches', ['chip_type' => 'ntag215', 'quantity' => $qty, 'uniform' => $uniform])
            ->assertCreated()->assertJsonPath('data.uniform', $uniform)->json('data.id');
        $this->panel('POST', "/batches/$id/generate")->assertOk();

        return Batch::where('public_id', $id)->firstOrFail();
    }

    public function test_blank_card_is_written_on_the_spot_auto_qc_then_sold(): void
    {
        $andi = $this->staff('andi@tapcard.test');
        $this->actingAs($andi);
        $this->batch(false, 2); // batch biasa: tidak ditawarkan sebagai kartu polos
        $b = $this->batch(true, 3);
        $this->panel('GET', '/field/summary')->assertJsonPath('data.stock.blank', 3)->assertJsonPath('data.stock.ready', 0);

        $first = $this->panel('POST', '/field/blank')->assertOk()->json('data');
        $card = Card::acrossTenants()->where('card_token', $first['token'])->firstOrFail();
        $this->assertSame([$b->id, 1], [$card->batch_id, $card->sequence]);
        $this->assertSame($card->chipUrl(), $first['url'], 'URL chip membawa kunci kartu');
        $this->assertSame($first['token'], $this->panel('POST', '/field/blank')->json('data.token'), 'petugas yang sama: cadangan yang sama');

        // petugas lain tidak mendapat kartu yang sedang dicadangkan, dan tidak boleh melapor encode-nya
        $budi = $this->staff('budi@tapcard.test');
        $this->actingAs($budi);
        $other = $this->panel('POST', '/field/blank')->json('data.token');
        $this->assertNotSame($first['token'], $other);
        $this->panel('POST', "/field/cards/{$first['token']}/encoded", ['uid' => '04A1B2C3D4E5F6'])->assertForbidden();

        $this->actingAs($andi);
        $this->panel('POST', "/field/cards/{$first['token']}/encoded", ['uid' => '04A1B2C3D4E5F6'])->assertOk()->assertJsonPath('data.ready', true);
        $card->refresh();
        $this->assertNotNull($card->encoded_at);
        $this->assertNotNull($card->qc_passed_at, 'desain seragam: encode = lolos QC');
        $this->panel('GET', "/field/card?q={$card->card_token}")->assertJsonPath('data.ready', true);

        $this->panel('POST', '/field/activate', ['token' => $card->card_token, 'name' => 'Sari', 'email' => 'sari@example.com', 'whatsapp' => '081277778888', 'amount' => 75000, 'paid' => true, 'payment_method' => 'manual'])
            ->assertCreated();
        $this->assertSame(CardStatus::Active, $card->fresh()->status);
        $this->panel('GET', '/field/summary')->assertJsonPath('data.today.count', 1)->assertJsonPath('data.today.total', 75000)
            ->assertJsonPath('data.today.unpaid', 0)->assertJsonPath('data.stock.blank', 2);
    }

    public function test_batches_are_split_into_direct_custom_and_company_channels_automatically(): void
    {
        $this->actingAs($this->staff('andi@tapcard.test'));
        $direct = $this->batch(true, 1);
        $stock = $this->batch(false, 1); // tanpa workspace & bukan desain seragam → Custom
        $buyer = $this->makeUser('pembeli@example.com', 'Pembeli');
        $custom = $this->panel('POST', '/batches', ['chip_type' => 'ntag215', 'quantity' => 1, 'holder_email' => 'pembeli@example.com'])->json('data.id');
        $pt = Tenant::create(['type' => 'company', 'name' => 'PT Maju', 'slug' => 'maju', 'owner_user_id' => $buyer->id, 'status' => 'active',
            'plan_id' => DB::table('plans')->where('key', 'starter')->value('id'), 'settings' => Tenant::DEFAULT_SETTINGS]);
        $company = Batch::create(['code' => 'BPT-1', 'status' => 'draft', 'chip_type' => 'ntag215', 'quantity' => 1, 'tenant_id' => $pt->id]);

        $codes = fn (string $ch) => collect($this->panel('GET', "/batches?channel=$ch")->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$direct->public_id], $codes('direct'));
        $this->assertSame(collect([$stock->public_id, $custom])->sort()->values()->all(), $codes('custom'));
        $this->assertSame([$company->public_id], $codes('company'));
        $this->panel('GET', "/batches/{$company->public_id}")->assertJsonPath('data.channel', 'company')->assertJsonPath('data.channel_label', 'Perusahaan')
            ->assertJsonPath('data.tenant', 'PT Maju');
        $this->panel('GET', "/batches/{$direct->public_id}")->assertJsonPath('data.channel_label', 'Jual langsung');
    }

    public function test_direct_stock_batch_offers_three_ready_made_designs_with_a_back_qr(): void
    {
        $this->actingAs($this->staff('andi@tapcard.test'));
        $list = $this->panel('GET', '/batches/designs')->assertOk()->json('data');
        $this->assertCount(3, $list['designs'], 'maksimal 3 desain bawaan');
        foreach ($list['designs'] as $d) {
            $front = json_encode($d['front']['layers']);
            $this->assertStringNotContainsString('{{', $front, 'tidak ada teks variabel: stok dicetak sama semua');
            $this->assertStringContainsString('TapCard', $front, 'depan tidak kosong');
            $this->assertContains('qr', array_column($d['back']['layers'], 'type'), 'belakang memuat QR');
            $serial = collect($d['back']['layers'])->firstWhere('type', 'shortcode');
            $this->assertSame('TC-XXXX-XXXX', $serial['text'] ?? null, 'posisi nomor seri TC ada di belakang');
            $this->assertSame([], $d['per_card']);
        }
        $this->assertNotEmpty($list['qr']);
        $this->assertStringContainsString('utm_source=kartu', $list['qr_url']);

        $first = $list['designs'][0]['id'];
        $second = $list['designs'][1]['id'];
        $id = $this->panel('POST', '/batches', ['chip_type' => 'ntag215', 'quantity' => 2, 'uniform' => true, 'design' => $first])->assertCreated()->json('data.id');
        $this->panel('GET', "/batches/$id")->assertJsonPath('data.design.id', $first);
        $this->panel('PATCH', "/batches/$id/design", ['design' => $second])->assertOk()->assertJsonPath('data.design.id', $second);
        $this->panel('PATCH', "/batches/$id/design", ['design' => null])->assertOk()->assertJsonPath('data.design', null);
        $this->panel('POST', '/batches', ['chip_type' => 'ntag215', 'quantity' => 2, 'uniform' => true, 'design' => 'bukan-desain'])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['design']]]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'batch.design_changed']);
    }

    public function test_chip_master_drives_batches_and_snapshots_prices(): void
    {
        $this->actingAs($this->staff('andi@tapcard.test'));
        $chips = $this->panel('GET', '/chips')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['ntag213', 'ntag215', 'ntag216', 'ntag424'], array_column($chips, 'key'));
        $n215 = collect($chips)->firstWhere('key', 'ntag215');
        $this->panel('PATCH', "/chips/{$n215['id']}", ['unit_cost' => 1])->assertForbidden(); // produksi boleh membaca, bukan mengubah harga

        $this->actingAs($this->makeStaff('platform_admin', 'dewi@tapcard.test', 'Dewi'));

        $this->panel('PATCH', "/chips/{$n215['id']}", ['unit_cost' => 4500, 'direct_price' => 85000])->assertOk();
        $this->panel('POST', '/chips', ['key' => 'NTAG 215', 'name' => 'dup'])->assertStatus(422)->assertJsonPath('error.fields.key.0', 'Kode seri ini sudah ada di daftar. Ubah baris yang ada, atau pakai kode lain.');
        $this->panel('POST', '/chips', ['key' => 'bad-key!', 'name' => 'x'])->assertStatus(422);
        $this->panel('POST', '/chips', ['key' => 'ntag21x', 'name' => 'NTAG21x Baru', 'unit_cost' => 3000])->assertOk();

        $id = $this->panel('POST', '/batches', ['chip_type' => 'ntag215', 'quantity' => 2, 'uniform' => true])->assertCreated()->json('data.id');
        $this->panel('GET', "/batches/$id")->assertJsonPath('data.unit_cost', 4500)->assertJsonPath('data.unit_price', 85000);
        $this->panel('PATCH', "/chips/{$n215['id']}", ['unit_cost' => 9999])->assertOk();
        $this->panel('GET', "/batches/$id")->assertJsonPath('data.unit_cost', 4500); // snapshot, harga baru tidak mengubah batch lama

        $this->panel('POST', '/batches', ['chip_type' => 'ntag21x', 'quantity' => 1, 'uniform' => true])->assertCreated();
        $this->panel('POST', '/batches', ['chip_type' => 'ntag424', 'quantity' => 1, 'uniform' => true])->assertStatus(422); // nonaktif
        $this->panel('POST', '/batches', ['chip_type' => 'ntag215', 'quantity' => 0, 'uniform' => true])->assertStatus(422);
        $this->panel('POST', '/batches', ['chip_type' => 'ntag215', 'quantity' => -3, 'uniform' => true])->assertStatus(422);
    }

    public function test_direct_price_from_chip_master_is_suggested_and_used_when_amount_is_missing(): void
    {
        $this->actingAs($this->staff('andi@tapcard.test'));
        $none = $this->batch(true, 1); // harga jual langsung belum ditentukan
        $cardNone = Card::acrossTenants()->where('batch_id', $none->id)->firstOrFail();
        $this->panel('GET', "/field/card?q={$cardNone->card_token}")->assertJsonPath('data.suggested_price', null);

        ChipModel::where('key', 'ntag215')->update(['direct_price' => 85000]);
        $priced = $this->batch(true, 1);
        $card = Card::acrossTenants()->where('batch_id', $priced->id)->firstOrFail();
        $card->update(['encoded_at' => now(), 'qc_passed_at' => now()]);
        $this->panel('GET', "/field/card?q={$card->card_token}")->assertJsonPath('data.suggested_price', 85000);

        $this->panel('POST', '/field/activate', ['token' => $card->card_token, 'name' => 'Sari', 'email' => 'sari2@example.com', 'paid' => false])
            ->assertCreated()->assertJsonPath('data.sale.amount', 85000);
    }

    public function test_no_blank_stock_gives_a_clear_message(): void
    {
        $this->actingAs($this->staff('andi@tapcard.test'));
        $this->batch(false, 1);
        $this->panel('POST', '/field/blank')->assertStatus(422)->assertJsonPath('error.code', 'no_blank_stock');
    }

    public function test_encode_station_on_uniform_batch_skips_qc(): void
    {
        $this->actingAs($this->staff('andi@tapcard.test'));
        $uniform = $this->batch(true, 1);
        $normal = $this->batch(false, 1);
        foreach ([[$uniform, true, '04AAAAAAAAAAAA'], [$normal, false, '04BBBBBBBBBBBB']] as [$b, $qc, $uid]) {
            $token = $b->cards()->first()->card_token;
            $this->panel('POST', "/cards/$token/encoded", ['uid' => $uid])->assertOk();
            $this->assertSame($qc, Card::acrossTenants()->where('card_token', $token)->value('qc_passed_at') !== null);
        }
    }
}
