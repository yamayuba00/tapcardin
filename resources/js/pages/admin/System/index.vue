<script setup>
import AppDatePicker from '@/components/ui/AppDatePicker/index.vue'
// PL-16 — kesehatan sistem (ambang Redis TRD §3.2) & pengaturan umum.
import { computed, reactive, watch } from 'vue'
import { CircleAlert } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import AppToggle from '@/components/ui/AppToggle/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { useAction, useAsync } from '@/composables/useAsync'

const { data } = useAsync(() => adminApi.system())
const { busy, run } = useAction()
const form = reactive({ brand_name: '', support_email: '', support_whatsapp: '' })
watch(data, (d) => d && Object.assign(form, d.settings))

// Maintenance domain utama: hanya {domain}; subdomain (app., panel., workspace, webhook) tetap berjalan.
const maint = reactive({ enabled: false, message: '', until: '' })
const toLocal = (iso) => (iso ? new Date(new Date(iso).getTime() - new Date(iso).getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '')
watch(data, (d) => d && Object.assign(maint, { enabled: d.maintenance.enabled, message: d.maintenance.message, until: toLocal(d.maintenance.until) }), { immediate: true })
async function saveMaintenance() {
  const res = await run(() => adminApi.saveMaintenance({ enabled: maint.enabled, message: maint.message || null, until: maint.enabled && maint.until ? new Date(maint.until).toISOString() : null }), maint.enabled ? 'Maintenance domain utama diaktifkan.' : 'Maintenance dimatikan — domain utama kembali normal.').catch(() => null)
  if (res) data.value = res.data
}

// Pemesanan kartu fisik (keranjang, checkout, pesanan baru, bayar pesanan): bisa ditutup sementara dari sini.
const ordering = reactive({ open: true, message: '' })
watch(data, (d) => d && Object.assign(ordering, { open: d.card_ordering.open, message: d.card_ordering.message }), { immediate: true })
async function saveOrdering() {
  const res = await run(() => adminApi.saveCardOrdering({ open: ordering.open, message: ordering.open ? null : ordering.message || null }), ordering.open ? 'Pemesanan kartu fisik dibuka.' : 'Pemesanan kartu fisik ditutup sementara.').catch(() => null)
  if (res) data.value = res.data
}

const ops = computed(() => {
  const o = data.value?.ops ?? {}
  return [
    { label: 'Dibayar, belum terkonfirmasi', n: o.payments_unconfirmed ?? 0, to: '/approvals' },
    { label: 'Tinjauan pembayaran terbuka', n: o.reviews_open ?? 0, to: '/approvals' },
    { label: 'Webhook tak terverifikasi (24 jam)', n: o.webhook_unverified_24h ?? 0 },
    { label: 'Job gagal', n: o.failed_jobs ?? 0 },
    { label: 'Tiket terlambat dibalas', n: o.tickets_overdue ?? 0, to: '/tickets' },
    { label: 'Error aplikasi (24 jam)', n: o.client_errors_24h ?? 0, to: '/errors' },
  ]
})

async function save() {
  const res = await run(() => adminApi.saveSettings(form), 'Pengaturan disimpan.').catch(() => null)
  if (res) data.value = res.data
}
</script>

<template>
  <PageHeader title="Kesehatan sistem" />
  <AppSkeleton v-if="!data" class="!h-60" />
  <template v-else>
    <section class="grid grid-cols-2 gap-3 lg:grid-cols-6" aria-label="Ringkasan operasional">
      <component
        :is="o.to ? 'RouterLink' : 'div'" v-for="o in ops" :key="o.label" :to="o.to"
        :class="['grid content-start gap-1 rounded-md border bg-surface p-4 no-underline', o.n ? 'border-danger' : 'border-line', o.to ? 'hover:bg-surface-2' : '']"
      >
        <span class="text-xs text-muted">{{ o.label }}</span>
        <span :class="['font-display text-2xl font-semibold', o.n ? 'text-danger' : 'text-fg']">{{ o.n }}</span>
      </component>
    </section>
    <p v-if="data.health.redis_recommended" class="flex gap-3 rounded-md border border-line-strong bg-surface-2 px-4 py-3 text-sm">
      <CircleAlert class="size-5 flex-none text-warn" />
      <span>Ambang skala terlewati. Pertimbangkan memasang Redis: ubah <span class="font-mono">CACHE_STORE</span>, <span class="font-mono">QUEUE_CONNECTION</span>, <span class="font-mono">SESSION_DRIVER</span> ke <span class="font-mono">redis</span> lalu restart worker.</span>
    </p>
    <div class="grid gap-4 md:grid-cols-2">
      <AppPanel title="Pemeriksaan">
        <ul>
          <li v-for="c in data.health.checks" :key="c.label" class="flex items-center gap-3 border-b border-line py-3 last:border-b-0">
            <AppBadge :tone="c.ok ? 'ok' : 'warn'">{{ c.ok ? 'OK' : 'Cek' }}</AppBadge>
            <div class="min-w-0 flex-1"><span class="block font-medium">{{ c.label }}</span><span v-if="!c.ok && c.hint" class="text-sm text-muted">{{ c.hint }}</span></div>
            <span class="font-mono text-sm">{{ c.value }}</span>
          </li>
        </ul>
        <p v-if="data.health.drivers" class="mt-3 text-sm text-muted">
          Driver: cache <span class="font-mono">{{ data.health.drivers.cache }}</span> · queue <span class="font-mono">{{ data.health.drivers.queue }}</span> · session <span class="font-mono">{{ data.health.drivers.session }}</span>
        </p>
      </AppPanel>
      <AppPanel title="Pengaturan umum">
        <form class="grid gap-4" @submit.prevent="save">
          <AppField label="Nama brand"><AppInput v-model="form.brand_name" :disabled="!data.can_manage" required /></AppField>
          <AppField label="Email support"><AppInput v-model="form.support_email" type="email" :disabled="!data.can_manage" /></AppField>
          <AppField label="WhatsApp support"><AppInput v-model="form.support_whatsapp" :disabled="!data.can_manage" /></AppField>
          <div v-if="data.can_manage"><AppButton type="submit" :loading="busy">Simpan</AppButton></div>
        </form>
      </AppPanel>
    </div>

    <AppPanel title="Mode maintenance (domain utama)">
      <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <form class="grid gap-4" @submit.prevent="saveMaintenance">
          <div class="flex flex-wrap items-center gap-3">
            <AppBadge :tone="data.maintenance.active ? 'danger' : 'ok'">{{ data.maintenance.active ? 'Sedang maintenance' : 'Normal' }}</AppBadge>
            <span v-if="data.maintenance.active && data.maintenance.until" class="text-sm text-muted">selesai otomatis {{ new Date(data.maintenance.until).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) }}</span>
          </div>
          <AppToggle v-model="maint.enabled" :disabled="!data.can_manage">Aktifkan maintenance di <b class="font-mono">{{ data.maintenance.domain }}</b></AppToggle>
          <AppField label="Pesan untuk pengunjung" hint="Opsional. Kosong = pesan standar."><AppTextarea v-model="maint.message" rows="3" maxlength="300" :disabled="!data.can_manage || !maint.enabled" placeholder="Kami sedang memperbarui sistem. Mohon kembali sebentar lagi." /></AppField>
          <AppField label="Selesai otomatis (opsional)" hint="Situs kembali normal sendiri pada waktu ini. Kosong = tetap maintenance sampai dimatikan."><AppDatePicker v-model="maint.until" type="datetime" :disabled="!data.can_manage || !maint.enabled" /></AppField>
          <div v-if="data.can_manage"><AppButton type="submit" :variant="maint.enabled ? 'danger' : 'primary'" :loading="busy">{{ maint.enabled ? 'Simpan & aktifkan maintenance' : 'Simpan (maintenance mati)' }}</AppButton></div>
        </form>
        <div class="grid content-start gap-3 rounded-md bg-surface-2 p-4 text-sm">
          <p class="font-medium">Yang terpengaruh</p>
          <p class="text-muted">Hanya <span class="font-mono">{{ data.maintenance.domain }}</span> (situs utama / landing) yang menampilkan halaman maintenance (503).</p>
          <p class="font-medium">Tetap berjalan</p>
          <ul class="grid list-disc gap-1 pl-5 text-muted">
            <li>app., panel., status., tap. dan subdomain workspace</li>
            <li>kartu NFC &amp; bio link</li>
            <li>webhook pembayaran dan berhenti-berlangganan email</li>
          </ul>
        </div>
      </div>
    </AppPanel>

    <AppPanel title="Pemesanan kartu fisik">
      <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <form class="grid gap-4" @submit.prevent="saveOrdering">
          <div class="flex flex-wrap items-center gap-3">
            <AppBadge :tone="data.card_ordering.open ? 'ok' : 'danger'">{{ data.card_ordering.open ? 'Dibuka' : 'Ditutup sementara' }}</AppBadge>
            <span v-if="!data.card_ordering.open && data.card_ordering.since" class="text-sm text-muted">sejak {{ new Date(data.card_ordering.since).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) }}</span>
          </div>
          <AppToggle v-model="ordering.open" :disabled="!data.can_manage">Pemesanan kartu fisik <b>dibuka</b></AppToggle>
          <AppField label="Pesan untuk pengguna" hint="Opsional. Kosong = pesan standar (kartu digital online tetap bisa dipakai)."><AppTextarea v-model="ordering.message" rows="3" maxlength="300" :disabled="!data.can_manage || ordering.open" placeholder="Pemesanan kartu fisik sedang ditutup sementara. Kartu digital online tetap bisa dipakai." /></AppField>
          <div v-if="data.can_manage"><AppButton type="submit" :variant="ordering.open ? 'primary' : 'danger'" :loading="busy">{{ ordering.open ? 'Simpan (pemesanan dibuka)' : 'Simpan & tutup pemesanan' }}</AppButton></div>
        </form>
        <div class="grid content-start gap-3 rounded-md bg-surface-2 p-4 text-sm">
          <p class="font-medium">Saat ditutup</p>
          <ul class="grid list-disc gap-1 pl-5 text-muted">
            <li>Keranjang, checkout, pesanan baru, dan pembayaran pesanan kartu fisik ditolak</li>
            <li>Halaman pesanan menampilkan pemberitahuan; tombol Pesan cetak disembunyikan</li>
          </ul>
          <p class="font-medium">Tidak terpengaruh</p>
          <ul class="grid list-disc gap-1 pl-5 text-muted">
            <li>Kartu digital online, bio link, dan paket</li>
            <li>Melihat atau membatalkan pesanan yang sudah ada</li>
          </ul>
        </div>
      </div>
    </AppPanel>
  </template>
</template>
