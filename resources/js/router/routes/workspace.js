// app.{base} & {slug}.{base} — workspace (AFD §3, layar U-01…U-16)
// layout dimuat terpisah: halaman tap publik tidak ikut mengunduh sidebar, ikon menu, dan store workspace
const WorkspaceLayout = () => import('@/layouts/WorkspaceLayout/index.vue')

const page = (name) => () => import(`@/pages/workspace/${name}/index.vue`)

export default [
  { path: '/login', name: 'login', component: () => import('@/pages/auth/Login/index.vue'), meta: { guest: true, title: 'Masuk' } },
  { path: '/login/kartu', name: 'login-card', component: () => import('@/pages/auth/LoginCard/index.vue'), meta: { guest: true, title: 'Masuk dengan kartu' } },
  // undangan karyawan (host perusahaan): /join/{token} — dikirim lewat email, tanpa sesi
  { path: '/join/:token', name: 'join', component: () => import('@/pages/auth/Join/index.vue'), meta: { guest: true, title: 'Gabung ke workspace' } },
  // tautan lama: daftar = masuk dengan Google (akun dibuat otomatis); tidak ada password untuk direset
  { path: '/register', redirect: (to) => ({ name: 'login', query: to.query }) },
  { path: '/forgot-password', redirect: { name: 'login' } },
  {
    path: '/',
    component: WorkspaceLayout,
    meta: { auth: true },
    children: [
      { path: '', redirect: { name: 'dashboard' } },
      { path: 'dashboard', name: 'dashboard', component: page('Dashboard'), meta: { title: 'Beranda', nav: 'dashboard' } },
      { path: 'notifications', name: 'notifications', component: page('Notifications'), meta: { title: 'Notifikasi', nav: 'dashboard' } },
      { path: 'cards', name: 'cards', component: page('Cards'), meta: { prefetch: true, title: 'Kartu', nav: 'cards' } },
      { path: 'reports/cards', name: 'card-report', component: page('CardReport'), meta: { title: 'Laporan kartu', nav: 'card-report' } },
      { path: 'cards/:token', name: 'card-detail', component: page('CardDetail'), meta: { title: 'Kartu', nav: 'cards' } },
      { path: 'cards/:token/bio', name: 'card-bio', component: page('BioEditor'), meta: { title: 'Bio link', nav: 'cards' } },
      { path: 'domain', name: 'bio-domain', component: page('BioDomain'), meta: { title: 'Domain sendiri', nav: 'cards' } },
      { path: 'forms/:form/responses', name: 'form-responses', component: page('FormResponses'), meta: { title: 'Jawaban formulir', nav: 'cards' } },
      { path: 'share', name: 'share-shortcut', component: page('ShareShortcut'), meta: { title: 'Bagikan kartu', nav: 'cards' } },
      { path: 'cards/:token/share', name: 'card-share', component: page('CardShare'), meta: { title: 'Bagikan kartu', nav: 'cards' } },
      { path: 'cards/:token/qr', name: 'card-qr', component: page('CardQr'), meta: { title: 'QR aman', nav: 'cards' } },
      { path: 'cards/:token/setup', name: 'card-setup', component: page('CardSetup'), meta: { title: 'Siapkan kartu', nav: 'cards' } },
      { path: 'activate/:token', name: 'activate', component: page('Activate'), meta: { title: 'Aktifkan kartu', nav: 'cards' } },
      // bio link kini per kartu (/cards/:token/bio); alamat lama diarahkan ke daftar kartu
      { path: 'profiles/:rest(.*)*', redirect: { name: 'cards' } },
      { path: 'connections', name: 'connections', component: page('Connections'), meta: { prefetch: true, title: 'Koneksi', nav: 'connections' } },
      { path: 'connections/dashboard', name: 'lead-dashboard', component: page('LeadDashboard'), meta: { title: 'Ringkasan lead', nav: 'lead-dashboard' } },
      { path: 'connections/import', name: 'lead-import', component: page('LeadImport'), meta: { title: 'Impor CSV', nav: 'connections' } },
      { path: 'follow-up', name: 'follow-ups', component: page('FollowUps'), meta: { title: 'Follow-up', nav: 'follow-up' } },
      { path: 'scan', name: 'scan', component: page('Scan'), meta: { title: 'Scan kartu', nav: 'connections' } },
      { path: 'events', name: 'events', component: page('Events'), meta: { title: 'Event', nav: 'events' } },
      { path: 'events/:id', name: 'event-detail', component: page('EventDetail'), meta: { title: 'Event', nav: 'events' } },
      { path: 'events/:id/checkin', name: 'event-checkin', component: page('EventCheckin'), meta: { title: 'Check-in peserta', nav: 'events' } },
      { path: 'connections/:id', name: 'connection-detail', component: page('ConnectionDetail'), meta: { title: 'Koneksi', nav: 'connections' } },
      { path: 'designs', name: 'designs', component: page('Designs'), meta: { prefetch: true, title: 'Desain', nav: 'designs' } },
      // editor tampil layar penuh (tanpa sidebar) — lihat WorkspaceLayout
      { path: 'designs/:id', name: 'studio', component: page('Studio'), meta: { title: 'Design Studio', nav: 'designs', fullscreen: true } },
      { path: 'lanyards/:id', name: 'lanyard-studio', component: page('LanyardStudio'), meta: { title: 'Editor lanyard', nav: 'designs', fullscreen: true } },
      { path: 'merch/:id', name: 'merch-studio', component: page('MerchStudio'), meta: { title: 'Editor merchandise', nav: 'designs', fullscreen: true } },
      { path: 'analytics', name: 'analytics', component: page('Analytics'), meta: { prefetch: true, title: 'Analitik', nav: 'analytics' } },
      { path: 'orders', name: 'orders', component: page('Orders'), meta: { prefetch: true, title: 'Pesanan', nav: 'orders' } },
      { path: 'orders/new/:checkout?', name: 'order-new', component: page('OrderNew'), meta: { title: 'Keranjang & checkout', nav: 'orders' } },
      { path: 'orders/:id', name: 'order-detail', component: page('OrderDetail'), meta: { title: 'Pesanan', nav: 'orders' } },
      { path: 'billing', name: 'billing', component: page('Billing'), meta: { title: 'Paket & tagihan', nav: 'billing' } },
      { path: 'receipts/:id', name: 'receipt', component: page('Receipt'), meta: { title: 'Kuitansi', nav: 'billing' } },
      { path: 'billing/invoices/:id', name: 'billing-invoice', component: page('BillingInvoice'), meta: { title: 'Invoice', nav: 'billing' } },
      { path: 'billing/pay/:id', name: 'billing-pay', component: page('BillingPay'), meta: { title: 'Pembayaran', nav: 'billing', fullscreen: true } },
      { path: 'addons', name: 'addons', component: page('Addons'), meta: { title: 'Add-on', nav: 'addons' } },
      { path: 'help', name: 'help', component: page('Help'), meta: { title: 'Bantuan', nav: 'help' } },
      { path: 'tickets', name: 'tickets', component: page('SupportTickets'), meta: { prefetch: true, title: 'Tiket bantuan', nav: 'tickets' } },
      { path: 'tickets/new', name: 'ticket-new', component: page('SupportTicketNew'), meta: { title: 'Tiket baru', nav: 'tickets' } },
      { path: 'tickets/:id', name: 'ticket-detail', component: page('SupportTicketDetail'), meta: { title: 'Tiket bantuan', nav: 'tickets' } },
      { path: 'members', name: 'members', component: page('Members'), meta: { title: 'Karyawan', nav: 'members' } },
      { path: 'webhooks', name: 'webhooks', component: page('Webhooks'), meta: { title: 'Webhook', nav: 'webhooks', company: true } },
      { path: 'settings', name: 'settings', component: page('Settings'), meta: { title: 'Pengaturan', nav: 'settings' } },
    ],
  },
  { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/pages/public/NotFound/index.vue'), meta: { title: 'Tidak ditemukan' } },
]
