import { http, toQuery } from './client'

/** Endpoint workspace di app.{base} & {slug}.{base} (BSD §8.4). */
export const meApi = {
  saveTour: (tour, status) => http.put('/api/me/tour', { tour, status }),
  get: () => http.get('/api/me'),
  update: (body) => http.patch('/api/me', body),
  settings: () => http.get('/api/me/settings'),
  destroy: (confirmEmail) => http.del('/api/me', { confirm_email: confirmEmail }),
  onboarding: (dismissed) => http.post('/api/me/onboarding', { dismissed }),
  exportUrl: '/api/me/export',
}

export const addonsApi = {
  list: (group = null) => http.get('/api/addons', group ? { group } : undefined),
  interest: (key, note = null) => http.post(`/api/addons/${key}/interest`, { note }),
  withdraw: (key) => http.del(`/api/addons/${key}/interest`),
}

export const dashboardApi = {
  summary: () => http.get('/api/dashboard'),
}

export const receiptsApi = {
  list: () => http.get('/api/receipts'),
  get: (id) => http.get(`/api/receipts/${id}`),
}

export const cardsApi = {
  list: () => http.get('/api/cards'),
  createDigital: () => http.post('/api/cards/digital'),
  get: (token) => http.get(`/api/cards/${token}`),
  visual: (token) => http.get(`/api/cards/${token}/visual`),
  setDesign: (token, body) => http.put(`/api/cards/${token}/design`, body),
  /** Catat aksi berbagi (copy | whatsapp | native | download | qr) — gagal diam-diam, tidak mengganggu pengguna. */
  shared: (token, channel) => http.post(`/api/cards/${token}/shared`, { channel }).catch(() => null),
  update: (token, body) => http.patch(`/api/cards/${token}`, body),
  activation: (token) => http.get(`/api/cards/${token}/activation`),
  renew: (token) => http.post(`/api/cards/${token}/renew`),
  activate: (token, code) => http.post('/api/cards/activate', { token, code }),
  claim: (shortCode, code) => http.post('/api/cards/claim', { short_code: shortCode, code }),
  requestReplacement: (token, note) => http.post(`/api/cards/${token}/replacement`, { note }),
  dynamicQr: (token) => http.post(`/api/cards/${token}/dynamic-qr`),
  /** Kode akun 6 angka untuk "Masuk dengan kartu NFC" (hanya pemegang kartu fisik) */
  setLoginKey: (token, code, confirmation) => http.put(`/api/cards/${token}/login-key`, { code, code_confirmation: confirmation }),
  removeLoginKey: (token) => http.del(`/api/cards/${token}/login-key`),
}

// Halaman bio link per kartu (maks. 3, satu aktif) + bloknya
export const bioPagesApi = {
  list: (profileId) => http.get(`/api/profiles/${profileId}/pages`),
  create: (profileId, body) => http.post(`/api/profiles/${profileId}/pages`, body),
  save: (profileId, pageId, body) => http.put(`/api/profiles/${profileId}/pages/${pageId}`, body),
  activate: (profileId, pageId) => http.post(`/api/profiles/${profileId}/pages/${pageId}/activate`),
  remove: (profileId, pageId) => http.del(`/api/profiles/${profileId}/pages/${pageId}`),
  /** Gambar blok bio (gambar, galeri, produk) → { path, url, w, h }. */
  uploadImage: (profileId, file) => {
    const fd = new FormData()
    fd.append('image', file)
    return http.post(`/api/profiles/${profileId}/bio-images`, fd)
  },
}

/** Jawaban formulir bio link (per blok formulir). */
export const bioFormsApi = {
  forCard: (token) => http.get(`/api/cards/${token}/forms`),
  get: (formId) => http.get(`/api/forms/${formId}`),
  responses: (formId, params) => http.get(`/api/forms/${formId}/responses`, params),
  exportUrl: (formId) => `/api/forms/${formId}/responses.csv`,
}

export const profilesApi = {
  list: () => http.get('/api/profiles'),
  create: (label) => http.post('/api/profiles', { label }),
  get: (id) => http.get(`/api/profiles/${id}`),
  preview: (id) => http.get(`/api/profiles/${id}/preview`),
  update: (id, body) => http.patch(`/api/profiles/${id}`, body),
  remove: (id) => http.del(`/api/profiles/${id}`),
  saveFields: (id, fields) => http.put(`/api/profiles/${id}/fields`, { fields }),
  themes: () => http.get('/api/bio/themes'),
  contactTypes: () => http.get('/api/contact-types'),
  fieldImage: (id, file) => {
    const fd = new FormData()
    fd.append('image', file)
    return http.post(`/api/profiles/${id}/field-image`, fd)
  },
  uploadAvatar: (id, file) => {
    const fd = new FormData()
    fd.append('photo', file)
    return http.post(`/api/profiles/${id}/avatar`, fd)
  },
}

export const leadsApi = {
  list: (params) => http.get('/api/leads', params),
  create: (body) => http.post('/api/leads', body),
  get: (id) => http.get(`/api/leads/${id}`),
  update: (id, body) => http.patch(`/api/leads/${id}`, body),
  remove: (id) => http.del(`/api/leads/${id}`),
  stage: (id, stageId, lostReason) => http.post(`/api/leads/${id}/stage`, { stage_id: stageId, lost_reason: lostReason }),
  activity: (id, type, body) => http.post(`/api/leads/${id}/activities`, { type, body }),
  stages: () => http.get('/api/pipeline/stages'),
  tags: () => http.get('/api/leads/tags'),
  assignees: (params) => http.get('/api/leads/assignees', params),
  assign: (ids, user) => http.put('/api/leads/assign', { ids, user: user || null }),
  /** Aksi massal: action = tag_add | tag_remove | stage | delete (maks. 100 id per panggilan). */
  bulk: (ids, action, extra = {}) => http.put('/api/leads/bulk', { ids, action, ...extra }),
  exportUrl: '/api/leads/export.csv',
  addReminder: (id, dueAt, note) => http.post(`/api/leads/${id}/reminders`, { due_at: dueAt, note }),
  dashboard: (days) => http.get('/api/leads/dashboard', days ? { days } : undefined),
  saveDashboard: (widgets, days) => http.put('/api/leads/dashboard/layout', { widgets, days }),
  /** Laporan dashboard di antrean `exports`: format xlsx|csv, rentang tanggal YYYY-MM-DD (maks. 2 bulan). */
  exportDashboard: (body) => http.post('/api/leads/dashboard/exports', body),
  dashboardExports: () => http.get('/api/leads/dashboard/exports'),
}

/** LD-05 — pengingat follow-up milik pengguna. */
export const remindersApi = {
  list: (params) => http.get('/api/reminders', params),
  update: (id, body) => http.patch(`/api/reminders/${id}`, body),
  remove: (id) => http.del(`/api/reminders/${id}`),
}

/** LD-10 — impor CSV koneksi. */
export const importsApi = {
  list: (params) => http.get('/api/leads/imports', params),
  upload: (file) => {
    const fd = new FormData()
    fd.append('file', file)
    return http.post('/api/leads/imports', fd)
  },
  get: (id) => http.get(`/api/leads/imports/${id}`),
  start: (id, mapping) => http.post(`/api/leads/imports/${id}/start`, { mapping }),
  remove: (id) => http.del(`/api/leads/imports/${id}`),
}

/** F-10 — Mode Event. */
export const eventsApi = {
  list: (params) => http.get('/api/events', params),
  create: (body) => http.post('/api/events', body),
  get: (id) => http.get(`/api/events/${id}`),
  update: (id, body) => http.patch(`/api/events/${id}`, body),
  remove: (id) => http.del(`/api/events/${id}`),
  activate: (id) => http.post(`/api/events/${id}/activate`),
  deactivate: () => http.del('/api/events/active'),
  /** Kartu yang dibawa ke event (ganti seluruh daftar token). */
  cards: (id, cards) => http.put(`/api/events/${id}/cards`, { cards }),
  /** penanggung jawab kartu di event ini; user = public id anggota atau null */
  assignCard: (id, token, user) => http.put(`/api/events/${id}/cards/${token}/assignee`, { user }),
}

/** Check-in peserta event (panitia). */
export const checkinsApi = {
  list: (eventId, params) => http.get(`/api/events/${eventId}/checkins`, params),
  create: (eventId, value, method) => http.post(`/api/events/${eventId}/checkins`, { value, method }),
  remove: (eventId, id) => http.del(`/api/events/${eventId}/checkins/${id}`),
  exportUrl: (eventId) => `/api/events/${eventId}/checkins.csv`,
}

/** F-09 — Mode Reader. */
export const scansApi = {
  /** value = URL hasil NFC/QR, kode pendek, atau token. */
  save: (body) => http.post('/api/scans', body),
  inbound: () => http.get('/api/scans/inbound'),
}

/** Domain sendiri bio link (Pro+, workspace personal). */
export const bioDomainApi = {
  get: () => http.get('/api/bio-domain'),
  create: (body) => http.post('/api/bio-domain', body),
  update: (body) => http.patch('/api/bio-domain', body),
  verify: () => http.post('/api/bio-domain/verify'),
  remove: () => http.del('/api/bio-domain'),
}

export const analyticsApi = {
  cards: (days) => http.get('/api/analytics/cards', { days }),
  /** Analitik lanjutan (Pro+): { from, to, card } → ringkasan harian per dimensi */
  advanced: (params) => http.get('/api/analytics/advanced', params),
  advancedExportUrl: (params) => `/api/analytics/advanced.csv?${toQuery(params)}`,
}

export const notificationsApi = {
  list: (since) => http.get('/api/notifications', since ? { since } : undefined),
  page: (before) => http.get('/api/notifications', before ? { before } : undefined),
  markRead: (ids) => http.post('/api/notifications/read', ids ? { ids } : undefined),
  streamUrl: '/api/stream',
}

/** OR-05 — paket & tagihan. */
export const ordersApi = {
  catalog: () => http.get('/api/orders/catalog'),
  list: (params) => http.get('/api/orders', params),
  get: (id) => http.get(`/api/orders/${id}`),
  create: (body) => http.post('/api/orders', body),
  pay: (id) => http.post(`/api/orders/${id}/pay`),
  // returned: halaman baru kembali dari gateway (?paid=1) → server mengunci invoice sampai kabar lunas datang
  check: (id, returned = false) => http.post(`/api/orders/${id}/check`, returned ? { returned: true } : {}),
  abandonPayment: (id, reason) => http.post(`/api/orders/${id}/abandon-payment`, { reason }),
  cancel: (id) => http.post(`/api/orders/${id}/cancel`),
  received: (id) => http.post(`/api/orders/${id}/received`),
  tracking: (id) => http.get(`/api/orders/${id}/tracking`),
  /** Ringkasan harga final (subtotal, ongkir, promo, total) dari server. */
  quote: (body) => http.post('/api/orders/quote', body),
}

/** Keranjang cetak (kartu, ID badge, lanyard). */
/** Draf checkout wizard: pilihan item keranjang, alamat, promo disimpan di server; pay membuat pesanan sekali. */
export const checkoutApi = {
  create: (body = {}) => http.post('/api/checkouts', body),
  get: (id) => http.get(`/api/checkouts/${id}`),
  update: (id, body) => http.patch(`/api/checkouts/${id}`, body),
  pay: (id) => http.post(`/api/checkouts/${id}/pay`),
}

export const cartApi = {
  list: () => http.get('/api/cart'),
  add: (body) => http.post('/api/cart', body),
  update: (id, body) => http.patch(`/api/cart/${id}`, body),
  remove: (id) => http.del(`/api/cart/${id}`),
}

/** Laporan kartu owner/admin: masa berlaku semua kartu + rekap tap per anggota (30 hari). */
export const reportsApi = {
  cards: () => http.get('/api/reports/cards'),
}

export const billingApi = {
  get: () => http.get('/api/billing'),
  checkout: (plan, cycle, voucher = null) => http.post('/api/billing/checkout', { plan, cycle, voucher }),
  voucher: (code, plan, cycle) => http.post('/api/billing/voucher', { code, plan, cycle }),
  /** tambahan kuota tap kartu digital milik saya di workspace ini */
  invoices: (params) => http.get('/api/billing/invoices', params),
  invoice: (id) => http.get(`/api/billing/invoices/${id}`),
  pay: (id) => http.post(`/api/billing/invoices/${id}/pay`),
  /** tanya status ke gateway pembayaran (setelah kembali dari halaman bayar) */
  check: (id, returned = false) => http.post(`/api/billing/invoices/${id}/check`, returned ? { returned: true } : {}),
  /** kembali dari gateway tanpa bayar (?status=cancelled|expired|failed): batalkan invoice sekarang, jangan menggantung */
  abandon: (id, reason) => http.post(`/api/billing/invoices/${id}/abandon`, { reason }),
  simulate: (id, result, method) => http.post(`/api/billing/invoices/${id}/simulate`, { result, method }),
  cancel: (resume = false) => http.post('/api/billing/cancel', { resume }),
}

/** Identitas workspace perusahaan / komunitas / partai: jenis organisasi + logo (disimpan di S3). */
export const workspaceBrandApi = {
  get: () => http.get('/api/workspace/brand'),
  update: (body) => http.patch('/api/workspace/brand', body),
  logo: (file) => {
    const fd = new FormData()
    fd.append('image', file)
    return http.post('/api/workspace/brand/logo', fd)
  },
  removeLogo: () => http.del('/api/workspace/brand/logo'),
}

/** Area perusahaan (subdomain / domain kustom): ringkasan, karyawan, kartu karyawan, rekap lead. */
export const companyApi = {
  summary: () => http.get('/api/company/summary'),
  members: (params) => http.get('/api/company/members', params),
  addMember: (email, role) => http.post('/api/company/members', { email, role }),
  invites: () => http.get('/api/company/invites'),
  invite: (email, role) => http.post('/api/company/invites', { email, role }),
  resendInvite: (id) => http.post(`/api/company/invites/${id}/resend`),
  revokeInvite: (id) => http.del(`/api/company/invites/${id}`),
  setRole: (user, role) => http.patch(`/api/company/members/${user}`, { role }),
  deactivate: (user) => http.post(`/api/company/members/${user}/deactivate`),
  reactivate: (user) => http.post(`/api/company/members/${user}/reactivate`),
  cards: (params) => http.get('/api/company/cards', params),
  assignees: (params) => http.get('/api/company/cards/assignees', params),
  assignCard: (token, user) => http.put(`/api/company/cards/${token}/assign`, { user }),
  unassignCard: (token) => http.del(`/api/company/cards/${token}/assign`),
  leads: () => http.get('/api/company/leads'),
}

export const webhooksApi = {
  list: () => http.get('/api/webhooks'),
  catalog: () => http.get('/api/webhooks/catalog'),
  create: (body) => http.post('/api/webhooks', body),
  update: (id, body) => http.patch(`/api/webhooks/${id}`, body),
  remove: (id) => http.del(`/api/webhooks/${id}`),
  /** immediate=false: rahasia lama tetap ikut menandatangani 24 jam (tanpa putus); true: langsung tidak sah. */
  rotate: (id, immediate = false) => http.post(`/api/webhooks/${id}/secret`, immediate ? { immediate: true } : undefined),
  test: (id) => http.post(`/api/webhooks/${id}/test`),
  deliveries: (id, params) => http.get(`/api/webhooks/${id}/deliveries`, params),
  delivery: (id) => http.get(`/api/webhook-deliveries/${id}`),
  redeliver: (id) => http.post(`/api/webhook-deliveries/${id}/redeliver`),
}

export const ticketsApi = {
  list: (params) => http.get('/api/tickets', params),
  create: (body) => http.post('/api/tickets', body), // body boleh FormData (lampiran)
  references: () => http.get('/api/tickets/references'),
  rate: (id, rating, comment) => http.post(`/api/tickets/${id}/rating`, { rating, comment }),
  attachmentUrl: (id, file) => `/api/tickets/${id}/attachments/${file}`,
  get: (id) => http.get(`/api/tickets/${id}`),
  reply: (id, body) => http.post(`/api/tickets/${id}/messages`, body), // FormData
  setStatus: (id, status) => http.patch(`/api/tickets/${id}`, { status }),
}
