<script setup>
// Tabel jawaban satu formulir bio: kolom dibangkitkan dari pertanyaan (berkunci ID) + Nama/Kontak/Waktu. Cari, filter
// pilihan & tanggal, urut, halaman, dan ekspor CSV semuanya di server. Ponsel: DataTable menampilkan kartu bertumpuk.
// Jawaban selalu dirender sebagai teks ({{ }}).
import { computed } from 'vue'
import { Download, Lock, Search } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import { bioFormsApi } from '@/api/workspace'
import { download, toQuery } from '@/api/client'
import { usePagedList } from '@/composables/usePagedList'
import { useToastStore } from '@/stores/toast'

const props = defineProps({ form: { type: Object, required: true }, upgrade: { type: String, default: 'yang lebih tinggi' } })
const toast = useToastStore()

const choice = computed(() => props.form.columns.filter((c) => !c.removed && ['select', 'multi'].includes(c.type)))
const defaults = { q: '', from: '', to: '', ...Object.fromEntries(choice.value.map((c) => [`opt_${c.id}`, ''])) }
/** filter lokal → parameter API (`opt_{id}` → `opt[{id}]`). */
const params = (f) => Object.fromEntries(Object.entries(f).map(([k, v]) => [k.startsWith('opt_') ? `opt[${k.slice(4)}]` : k, v]))
const { filters, rows, meta, loading, sort, search, goto, toggleSort, setPerPage } = usePagedList((p) => bioFormsApi.responses(props.form.id, params(p)), defaults, { sort: '-created_at' })

const columns = computed(() => [
  { key: 'name', label: 'Nama', sortable: true },
  { key: 'contact', label: 'Kontak', sortable: true },
  ...props.form.columns.map((c) => ({ key: `f_${c.id}`, label: c.label, sortable: !c.removed, align: c.type === 'number' ? 'right' : undefined })),
  { key: 'created_at', label: 'Waktu', sortable: true },
])
const answer = (row, id) => {
  const v = row.answers?.[id]
  return Array.isArray(v) ? v.join(', ') : v ?? '—'
}
const when = (iso) => new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
const contactHref = (c) => (!c ? null : c.includes('@') ? `mailto:${c}` : `https://wa.me/${c.replace(/\D/g, '')}`)

async function exportCsv() {
  try {
    await download(`${bioFormsApi.exportUrl(props.form.id)}?${toQuery({ ...params(filters), sort: sort.value })}`, 'jawaban.csv')
  } catch (e) {
    toast.error(e.message)
  }
}
</script>

<template>
  <div class="grid min-w-0 gap-4">
    <form class="grid gap-3 rounded-md border border-line bg-surface p-3 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end" role="search" @submit.prevent="search">
      <AppField label="Cari" class="lg:min-w-60 lg:flex-1">
        <AppInput v-model="filters.q" placeholder="Nama, kontak, atau isi jawaban" maxlength="100" />
      </AppField>
      <AppField v-for="c in choice" :key="c.id" :label="c.label" class="lg:w-48">
        <AppSelect v-model="filters[`opt_${c.id}`]" :options="c.options.map((o) => ({ value: o, label: o }))" placeholder="Semua" clearable :aria-label="`Saring ${c.label}`" />
      </AppField>
      <AppField label="Dari tanggal" class="lg:w-44"><AppInput v-model="filters.from" type="date" /></AppField>
      <AppField label="Sampai tanggal" class="lg:w-44"><AppInput v-model="filters.to" type="date" /></AppField>
      <div class="flex flex-wrap gap-2 sm:col-span-2">
        <AppButton type="submit" variant="secondary"><Search class="size-5" /> Cari</AppButton>
        <AppButton v-if="form.can_export" variant="secondary" @click="exportCsv"><Download class="size-5" /> Unduh CSV</AppButton>
        <span v-else class="inline-flex min-h-11 items-center gap-1.5 text-sm text-muted"><Lock class="size-4" /> Ekspor CSV tersedia di paket {{ upgrade }}</span>
      </div>
    </form>

    <DataTable class="min-w-0" :columns="columns" :rows="rows" :meta="meta" :sort="sort" :loading="loading" empty-text="Belum ada jawaban yang cocok." @sort="toggleSort" @page="goto" @per-page="setPerPage">
      <template #cell-name="{ row }">
        <RouterLink v-if="row.connection_id" :to="`/connections/${row.connection_id}`" class="font-semibold [overflow-wrap:anywhere]">{{ row.name || 'Tanpa nama' }}</RouterLink>
        <span v-else class="font-semibold [overflow-wrap:anywhere]">{{ row.name || 'Tanpa nama' }}</span>
      </template>
      <template #cell-contact="{ row }">
        <a v-if="row.contact" :href="contactHref(row.contact)" target="_blank" rel="noopener" class="font-mono text-sm whitespace-nowrap">{{ row.contact }}</a>
        <span v-else class="text-muted">—</span>
      </template>
      <template v-for="c in form.columns" :key="c.id" #[`cell-f_${c.id}`]="{ row }">
        <span class="block max-w-72 whitespace-pre-line [overflow-wrap:anywhere]">{{ answer(row, c.id) }}</span>
      </template>
      <template #cell-created_at="{ row }"><span class="text-sm whitespace-nowrap text-muted">{{ when(row.created_at) }}</span></template>
    </DataTable>
  </div>
</template>
