<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\TenantInviteController;
use App\Http\Controllers\Mobile\MobileAuthController;
use App\Http\Controllers\Mobile\V1 as MobileV1;
use App\Http\Controllers\Public\WellKnownController;
use App\Http\Controllers\Workspace\ActivationController;
use App\Http\Controllers\Workspace\AddonController;
use App\Http\Controllers\Workspace\AnalyticsController;
use App\Http\Controllers\Workspace\BillingController;
use App\Http\Controllers\Workspace\BioDomainController;
use App\Http\Controllers\Workspace\BioImageController;
use App\Http\Controllers\Workspace\BioPageController;
use App\Http\Controllers\Workspace\BrandKitController;
use App\Http\Controllers\Workspace\CardController;
use App\Http\Controllers\Workspace\CardLoginKeyController;
use App\Http\Controllers\Workspace\CardReportController;
use App\Http\Controllers\Workspace\CartController;
use App\Http\Controllers\Workspace\CheckoutController;
use App\Http\Controllers\Workspace\ClientErrorController;
use App\Http\Controllers\Workspace\CompanyController;
use App\Http\Controllers\Workspace\ConnectionController;
use App\Http\Controllers\Workspace\DashboardController;
use App\Http\Controllers\Workspace\DesignController;
use App\Http\Controllers\Workspace\EventCheckinController;
use App\Http\Controllers\Workspace\EventController;
use App\Http\Controllers\Workspace\FormResponseController;
use App\Http\Controllers\Workspace\ImportController;
use App\Http\Controllers\Workspace\LeadDashboardController;
use App\Http\Controllers\Workspace\MeController;
use App\Http\Controllers\Workspace\NotificationController;
use App\Http\Controllers\Workspace\OrderController;
use App\Http\Controllers\Workspace\ProfileController;
use App\Http\Controllers\Workspace\ReceiptController;
use App\Http\Controllers\Workspace\ReminderController;
use App\Http\Controllers\Workspace\ScanController;
use App\Http\Controllers\Workspace\StreamController;
use App\Http\Controllers\Workspace\TicketController;
use App\Http\Controllers\Workspace\WebhookController;
use App\Http\Controllers\Workspace\WorkspaceBrandController;
use Illuminate\Support\Facades\Route;

/*
| app.{base} & {slug}.{base} — BSD §8.3–§8.4. Endpoint sama; izin & paket yang membedakan.
*/

// ── Autentikasi ────────────────────────────────────────────
// Pengguna masuk dengan Google atau kartu NFC + PIN — tanpa email + password (panel staf punya login sendiri).
Route::controller(AuthController::class)->prefix('api/auth')->group(function () {
    Route::get('/altcha', 'altcha')->middleware('throttle:60,1')->name('auth.altcha');
    Route::post('/card', 'card')->middleware('throttle:10,1')->name('auth.card');
    Route::post('/password', 'password')->middleware('throttle:company-login')->name('auth.password');
    Route::post('/dev', 'dev')->middleware('throttle:30,1')->name('auth.dev');
    Route::post('/logout', 'logout')->name('logout');
});
// Aplikasi native: login kartu/Google → token bearer; perangkat & push. Selebihnya memakai /api/* yang sama dengan header Authorization.
Route::controller(MobileAuthController::class)->prefix('api/mobile')->name('mobile.')->group(function () {
    Route::get('/config', 'config')->middleware('throttle:60,1')->name('config');
    Route::post('/login/card', 'card')->middleware('throttle:10,1')->name('login.card');
    Route::post('/login/google', 'google')->middleware('throttle:20,1')->name('login.google');
    Route::middleware('auth')->group(function () {
        Route::post('/logout', 'logout')->name('logout');
        Route::get('/devices', 'devices')->name('devices');
        Route::delete('/devices/{id}', 'revoke')->where('id', 'all|[0-9]+')->name('devices.revoke');
        Route::post('/push-token', 'push')->middleware('throttle:30,1')->name('push');
    });
});
// ── API aplikasi native v1 ─────────────────────────────────
// /api/mobile/v1/* — kontrak stabil & berversi untuk aplikasi Flutter/RN: bearer `tcm_…`, ember batas laju sendiri `mobile-v1`,
// amplop {data, meta?}. Logika bisnis memakai Action/Model yang sama dengan web. Dokumen: mobile-app-kit/06-mobile-v1-endpoints.md.
// Mudah dipindah ke host/pool sendiri nanti (group ini tidak bergantung pada rute web lain).
Route::middleware(['auth', 'throttle:mobile-v1'])->prefix('api/mobile/v1')->name('mobile.v1.')->group(function () {
    Route::get('/bootstrap', [MobileV1\BootstrapController::class, 'show'])->name('bootstrap');
    Route::get('/cards', [MobileV1\CardController::class, 'index'])->name('cards');
    Route::get('/cards/{id}', [MobileV1\CardController::class, 'show'])->where('id', '[0-9A-Za-z]{10}')->name('cards.show');
    Route::get('/cards/{id}/qr', [MobileV1\CardController::class, 'qr'])->where('id', '[0-9A-Za-z]{10}')->name('cards.qr');
    Route::post('/cards/{id}/share', [MobileV1\CardController::class, 'share'])->where('id', '[0-9A-Za-z]{10}')->name('cards.share');
    // aksi kartu (membungkus Action web), paket offline, gambar yang dirender server, tulis NFC
    Route::patch('/cards/{id}', [MobileV1\CardActionController::class, 'update'])->where('id', '[0-9A-Za-z]{10}')->name('cards.update');
    Route::post('/cards/{id}/lost', [MobileV1\CardActionController::class, 'lost'])->where('id', '[0-9A-Za-z]{10}')->name('cards.lost');
    Route::post('/cards/{id}/found', [MobileV1\CardActionController::class, 'found'])->where('id', '[0-9A-Za-z]{10}')->name('cards.found');
    Route::post('/cards/{id}/pause', [MobileV1\CardActionController::class, 'pause'])->where('id', '[0-9A-Za-z]{10}')->name('cards.pause');
    Route::post('/cards/{id}/resume', [MobileV1\CardActionController::class, 'resume'])->where('id', '[0-9A-Za-z]{10}')->name('cards.resume');
    Route::post('/cards/{id}/activate', [MobileV1\CardActionController::class, 'activate'])->where('id', '[0-9A-Za-z]{10}')->middleware('throttle:mobile-activate')->name('cards.activate');
    Route::get('/cards/{id}/offline', [MobileV1\OfflineController::class, 'show'])->where('id', '[0-9A-Za-z]{10}')->name('cards.offline');
    Route::get('/offline', [MobileV1\OfflineController::class, 'index'])->name('offline');
    Route::get('/fonts', [MobileV1\OfflineController::class, 'fonts'])->name('fonts');
    Route::get('/cards/{id}/qr.svg', [MobileV1\RenderController::class, 'qrSvg'])->where('id', '[0-9A-Za-z]{10}')->name('cards.qr.svg');
    Route::get('/cards/{id}/qr.png', [MobileV1\RenderController::class, 'qrPng'])->where('id', '[0-9A-Za-z]{10}')->name('cards.qr.png');
    Route::get('/cards/{id}/image', [MobileV1\RenderController::class, 'image'])->where('id', '[0-9A-Za-z]{10}')->name('cards.image');
    Route::get('/qr.svg', [MobileV1\RenderController::class, 'genericSvg'])->name('qr.svg');
    Route::get('/qr.png', [MobileV1\RenderController::class, 'genericPng'])->name('qr.png');
    Route::post('/cards/{id}/nfc/write-session', [MobileV1\NfcController::class, 'writeSession'])->where('id', '[0-9A-Za-z]{10}')->name('nfc.write-session');
    Route::post('/cards/{id}/nfc/write-confirm', [MobileV1\NfcController::class, 'writeConfirm'])->where('id', '[0-9A-Za-z]{10}')->name('nfc.write-confirm');
    Route::post('/scan', [MobileV1\ScanController::class, 'preview'])->name('scan');
    Route::post('/scan/save', [MobileV1\ScanController::class, 'save'])->name('scan.save');
    Route::get('/inbox', [MobileV1\InboxController::class, 'index'])->name('inbox');
    Route::post('/inbox/read', [MobileV1\InboxController::class, 'read'])->name('inbox.read');
    Route::get('/connections', [MobileV1\InboxController::class, 'connections'])->name('connections');
    Route::post('/sync', [MobileV1\SyncController::class, 'store'])->name('sync');
});
// spesifikasi OpenAPI (tanpa login): sumber kanonik docs/mobile/openapi.json
Route::get('/api/mobile/v1/openapi.json', [MobileV1\OpenApiController::class, 'show'])->middleware('throttle:60,1')->name('mobile.v1.openapi');
// ── akhir API aplikasi native v1 ───────────────────────────
Route::get('/.well-known/apple-app-site-association', [WellKnownController::class, 'apple'])->name('wk.apple');
Route::get('/.well-known/assetlinks.json', [WellKnownController::class, 'android'])->name('wk.android');
// Undangan karyawan (host perusahaan): cek tautan & aktivasi — tamu belum punya sesi
Route::controller(TenantInviteController::class)->prefix('api/invites')->name('invites.')->group(function () {
    Route::get('/{token}', 'show')->middleware('throttle:60,1')->name('show');
    Route::post('/{token}/accept', 'accept')->middleware('throttle:invite-accept')->name('accept');
});
Route::get('/auth/google/redirect', [GoogleController::class, 'redirect'])->name('google.redirect');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
Route::get('/auth/handoff', [GoogleController::class, 'handoff'])->middleware('throttle:30,1')->name('google.handoff');

Route::middleware('auth')->prefix('api')->name('api.')->group(function () {
    Route::get('/me', [MeController::class, 'show'])->name('me');
    Route::patch('/me', [MeController::class, 'update'])->name('me.update');
    Route::put('/me/tour', [MeController::class, 'tour'])->name('me.tour');
    Route::get('/me/settings', [MeController::class, 'settings'])->name('me.settings');
    Route::post('/me/onboarding', [MeController::class, 'onboarding'])->name('me.onboarding');
    Route::get('/me/permissions', [MeController::class, 'permissions'])->name('me.permissions');
    Route::get('/me/export', [MeController::class, 'export'])->name('me.export');
    Route::delete('/me', [MeController::class, 'destroy'])->name('me.destroy');

    Route::get('/dashboard', [DashboardController::class, 'summary'])->name('dashboard');

    Route::post('/cards/digital', [CardController::class, 'createDigital'])->middleware('throttle:10,1')->name('cards.digital');
    Route::post('/cards/activate', [ActivationController::class, 'activate'])->middleware('throttle:activate')->name('cards.activate');
    Route::post('/cards/claim', [ActivationController::class, 'claim'])->middleware('throttle:activate')->name('cards.claim');
    Route::post('/cards/{token}/replacement', [CardController::class, 'requestReplacement'])->name('cards.replacement');
    Route::post('/cards/{token}/renew', [CardController::class, 'renew'])->middleware('throttle:20,1')->name('cards.renew');
    Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
    Route::get('/receipts/{id}', [ReceiptController::class, 'show'])->where('id', '[0-9A-Z]{26}')->name('receipts.show');
    Route::post('/cards/{token}/dynamic-qr', [CardController::class, 'dynamicQr'])->middleware('throttle:30,1')->name('cards.dynamic-qr');
    Route::get('/cards/{token}/activation', [ActivationController::class, 'info'])->name('cards.activation');
    Route::get('/cards', [CardController::class, 'list'])->name('cards.list');
    Route::post('/cards/{token}/shared', [CardController::class, 'shared'])->middleware('throttle:60,1')->name('cards.shared');
    Route::put('/cards/{token}/login-key', [CardLoginKeyController::class, 'update'])->middleware('throttle:10,1')->name('cards.login-key');
    Route::delete('/cards/{token}/login-key', [CardLoginKeyController::class, 'destroy'])->name('cards.login-key.destroy');
    Route::get('/cards/{token}/visual', [CardController::class, 'visual'])->name('cards.visual');
    Route::put('/cards/{token}/design', [CardController::class, 'design'])->name('cards.design');
    Route::get('/cards/{token}', [CardController::class, 'detail'])->name('cards.detail');
    Route::patch('/cards/{token}', [CardController::class, 'update'])->name('cards.update');

    Route::get('/bio/themes', [ProfileController::class, 'themes'])->name('bio.themes');
    Route::get('/profiles', [ProfileController::class, 'list'])->name('profiles.list');
    Route::post('/profiles', [ProfileController::class, 'store'])->name('profiles.store');
    Route::get('/profiles/{profile}', [ProfileController::class, 'detail'])->name('profiles.detail');
    Route::get('/profiles/{profile}/preview', [ProfileController::class, 'preview'])->name('profiles.preview');
    Route::patch('/profiles/{profile}', [ProfileController::class, 'update'])->name('profiles.update');
    Route::delete('/profiles/{profile}', [ProfileController::class, 'destroy'])->name('profiles.destroy');
    Route::put('/profiles/{profile}/fields', [ProfileController::class, 'fields'])->name('profiles.fields');
    Route::post('/profiles/{profile}/avatar', [ProfileController::class, 'avatar'])->name('profiles.avatar');
    Route::post('/profiles/{profile}/field-image', [ProfileController::class, 'fieldImage'])->middleware('throttle:30,1')->name('profiles.field-image');
    Route::get('/profiles/{profile}/pages', [BioPageController::class, 'index'])->name('bio-pages.index');
    Route::post('/profiles/{profile}/pages', [BioPageController::class, 'store'])->name('bio-pages.store');
    Route::put('/profiles/{profile}/pages/{page}', [BioPageController::class, 'update'])->name('bio-pages.update');
    Route::post('/profiles/{profile}/pages/{page}/activate', [BioPageController::class, 'activate'])->name('bio-pages.activate');
    Route::delete('/profiles/{profile}/pages/{page}', [BioPageController::class, 'destroy'])->name('bio-pages.destroy');
    Route::post('/profiles/{profile}/bio-images', [BioImageController::class, 'store'])->middleware('throttle:30,1')->name('bio-images.store');
    Route::get('/cards/{token}/forms', [FormResponseController::class, 'forms'])->name('bio-forms.index');
    Route::get('/forms/{form}', [FormResponseController::class, 'show'])->name('bio-forms.show');
    Route::get('/forms/{form}/responses', [FormResponseController::class, 'index'])->name('bio-forms.responses');
    Route::get('/forms/{form}/responses.csv', [FormResponseController::class, 'export'])->middleware('throttle:10,1')->name('bio-forms.export');
    Route::get('/contact-types', [ProfileController::class, 'contactTypes'])->name('contact-types');

    Route::get('/leads', [ConnectionController::class, 'list'])->name('leads.list');
    Route::post('/leads', [ConnectionController::class, 'store'])->name('leads.store');
    Route::get('/leads/export.csv', [ConnectionController::class, 'export'])->name('leads.export');
    Route::get('/leads/tags', [ConnectionController::class, 'tags'])->name('leads.tags');
    Route::get('/leads/assignees', [ConnectionController::class, 'assignees'])->name('leads.assignees');
    Route::put('/leads/assign', [ConnectionController::class, 'assign'])->name('leads.assign');
    Route::put('/leads/bulk', [ConnectionController::class, 'bulk'])->middleware('throttle:30,1')->name('leads.bulk');
    // rute statis /leads/* didaftarkan sebelum /leads/{connection}
    Route::get('/leads/dashboard', [LeadDashboardController::class, 'show'])->name('leads.dashboard');
    Route::put('/leads/dashboard/layout', [LeadDashboardController::class, 'saveLayout'])->name('leads.dashboard.layout');
    Route::post('/leads/dashboard/exports', [LeadDashboardController::class, 'export'])->middleware('throttle:10,1')->name('leads.dashboard.export');
    Route::get('/leads/dashboard/exports', [LeadDashboardController::class, 'exports'])->name('leads.dashboard.exports');
    Route::get('/leads/dashboard/exports/{id}/download', [LeadDashboardController::class, 'downloadExport'])->whereNumber('id')->name('leads.dashboard.export.download');
    Route::get('/leads/imports', [ImportController::class, 'index'])->name('imports.index');
    Route::post('/leads/imports', [ImportController::class, 'upload'])->middleware('throttle:20,60')->name('imports.upload');
    Route::get('/leads/imports/{import}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('/leads/imports/{import}/start', [ImportController::class, 'start'])->name('imports.start');
    Route::delete('/leads/imports/{import}', [ImportController::class, 'destroy'])->name('imports.destroy');
    Route::get('/leads/{connection}', [ConnectionController::class, 'detail'])->name('leads.detail');
    Route::patch('/leads/{connection}', [ConnectionController::class, 'update'])->name('leads.update');
    Route::delete('/leads/{connection}', [ConnectionController::class, 'destroy'])->name('leads.destroy');
    Route::post('/leads/{connection}/stage', [ConnectionController::class, 'stage'])->name('leads.stage');
    Route::post('/leads/{connection}/activities', [ConnectionController::class, 'activity'])->name('leads.activity');
    Route::post('/leads/{connection}/reminders', [ReminderController::class, 'store'])->name('leads.reminders');
    Route::get('/reminders', [ReminderController::class, 'index'])->name('reminders.index');
    Route::patch('/reminders/{reminder}', [ReminderController::class, 'update'])->name('reminders.update');
    Route::delete('/reminders/{reminder}', [ReminderController::class, 'destroy'])->name('reminders.destroy');

    Route::post('/scans', [ScanController::class, 'store'])->middleware('throttle:60,1')->name('scans.store');
    Route::get('/scans/inbound', [ScanController::class, 'inbound'])->name('scans.inbound');

    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::delete('/events/active', [EventController::class, 'deactivate'])->name('events.deactivate');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::patch('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');
    Route::post('/events/{event}/activate', [EventController::class, 'activate'])->name('events.activate');
    Route::put('/events/{event}/cards', [EventController::class, 'cards'])->name('events.cards');
    Route::put('/events/{event}/cards/{token}/assignee', [EventController::class, 'assignCard'])->name('events.cards.assignee');
    Route::get('/events/{event}/checkins', [EventCheckinController::class, 'index'])->name('events.checkins');
    Route::get('/events/{event}/checkins.csv', [EventCheckinController::class, 'export'])->name('events.checkins.export');
    Route::post('/events/{event}/checkins', [EventCheckinController::class, 'store'])->middleware('throttle:120,1')->name('events.checkins.store');
    Route::delete('/events/{event}/checkins/{checkin}', [EventCheckinController::class, 'destroy'])->name('events.checkins.destroy');
    Route::get('/pipeline/stages', [ConnectionController::class, 'stages'])->name('stages');

    Route::get('/analytics/cards', [AnalyticsController::class, 'cards'])->name('analytics.cards');
    // domain sendiri bio link (Pro+, workspace personal)
    Route::get('/bio-domain', [BioDomainController::class, 'show'])->name('bio-domain.show');
    Route::post('/bio-domain', [BioDomainController::class, 'store'])->middleware('throttle:20,1')->name('bio-domain.store');
    Route::patch('/bio-domain', [BioDomainController::class, 'update'])->name('bio-domain.update');
    Route::post('/bio-domain/verify', [BioDomainController::class, 'verify'])->middleware('throttle:10,1')->name('bio-domain.verify');
    Route::delete('/bio-domain', [BioDomainController::class, 'destroy'])->name('bio-domain.destroy');
    Route::get('/analytics/advanced', [AnalyticsController::class, 'advanced'])->name('analytics.advanced');
    Route::get('/analytics/advanced.csv', [AnalyticsController::class, 'advancedExport'])->middleware('throttle:10,1')->name('analytics.advanced.export');
    Route::get('/reports/cards', [CardReportController::class, 'index'])->name('reports.cards');

    // Design Studio (PRD §10.3)
    Route::get('/studio/templates', [DesignController::class, 'templates'])->name('studio.templates');
    Route::get('/designs', [DesignController::class, 'index'])->name('designs.list');
    Route::post('/designs', [DesignController::class, 'store'])->name('designs.store');
    Route::get('/designs/{design}', [DesignController::class, 'show'])->name('designs.show');
    Route::patch('/designs/{design}', [DesignController::class, 'update'])->name('designs.update');
    Route::delete('/designs/{design}', [DesignController::class, 'destroy'])->name('designs.destroy');
    Route::post('/designs/{design}/validate', [DesignController::class, 'validateDesign'])->name('designs.validate');
    Route::post('/designs/{design}/assets', [DesignController::class, 'asset'])->name('designs.asset');
    Route::post('/designs/{design}/lanyard', [DesignController::class, 'createPairedLanyard'])->name('designs.lanyard');
    Route::post('/designs/{design}/template', [DesignController::class, 'saveAsTemplate'])->name('designs.template');
    Route::get('/workspace/brand', [WorkspaceBrandController::class, 'show'])->name('workspace.brand');
    Route::patch('/workspace/brand', [WorkspaceBrandController::class, 'update'])->name('workspace.brand.update');
    Route::post('/workspace/brand/logo', [WorkspaceBrandController::class, 'logo'])->middleware('throttle:20,1')->name('workspace.brand.logo');
    Route::delete('/workspace/brand/logo', [WorkspaceBrandController::class, 'removeLogo'])->name('workspace.brand.logo.remove');
    Route::get('/brand-kits', [BrandKitController::class, 'index'])->name('kits.index');
    Route::post('/brand-kits', [BrandKitController::class, 'store'])->name('kits.store');
    Route::patch('/brand-kits/{kit}', [BrandKitController::class, 'update'])->name('kits.update');
    Route::post('/brand-kits/{kit}/logo', [BrandKitController::class, 'logo'])->name('kits.logo');
    Route::delete('/brand-kits/{kit}', [BrandKitController::class, 'destroy'])->name('kits.destroy');
    Route::get('/lanyards/quote', [BrandKitController::class, 'quote'])->name('lanyards.quote');

    Route::get('/billing', [BillingController::class, 'show'])->name('billing.show');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:20,1')->name('billing.checkout');
    Route::get('/orders/catalog', [OrderController::class, 'catalog'])->name('orders.catalog');
    Route::post('/orders/quote', [OrderController::class, 'quote'])->middleware('throttle:60,1')->name('orders.quote');
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart', [CartController::class, 'store'])->middleware('card.ordering')->name('cart.store');
    Route::patch('/cart/{id}', [CartController::class, 'update'])->middleware('card.ordering')->name('cart.update');
    Route::delete('/cart/{id}', [CartController::class, 'destroy'])->name('cart.destroy');
    Route::post('/checkouts', [CheckoutController::class, 'store'])->middleware('card.ordering')->name('checkouts.store');
    Route::get('/checkouts/{checkout}', [CheckoutController::class, 'show'])->name('checkouts.show');
    Route::patch('/checkouts/{checkout}', [CheckoutController::class, 'update'])->middleware('card.ordering')->name('checkouts.update');
    Route::post('/checkouts/{checkout}/pay', [CheckoutController::class, 'pay'])->middleware(['card.ordering', 'throttle:20,1'])->name('checkouts.pay');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders');
    Route::post('/orders', [OrderController::class, 'store'])->middleware(['card.ordering', 'throttle:10,1'])->name('orders.store');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/pay', [OrderController::class, 'pay'])->middleware(['card.ordering', 'throttle:20,1'])->name('orders.pay');
    Route::post('/orders/{order}/check', [OrderController::class, 'check'])->middleware('throttle:30,1')->name('orders.check');
    Route::post('/orders/{order}/abandon-payment', [OrderController::class, 'abandonPayment'])->middleware('throttle:30,1')->name('orders.abandon');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{order}/received', [OrderController::class, 'received'])->name('orders.received');
    Route::get('/orders/{order}/tracking', [OrderController::class, 'tracking'])->name('orders.tracking');
    Route::post('/billing/voucher', [BillingController::class, 'voucher'])->middleware('throttle:20,1')->name('billing.voucher');
    Route::post('/billing/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
    Route::get('/billing/invoices', [BillingController::class, 'invoices'])->name('billing.invoices');
    Route::get('/billing/invoices/{invoice}', [BillingController::class, 'invoice'])->name('billing.invoice');
    Route::get('/billing/invoices/{invoice}/pdf', [BillingController::class, 'invoicePdf'])->name('billing.invoice.pdf');
    Route::post('/billing/invoices/{invoice}/pay', [BillingController::class, 'pay'])->name('billing.pay');
    Route::post('/billing/invoices/{invoice}/abandon', [BillingController::class, 'abandon'])->middleware('throttle:30,1')->name('billing.abandon');
    Route::post('/billing/invoices/{invoice}/check', [BillingController::class, 'check'])->middleware('throttle:30,1')->name('billing.check');
    Route::post('/billing/invoices/{invoice}/simulate', [BillingController::class, 'simulate'])->name('billing.simulate');

    // Area perusahaan (subdomain / domain kustom) — owner & admin
    Route::controller(CompanyController::class)->prefix('company')->name('company.')->group(function () {
        Route::get('/summary', 'summary')->name('summary');
        Route::get('/members', 'members')->name('members');
        Route::post('/members', 'add')->middleware('throttle:30,1')->name('members.add');
        Route::patch('/members/{user}', 'role')->name('members.role');
        Route::post('/members/{user}/deactivate', 'deactivate')->name('members.deactivate');
        Route::post('/members/{user}/reactivate', 'reactivate')->name('members.reactivate');
        Route::get('/invites', 'invites')->name('invites.index');
        Route::post('/invites', 'invite')->middleware('throttle:30,1')->name('invites.store');
        Route::post('/invites/{invite}/resend', 'resendInvite')->middleware('throttle:10,1')->name('invites.resend');
        Route::delete('/invites/{invite}', 'revokeInvite')->name('invites.revoke');
        Route::get('/cards', 'cards')->name('cards');
        Route::get('/cards/assignees', 'assignees')->name('cards.assignees');
        Route::put('/cards/{token}/assign', 'assign')->name('cards.assign');
        Route::delete('/cards/{token}/assign', 'unassign')->name('cards.unassign');
        Route::get('/leads', 'leads')->name('leads');
    });

    // Webhook keluar (workspace perusahaan, paket dengan fitur `webhooks`)
    Route::controller(WebhookController::class)->group(function () {
        Route::get('/webhooks', 'index')->name('webhooks.index');
        Route::get('/webhooks/catalog', 'catalog')->name('webhooks.catalog');
        Route::post('/webhooks', 'store')->middleware('throttle:30,1')->name('webhooks.store');
        Route::patch('/webhooks/{endpoint}', 'update')->name('webhooks.update');
        Route::delete('/webhooks/{endpoint}', 'destroy')->name('webhooks.destroy');
        Route::post('/webhooks/{endpoint}/secret', 'rotate')->name('webhooks.rotate');
        Route::post('/webhooks/{endpoint}/test', 'test')->middleware('throttle:20,1')->name('webhooks.test');
        Route::get('/webhooks/{endpoint}/deliveries', 'deliveries')->name('webhooks.deliveries');
        Route::get('/webhook-deliveries/{delivery}', 'showDelivery')->name('webhooks.delivery');
        Route::post('/webhook-deliveries/{delivery}/redeliver', 'redeliver')->middleware('throttle:30,1')->name('webhooks.redeliver');
    });

    Route::get('/addons', [AddonController::class, 'index'])->name('addons');
    Route::post('/addons/{addon}/interest', [AddonController::class, 'interest'])->middleware('throttle:20,1')->name('addons.interest');
    Route::delete('/addons/{addon}/interest', [AddonController::class, 'withdraw'])->name('addons.withdraw');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
    Route::post('/notifications/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('/stream', StreamController::class)->name('stream');

    // laporan error JavaScript dari browser (dikelompokkan; dilihat staf di panel → Error aplikasi)
    Route::post('/client-errors', [ClientErrorController::class, 'store'])->middleware('throttle:20,1')->name('client-errors');

    // Ticketing system
    Route::controller(TicketController::class)->prefix('tickets')->name('tickets.')->group(function () {
        Route::post('/', 'create')->name('create');
        Route::get('/', 'list')->name('list');
        Route::get('/references', 'references')->name('references');
        Route::get('/{ticket}', 'show')->name('show');
        Route::post('/{ticket}/rating', 'rate')->name('rate');
        Route::get('/{ticket}/attachments/{attachment}', 'attachment')->name('attachment');
        Route::post('/{ticket}/messages', 'addMessage')->name('messages.create');
        Route::patch('/{ticket}', 'update')->name('update');
    });
});
