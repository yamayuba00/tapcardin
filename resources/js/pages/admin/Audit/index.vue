<script setup>
import FilterBar from '@/components/common/FilterBar/index.vue'
import AppDatePicker from '@/components/ui/AppDatePicker/index.vue'
// PL-17 — semua aksi staf & perubahan sensitif, filter per cakupan/aksi/tanggal.
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { usePagedList } from '@/composables/usePagedList'
import { dateTime } from '@/lib/format'

const list = usePagedList(adminApi.audit, { scope: '', action: '', from: '', to: '' }, { sort: '-at', perPage: 50 })
const { filters, search } = list
const COLUMNS = [
  { key: 'at', label: 'Waktu', sortable: true }, { key: 'actor', label: 'Pelaku' }, { key: 'action', label: 'Aksi', sortable: true },
  { key: 'subject', label: 'Objek' }, { key: 'diff', label: 'Perubahan' },
]
const json = (v) => JSON.stringify(v)
</script>

<template>
  <PageHeader title="Audit log" />
  <FilterBar
    :filters="filters" views-key="admin-audit" no-search :count="list.meta.value?.total ?? null" @search="search"
    :fields="[
      { key: 'scope', label: 'Cakupan', type: 'select', primary: true, options: [{ value: 'platform', label: 'Platform' }, { value: 'tenant', label: 'Workspace' }] },
      { key: 'action', label: 'Aksi', type: 'text' },
      { key: 'range', label: 'Tanggal', type: 'range', fromKey: 'from', toKey: 'to' },
    ]"
  />
  <DataTable
    dense :columns="COLUMNS" :rows="list.rows.value" :meta="list.meta.value" :sort="list.sort.value" :loading="list.loading.value"
    empty-text="Belum ada catatan." @sort="list.toggleSort" @page="list.goto" @per-page="list.setPerPage"
  >
    <template #cell-at="{ row: l }"><span class="font-mono whitespace-nowrap">{{ dateTime(l.at) }}</span></template>
    <template #cell-actor="{ row: l }">{{ l.actor ?? 'sistem' }}<AppBadge v-if="l.impersonated" tone="danger" class="ml-2">impersonation</AppBadge></template>
    <template #cell-action="{ row: l }"><span class="font-mono">{{ l.action }}</span><span class="block text-xs text-muted">{{ l.scope }}{{ l.tenant_id ? ' · t' + l.tenant_id : '' }}</span></template>
    <template #cell-subject="{ row: l }"><span class="font-mono">{{ l.subject }}</span></template>
    <template #cell-diff="{ row: l }"><span class="block max-w-md font-mono text-xs break-all"><template v-if="l.before">{{ json(l.before) }} → </template>{{ l.after ? json(l.after) : '' }}</span></template>
  </DataTable>
</template>
