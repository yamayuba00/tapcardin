<script setup>
// Rincian tiket (nomor, kategori, referensi, waktu) + linimasa progres. Dipakai di app dan panel.
import { computed } from 'vue'
import { Check } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import { dateTime, relative } from '@/lib/format'
import { CATEGORY, PRIORITY, STATUS } from '@/lib/tickets'

const props = defineProps({ ticket: { type: Object, required: true }, staff: Boolean })

const steps = computed(() => {
  const t = props.ticket
  return [
    { label: 'Tiket dikirim', at: t.created_at, done: true },
    { label: 'Dibalas tim', at: t.first_reply_at, done: !!t.first_reply_at },
    { label: 'Selesai', at: t.status === 'closed' ? t.updated_at : null, done: t.status === 'closed' },
  ]
})
const rows = computed(() => [
  ['Nomor', props.ticket.number],
  ['Kategori', CATEGORY[props.ticket.category] ?? '—'],
  ['Referensi', props.ticket.reference || '—'],
  ...(props.staff ? [['Pengguna', `${props.ticket.user.name} (${props.ticket.user.email})`]] : []),
  ['Dibuat', dateTime(props.ticket.created_at)],
  ['Diperbarui', relative(props.ticket.updated_at)],
  ['Jumlah balasan', String(props.ticket.messages?.length ?? 0)],
])
</script>

<template>
  <div class="grid gap-5">
    <AppPanel title="Rincian">
      <div class="mb-4 flex flex-wrap gap-2">
        <AppBadge :tone="STATUS[ticket.status]?.tone">{{ STATUS[ticket.status]?.label }}</AppBadge>
        <AppBadge :tone="PRIORITY[ticket.priority]?.tone">{{ PRIORITY[ticket.priority]?.label }}</AppBadge>
      </div>
      <dl class="grid gap-3 text-sm">
        <div v-for="[k, v] in rows" :key="k" class="grid gap-0.5">
          <dt class="text-muted">{{ k }}</dt>
          <dd :class="['break-words', k === 'Nomor' ? 'font-mono' : 'font-medium']">{{ v }}</dd>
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
  </div>
</template>
