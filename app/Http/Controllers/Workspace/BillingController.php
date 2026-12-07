<?php

namespace App\Http\Controllers\Workspace;

use App\Actions\Billing\ApplyPayment;
use App\Actions\Billing\CreateCheckout;
use App\Authz\PlanFeatures;
use App\Exceptions\ApiError;
use App\Models\Card;
use App\Models\Connection;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Payment\Gateways\SimulatorGateway;
use App\Services\Payment\PaymentService;
use App\Support\Audit;
use App\Support\Billing\DigitalTiers;
use App\Support\Billing\InvoicePdf;
use App\Support\CardOrdering;
use App\Support\Http\Table;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** OR-05 â€” Paket & tagihan: paket aktif + pemakaian, perbandingan paket, checkout, invoice, batal/lanjutkan langganan. */
class BillingController extends WorkspaceController
{
    /** Daftar fitur yang dibandingkan di halaman paket: [label, kunci limit | fitur, satuan]. */
    private const COMPARE = [
        ['Kartu aktif', 'limit:cards_active', 'kartu'],
        ['Koneksi tersimpan', 'limit:connections', 'koneksi'],
        ['Riwayat analitik', 'limit:analytics_days', 'hari'],
        ['QR aman (dinamis) sekali pakai', 'feature:dynamic_qr', null],
        ['Pengingat follow-up', 'feature:reminders', null],
        ['Mode Event (acara & kartu di acara)', 'feature:event_mode', null],
        ['Check-in peserta acara (scan di lokasi)', 'feature:events_checkin', null],
    ];

    public function show(): JsonResponse
    {
        $this->access()->authorize('billing.view');
        $tenant = $this->tenant()->load('plan');
        $sub = Subscription::where('tenant_id', $tenant->id)->with('plan')->first();
        $limits = PlanFeatures::effective($tenant)['limits'];
        $plans = Plan::where('tenant_type', $tenant->type->value)->where('is_public', true)->orderBy('sort')->get();
        $personal = $tenant->type->value === 'personal';
        $successor = DigitalTiers::successor($tenant->plan);
        $open = Invoice::where('tenant_id', $tenant->id)->whereIn('status', ['issued', 'overdue'])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->latest('id')->with('plan')->first();

        return response()->json(['data' => [
            'company' => $tenant->type->value !== 'personal',
            'expired' => $sub?->status === 'expired' && $tenant->type->value !== 'personal',
            'plan' => self::presentPlan($tenant->plan),
            'subscription' => $sub ? [
                'id' => $sub->public_id, 'plan' => $sub->plan->name, 'plan_key' => $sub->plan->key, 'cycle' => $sub->cycle, 'status' => $sub->status,
                'current_period_end' => $sub->current_period_end->toIso8601String(), 'grace_until' => $sub->grace_until?->toIso8601String(),
                'cancel_at_period_end' => $sub->cancel_at_period_end,
            ] : null,
            'usage' => [
                ['label' => 'Kartu aktif', 'used' => Card::where('form', Card::PHYSICAL)->whereIn('status', ['active', 'paused'])->count(), 'limit' => $limits['cards_active'] ?? null],
                ['label' => 'Koneksi', 'used' => Connection::whereNull('merged_into_id')->count(), 'limit' => $limits['connections'] ?? null],
            ],
            'plans' => $plans->map(fn (Plan $p) => self::presentPlan($p) + ['compare' => self::compare($p)])->values(),
            // personal (kartu digital): tabel perbandingan lengkap di bawah kartu harga
            'comparison' => $personal ? DigitalTiers::comparison($plans) : null,
            // paket lama yang tidak dijual lagi → diperpanjang sebagai paket penerus dengan harga baru
            'successor' => $successor ? ['key' => $successor->key, 'name' => $successor->name] : null,
            'open_invoice' => $open ? self::presentInvoice($open) : null,
            'gateway' => PaymentService::info(),
        ]]);
    }

    /** POST /api/billing/checkout {plan, cycle} â†’ invoice + URL halaman bayar. */
    public function checkout(Request $request, CreateCheckout $create): JsonResponse
    {
        $this->access()->authorize('billing.manage');
        $data = $request->validate([
            'plan' => ['required', Rule::exists('plans', 'key')->where('is_public', true)],
            'cycle' => ['required', Rule::in(array_keys(PaymentService::CYCLES))],
            'voucher' => ['nullable', 'string', 'max:32'],
        ]);
        $plan = Plan::where('key', $data['plan'])->firstOrFail();
        $r = $create->handle($this->tenant(), $this->user(), $plan, $data['cycle'], $request->getSchemeAndHttpHost(), $data['voucher'] ?? null);

        return response()->json(['data' => ['invoice' => self::presentInvoice($r['invoice']), 'payment_url' => $r['payment_url']]], 201);
    }

    /** POST /api/billing/voucher {code, plan, cycle} -> pratinjau potongan sebelum checkout. */
    public function voucher(Request $request): JsonResponse
    {
        $this->access()->authorize('billing.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'plan' => ['required', Rule::exists('plans', 'key')->where('is_public', true)],
            'cycle' => ['required', Rule::in(array_keys(PaymentService::CYCLES))],
        ]);
        $plan = Plan::where('key', $data['plan'])->firstOrFail();
        $v = CreateCheckout::voucher($data['code'], $this->tenant(), $plan);
        $price = PaymentService::price($plan, $data['cycle']);
        $discount = $v->discountFor($price);

        return response()->json(['data' => ['code' => $v->code, 'description' => $v->description, 'price' => $price, 'discount' => $discount, 'total' => $price - $discount]]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $this->access()->authorize('billing.view');
        $q = Invoice::with('plan')->when($request->query('status'), fn ($w, $s) => $w->where('status', $s));

        return Table::json(Table::paginate($q, $request, ['number' => 'number', 'total' => 'total', 'created_at' => 'created_at', 'paid_at' => 'paid_at'], '-created_at', ['number'], 10),
            fn (Invoice $i) => self::presentInvoice($i), $request);
    }

    /** GET /api/billing/invoices/{invoice}/pdf — tagihan sebagai PDF (dibuat sekali per isi tagihan, disimpan di disk documents). */
    public function invoicePdf(Invoice $invoice): Response
    {
        $this->authorizeInvoice($invoice, 'billing.view');
        $pdf = InvoicePdf::store($invoice, $this->tenant()->name);

        return response(Storage::disk('documents')->get($pdf['path']), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf['filename'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function invoice(Invoice $invoice): JsonResponse
    {
        $this->authorizeInvoice($invoice, 'billing.view');

        return response()->json(['data' => self::presentInvoice($invoice->load('plan')) + [
            'tenant' => $this->tenant()->name,
            'bill_to' => $invoice->billing_snapshot,
            'simulator' => $invoice->payment_provider === 'simulator',
            // ringkasan setelah lunas: paket & masa aktif yang kini berjalan
            'active_period' => $invoice->status === 'paid' && $invoice->type === 'subscription'
                ? Subscription::where('tenant_id', $invoice->tenant_id)->first()?->activePeriod() : null,
            // tagihan kedaluwarsa â†’ tempat membuat tagihan baru
            'renew_to' => match (true) {
                $invoice->type === 'topup' => '/settings',
                (bool) $invoice->order_id => '/orders',
                default => '/billing',
            },
            // halaman tujuan setelah bayar (pesanan kartu â†’ halaman pesanan, tambahan tap â†’ pengaturan)
            'return_to' => match (true) {
                $invoice->type === 'topup' => '/settings',
                $invoice->order_id && ($o = Order::withoutGlobalScopes()->find($invoice->order_id)) !== null => "/orders/{$o->public_id}",
                default => "/billing/invoices/{$invoice->public_id}",
            },
        ]]);
    }

    /** POST /api/billing/invoices/{id}/pay â€” buka (lagi) halaman bayar invoice yang masih terbuka. */
    public function pay(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeInvoice($invoice, 'billing.manage');
        if ($invoice->type === 'order') {
            CardOrdering::ensureOpen(); // pesanan kartu fisik tidak boleh dibayar lewat jalur tagihan saat ditutup
        }
        if (! $invoice->isPayable()) {
            throw new ApiError('invoice_not_payable', $invoice->status === 'paid' ? 'Invoice ini sudah lunas.' : 'Invoice ini sudah tidak berlaku. Buat pembayaran baru dari halaman Paket.');
        }
        $back = $invoice->order_id && ($order = Order::withoutGlobalScopes()->find($invoice->order_id))
            ? "/orders/{$order->public_id}" : "/billing/invoices/{$invoice->public_id}";

        return response()->json(['data' => ['payment_url' => PaymentService::startPayment($invoice, $this->user(), $request->getSchemeAndHttpHost().$back)]]);
    }

    /**
     * POST /api/billing/invoices/{id}/abandon {reason: cancelled|expired|failed} — pengguna kembali dari gateway tanpa membayar
     * (`?status=cancelled` di alamat kembali): invoice langsung dibatalkan, tidak menggantung sampai batas waktu. Idempoten.
     */
    public function abandon(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeInvoice($invoice, 'billing.manage');
        $request->validate(['reason' => ['required', Rule::in(['cancelled', 'canceled', 'expired', 'failed'])]]);
        if ($invoice->abandon()) {
            Audit::tenant($invoice->tenant_id, 'invoice.abandoned', $invoice, null, ['reason' => $request->input('reason')]);
        }

        return response()->json(['data' => self::presentInvoice($invoice->fresh('plan'))]);
    }

    /**
     * POST /api/billing/invoices/{id}/check â€” tanya status pembayaran langsung ke gateway (dipakai saat pengguna kembali
     * dari halaman bayar, sebelum/tanpa menunggu webhook). Hasilnya lewat jalur yang sama: ApplyPayment.
     */
    public function check(Request $request, Invoice $invoice, ApplyPayment $apply): JsonResponse
    {
        $this->authorizeInvoice($invoice, 'billing.view');
        if ($request->boolean('returned')) {
            $invoice->markReturned(); // kembali dari gateway (?paid=1): kunci sampai kabar lunas datang
        }
        if ($invoice->isPayable() && ($gw = PaymentService::gatewayFor($invoice->payment_provider)) && ($n = $gw->fetchStatus($invoice))) {
            $apply->handle($n);
        }

        return response()->json(['data' => self::presentInvoice($invoice->fresh('plan'))]);
    }

    /** POST /api/billing/invoices/{id}/simulate {result, method} â€” hanya gateway simulator (lokal/test). */
    public function simulate(Request $request, Invoice $invoice, ApplyPayment $apply): JsonResponse
    {
        $this->authorizeInvoice($invoice, 'billing.manage');
        abort_unless($invoice->payment_provider === 'simulator' && ! app()->isProduction(), 404);
        $data = $request->validate(['result' => ['required', Rule::in(['paid', 'failed'])], 'method' => ['required', 'string', 'max:40']]);
        $outcome = $apply->handle(SimulatorGateway::notification($invoice, $data['result'], $data['method']));

        return response()->json(['data' => ['outcome' => $outcome] + self::presentInvoice($invoice->fresh('plan'))]);
    }

    /** POST /api/billing/cancel â€” berhenti di akhir periode (fitur berbayar tetap jalan sampai tanggal itu). */
    public function cancel(Request $request): JsonResponse
    {
        $this->access()->authorize('billing.manage');
        $resume = $request->boolean('resume');
        $sub = Subscription::where('tenant_id', $this->tenant()->id)->whereIn('status', ['active', 'trialing'])->firstOrFail();
        $sub->update(['cancel_at_period_end' => ! $resume]);
        Audit::tenant($this->tenant()->id, $resume ? 'billing.resumed' : 'billing.cancelled', $sub);

        return $this->show();
    }

    public static function presentPlan(?Plan $p): ?array
    {
        return $p ? [
            'key' => $p->key, 'name' => $p->name, 'price_monthly' => (int) $p->price_monthly, 'price_quarterly' => (int) $p->price_quarterly,
            'price_yearly' => (int) $p->price_yearly, 'price_semiannual' => (int) $p->price_semiannual, 'cycles' => $p->cycles(),
            'cycle_labels' => collect($p->cycles())->mapWithKeys(fn ($c) => [$c => PaymentService::periodLabel($c)]),
            'prices' => collect($p->cycles())->mapWithKeys(fn ($c) => [$c => $p->priceFor($c)]),
            'cards_max' => $p->limits['cards_active'] ?? null,
            'yearly_saving' => PaymentService::yearlySaving($p), 'free' => $p->isFree(),
        ] + (DigitalTiers::isDigital($p) ? DigitalTiers::copy($p) : []) : null;
    }

    private static function compare(Plan $p): array
    {
        return array_map(function ($row) use ($p) {
            [$label, $key, $unit] = $row;
            [$kind, $k] = explode(':', $key);
            $v = $kind === 'limit' ? ($p->limits[$k] ?? null) : (bool) ($p->features[$k] ?? false);

            return ['label' => $label, 'value' => $kind === 'limit' ? ($v === null ? 'Tanpa batas' : number_format($v, 0, ',', '.').' '.$unit) : $v];
        }, self::COMPARE);
    }

    /** Pembeli tambahan tap boleh melihat & membayar invoicenya sendiri walau tanpa izin tagihan workspace. */
    private function authorizeInvoice(Invoice $invoice, string $permission): void
    {
        if ($invoice->type !== 'topup' || $invoice->user_id !== $this->user()->id) {
            $this->access()->authorize($permission);
        }
    }

    public static function presentInvoice(Invoice $i): array
    {
        return [
            'id' => $i->public_id, 'number' => $i->number, 'status' => $i->status, 'type' => $i->type,
            'plan' => $i->plan?->name, 'cycle' => $i->cycle, 'period' => PaymentService::periodLabel($i->cycle), 'lines' => $i->lines,
            'subtotal' => (int) $i->subtotal, 'discount' => (int) $i->discount, 'tax' => (int) $i->tax, 'total' => (int) $i->total,
            'issued_at' => $i->issued_at?->toIso8601String(), 'due_at' => $i->due_at?->toIso8601String(), 'paid_at' => $i->paid_at?->toIso8601String(),
            // batas bayar untuk hitung mundur; server_now = acuan jam (jam perangkat pengguna bisa meleset)
            'expires_at' => $i->status === 'paid' ? null : $i->expires_at?->toIso8601String(), 'server_now' => now()->toIso8601String(),
            'payment_method' => $i->payment_method, 'payment_url' => $i->livePaymentUrl(), 'payment_pending' => $i->awaitingConfirmation(),
        ];
    }
}
