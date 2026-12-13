<script setup>
// Katalog · kartu fisik — master seri chip (modal & harga jual langsung), produk kartu, harga perpanjangan, kapasitas cetak.
import { computed, reactive, ref, watch } from 'vue'
import { Plus, Save } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppToggle from '@/components/ui/AppToggle/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import { adminApi } from '@/api/admin'
import { useAction, useAsync } from '@/composables/useAsync'

const { data: c } = useAsync(() => adminApi.catalog())
const { busy, run } = useAction()
const ints = (o, keys) => Object.fromEntries(keys.map((k) => [k, Number(o[k])]))
const products = ref([])
const chips = ref([])
const { data: chipData } = useAsync(() => adminApi.chips())
watch(c, (v) => { if (v) products.value = v.card_products.map((p) => ({ ...p })) }, { immediate: true })
watch(chipData, (v) => { if (v) chips.value = v.map((x) => ({ ...x, direct_price: x.direct_price ?? '' })) }, { immediate: true })
const chipOptions = computed(() => chips.value.map((x) => ({ value: x.key, label: x.name })))
const freshChip = reactive({ key: '', name: '', unit_cost: 0, direct_price: '' })
const chipBody = (x) => ({ name: x.name, unit_cost: Number(x.unit_cost) || 0, direct_price: x.direct_price === '' || x.direct_price == null ? null : Number(x.direct_price), sort: Number(x.sort) || 0, is_active: x.is_active })
async function saveChip(x) {
  const res = await run(() => adminApi.saveChip(x.id, chipBody(x)), `${x.name} disimpan.`).catch(() => null)
  if (res) chipData.value = res.data
}
async function addChip() {
  const res = await run(() => adminApi.saveChip(null, { key: freshChip.key, ...chipBody({ ...freshChip, is_active: true, sort: chips.value.length }) }), `${freshChip.name} ditambahkan.`).catch(() => null)
  if (res) { chipData.value = res.data; Object.assign(freshChip, { key: '', name: '', unit_cost: 0, direct_price: '' }) }
}
async function saveProduct(p) {
  const res = await run(() => adminApi.saveCardProduct(p.public_id, { name: p.name, description: p.description || null, chip_type: p.chip_type, is_active: p.is_active, ...ints(p, ['price', 'min_qty', 'print_min_days', 'print_max_days', 'sort']) }), `${p.name} disimpan.`).catch(() => null)
  if (res) c.value = res.data
}
async function saveCapacity(n) {
  const res = await run(() => adminApi.saveProduction({ cards_per_day: Number(n) }), 'Kapasitas cetak harian disimpan.').catch(() => null)
  if (res) c.value = res.data
}
async function saveRenewal(price) {
  const res = await run(() => adminApi.saveCardRenewal({ price: Number(price) }), 'Harga perpanjangan disimpan.')
  if (res) c.value = res.data
}
</script>

<template>
  <PageHeader eyebrow="Katalog" title="Chip & kartu fisik" />
  <AppSkeleton v-if="!c" class="!h-60" />
  <template v-else>
    <AppPanel title="Master chip · seri & harga" flush>
      <p class="px-4 pb-3 text-sm text-muted sm:px-5">Modal = harga beli chip. Harga jual langsung dipakai stok jual langsung (door to door); kosong = belum ditentukan. Seri yang dinonaktifkan tidak muncul saat membuat batch.</p>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm table-stack">
          <thead>
            <tr class="text-left text-muted">
              <th class="px-4 py-2 font-medium">Kode</th><th class="px-4 py-2 font-medium">Nama seri</th><th class="px-4 py-2 font-medium">Modal / chip (Rp)</th>
              <th class="px-4 py-2 font-medium">Harga jual langsung (Rp)</th><th class="px-4 py-2 font-medium">Aktif</th><th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="x in chips" :key="x.id" class="border-t border-line">
              <td data-label="Kode" class="px-4 py-2 font-mono uppercase">{{ x.key }}</td>
              <td data-label="Nama seri" class="px-4 py-2"><AppInput v-model="x.name" maxlength="60" :aria-label="`Nama ${x.key}`" /></td>
              <td data-label="Modal / chip (Rp)" class="px-4 py-2"><AppInput v-model="x.unit_cost" type="number" min="0" max="100000000" class="max-w-32" :aria-label="`Modal ${x.name}`" /></td>
              <td data-label="Harga jual langsung (Rp)" class="px-4 py-2"><AppInput v-model="x.direct_price" type="number" min="0" max="100000000" placeholder="Belum ada" class="max-w-40" :aria-label="`Harga jual langsung ${x.name}`" /></td>
              <td data-label="Aktif" class="px-4 py-2"><AppToggle v-model="x.is_active" :label="x.is_active ? 'Ya' : 'Tidak'" /></td>
              <td class="px-4 py-2 text-right"><AppButton variant="secondary" :loading="busy" @click="saveChip(x)"><Save class="size-4" /> Simpan</AppButton></td>
            </tr>
          </tbody>
        </table>
      </div>
      <form class="grid items-end gap-3 border-t border-line p-4 sm:grid-cols-[minmax(0,8rem)_minmax(0,1fr)_minmax(0,9rem)_minmax(0,10rem)_auto]" @submit.prevent="addChip">
        <AppField label="Kode seri"><AppInput v-model="freshChip.key" maxlength="16" required placeholder="ntag424" /></AppField>
        <AppField label="Nama seri"><AppInput v-model="freshChip.name" maxlength="60" required placeholder="NTAG424 DNA" /></AppField>
        <AppField label="Modal / chip"><AppInput v-model="freshChip.unit_cost" type="number" min="0" max="100000000" /></AppField>
        <AppField label="Harga jual langsung"><AppInput v-model="freshChip.direct_price" type="number" min="0" max="100000000" placeholder="Opsional" /></AppField>
        <AppButton type="submit" :loading="busy"><Plus class="size-5" /> Tambah seri</AppButton>
      </form>
    </AppPanel>

    <AppPanel title="Kartu fisik · produk">
      <p class="-mt-2 mb-4 text-sm text-muted">Harga per kartu dalam Rupiah. Waktu cetak dalam hari kerja. Produk nonaktif tidak tampil saat pesan.</p>
      <div class="grid gap-4 xl:grid-cols-2">
        <article v-for="p in products" :key="p.public_id" class="grid min-w-0 gap-4 rounded-md border border-line bg-surface-2 p-4">
          <header class="flex flex-wrap items-end justify-between gap-x-4 gap-y-2">
            <div class="grid min-w-0 flex-1 basis-56 gap-2">
              <span class="flex flex-wrap items-center gap-2 text-sm font-medium text-muted">Nama produk <AppBadge tone="outline" :dot="false">{{ p.chip_type }}</AppBadge></span>
              <AppInput v-model="p.name" maxlength="80" :aria-label="`Nama ${p.key}`" />
            </div>
            <AppToggle v-model="p.is_active" :label="p.is_active ? 'Aktif' : 'Nonaktif'" />
          </header>
          <div class="grid gap-3 sm:grid-cols-2">
            <AppField label="Deskripsi" class="sm:col-span-2"><AppInput v-model="p.description" maxlength="200" /></AppField>
            <AppField label="Chip"><AppSelect v-model="p.chip_type" :options="chipOptions" /></AppField>
            <AppField label="Harga per kartu (Rp)"><AppInput v-model="p.price" type="number" min="0" max="100000000" /></AppField>
            <AppField label="Min. pesan (kartu)"><AppInput v-model="p.min_qty" type="number" min="1" max="5000" /></AppField>
            <AppField label="Cetak min (hari kerja)"><AppInput v-model="p.print_min_days" type="number" min="1" max="60" /></AppField>
            <AppField label="Cetak maks (hari kerja)"><AppInput v-model="p.print_max_days" type="number" min="1" max="60" /></AppField>
          </div>
          <footer class="flex justify-end border-t border-line pt-3">
            <AppButton variant="secondary" :loading="busy" class="max-sm:w-full" @click="saveProduct(p)"><Save class="size-4" /> Simpan</AppButton>
          </footer>
        </article>
      </div>
    </AppPanel>

    <AppPanel title="Perpanjangan masa pakai kartu">
      <div class="grid gap-3 sm:flex sm:items-end">
        <AppField label="Harga per 6 bulan (Rp)"><AppInput v-model.number="c.card_renewal.price" type="number" min="0" /></AppField>
        <AppButton :loading="busy" @click="saveRenewal(c.card_renewal.price)">Simpan</AppButton>
      </div>
      <p class="text-sm text-muted">Placeholder sampai harga final ditetapkan. Berlaku untuk perpanjangan kartu hasil penjualan langsung.</p>
    </AppPanel>

    <AppPanel title="Kapasitas cetak">
      <div class="grid gap-3 sm:flex sm:items-end">
        <AppField label="Kartu dimulai cetak per hari kerja"><AppInput v-model.number="c.production.cards_per_day" type="number" min="1" /></AppField>
        <AppButton :loading="busy" @click="saveCapacity(c.production.cards_per_day)">Simpan</AppButton>
      </div>
      <p class="text-sm text-muted">Dipakai untuk estimasi cetak di checkout dan pesanan. Nilai 200 masih placeholder sampai kapasitas sungguhan ditetapkan. Hari libur diatur di config <span class="font-mono">production.holidays</span>.</p>
    </AppPanel>
  </template>
</template>
