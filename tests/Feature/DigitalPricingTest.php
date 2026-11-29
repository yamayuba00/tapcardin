<?php

namespace Tests\Feature;

use App\Authz\PlanFeatures;
use App\Enums\TenantType;
use App\Models\Card;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Profile;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Billing\DigitalTiers;
use App\Support\Bio\BioPlan;
use App\Support\Webhooks\Webhooks;
use App\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Harga kartu digital per 3 bulan / per tahun (Gratis, Basic, Bisnis, Pro, Pro+), gerbang fitur per paket dengan
 * petunjuk paket termurah, pelanggan lama Personal Pro, dan webhook yang hanya ada di workspace perusahaan.
 */
class DigitalPricingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function api(string $method, string $path, array $data = [], string $host = 'app')
    {
        return $this->json($method, $this->host($host, "/api$path"), $data);
    }

    private function paid(string $plan, string $cycle): array
    {
        $inv = $this->api('POST', '/billing/checkout', ['plan' => $plan, 'cycle' => $cycle])->assertCreated()->json('data.invoice');
        $this->api('POST', "/billing/invoices/{$inv['id']}/simulate", ['result' => 'paid', 'method' => 'QRIS'])->assertJsonPath('data.status', 'paid');

        return $inv;
    }

    public function test_tiers_are_priced_per_quarter_and_year_and_old_pro_is_not_for_sale(): void
    {
        $expect = ['personal_free' => [0, 0], 'digital_basic' => [59000, 206000], 'digital_bisnis' => [99000, 366000],
            'digital_pro' => [159000, 606000], 'digital_proplus' => [199000, 766000]];
        foreach ($expect as $key => [$q, $y]) {
            $p = Plan::where('key', $key)->firstOrFail();
            $this->assertSame([$q, $y, ['quarterly', 'yearly'], true], [(int) $p->price_quarterly, (int) $p->price_yearly, $p->cycles(), $p->is_public], $key);
            if ($q) {
                $this->assertSame($q * 4 - 30000, $y, "$key: tahunan = 4 × 3 bulan − Rp30.000");
            }
        }
        $this->assertFalse(Plan::where('key', 'personal_pro')->value('is_public'));

        $this->actingAs($this->makeUser());
        $this->api('POST', '/billing/checkout', ['plan' => 'personal_pro', 'cycle' => 'monthly'])->assertStatus(422);
        $this->api('POST', '/billing/checkout', ['plan' => 'digital_pro', 'cycle' => 'monthly'])->assertJsonPath('error.code', 'cycle_unavailable');
        $show = $this->getJson('http://localhost/api/showcase')->assertOk()->json('data');
        $this->assertSame(array_keys($expect), array_column($show['plans'], 'key'));
        $this->assertSame('digital_pro', collect($show['plans'])->firstWhere('recommended', true)['key']);
        $this->assertSame(['Tampil profesional', 'Jualan & promosi', 'Kejar prospek', 'Merek & data sendiri'], array_slice(array_column($show['plans'], 'tagline'), 1));
        $this->assertArrayNotHasKey('tap_quota', $show['digital_card']);
        $row = collect($show['comparison'])->firstWhere('label', 'Label "Dibuat dengan TapCard"');
        $this->assertSame(array_fill_keys(array_keys($expect), 'Selalu tampil'), $row['values']);
    }

    public function test_yearly_checkout_bills_one_year_and_quarterly_ends_without_overflow(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $inv = $this->paid('digital_bisnis', 'yearly');
        $this->assertSame(366000, $inv['total']);
        $this->assertSame('1 tahun', $inv['period']);
        $this->assertSame('Paket Bisnis — 1 tahun', $inv['lines'][0]['label']);
        $this->assertSame('Hemat Rp30.000 dibanding 4× per 3 bulan', $inv['lines'][0]['note']);
        $sub = Subscription::acrossTenants()->where('tenant_id', $rina->personal_tenant_id)->firstOrFail();
        $this->assertSame('yearly', $sub->cycle);
        $this->assertSame(now()->addYearNoOverflow()->toDateString(), $sub->current_period_end->toDateString());
        $paid = json_decode(DB::table('notifications')->where(['user_id' => $rina->id, 'type' => 'invoice_paid'])->value('data'), true);
        $this->assertSame(['Bisnis', '1 tahun'], [$paid['plan'], $paid['period']]);

        $budi = $this->makeUser('budi@example.com', 'Budi');
        $this->actingAs($budi);
        $this->travelTo('2026-11-29 10:00:00');
        $this->paid('digital_basic', 'quarterly');
        $sub = Subscription::acrossTenants()->where('tenant_id', $budi->personal_tenant_id)->firstOrFail();
        $this->assertSame('2027-02-28', $sub->current_period_end->toDateString(), '29 Nov + 3 bulan = 28 Feb (tidak meluap ke 1 Mar)');
    }

    public function test_free_and_basic_tiers_lock_features_and_name_the_cheapest_tier(): void
    {
        $rina = $this->makeUser();
        $this->actingAs($rina);
        $locked = $this->api('GET', '/me')->assertOk()->json('data.workspace.locked');
        $this->assertSame(['key' => 'digital_pro', 'name' => 'Pro'], $locked['reminders']);
        $this->assertSame(['key' => 'digital_pro', 'name' => 'Pro'], $locked['lead_summary']);

        $lead = $this->api('POST', '/leads', ['name' => 'Andi'])->assertCreated()->json('data');
        $this->assertSame(0, DB::table('lead_reminders')->count(), 'Gratis: tanpa pengingat follow-up otomatis');
        $this->api('POST', "/leads/{$lead['id']}/reminders", ['due_at' => now()->addDay()->toIso8601String()])
            ->assertForbidden()->assertJsonPath('error.code', 'plan_feature')->assertJsonPath('error.unlock.name', 'Pro');
        $this->api('GET', '/reminders')->assertForbidden();
        $this->api('GET', '/leads/dashboard')->assertForbidden()->assertJsonPath('error.unlock.key', 'digital_pro');
        $this->api('PATCH', '/me', ['handle' => 'rina'])->assertForbidden()->assertJsonPath('error.message', 'Tautan @nama sendiri tersedia di paket Pro.');
        $this->assertSame(['key' => 'digital_pro', 'name' => 'Pro'], $this->api('GET', '/me/settings')->json('data.handle_unlock'));

        // bio kartu digital: blok dasar saja, tanpa formulir & pilihan tema
        $profile = Profile::acrossTenants()->where('user_id', $rina->id)->firstOrFail();
        $rules = BioPlan::rules($profile);
        $this->assertSame(['save_contact', 'contacts', 'button', 'text', 'video', 'divider'], $rules['blocks']);
        $this->assertSame([0, false, false, false], [$rules['forms'], $rules['form_export'], $rules['theme_custom'], $rules['theme_presets']]);
        $this->assertSame('Basic', $rules['unlock']['blocks']['image']['name']);
        $this->assertSame('Bisnis', $rules['unlock']['blocks']['product']['name']);
        $this->assertSame('Pro', $rules['unlock']['blocks']['form'] === null ? null : 'Pro', 'form dibuka Basic (lihat forms)');
        $this->assertSame('Basic', $rules['unlock']['forms']['name']);
        $this->assertSame('Basic', $rules['unlock']['theme_presets']['name']);
        $page = $this->api('GET', "/profiles/{$profile->public_id}/pages")->json('data.0');
        $save = fn (array $blocks, array $theme = []) => $this->api('PUT', "/profiles/{$profile->public_id}/pages/{$page['id']}",
            ['name' => 'Utama', 'theme' => $theme + $page['theme'], 'blocks' => $blocks]);
        $save([['type' => 'text', 'data' => ['title' => 'Halo', 'body' => 'Isi']]])->assertOk();
        $this->assertStringContainsString('paket Basic', $save([['type' => 'heading', 'data' => ['text' => 'Judul']]])->assertStatus(422)->json('error.fields')['blocks.0.type'][0]);
        $this->assertStringContainsString('paket Basic', $save([], ['preset' => 'ivory'])->assertStatus(422)->json('error.fields')['theme.preset'][0]);

        // Basic: gambar & 1 formulir boleh; produk → "Bisnis"; ekspor CSV terkunci
        $this->onPlan($rina, 'digital_basic');
        $save([['type' => 'heading', 'data' => ['text' => 'Judul']]], ['preset' => 'ivory'])->assertOk();
        $this->assertStringContainsString('paket Bisnis', $save([['type' => 'product', 'data' => ['items' => [['name' => 'Kopi', 'price' => '1000']]]]])->assertStatus(422)->json('error.fields')['blocks.0.type'][0]);
        $form = ['type' => 'form', 'data' => ['label' => 'Tanya', 'fields' => []]];
        $this->assertStringContainsString('maksimal 1', $save([$form, $form])->assertStatus(422)->json('error.fields')['blocks.1.type'][0]);
        $f = $save([$form])->assertOk()->json('data.blocks.0');
        $this->api('GET', "/forms/{$f['id']}")->assertJsonPath('data.can_export', false)->assertJsonPath('data.unlock.name', 'Bisnis');
        $this->assertStringContainsString('warna', strtolower($save([], ['accent' => 'coral-300'])->assertStatus(422)->json('error.fields')['theme.accent'][0]));

        // Pro: semua blok, follow-up, ringkasan lead, @nama
        $this->onPlan($rina, 'digital_pro');
        $this->assertSame(['bio_domain', 'advanced_analytics', 'pixel_seo', 'form_autoreply', 'block_schedule'], array_keys((array) $this->api('GET', '/me')->json('data.workspace.locked')), 'Pro: hanya fitur Pro+ yang terkunci');
        $this->api('POST', "/leads/{$lead['id']}/reminders", ['due_at' => now()->addDay()->toIso8601String()])->assertCreated();
        $this->api('GET', '/leads/dashboard')->assertOk();
        $this->api('PATCH', '/me', ['handle' => 'rina'])->assertOk()->assertJsonPath('data.handle', 'rina');
        $this->api('GET', "/forms/{$f['id']}")->assertJsonPath('data.can_export', true);

        // turun ke Gratis: @nama yang sudah ada tetap jalan, menghapusnya boleh
        $this->onPlan($rina, 'personal_free');
        $this->get($this->host('tap', '/@rina'))->assertRedirect();
        $this->api('PATCH', '/me', ['handle' => null])->assertOk();
    }

    public function test_every_digital_tier_allows_one_profile_and_keeps_existing_extra_profiles(): void
    {
        foreach ([...array_keys(DigitalTiers::definitions()), 'personal_pro'] as $key) {
            $this->assertSame(1, Plan::where('key', $key)->value('limits')['profiles_per_user'], "1 profil ($key)");
        }
        $this->assertStringNotContainsString('profil', strtolower(implode(' ', DigitalTiers::definitions()['digital_proplus'][5])));

        $rina = $this->onPlan($this->makeUser(), 'digital_proplus');
        $this->actingAs($rina);
        $this->api('POST', '/profiles', ['label' => 'Pribadi'])->assertStatus(402)->assertJsonPath('error.code', 'plan_limit_reached');

        // pengguna lama yang sudah punya lebih dari 1 profil (aturan lama): tidak dihapus, hanya tidak bisa menambah
        $main = Profile::acrossTenants()->where('user_id', $rina->id)->firstOrFail();
        foreach (['Pribadi', 'Komunitas'] as $label) {
            Profile::acrossTenants()->create(['user_id' => $rina->id, 'label' => $label, 'display_name' => $label, 'theme' => [], 'locale' => 'id']);
        }
        $this->assertCount(3, $this->api('GET', '/profiles')->assertOk()->json('data'));
        $this->api('POST', '/profiles', ['label' => 'Lagi'])->assertStatus(402);

        $card = Card::acrossTenants()->where(['holder_user_id' => $rina->id, 'form' => 'digital'])->firstOrFail();
        $this->assertSame($main->id, $card->profile_id);
        $this->getJson($this->host('tap', "/api/c/{$card->card_token}"))->assertOk()
            ->assertJsonPath('data.state', 'profile')->assertJsonPath('data.profile.display_name', $main->display_name);
    }

    public function test_comparison_lists_secure_qr_for_pro_tiers_only(): void
    {
        $rows = collect(DigitalTiers::comparison(DigitalTiers::forSale()));
        $qr = $rows->firstWhere('label', 'QR aman (dinamis) sekali pakai');
        $this->assertNotNull($qr);
        $this->assertSame(['personal_free' => false, 'digital_basic' => false, 'digital_bisnis' => false, 'digital_pro' => true, 'digital_proplus' => true], $qr['values']);
        $this->assertNull($rows->first(fn ($r) => str_contains(strtolower($r['label']), 'profil')), 'baris profil dihapus (semua paket 1 profil)');
    }

    public function test_company_workspaces_keep_follow_ups_and_lead_summary(): void
    {
        $owner = $this->makeUser('owner@majujaya.id', 'Owner MJ');
        $org = Tenant::create(['type' => TenantType::Company, 'name' => 'Maju Jaya', 'slug' => 'majujaya', 'owner_user_id' => $owner->id,
            'status' => 'active', 'plan_id' => Plan::where('key', 'starter')->value('id'), 'settings' => Tenant::DEFAULT_SETTINGS]);
        app(CurrentTenant::class)->run($org, fn () => TenantMember::create(['user_id' => $owner->id, 'role_id' => Role::system('owner')->id, 'status' => 'active']));
        $this->actingAs($owner);
        $this->api('GET', '/reminders', host: 'majujaya')->assertOk();
        $this->api('GET', '/leads/dashboard', host: 'majujaya')->assertOk();
        $this->assertSame([], (array) $this->api('GET', '/me', host: 'majujaya')->json('data.workspace.locked'));
    }

    public function test_existing_personal_pro_keeps_pro_features_then_renews_as_pro_at_new_price(): void
    {
        $rina = $this->makeUser();
        $tenant = Tenant::find($rina->personal_tenant_id);
        $legacy = Plan::where('key', 'personal_pro')->firstOrFail();
        $this->onPlan($rina, 'personal_pro');
        $sub = Subscription::create(['tenant_id' => $tenant->id, 'plan_id' => $legacy->id, 'cycle' => 'monthly', 'status' => 'active',
            'current_period_start' => now()->subDays(25), 'current_period_end' => now()->addDays(5)]);
        $current = Invoice::create(['tenant_id' => $tenant->id, 'number' => 'INV/2026/11/000001', 'type' => 'subscription', 'status' => 'paid',
            'subscription_id' => $sub->id, 'plan_id' => $legacy->id, 'cycle' => 'monthly', 'lines' => [['code' => 'personal_pro-monthly', 'label' => 'Paket Personal Pro — 1 bulan', 'qty' => 1, 'amount' => 49000]],
            'subtotal' => 49000, 'total' => 49000, 'issued_at' => now()->subDays(25), 'paid_at' => now()->subDays(25)]);

        // sampai periode habis: fitur = Pro (semua blok bio, follow-up, ringkasan lead, @nama)
        $this->actingAs($rina);
        $profile = Profile::acrossTenants()->where('user_id', $rina->id)->firstOrFail();
        $this->assertNull(BioPlan::rules($profile)['blocks']);
        $this->api('GET', '/reminders')->assertOk();
        $this->api('PATCH', '/me', ['handle' => 'rina'])->assertOk();
        $billing = $this->api('GET', '/billing')->assertOk()->json('data');
        $this->assertSame('personal_pro', $billing['plan']['key']);
        $this->assertSame(['key' => 'digital_pro', 'name' => 'Pro'], $billing['successor']);
        $this->assertNotContains('personal_pro', array_column($billing['plans'], 'key'));

        // H-7: perpanjangan = Pro per 3 bulan dengan harga baru; invoice lama tidak berubah
        $this->artisan('tapcard:subscriptions')->assertSuccessful();
        $renewal = Invoice::acrossTenants()->where('tenant_id', $tenant->id)->where('status', 'issued')->firstOrFail();
        $this->assertSame([159000, 'quarterly', 'digital_pro', 'Perpanjangan Pro — 3 bulan'],
            [(int) $renewal->total, $renewal->cycle, Plan::find($renewal->plan_id)->key, $renewal->lines[0]['label']]);
        $this->assertSame([49000, 'paid', 'monthly'], [(int) $current->fresh()->total, $current->fresh()->status, $current->fresh()->cycle]);
        $due = json_decode(DB::table('notifications')->where(['user_id' => $rina->id, 'type' => 'invoice_due'])->value('data'), true);
        $this->assertSame(['Pro', '3 bulan', 'Personal Pro'], [$due['plan'], $due['period'], $due['from']]);

        // bayar → disambung dari akhir periode lama, paket kini Pro, kabar plan_changed dengan periode
        $end = $sub->fresh()->current_period_end;
        $renewal->update(['payment_provider' => 'simulator']);
        $this->api('POST', "/billing/invoices/{$renewal->public_id}/simulate", ['result' => 'paid', 'method' => 'QRIS'])->assertJsonPath('data.status', 'paid');
        $sub->refresh();
        $this->assertSame(['digital_pro', 'quarterly'], [Plan::find($sub->plan_id)->key, $sub->cycle]);
        $this->assertSame($end->copy()->addMonthsNoOverflow(3)->toDateString(), $sub->current_period_end->toDateString());
        $this->assertSame('digital_pro', $tenant->fresh()->plan->key);
        $changed = json_decode(DB::table('notifications')->where(['user_id' => $rina->id, 'type' => 'plan_changed'])->value('data'), true);
        $this->assertSame(['Pro', 'Personal Pro', 'successor', '3 bulan'], [$changed['plan'], $changed['from'], $changed['reason'], $changed['period']]);
    }

    public function test_personal_workspaces_never_reach_webhooks_whatever_the_plan(): void
    {
        $rina = $this->makeUser();
        $tenant = Tenant::find($rina->personal_tenant_id);
        $tenant->update(['plan_id' => Plan::where('key', 'digital_proplus')->value('id'), 'limit_overrides' => ['features' => ['webhooks' => true]]]);
        PlanFeatures::forget($tenant);
        $this->actingAs($rina);
        foreach ([['GET', '/webhooks'], ['GET', '/webhooks/catalog'], ['POST', '/webhooks']] as [$m, $path]) {
            $this->api($m, $path, ['url' => 'https://hooks.example.com/x', 'events' => ['lead.created']])->assertNotFound();
        }
        $this->assertFalse((bool) (Plan::where('key', 'digital_proplus')->value('features')['webhooks'] ?? false), 'tidak ada paket digital dengan webhook');

        // endpoint yang (entah bagaimana) ada di workspace personal tidak pernah menerima event
        $e = WebhookEndpoint::acrossTenants()->create(['tenant_id' => $tenant->id, 'url' => 'https://hooks.example.com/x', 'events' => ['lead.created'], 'secret' => 'rahasia']);
        Webhooks::forget($tenant->id);
        Webhooks::emit($tenant->id, 'lead.created', ['lead' => ['id' => 'x']]);
        $this->assertSame(0, WebhookDelivery::acrossTenants()->where('endpoint_id', $e->id)->count());
    }

    private function unused(User $u): void
    {
        $this->makeCard(CardStatus::Active, $u);
    }
}
