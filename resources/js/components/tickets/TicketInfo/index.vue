<script setup>
// Rincian tiket (nomor, kategori, referensi, SLA, penanggung jawab, rating) + progres + riwayat aktivitas. Dipakai di app dan panel.
import { computed } from 'vue'
import { Check, Star } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import { dateTime, relative } from '@/lib/format'
import { CATEGORY, EVENT_LABELS, PRIORITY, STATUS, dueLabel } from '@/lib/tickets'

const props = defineProps({ ticket: { type: Object, required: true }, staff: Boolean })

const steps = computed(() => {
  const t = props.ticket
  return [
    { label: 'Tiket dikirim', at: t.created_at, done: true },
    { label: 'Dibalas tim', at: t.first_response_at, done: !!t.first_response_at },
    { label: 'Selesai', at: t.closed_at, done: t.status === 'closed' },
  ]
})
const rows = computed(() => {
  const t = props.ticket
  return [
    ['Nomor', t.number],
    ['Kategori', CATEGORY[t.category] ?? '—'],
    ['Referensi', t.reference || '—'],
    ['Penanggung jawab', t.assignee?.name ?? 'Belum ditugaskan'],
    ...(t.due_at && t.status !== 'closed' ? [['Target respons', dueLabel(t.due_at)]] : []),
    ['Dibuat', dateTime(t.created_at)],
    ['Diperbarui', relative(t.updated_at)],
  ]
})
const events = computed(() => (props.ticket.events ?? []).filter((e) => EVENT_LABELS[e.type]).slice().reverse())
</script>

<template>
  <div class="grid gap-5">
    <AppPanel title="Rincian">
      <div class="mb-4 flex flex-wrap gap-2">
        <AppBadge :tone="STATUS[ticket.status]?.tone">{{ STATUS[ticket.status]?.label }}</AppBadge>
        <AppBadge :tone="PRIORITY[ticket.priority]?.tone">{{ PRIORITY[ticket.priority]?.label }}</AppBadge>
        <AppBadge v-if="ticket.priority_support" tone="outline" :dot="false">Dukungan prioritas</AppBadge>
        <AppBadge v-if="ticket.overdue" tone="danger">Terlambat</AppBadge>
      </div>
      <dl class="grid gap-3 text-sm">
        <div v-for="[k, v] in rows" :key="k" class="grid gap-0.5">
          <dt class="text-muted">{{ k }}</dt>
          <dd :class="['break-words', k === 'Nomor' ? 'font-mono' : 'font-medium', k === 'Target respons' && ticket.overdue ? '!text-danger' : '']">{{ v }}</dd>
        </div>
        <div v-if="ticket.rating" class="grid gap-0.5">
          <dt class="text-muted">Penilaian pengguna</dt>
          <dd class="font-medium">
            <span class="inline-flex gap-0.5 text-accent-text" :aria-label="`${ticket.rating} dari 5`"><Star v-for="n in 5" :key="n" :class="['size-4', n <= ticket.rating ? 'fill-current' : 'opacity-30']" aria-hidden="true" /></span>
            <span v-if="ticket.rating_comment" class="mt-1 block font-normal text-muted">“{{ ticket.rating_comment }}”</span>
          </dd>
        </div>
      </dl>
    </AppPanel>

    <AppPanel title="Progres">
      <ol class="grid gap-4">
        <li v-for="s in steps" :key="s.label" class="flex items-start gap-3">
          <span :class="['mt-0.5 grid size-6 shrink-0 place-items-center rounded-full border', s.done ? 'border-accent bg-accent text-accent-ink' : 'border-line-strong text-muted']" aria-hidden="true">
            <Check v-if="s.done" class="size-4" />
          </span>
          <div class="grid text-sm">
            <span :class="s.done ? 'font-medium' : 'text-muted'">{{ s.label }}</span>
            <span v-if="s.at" class="text-xs text-muted">{{ dateTime(s.at) }}</span>
            <span v-else class="text-xs text-muted">Menunggu</span>
          </div>
        </li>
      </ol>
    </AppPanel>

    <AppPanel v-if="events.length" title="Riwayat aktivitas">
      <ol class="grid gap-3 text-sm">
        <li v-for="e in events" :key="e.id" class="grid gap-0.5 border-l-2 border-line pl-3">
          <span>{{ EVENT_LABELS[e.type](e) }}</span>
          <span class="text-xs text-muted">{{ e.actor ?? 'Sistem' }} · {{ dateTime(e.created_at) }}</span>
        </li>
      </ol>
    </AppPanel>
  </div>
</template>
