<script setup>
// Antrean tiket dukungan untuk staf: hitungan per status sebagai filter, tabel server-side, klik baris membuka percakapan.
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { usePagedList } from '@/composables/usePagedList'
import { relative } from '@/lib/format'
import { CATEGORY, PRIORITY, PRIORITY_OPTIONS, STATUS } from '@/lib/tickets'

const router = useRouter()
const counts = ref(null)
const list = usePagedList(adminApi.tickets, { status: 'open', priority: '' }, { sort: '-updated_at', perPage: 20 })

onMounted(async () => { counts.value = (await adminApi.ticketCounts().catch(() => null))?.data ?? null })

const statusOptions = computed(() => [
  { value: 'open', label: `Menunggu${counts.value ? ` (${counts.value.open})` : ''}` },
  { value: 'in_progress', label: `Diproses${counts.value ? ` (${counts.value.in_progress})` : ''}` },
  { value: 'closed', label: `Selesai${counts.value ? ` (${counts.value.closed})` : ''}` },
  { value: '', label: 'Semua' },
])
const priorityOptions = [{ value: '', label: 'Semua prioritas' }, ...PRIORITY_OPTIONS]

const COLUMNS = [
  { key: 'subject', label: 'Topik', sortable: true },
  { key: 'category', label: 'Kategori' },
  { key: 'user', label: 'Pengguna' },
  { key: 'status', label: 'Status' },
  { key: 'priority', label: 'Prioritas', sortable: true },
  { key: 'messages_count', label: 'Balasan' },
  { key: 'updated_at', label: 'Aktivitas', sortable: true },
]
</script>

<template>
  <PageHeader eyebrow="Dukungan" title="Tiket dukungan" />

  <div class="flex flex-wrap items-center gap-3">
    <AppSegmented v-model="list.filters.status" :options="statusOptions" label="Filter status" />
    <AppSegmented v-model="list.filters.priority" :options="priorityOptions" label="Filter prioritas" />
  </div>

  <DataTable
    :columns="COLUMNS" :rows="list.rows.value" :meta="list.meta.value" :sort="list.sort.value" :loading="list.loading.value"
    empty-text="Tidak ada tiket di filter ini."
    @sort="list.toggleSort" @page="list.goto" @per-page="list.setPerPage"
  >
    <template #cell-subject="{ row }">
      <RouterLink :to="`/tickets/${row.id}`" class="font-medium">{{ row.subject }}</RouterLink>
      <span class="block font-mono text-xs text-muted">{{ row.number }}</span>
      <span class="block max-w-md truncate text-xs text-muted">{{ row.preview }}</span>
    </template>
    <template #cell-category="{ row }">{{ CATEGORY[row.category] ?? '—' }}</template>
    <template #cell-user="{ row }">{{ row.user.name }}<span class="block text-xs text-muted">{{ row.user.email }}</span></template>
    <template #cell-status="{ row }"><AppBadge :tone="STATUS[row.status]?.tone">{{ STATUS[row.status]?.label }}</AppBadge></template>
    <template #cell-priority="{ row }"><AppBadge :tone="PRIORITY[row.priority]?.tone">{{ PRIORITY[row.priority]?.label }}</AppBadge></template>
    <template #cell-updated_at="{ row }"><span class="whitespace-nowrap">{{ relative(row.updated_at) }}</span></template>
  </DataTable>
</template>
