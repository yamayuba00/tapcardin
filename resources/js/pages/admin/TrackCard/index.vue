<script setup>
// Lacak kartu: satu kotak cari (No. seri TC-XXXX-XXXX, token, atau email pemilik) → status, pemilik, tap terakhir, dan semua
// tap sejak kartu dilaporkan hilang. Tap dari kartu hilang tetap tercatat; di sini staf melihat di mana & kapan kartu terlihat.
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Copy, ExternalLink, MapPin, Search } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppEmpty from '@/components/ui/AppEmpty/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { dateTime, relative } from '@/lib/format'
import { useToastStore } from '@/stores/toast'

const route = useRoute()
const router = useRouter()
const toast = useToastStore()
const q = ref(String(route.query.q ?? ''))
const results = ref(null) // null = belum mencari
const card = ref(null)
const busy = ref(false)
let seq = 0

const lost = computed(() => !!card.value?.trace?.lost_at)
const place = (t) => [t.city, t.country].filter(Boolean).join(', ') || 'Lokasi tidak diketahui'

async function search() {
  const term = q.value.trim()
  if (!term) return
  const mine = ++seq
  busy.value = true
  router.replace({ query: { q: term } })
  try {
    const list = (await adminApi.cards({ q: term, per_page: 6 })).data
    if (mine !== seq) return
    results.value = list
    card.value = list.length === 1 ? (await adminApi.card(list[0].token)).data : null
  } catch (e) {
    toast.error(e.message || 'Pencarian gagal.')
  } finally {
    if (mine === seq) busy.value = false
  }
}
async function pick(c) {
  card.value = (await adminApi.card(c.token)).data
}
async function copy(text) {
  try { await navigator.clipboard.writeText(text); toast.ok('Disalin.') } catch { toast.error('Tidak bisa menyalin.') }
}
onMounted(() => q.value && search())
</script>

<template>
  <PageHeader eyebrow="Operasional" title="Lacak kartu" />
  <form class="flex flex-wrap items-center gap-2" role="search" @submit.prevent="search">
    <div class="relative min-w-0 flex-1 basis-72 sm:max-w-xl">
      <Search class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
      <AppInput v-model="q" class="!pl-10 font-mono" placeholder="TC-XXXX-XXXX, token, atau email pemilik" aria-label="Cari kartu" autofocus />
    </div>
    <AppButton type="submit" :loading="busy" :disabled="!q.trim()"><Search class="size-5" aria-hidden="true" /> Lacak</AppButton>
  </form>

  <AppEmpty v-if="results === null" text="Masukkan No. seri kartu (TC-XXXX-XXXX) yang tercetak/tampil di kartu, atau email pemiliknya." />
  <AppEmpty v-else-if="!results.length" text="Tidak ada kartu yang cocok. Periksa penulisan No. seri atau coba email pemilik." />

  <ul v-else-if="results.length > 1 && !card" class="grid gap-2">
    <li v-for="c in results" :key="c.token">
      <button type="button" class="flex w-full cursor-pointer flex-wrap items-center gap-3 rounded-md border border-line bg-surface p-4 text-left hover:bg-surface-2" @click="pick(c)">
        <span class="font-mono font-semibold">{{ c.serial }}</span>
        <AppBadge :tone="c.tone">{{ c.status_label }}</AppBadge>
        <span class="min-w-0 flex-1 truncate text-sm text-muted">{{ c.holder?.email ?? c.assigned?.email ?? 'tanpa pemilik' }}</span>
      </button>
    </li>
  </ul>

  <template v-if="card">
    <AppPanel>
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="grid gap-2">
          <div class="flex flex-wrap items-center gap-3">
            <span class="font-mono text-2xl font-semibold">{{ card.serial }}</span>
            <button type="button" class="cursor-pointer text-muted hover:text-fg" aria-label="Salin No. seri" @click="copy(card.serial)"><Copy class="size-4" /></button>
            <AppBadge :tone="card.tone">{{ card.status_label }}</AppBadge>
            <AppBadge tone="outline">{{ card.form === 'digital' ? 'Digital' : 'Fisik' }}</AppBadge>
          </div>
          <dl class="grid gap-x-8 gap-y-1 text-sm sm:grid-cols-2">
            <div><dt class="inline text-muted">Pemilik: </dt><dd class="inline font-medium">{{ card.contact?.name ?? '—' }}</dd></div>
            <div><dt class="inline text-muted">Email: </dt><dd class="inline break-all">{{ card.contact?.email ?? card.assigned?.email ?? '—' }}</dd></div>
            <div><dt class="inline text-muted">Telepon: </dt><dd class="inline">{{ card.contact?.phone ?? '—' }}</dd></div>
            <div><dt class="inline text-muted">Token: </dt><dd class="inline font-mono">{{ card.token }}</dd></div>
          </dl>
        </div>
        <AppButton variant="secondary" :to="`/cards/${card.token}`"><ExternalLink class="size-5" aria-hidden="true" /> Buka detail & ubah status</AppButton>
      </div>
    </AppPanel>

    <div v-if="lost" class="flex flex-wrap items-center gap-3 rounded-md border border-danger bg-surface p-4" role="status">
      <MapPin class="size-6 flex-none text-danger" aria-hidden="true" />
      <p class="min-w-0 flex-1 text-sm">
        <strong>Dilaporkan hilang {{ dateTime(card.trace.lost_at) }}.</strong>
        <template v-if="card.trace.taps_since_lost"> Sejak itu di-tap <strong>{{ card.trace.taps_since_lost }}×</strong><template v-if="card.trace.places_since_lost"> di {{ card.trace.places_since_lost }} kota</template>. Pemilik sudah diberi tahu tiap tap.</template>
        <template v-else> Belum ada yang men-tap kartu ini sejak itu.</template>
      </p>
    </div>

    <div class="grid items-stretch gap-3 lg:grid-cols-2">
      <AppPanel title="Terakhir terlihat">
        <div v-if="card.trace.last_seen" class="grid gap-1">
          <p class="text-lg font-semibold">{{ place(card.trace.last_seen) }}</p>
          <p class="text-sm text-muted">{{ dateTime(card.trace.last_seen.at) }} · {{ relative(card.trace.last_seen.at) }}</p>
          <p class="text-sm"><span class="uppercase">{{ card.trace.last_seen.source }}</span> · {{ card.trace.last_seen.device }}<template v-if="card.trace.last_seen.browser"> · {{ card.trace.last_seen.browser }}</template></p>
        </div>
        <p v-else class="text-muted">Kartu ini belum pernah di-tap.</p>
        <p class="mt-3 text-xs text-muted">Lokasi dari kota jaringan pengunjung (perkiraan, bukan GPS). Kartu digital tanpa chip tercatat saat QR/tautan dibuka.</p>
      </AppPanel>

      <AppPanel :title="lost ? `Tap sejak dilaporkan hilang (${card.trace.taps_since_lost})` : 'Tap terbaru'">
        <ul class="grid">
          <li v-for="(t, i) in (lost ? card.trace.since_lost : card.taps)" :key="i" class="flex justify-between gap-3 border-b border-line py-2.5 text-sm last:border-b-0">
            <span class="min-w-0"><span class="block font-medium">{{ place(t) }}</span><span class="block truncate text-xs text-muted uppercase">{{ t.source }} · {{ t.device }}<template v-if="t.browser"> · {{ t.browser }}</template></span></span>
            <span class="flex-none font-mono text-xs text-muted">{{ dateTime(t.at) }}</span>
          </li>
          <li v-if="!(lost ? card.trace.since_lost : card.taps).length" class="py-3 text-sm text-muted">Belum ada tap.</li>
        </ul>
      </AppPanel>
    </div>

    <AppPanel v-if="card.history?.length" title="Riwayat status">
      <ul class="grid">
        <li v-for="(h, i) in card.history" :key="i" class="flex flex-wrap justify-between gap-x-4 gap-y-1 border-b border-line py-2.5 text-sm last:border-b-0">
          <span><b>{{ h.from ?? '—' }}</b> → <b>{{ h.to }}</b><span v-if="h.reason" class="text-muted"> · {{ h.reason }}</span></span>
          <span class="font-mono text-xs text-muted">{{ dateTime(h.at) }}</span>
        </li>
      </ul>
    </AppPanel>
  </template>
</template>
