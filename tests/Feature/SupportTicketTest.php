<?php

namespace Tests\Feature;

use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
