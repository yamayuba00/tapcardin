<script setup>
// Jawaban satu formulir bio link: ringkasan (dari tabel ringkasan server — total, 7/30 hari, jumlah per pilihan)
// lalu tabel jawaban dengan kolom sesuai pertanyaan formulir.
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import KpiCard from '@/components/common/KpiCard/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import FormResponsesTable from '@/components/bio/FormResponsesTable/index.vue'
import { bioFormsApi } from '@/api/workspace'

const route = useRoute()
const router = useRouter()
const form = ref(null)
bioFormsApi.get(route.params.form).then((r) => (form.value = r.data)).catch(() => router.replace('/cards'))

const s = computed(() => form.value?.summary)
// rincian pilihan hanya untuk pertanyaan pilihan yang masih ada (urutan sesuai formulir)
const breakdown = computed(() => (form.value?.columns ?? [])
  .filter((c) => !c.removed && ['select', 'multi'].includes(c.type))
  .map((c) => {
    const opts = s.value.fields[c.id]?.options ?? {}
    const max = Math.max(1, ...Object.values(opts))
    return { id: c.id, label: c.label, answered: s.value.fields[c.id]?.answered ?? 0, options: (c.options ?? []).map((o) => ({ label: o, n: opts[o] ?? 0, pct: Math.round(((opts[o] ?? 0) / max) * 100) })) }
  }))
</script>

<template>
  <div v-if="!form" class="grid gap-4" aria-busy="true"><AppSkeleton class="!h-8 w-2/5" /><AppSkeleton class="!h-28" /><AppSkeleton class="!h-96" /></div>
  <div v-else class="grid min-w-0 gap-5">
    <PageHeader eyebrow="Jawaban formulir" :title="form.title" :back="form.card ? `/cards/${form.card.token}/bio` : '/cards'" back-label="Bio link">
      <template #meta><span class="text-sm text-muted">{{ form.card?.label }}<template v-if="form.page"> · {{ form.page }}</template></span></template>
    </PageHeader>

    <div class="grid grid-cols-3 gap-3">
      <KpiCard label="Total jawaban" :value="s.total" />
      <KpiCard label="7 hari" :value="s.last7" />
      <KpiCard label="30 hari" :value="s.last30" />
    </div>

    <div v-if="breakdown.length && s.total" class="grid gap-3 md:grid-cols-2">
      <AppPanel v-for="b in breakdown" :key="b.id" :title="b.label">
        <ul class="grid gap-2.5">
          <li v-for="o in b.options" :key="o.label" class="grid gap-1">
            <div class="flex justify-between gap-3 text-sm"><span class="min-w-0 [overflow-wrap:anywhere]">{{ o.label }}</span><span class="font-mono">{{ o.n }}</span></div>
            <div class="h-2 overflow-hidden rounded-full bg-surface-2"><div class="h-full bg-accent" :style="{ width: `${o.pct}%` }"></div></div>
          </li>
        </ul>
        <p class="mt-3 text-xs text-muted">{{ b.answered }} dari {{ s.total }} pengirim menjawab.</p>
      </AppPanel>
    </div>

    <FormResponsesTable :form="form" :upgrade="form.upgrade" />
  </div>
</template>
