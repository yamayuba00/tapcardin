<script setup>
import FilterBar from '@/components/common/FilterBar/index.vue'
// Daftar tiket bantuan milik pengguna: filter status, tiap tiket satu kartu yang membuka percakapannya.
import { LifeBuoy, MessageCircle, Plus } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppEmpty from '@/components/ui/AppEmpty/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import Pagination from '@/components/common/Pagination/index.vue'
import { ticketsApi } from '@/api/workspace'
import { usePagedList } from '@/composables/usePagedList'
import { relative } from '@/lib/format'
import { CATEGORY, PRIORITY, STATUS, STATUS_FILTERS } from '@/lib/tickets'

const list = usePagedList(ticketsApi.list, { status: '' }, { sort: '-updated_at', perPage: 10 })
</script>

<template>
  <PageHeader eyebrow="Bantuan" title="Tiket bantuan">
    <AppButton to="/tickets/new"><Plus class="size-5" aria-hidden="true" /> Tiket baru</AppButton>
  </PageHeader>

  <p class="max-w-prose text-muted">Kendala dengan kartu, pesanan, atau akun? Kirim tiket — tim kami membalas di halaman ini dan lewat email.</p>

  <FilterBar
    :filters="list.filters" no-search :count="list.meta.value?.total ?? null" @search="list.search"
    :fields="[{ key: 'status', label: 'Status', type: 'segmented', primary: true, options: STATUS_FILTERS }]"
  />

  <div v-if="list.rows.value === null" class="grid gap-3"><AppSkeleton v-for="n in 3" :key="n" class="!h-24" /></div>

  <div v-else-if="!list.rows.value.length" class="rounded-md border border-line bg-surface">
    <AppEmpty :text="list.filters.status ? 'Tidak ada tiket dengan status ini.' : 'Belum ada tiket. Ceritakan kendala Anda dan kami bantu secepatnya.'">
      <AppButton v-if="!list.filters.status" to="/tickets/new"><LifeBuoy class="size-5" aria-hidden="true" /> Buat tiket pertama</AppButton>
    </AppEmpty>
  </div>

  <ul v-else class="grid gap-3">
    <li v-for="t in list.rows.value" :key="t.id">
      <RouterLink
        :to="`/tickets/${t.id}`"
        class="grid gap-2 rounded-md border border-line bg-surface p-4 text-fg no-underline hover:border-line-strong hover:bg-surface-2 sm:p-5"
      >
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
          <div class="grid min-w-0 gap-0.5">
            <span class="font-mono text-xs text-muted">{{ t.number }} · {{ CATEGORY[t.category] }}</span>
            <h2 class="break-words text-base font-semibold">{{ t.subject }}</h2>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <AppBadge v-if="t.priority === 'high' && t.status !== 'closed'" :tone="PRIORITY.high.tone">{{ PRIORITY.high.label }}</AppBadge>
            <AppBadge :tone="STATUS[t.status]?.tone">{{ STATUS[t.status]?.label }}</AppBadge>
          </div>
        </div>
        <p class="line-clamp-2 text-sm text-muted">{{ t.preview }}</p>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted">
          <span>Diperbarui {{ relative(t.updated_at) }}</span>
          <span class="inline-flex items-center gap-1"><MessageCircle class="size-3.5" aria-hidden="true" /> {{ t.messages_count }} balasan</span>
          <span v-if="t.staff_replied && t.status !== 'closed'" class="font-medium text-accent-text">Tim kami sudah membalas</span>
        </div>
      </RouterLink>
    </li>
  </ul>

  <Pagination :meta="list.meta.value" @page="list.goto" />
</template>
