<script setup>
// Domain sendiri bio link (Pro+): pasang satu domain (mis. kartu.namaanda.com) yang menampilkan profil publik kartu.
// Alur: tambah domain → pasang 2 record DNS (TXT bukti kepemilikan + CNAME ke TapCard) → Periksa → aktif.
// Sertifikat HTTPS terbit otomatis saat domain pertama kali dibuka. Paket turun → domain berhenti, kartu tetap jalan.
import { computed, onBeforeUnmount, ref } from 'vue'
import { CircleAlert, CircleCheck, Copy, ExternalLink, Globe, LoaderCircle, RefreshCw, Trash2 } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppModal from '@/components/ui/AppModal/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import PlanLock from '@/components/billing/PlanLock/index.vue'
import { bioDomainApi } from '@/api/workspace'
import { useToastStore } from '@/stores/toast'

const toast = useToastStore()
const info = ref(null)
const form = ref({ domain: '', card: '' })
const errors = ref({})
const busy = ref(false)
const removing = ref(false)
let poll = null

const d = computed(() => info.value?.domain ?? null)
const status = computed(() => {
  if (!d.value) return null
  if (d.value.plan_lost) return { tone: 'warn', text: 'Tidak aktif — paket' }
  if (d.value.serving) return { tone: 'ok', text: 'Aktif' }
  if (d.value.checking) return { tone: 'info', text: 'Sedang diperiksa' }
  return { tone: 'warn', text: 'Menunggu DNS' }
})
const cardOptions = computed(() => (info.value?.cards ?? []).map((c) => ({ value: c.token, label: c.label })))

async function load() {
  info.value = (await bioDomainApi.get()).data
  // bawaan: kartu digital (bio link utama), lalu kartu pertama
  if (!form.value.card) form.value.card = (info.value.cards.find((c) => c.digital) ?? info.value.cards[0])?.token ?? ''
  clearTimeout(poll)
  if (d.value?.checking) poll = setTimeout(load, 4000) // hasil pemeriksaan DNS dari antrean
}
load().catch((e) => toast.error(e.message))
onBeforeUnmount(() => clearTimeout(poll))

async function add() {
  errors.value = {}
  busy.value = true
  try {
    info.value.domain = (await bioDomainApi.create(form.value)).data
    toast.ok('Domain ditambahkan. Pasang 2 record DNS di bawah, lalu tekan Periksa.')
  } catch (e) {
    errors.value = e.fields || {}
    if (!e.fields) toast.error(e.message)
  } finally {
    busy.value = false
  }
}
async function verify() {
  busy.value = true
  try {
    info.value.domain = (await bioDomainApi.verify()).data
    await load()
  } catch (e) {
    toast.error(e.message)
  } finally {
    busy.value = false
  }
}
async function changeCard(token) {
  try {
    info.value.domain = (await bioDomainApi.update({ card: token })).data
    toast.ok('Domain sekarang menampilkan kartu ini.')
  } catch (e) {
    toast.error(e.message)
  }
}
async function remove() {
  busy.value = true
  try {
    await bioDomainApi.remove()
    removing.value = false
    await load()
    toast.ok('Domain dihapus. Kartu tetap bisa dibuka lewat tautan biasa.')
  } catch (e) {
    toast.error(e.message)
  } finally {
    busy.value = false
  }
}
async function copy(text) {
  try { await navigator.clipboard.writeText(text); toast.ok('Disalin') } catch { toast.push(text) }
}
const when = (iso) => (iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '')
</script>

<template>
  <PageHeader eyebrow="Bio link" title="Domain sendiri" back="/cards" back-label="Kartu">
    <template #meta><span class="text-sm text-muted">Bio link Anda tampil di alamat sendiri, mis. <span class="font-mono">kartu.namaanda.com</span>.</span></template>
  </PageHeader>

  <AppSkeleton v-if="!info" class="!h-56" />

  <AppPanel v-else-if="!info.available" title="Khusus workspace personal">
    <p class="text-muted">Workspace perusahaan memakai Domain kustom workspace — hubungi tim TapCard untuk memasangnya.</p>
  </AppPanel>

  <template v-else>
    <PlanLock v-if="!info.allowed && !d" text="Domain sendiri untuk bio link" :unlock="info.unlock" />

    <!-- belum ada domain -->
    <AppPanel v-if="!d" title="Tambah domain">
      <form class="grid gap-4" @submit.prevent="add">
        <AppField label="Nama domain" hint="Pakai subdomain yang Anda miliki, mis. kartu.namaanda.com atau link.tokoanda.id." :error="errors.domain?.[0]">
          <AppInput v-model.trim="form.domain" maxlength="190" inputmode="url" autocomplete="off" spellcheck="false" placeholder="kartu.namaanda.com" :disabled="!info.allowed" :invalid="!!errors.domain" />
        </AppField>
        <AppField v-if="cardOptions.length > 1" label="Kartu yang ditampilkan" :error="errors.card?.[0]">
          <AppSelect v-model="form.card" :options="cardOptions" :searchable="false" :disabled="!info.allowed" aria-label="Kartu yang ditampilkan" />
        </AppField>
        <p v-else-if="errors.card" class="text-sm text-danger" role="alert">{{ errors.card[0] }}</p>
        <div><AppButton type="submit" :loading="busy" :disabled="!info.allowed || !form.domain"><Globe class="size-5" /> Tambah domain</AppButton></div>
      </form>
    </AppPanel>

    <template v-else>
      <AppPanel>
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="grid min-w-0 gap-1">
            <span class="flex flex-wrap items-center gap-2">
              <span class="min-w-0 font-mono text-lg font-semibold [overflow-wrap:anywhere]">{{ d.domain }}</span>
              <AppBadge :tone="status.tone" dot>{{ status.text }}</AppBadge>
            </span>
            <span class="text-sm text-muted">Menampilkan {{ d.card?.label ?? 'kartu' }}<template v-if="d.verified_at"> · terverifikasi {{ when(d.verified_at) }}</template></span>
          </div>
          <div class="flex flex-wrap gap-2">
            <AppButton v-if="d.serving" variant="secondary" :href="d.url" target="_blank" rel="noopener"><ExternalLink class="size-5" /> Buka</AppButton>
            <AppButton v-if="!d.serving && !d.plan_lost" :loading="busy || d.checking" @click="verify"><RefreshCw class="size-5" /> Periksa sekarang</AppButton>
            <AppButton variant="ghost" icon aria-label="Hapus domain" title="Hapus domain" @click="removing = true"><Trash2 class="size-5 text-danger" /></AppButton>
          </div>
        </div>
        <p v-if="d.checking" class="mt-3 flex items-center gap-2 text-sm text-muted"><LoaderCircle class="size-4 animate-spin" /> Memeriksa DNS… biasanya beberapa detik.</p>
        <p v-else-if="d.last_error && !d.serving" class="mt-3 flex items-start gap-2 text-sm text-warn" role="status"><CircleAlert class="mt-0.5 size-4 flex-none" /> {{ d.last_error }}<template v-if="d.last_checked_at"> ({{ when(d.last_checked_at) }})</template></p>
        <p v-if="d.serving" class="mt-3 flex items-start gap-2 text-sm text-ok"><CircleCheck class="mt-0.5 size-4 flex-none" /> Domain aktif. Kunjungan pertama bisa butuh ±1 menit untuk menerbitkan sertifikat HTTPS.</p>
        <div v-if="d.plan_lost" class="mt-3 grid gap-2">
          <p class="text-sm text-warn">Paket Anda tidak lagi mencakup Domain sendiri. Pengunjung domain ini diarahkan ke tautan kartu biasa; pengaturan tetap tersimpan.</p>
          <PlanLock inline text="Aktifkan lagi domain ini" :unlock="info.unlock" />
        </div>
        <div v-if="cardOptions.length > 1 && !d.plan_lost" class="mt-4 max-w-sm">
          <AppField label="Kartu yang ditampilkan">
            <AppSelect :model-value="d.card?.token" :options="cardOptions" :searchable="false" aria-label="Kartu yang ditampilkan" @update:model-value="changeCard" />
          </AppField>
        </div>
      </AppPanel>

      <AppPanel title="Pengaturan DNS">
        <ol class="mb-4 grid list-decimal gap-1.5 pl-5 text-sm">
          <li>Buka pengaturan DNS di tempat Anda membeli domain (mis. Niagahoster, Rumahweb, Cloudflare, GoDaddy).</li>
          <li>Tambahkan <b>dua record</b> di bawah ini persis seperti tertulis.</li>
          <li>Tunggu beberapa menit (bisa sampai 24 jam), lalu tekan <b>Periksa sekarang</b>.</li>
        </ol>
        <ul class="grid gap-3">
          <li v-for="r in d.dns" :key="r.type" class="grid gap-2 rounded-md border border-line bg-surface-2 p-3">
            <div class="flex flex-wrap items-center gap-2"><AppBadge tone="info">{{ r.type }}</AppBadge><span class="text-sm text-muted">{{ r.purpose }}</span></div>
            <div class="grid gap-2 md:grid-cols-2">
              <div class="grid min-w-0 gap-1">
                <span class="label">Nama / host</span>
                <div class="flex min-w-0 items-center gap-1">
                  <code class="min-w-0 flex-1 rounded-sm bg-surface px-2 py-1.5 font-mono text-sm [overflow-wrap:anywhere]">{{ r.name }}</code>
                  <AppButton variant="ghost" icon :aria-label="`Salin nama ${r.type}`" @click="copy(r.name)"><Copy class="size-4" /></AppButton>
                </div>
              </div>
              <div class="grid min-w-0 gap-1">
                <span class="label">Nilai / tujuan</span>
                <div class="flex min-w-0 items-center gap-1">
                  <code class="min-w-0 flex-1 rounded-sm bg-surface px-2 py-1.5 font-mono text-sm [overflow-wrap:anywhere]">{{ r.value }}</code>
                  <AppButton variant="ghost" icon :aria-label="`Salin nilai ${r.type}`" @click="copy(r.value)"><Copy class="size-4" /></AppButton>
                </div>
              </div>
            </div>
          </li>
        </ul>
        <div class="mt-4 grid gap-1 text-sm text-muted">
          <p>Di beberapa penyedia, kolom nama cukup diisi bagian depannya saja (mis. <span class="font-mono">_tapcard.kartu</span> dan <span class="font-mono">kartu</span>).</p>
          <p>Memakai domain utama tanpa subdomain (mis. namaanda.com)? Penyedia DNS harus mendukung ALIAS/ANAME/CNAME flattening ke <span class="font-mono">{{ info.target }}</span>. Pakai Cloudflare? Matikan proxy (awan abu-abu) agar sertifikat bisa terbit.</p>
          <p>Biarkan record TXT tetap terpasang — TapCard memeriksanya ulang setiap hari.</p>
        </div>
      </AppPanel>
    </template>
  </template>

  <AppModal v-if="removing" size="sm" title="Hapus domain sendiri?" description="Domain berhenti menampilkan bio link Anda. Tautan kartu biasa tetap berfungsi." @close="removing = false">
    <template #footer>
      <AppButton variant="secondary" @click="removing = false">Batal</AppButton>
      <AppButton variant="danger" :loading="busy" @click="remove">Hapus</AppButton>
    </template>
  </AppModal>
</template>
