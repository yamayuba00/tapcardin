<script setup>
// Katalog · pengiriman — metode kirim dan tarif ekspedisi per zona.
import { ref, watch } from 'vue'
import { Save } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppToggle from '@/components/ui/AppToggle/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import { adminApi } from '@/api/admin'
import { useAction, useAsync } from '@/composables/useAsync'

const { data: c } = useAsync(() => adminApi.catalog())
const { busy, run } = useAction()
const ints = (o, keys) => Object.fromEntries(keys.map((k) => [k, Number(o[k])]))
const shipping = ref([])
const rates = ref([])
watch(c, (v) => {
  if (!v) return
  shipping.value = v.shipping_methods.map((m) => ({ ...m }))
  rates.value = v.shipping_rates.map((r) => ({ ...r }))
}, { immediate: true })
async function saveRate(r) {
  await run(() => adminApi.saveShippingRate(r.id, { base_cost: Number(r.base_cost), per_kg_cost: Number(r.per_kg_cost), etd_min_days: Number(r.etd_min_days), etd_max_days: Number(r.etd_max_days) }), `Tarif ${r.zone} · ${r.courier} ${r.service} disimpan.`).catch(() => null)
}
async function saveShipping(m) {
  const res = await run(() => adminApi.saveShipping(m.public_id, { name: m.name, eta: m.eta || null, is_active: m.is_active, needs_address: m.needs_address, ...ints(m, ['price', 'sort']) }), `${m.name} disimpan.`).catch(() => null)
  if (res) c.value = res.data
}
</script>

<template>
  <PageHeader eyebrow="Katalog" title="Pengiriman & ongkir" />
  <AppSkeleton v-if="!c" class="!h-60" />
  <template v-else>
    <AppPanel title="Pengiriman" flush>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm table-stack">
          <thead>
            <tr class="text-left text-muted">
              <th class="px-4 py-2 font-medium">Nama</th><th class="px-4 py-2 font-medium">Estimasi</th><th class="px-4 py-2 font-medium">Ongkir / pesanan (Rp)</th>
              <th class="px-4 py-2 font-medium">Perlu alamat</th><th class="px-4 py-2 font-medium">Aktif</th><th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="m in shipping" :key="m.public_id" class="border-t border-line">
              <td data-label="Nama" class="px-4 py-2"><AppInput v-model="m.name" maxlength="80" :aria-label="`Nama ${m.key}`" /></td>
              <td data-label="Estimasi" class="px-4 py-2"><AppInput v-model="m.eta" maxlength="60" :aria-label="`Estimasi ${m.name}`" /></td>
              <td data-label="Ongkir / pesanan (Rp)" class="px-4 py-2"><AppInput v-model="m.price" type="number" min="0" class="max-w-32" :aria-label="`Ongkir ${m.name}`" /></td>
              <td data-label="Perlu alamat" class="px-4 py-2"><AppToggle v-model="m.needs_address" :label="m.needs_address ? 'Ya' : 'Tidak'" /></td>
              <td data-label="Aktif" class="px-4 py-2"><AppToggle v-model="m.is_active" :label="m.is_active ? 'Ya' : 'Tidak'" /></td>
              <td class="px-4 py-2 text-right"><AppButton variant="secondary" :loading="busy" @click="saveShipping(m)"><Save class="size-4" /> Simpan</AppButton></td>
            </tr>
          </tbody>
        </table>
      </div>
    </AppPanel>

    <AppPanel title="Tarif ekspedisi per zona" flush>
      <p class="px-4 pt-3 text-sm text-muted">Ongkir = tarif dasar + (berat dibulatkan ke atas per kg × tarif per kg). Baris bertanda PLACEHOLDER belum diisi tarif sungguhan.</p>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm table-stack">
          <thead>
            <tr class="text-left text-muted">
              <th class="px-4 py-2 font-medium">Zona</th><th class="px-4 py-2 font-medium">Kurir · layanan</th><th class="px-4 py-2 font-medium">Tarif dasar (Rp)</th>
              <th class="px-4 py-2 font-medium">Per kg (Rp)</th><th class="px-4 py-2 font-medium">ETD min–maks (hari)</th><th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in rates" :key="r.id" class="border-t border-line">
              <td data-label="Zona" class="px-4 py-2">{{ r.zone }} <span v-if="r.is_placeholder" class="text-xs text-warn">PLACEHOLDER</span></td>
              <td data-label="Kurir · layanan" class="px-4 py-2 font-mono">{{ r.courier }} · {{ r.service }}</td>
              <td data-label="Tarif dasar" class="px-4 py-2"><AppInput v-model="r.base_cost" type="number" min="0" class="max-w-32" :aria-label="`Tarif dasar ${r.zone} ${r.courier} ${r.service}`" /></td>
              <td data-label="Per kg" class="px-4 py-2"><AppInput v-model="r.per_kg_cost" type="number" min="0" class="max-w-32" :aria-label="`Per kg ${r.zone} ${r.courier} ${r.service}`" /></td>
              <td data-label="ETD" class="px-4 py-2 flex gap-2"><AppInput v-model="r.etd_min_days" type="number" min="0" class="max-w-20" aria-label="ETD minimum" /><AppInput v-model="r.etd_max_days" type="number" min="0" class="max-w-20" aria-label="ETD maksimum" /></td>
              <td class="px-4 py-2 text-right"><AppButton variant="secondary" :loading="busy" @click="saveRate(r)"><Save class="size-4" /> Simpan</AppButton></td>
            </tr>
          </tbody>
        </table>
      </div>
    </AppPanel>
  </template>
</template>
