<script setup>
import FilterBar from '@/components/common/FilterBar/index.vue'
// Panel → Pesanan: antrean pesanan kartu & lanyard pelanggan. Yang "Dibayar" menunggu produksi dimulai.
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { usePagedList } from '@/composables/usePagedList'
import { dateTime, rupiah } from '@/lib/format'
import { ORDER_STATUS } from '@/lib/orders'

const list = usePagedList(adminApi.orders, { status: 'paid', q: '' }, { sort: '-created_at', perPage: 25 })
const COLUMNS = [
  { key: 'number', label: 'Pesanan', sortable: true }, { key: 'tenant', label: 'Pelanggan' }, { key: 'status', label: 'Status' },
  { key: 'total', label: 'Total', sortable: true, align: 'right' }, { key: 'created_at', label: 'Dibuat', sortable: true },
]
const TABS = [
  { value: 'paid', label: 'Perlu diproduksi' }, { value: 'in_production', label: 'Produksi' }, { value: 'shipped', label: 'Dikirim' },
  { value: 'pending_payment', label: 'Belum bayar' }, { value: '', label: 'Semua' },
]
const setStatus = (v) => { list.filters.status = v; list.search() }
</script>

<template>
  <PageHeader eyebrow="Produksi" title="Pesanan" />
  <FilterBar
    :filters="list.filters" views-key="admin-orders" search-placeholder="Cari no. pesanan, penerima, workspace" :count="list.meta.value?.total ?? null" @search="list.search"
    :fields="[{ key: 'status', label: 'Status', type: 'segmented', primary: true, options: TABS }]"
  />
  <DataTable
    dense :columns="COLUMNS" :rows="list.rows.value" :meta="list.meta.value" :sort="list.sort.value" :loading="list.loading.value"
    empty-text="Tidak ada pesanan di status ini." @sort="list.toggleSort" @page="list.goto" @per-page="list.setPerPage"
  >
    <template #cell-number="{ row }">
      <RouterLink :to="`/orders/${row.id}`" class="font-mono">{{ row.number }}</RouterLink>
      <span class="block text-xs text-muted">{{ row.items_count }} item</span>
    </template>
    <template #cell-tenant="{ row }">{{ row.tenant?.name }}<span class="block text-xs text-muted">{{ row.customer }}</span></template>
    <template #cell-status="{ row }"><AppBadge :tone="ORDER_STATUS[row.status]?.tone">{{ row.status_label }}</AppBadge></template>
    <template #cell-total="{ row }"><span class="font-mono">{{ rupiah(row.total) }}</span></template>
    <template #cell-created_at="{ row }"><span class="whitespace-nowrap">{{ dateTime(row.created_at) }}</span></template>
  </DataTable>
</template>
