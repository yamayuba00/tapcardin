<script setup>
// Katalog · jenis kontak & tautan bio link — aktif/nonaktif, label, urutan.
import { computed, ref, watch } from 'vue'
import AppBadge from '@/components/ui/AppBadge/index.vue'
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
const types = ref([])
watch(c, (v) => { if (v) types.value = v.contact_types.map((t) => ({ ...t })) }, { immediate: true })
const groupFilter = ref('')
const groups = computed(() => [...new Set(types.value.map((t) => t.group))])
const shownTypes = computed(() => types.value.filter((t) => !groupFilter.value || t.group === groupFilter.value))
async function saveType(t, patch) {
  const res = await run(() => adminApi.updateContactType(t.public_id, patch)).catch(() => null)
  if (res) c.value = res.data
}
</script>

<template>
  <PageHeader eyebrow="Katalog" title="Jenis kontak bio link" />
  <AppSkeleton v-if="!c" class="!h-60" />
  <template v-else>
    <AppPanel title="Jenis kontak & tautan bio link" flush>
      <template #actions>
        <div class="flex flex-wrap gap-1.5">
          <AppButton :variant="groupFilter === '' ? 'secondary' : 'ghost'" @click="groupFilter = ''">Semua</AppButton>
          <AppButton v-for="g in groups" :key="g" :variant="groupFilter === g ? 'secondary' : 'ghost'" @click="groupFilter = g">{{ g }}</AppButton>
        </div>
      </template>
      <ul>
        <li v-for="t in shownTypes" :key="t.public_id" class="grid items-center gap-3 border-t border-line px-4 py-2 text-sm sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_96px_auto]">
          <span><span class="font-mono">{{ t.key }}</span> <AppBadge tone="outline" :dot="false" class="ml-1">{{ t.group }}</AppBadge></span>
          <AppInput v-model="t.label" maxlength="60" :aria-label="`Label ${t.key}`" @change="saveType(t, { label: t.label })" />
          <AppInput v-model="t.sort" type="number" :aria-label="`Urutan ${t.key}`" @change="saveType(t, { sort: Number(t.sort) })" />
          <AppToggle :model-value="t.is_active" :label="t.is_active ? 'Tampil' : 'Disembunyikan'" @update:model-value="(v) => saveType(t, { is_active: v })" />
        </li>
      </ul>
    </AppPanel>
  </template>
</template>
