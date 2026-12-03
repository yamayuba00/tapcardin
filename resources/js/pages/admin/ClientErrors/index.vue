<script setup>
import FilterBar from '@/components/common/FilterBar/index.vue'
// Error JavaScript dari browser pengguna dan staf, dikelompokkan per sumber: jumlah kejadian, terakhir terlihat, stack.
// Muncul lagi setelah ditandai selesai = dibuka kembali otomatis (regresi).
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { useAction } from '@/composables/useAsync'
import { usePagedList } from '@/composables/usePagedList'
import { relative } from '@/lib/format'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const list = usePagedList(adminApi.clientErrors, { status: 'open', app: '' }, { sort: '-last_seen_at', perPage: 25 })
const { run } = useAction()

const FILTER = [{ value: 'open', label: 'Terbuka' }, { value: 'resolved', label: 'Selesai' }, { value: '', label: 'Semua' }]
const APPS = [{ value: '', label: 'Semua' }, { value: 'app', label: 'Aplikasi pengguna' }, { value: 'panel', label: 'Panel' }]
const COLUMNS = [
  { key: 'message', label: 'Error' },
  { key: 'count', label: 'Kejadian', sortable: true, align: 'right' },
  { key: 'last_seen_at', label: 'Terakhir', sortable: true },
  { key: 'actions', label: '' },
]
async function resolve(row) {
  if (await run(() => adminApi.resolveClientError(row.id), 'Ditandai selesai.').catch(() => null)) list.reload()
}
</script>

<template>
  <PageHeader eyebrow="Sistem" title="Error aplikasi" />
  <p class="max-w-prose text-muted">Error JavaScript yang terjadi di browser pengguna dan staf, dikelompokkan per sumber. Kelompok yang sudah selesai dibuka lagi otomatis bila muncul kembali.</p>
  <FilterBar
    :filters="list.filters" no-search :count="list.meta.value?.total ?? null" @search="list.search"
    :fields="[
      { key: 'status', label: 'Status', type: 'segmented', primary: true, options: FILTER, default: 'open' },
      { key: 'app', label: 'Sumber', type: 'segmented', primary: true, options: APPS },
    ]"
  />
  <DataTable
    :columns="COLUMNS" :rows="list.rows.value" :meta="list.meta.value" :sort="list.sort.value" :loading="list.loading.value"
    empty-text="Tidak ada error di filter ini. Bagus."
    @sort="list.toggleSort" @page="list.goto" @per-page="list.setPerPage"
  >
    <template #cell-message="{ row }">
      <span class="block max-w-xl break-words font-medium">{{ row.message }}</span>
      <span class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted">
        <AppBadge :tone="row.app === 'panel' ? 'info' : 'muted'">{{ row.app === 'panel' ? 'Panel' : 'Aplikasi' }}</AppBadge>
        <span class="font-mono">{{ row.path }}</span>
        <span v-if="row.resolved_at">· selesai {{ relative(row.resolved_at) }}</span>
      </span>
      <details v-if="row.stack" class="mt-2 text-xs"><summary class="cursor-pointer text-muted">Stack &amp; perangkat</summary>
        <pre class="mt-1 max-h-48 overflow-auto whitespace-pre-wrap break-words rounded-md bg-surface-2 p-2 font-mono">{{ row.stack }}</pre>
        <p class="mt-1 text-muted">{{ row.user_agent }}</p>
      </details>
    </template>
    <template #cell-count="{ row }"><span class="font-mono">{{ row.count }}</span></template>
    <template #cell-last_seen_at="{ row }"><span class="whitespace-nowrap">{{ relative(row.last_seen_at) }}</span></template>
    <template #cell-actions="{ row }"><AppButton v-if="!row.resolved_at && auth.can('system.manage')" variant="secondary" @click="resolve(row)">Selesai</AppButton></template>
  </DataTable>
</template>
