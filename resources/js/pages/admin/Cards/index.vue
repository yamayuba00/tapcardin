<script setup>
import FilterBar from '@/components/common/FilterBar/index.vue'
// PL-07 — cari kartu via token / kode pendek / email pemegang.
import { Search } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import CardsTable from '@/components/admin/CardsTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { usePagedList } from '@/composables/usePagedList'
import { CARD_STATUS } from '@/lib/format'

const list = usePagedList(adminApi.cards, { q: '', status: '', replacement: '' }, { sort: '-updated_at', perPage: 50 })
const { filters, search } = list
const STATUSES = Object.entries(CARD_STATUS).map(([value, s]) => ({ value, label: s.label }))
</script>

<template>
  <PageHeader title="Kartu" />
  <FilterBar
    :filters="filters" views-key="admin-cards" search-placeholder="Cari token, kode pendek, atau email pemegang" :count="list.meta.value?.total ?? null" @search="search"
    :fields="[{ key: 'status', label: 'Status', type: 'select', options: STATUSES, primary: true }, { key: 'replacement', label: 'Pengganti', type: 'toggle', hint: 'Hanya kartu yang minta pengganti' }]"
  />
  <CardsTable :list="list" />
</template>
