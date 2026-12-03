<script setup>
import FilterBar from '@/components/common/FilterBar/index.vue'
// Antrean tiket dukungan untuk staf: ringkasan (terlambat, belum ditugaskan, milik saya, rating), filter, dan tabel server-side.
import { computed, onMounted, ref } from 'vue'
import { MessageSquareText, Star } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { usePagedList } from '@/composables/usePagedList'
import { relative } from '@/lib/format'
import { CATEGORY, CATEGORY_OPTIONS, PRIORITY, PRIORITY_OPTIONS, STATUS, dueLabel } from '@/lib/tickets'

const counts = ref(null)
const list = usePagedList(adminApi.tickets, { status: 'open', priority: '', category: '', assignee: '', overdue: '' }, { sort: '-updated_at', perPage: 20 })

const loadCounts = async () => { counts.value = (await adminApi.ticketCounts().catch(() => null))?.data ?? null }
onMounted(loadCounts)

const c = (k) => (counts.value ? ` (${counts.value[k]})` : '')
const statusOptions = computed(() => [
  { value: 'open', label: `Menunggu${c('open')}` },
  { value: 'in_progress', label: `Diproses${c('in_progress')}` },
  { value: 'closed', label: `Selesai${c('closed')}` },
  { value: '', label: 'Semua' },
])
const assigneeOptions = computed(() => [
  { value: '', label: 'Semua' },
  { value: 'me', label: `Milik saya${c('mine')}` },
  { value: 'none', label: `Belum ditugaskan${c('unassigned')}` },
])
const priorityOptions = [{ value: '', label: 'Semua prioritas' }, ...PRIORITY_OPTIONS]
const categoryOptions = [{ value: '', label: 'Semua kategori' }, ...CATEGORY_OPTIONS]

const showOverdue = () => { list.filters.overdue = list.filters.overdue ? '' : '1'; if (list.filters.overdue) list.filters.status = '' }

const COLUMNS = [
  { key: 'subject', label: 'Topik', sortable: true },
  { key: 'category', label: 'Kategori' },
  { key: 'user', label: 'Pengguna' },
  { key: 'status', label: 'Status' },
  { key: 'priority', label: 'Prioritas', sortable: true },
  { key: 'due_at', label: 'Target respons', sortable: true },
  { key: 'assignee', label: 'Penanggung jawab' },
  { key: 'updated_at', label: 'Aktivitas', sortable: true },
]
</script>

<template>
  <PageHeader eyebrow="Dukungan" title="Tiket dukungan">
    <AppButton variant="secondary" to="/tickets/macros"><MessageSquareText class="size-5" aria-hidden="true" /> Balasan cepat</AppButton>
  </PageHeader>

  <div v-if="counts" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <button type="button" :class="['grid cursor-pointer gap-1 rounded-md border bg-surface p-4 text-left hover:bg-surface-2', list.filters.overdue ? 'border-danger' : 'border-line']" :aria-pressed="!!list.filters.overdue" @click="showOverdue">
      <span class="text-sm text-muted">Terlambat dibalas</span>
      <span :class="['font-display text-2xl font-semibold', counts.overdue ? 'text-danger' : '']">{{ counts.overdue }}</span>
    </button>
    <div class="grid gap-1 rounded-md border border-line bg-surface p-4"><span class="text-sm text-muted">Belum ditugaskan</span><span class="font-display text-2xl font-semibold">{{ counts.unassigned }}</span></div>
    <div class="grid gap-1 rounded-md border border-line bg-surface p-4"><span class="text-sm text-muted">Milik saya</span><span class="font-display text-2xl font-semibold">{{ counts.mine }}</span></div>
    <div class="grid gap-1 rounded-md border border-line bg-surface p-4">
      <span class="text-sm text-muted">Kepuasan pengguna</span>
      <span class="inline-flex items-center gap-1.5 font-display text-2xl font-semibold"><Star class="size-5 fill-current text-accent-text" aria-hidden="true" />{{ counts.rating_avg ?? '—' }}<span class="text-sm font-normal text-muted">/ 5 · {{ counts.rating_count }} nilai</span></span>
    </div>
  </div>

  <FilterBar
    :filters="list.filters" views-key="admin-tickets" no-search :count="list.meta.value?.total ?? null" @search="list.search"
    :fields="[
      { key: 'status', label: 'Status', type: 'segmented', primary: true, options: statusOptions, default: 'open' },
      { key: 'assignee', label: 'Penanggung jawab', type: 'segmented', options: assigneeOptions },
      { key: 'priority', label: 'Prioritas', type: 'select', options: priorityOptions },
      { key: 'category', label: 'Kategori', type: 'select', options: categoryOptions },
    ]"
  />

  <DataTable
    :columns="COLUMNS" :rows="list.rows.value" :meta="list.meta.value" :sort="list.sort.value" :loading="list.loading.value"
    empty-text="Tidak ada tiket di filter ini."
    @sort="list.toggleSort" @page="list.goto" @per-page="list.setPerPage"
  >
    <template #cell-subject="{ row }">
      <RouterLink :to="`/tickets/${row.id}`" class="font-medium">{{ row.subject }}</RouterLink>
      <span class="block font-mono text-xs text-muted">{{ row.number }}<template v-if="row.reference"> · {{ row.reference }}</template></span>
      <span class="block max-w-md truncate text-xs text-muted">{{ row.preview }}</span>
    </template>
    <template #cell-category="{ row }">{{ CATEGORY[row.category] ?? '—' }}</template>
    <template #cell-user="{ row }">{{ row.user.name }}<span class="block text-xs text-muted">{{ row.user.email }}</span></template>
    <template #cell-status="{ row }"><AppBadge :tone="STATUS[row.status]?.tone">{{ STATUS[row.status]?.label }}</AppBadge></template>
    <template #cell-priority="{ row }">
      <AppBadge :tone="PRIORITY[row.priority]?.tone">{{ PRIORITY[row.priority]?.label }}</AppBadge>
      <span v-if="row.priority_support" class="mt-1 block text-xs font-medium text-accent-text">Dukungan prioritas</span>
    </template>
    <template #cell-due_at="{ row }">
      <span v-if="row.status !== 'closed' && row.due_at" :class="['whitespace-nowrap text-sm', row.overdue ? 'font-medium text-danger' : 'text-muted']">{{ dueLabel(row.due_at) }}</span>
      <span v-else class="text-muted">—</span>
    </template>
    <template #cell-assignee="{ row }">{{ row.assignee?.name ?? '—' }}</template>
    <template #cell-updated_at="{ row }"><span class="whitespace-nowrap">{{ relative(row.updated_at) }}</span></template>
  </DataTable>
</template>
