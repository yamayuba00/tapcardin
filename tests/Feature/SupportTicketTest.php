<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tiket dukungan: pengguna membuat & membalas di app, staf menjawab dari panel. */
class SupportTicketTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function app(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('app', "/api$path"), $data);
    }

    private function panel(string $method, string $path, array $data = [])
    {
        return $this->json($method, $this->host('panel', "/api$path"), $data);
    }

    public function test_user_creates_ticket_staff_replies_and_user_closes_and_reopens(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);

        $this->app('POST', '/tickets', ['subject' => 'Hi', 'category' => 'card', 'description' => 'terlalu pendek', 'priority' => 'medium'])->assertStatus(422);
        $id = $this->app('POST', '/tickets', ['subject' => 'Kartu tidak terbaca', 'category' => 'card', 'reference' => 'ORD-1', 'description' => 'Kartu NFC saya tidak terbaca di iPhone.', 'priority' => 'high'])
            ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.number', 'TC-00001')->assertJsonPath('data.category', 'card')->json('data.id');

        $this->app('GET', '/tickets')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.staff_replied', false);

        // staf membalas → status "diproses", balasan bertanda staf
        $this->actingAs($this->makeStaff('support', 'cs@tapcard.test', 'Dewi CS'), 'staff');
        $this->panel('GET', '/tickets?status=open')->assertOk()->assertJsonPath('meta.total', 1);
        $this->panel('POST', "/tickets/$id/replies", ['body' => 'Coba lepas casing HP Anda.'])->assertCreated()->assertJsonPath('data.status', 'in_progress');
        $this->panel('GET', '/tickets/counts')->assertJsonPath('data.in_progress', 1);

        // pengguna melihat balasan staf, membalas, menutup, lalu membuka kembali
        $this->actingAs($rina);
        $detail = $this->app('GET', "/tickets/$id")->assertOk();
        $detail->assertJsonPath('data.messages.0.is_staff', true)->assertJsonPath('data.messages.0.author', 'Dewi CS');
        $this->app('POST', "/tickets/$id/messages", ['body' => 'Sudah, tetap tidak terbaca.'])->assertCreated()->assertJsonPath('data.status', 'open');
        $this->app('PATCH', "/tickets/$id", ['status' => 'closed'])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->app('PATCH', "/tickets/$id", ['status' => 'in_progress'])->assertStatus(422);
        $this->app('POST', "/tickets/$id/messages", ['body' => 'Masih bermasalah.'])->assertCreated()->assertJsonPath('data.status', 'open');
    }

    public function test_attachments_are_limited_to_1mb_and_internal_notes_stay_hidden(): void
    {
        Storage::fake('ticket');
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $base = ['subject' => 'Kartu rusak', 'category' => 'card', 'description' => 'Kartu saya patah di bagian pojok.', 'priority' => 'medium'];

        $this->post($this->host('app', '/api/tickets'), $base + ['attachments' => [UploadedFile::fake()->create('besar.pdf', 2048, 'application/pdf')]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post($this->host('app', '/api/tickets'), $base + ['attachments' => [UploadedFile::fake()->create('virus.exe', 10)]], ['Accept' => 'application/json'])->assertStatus(422);
        $res = $this->post($this->host('app', '/api/tickets'), $base + ['attachments' => [UploadedFile::fake()->image('foto.png')->size(500)]], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.attachments.0.name', 'foto.png')->assertJsonPath('data.due_at', fn ($v) => $v !== null);
        $id = $res->json('data.id');
        $fileId = $res->json('data.attachments.0.id');
        $this->app('GET', "/tickets/$id/attachments/$fileId")->assertOk();

        // staf: catatan internal tidak terlihat pengguna, balasan biasa mengosongkan SLA & menugaskan staf
        $staff = $this->makeStaff('support', 'cs@tapcard.test', 'Dewi CS');
        $this->actingAs($staff, 'staff');
        $this->panel('POST', "/tickets/$id/replies", ['body' => 'Pelanggan ini mencurigakan.', 'internal' => true])->assertCreated();
        $this->panel('GET', "/tickets/$id")->assertJsonPath('data.due_at', fn ($v) => $v !== null)->assertJsonCount(1, 'data.messages');
        $this->panel('POST', "/tickets/$id/replies", ['body' => 'Kami kirim pengganti.'])->assertCreated()
            ->assertJsonPath('data.due_at', null)->assertJsonPath('data.assignee.name', 'Dewi CS')->assertJsonPath('data.context.user.email', 'rina@example.com');
        $this->panel('GET', '/tickets?assignee=me')->assertJsonPath('meta.total', 1);
        $this->panel('GET', '/tickets?assignee=none')->assertJsonPath('meta.total', 0);

        $this->actingAs($rina);
        $this->app('GET', "/tickets/$id")->assertJsonCount(1, 'data.messages')->assertJsonPath('data.messages.0.body', 'Kami kirim pengganti.');
    }

    public function test_overdue_macros_rating_and_autoclose(): void
    {
        $rina = $this->makeUser();
        $old = Ticket::create(['category' => 'other', 'user_id' => $rina->id, 'subject' => 'Lama sekali', 'description' => 'Belum dibalas.', 'priority' => 'high', 'status' => 'open', 'due_at' => now()->subHour()]);
        $waiting = Ticket::create(['category' => 'other', 'user_id' => $rina->id, 'subject' => 'Menunggu pengguna', 'description' => 'Sudah dibalas staf.', 'priority' => 'low', 'status' => 'in_progress']);
        $staff = $this->makeStaff('support', 'cs@tapcard.test', 'Dewi CS');
        TicketMessage::create(['ticket_id' => $waiting->id, 'staff_id' => $staff->id, 'body' => 'Mohon konfirmasi.']);
        Ticket::whereKey($waiting->id)->update(['updated_at' => now()->subDays(8)]);

        $this->actingAs($staff, 'staff');
        $this->panel('GET', '/tickets?overdue=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.overdue', true);
        $this->panel('GET', '/tickets/counts')->assertJsonPath('data.overdue', 1)->assertJsonPath('data.unassigned', 2);
        $macro = $this->panel('POST', '/tickets/macros', ['title' => 'Salam', 'body' => 'Halo, terima kasih sudah menghubungi kami.'])->assertCreated()->json('data.id');
        $this->panel('GET', '/tickets/macros')->assertJsonCount(1, 'data');
        $this->panel('DELETE', "/tickets/macros/$macro")->assertOk();

        $this->artisan('tapcard:tickets-autoclose')->assertSuccessful();
        $this->assertSame('closed', $waiting->fresh()->status);
        $this->assertSame('auto', $waiting->fresh()->closed_reason);
        $this->assertSame('open', $old->fresh()->status);

        $this->actingAs($rina);
        $this->app('POST', "/tickets/{$old->id}/rating", ['rating' => 5])->assertStatus(422); // belum selesai
        $this->app('POST', "/tickets/{$waiting->id}/rating", ['rating' => 9])->assertStatus(422);
        $this->app('POST', "/tickets/{$waiting->id}/rating", ['rating' => 4, 'comment' => 'Cepat'])->assertOk()->assertJsonPath('data.rating', 4);
        $this->app('POST', "/tickets/{$waiting->id}/rating", ['rating' => 5])->assertStatus(422); // hanya sekali
    }

    public function test_tickets_are_private_to_their_owner_and_panel_needs_permission(): void
    {
        $rina = $this->makeUser();
        $budi = $this->makeUser('budi@example.com', 'Budi');
        $ticket = Ticket::create(['category' => 'other', 'user_id' => $rina->id, 'subject' => 'Rahasia', 'description' => 'Isi tiket Rina.', 'priority' => 'low', 'status' => 'open']);

        $this->actingAs($budi);
        $this->app('GET', "/tickets/{$ticket->id}")->assertForbidden();
        $this->app('POST', "/tickets/{$ticket->id}/messages", ['body' => 'intip'])->assertForbidden();
        $this->app('GET', '/tickets')->assertJsonPath('meta.total', 0);

        $this->actingAs($this->makeStaff('finance', 'fin@tapcard.test', 'Fin'), 'staff');
        $this->panel('GET', '/tickets')->assertForbidden();
        $this->panel('POST', "/tickets/{$ticket->id}/replies", ['body' => 'x'])->assertForbidden();
    }
}
