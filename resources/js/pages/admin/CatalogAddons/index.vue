<script setup>
// Katalog · add-on — harga, status, dan jumlah workspace yang mendaftar minat.
import { ref, watch } from 'vue'
import { Save } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import { adminApi } from '@/api/admin'
import { useAction, useAsync } from '@/composables/useAsync'

const { data: c } = useAsync(() => adminApi.catalog())
const { busy, run } = useAction()
const ints = (o, keys) => Object.fromEntries(keys.map((k) => [k, Number(o[k])]))
const addons = ref([])
watch(c, (v) => {
  if (v) addons.value = v.addons.map((a) => ({ ...a, featuresText: (a.features ?? []).join('\n'), price_monthly: a.price_monthly ?? '' }))
}, { immediate: true })
const ADDON_STATUS = [{ value: 'coming_soon', label: 'Segera hadir (daftar minat)' }, { value: 'available', label: 'Tersedia' }, { value: 'retired', label: 'Dihentikan' }]
async function saveAddon(a) {
  const res = await run(() => adminApi.updateAddon(a.public_id, {
    name: a.name, description: a.description, status: a.status, price_monthly: a.price_monthly === '' ? null : Number(a.price_monthly),
    features: a.featuresText.split('\n').map((f) => f.trim()).filter(Boolean),
  }), `${a.name} disimpan.`).catch(() => null)
  if (res) c.value = res.data
}
</script>

<template>
  <PageHeader eyebrow="Katalog" title="Add-on" />
  <AppSkeleton v-if="!c" class="!h-60" />
  <template v-else>
    <AppPanel title="Add-on">
      <div class="grid gap-6">
        <article v-for="a in addons" :key="a.public_id" class="grid gap-4 border-b border-line pb-6 last:border-b-0 last:pb-0">
          <div class="flex flex-wrap items-center gap-3">
            <span class="font-mono text-sm text-muted">{{ a.key }}</span>
            <AppBadge :tone="a.status === 'available' ? 'ok' : a.status === 'retired' ? 'muted' : 'info'">{{ ADDON_STATUS.find((s) => s.value === a.status)?.label }}</AppBadge>
            <span class="ml-auto text-sm text-muted"><span class="num text-fg">{{ a.interests }}</span> workspace mendaftar minat</span>
          </div>
          <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_180px_220px]">
            <AppInput v-model="a.name" maxlength="80" :aria-label="`Nama add-on ${a.key}`" />
            <AppInput v-model="a.price_monthly" type="number" min="0" placeholder="Harga / bulan" :aria-label="`Harga bulanan ${a.key}`" />
            <AppSelect v-model="a.status" :options="ADDON_STATUS" :aria-label="`Status ${a.key}`" />
          </div>
          <AppTextarea v-model="a.description" maxlength="300" rows="2" :aria-label="`Deskripsi ${a.key}`" />
          <AppTextarea v-model="a.featuresText" rows="4" :aria-label="`Manfaat ${a.key} (satu per baris)`" placeholder="Satu manfaat per baris (maks. 8)" />
          <div><AppButton variant="secondary" :loading="busy" @click="saveAddon(a)"><Save class="size-4" /> Simpan add-on</AppButton></div>
        </article>
        <p class="text-sm text-muted">Pembayaran add-on belum dibuka. Selama "Segera hadir", pelanggan hanya bisa mendaftar minat dari halaman Paket &amp; tagihan.</p>
      </div>
    </AppPanel>
  </template>
</template>
