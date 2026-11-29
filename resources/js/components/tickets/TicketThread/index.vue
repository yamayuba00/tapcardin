<script setup>
// Percakapan tiket: keluhan awal + balasan + lampiran. `viewer` menentukan sisi "milik saya" (kanan, warna aksen).
// Catatan internal (hanya dikirim server ke staf) tampil putus-putus.
import { computed } from 'vue'
import { Lock } from 'lucide-vue-next'
import AttachmentList from '@/components/tickets/AttachmentList/index.vue'
import { dateTime, initials } from '@/lib/format'

const props = defineProps({
  ticket: { type: Object, required: true },
  viewer: { type: String, default: 'user' }, // user | staff
  attachmentUrl: { type: Function, required: true }, // (fileId) => url unduhan
})

const items = computed(() => [
  { id: 'first', body: props.ticket.description, is_staff: false, internal: false, author: props.ticket.user?.name || 'Pengguna', created_at: props.ticket.created_at, attachments: props.ticket.attachments ?? [] },
  ...(props.ticket.messages ?? []),
].map((m) => ({ ...m, mine: props.viewer === 'staff' ? m.is_staff : !m.is_staff })))
</script>

<template>
  <ol class="grid gap-4" aria-label="Percakapan">
    <li v-for="m in items" :key="m.id" :class="['flex items-end gap-3', m.mine ? 'flex-row-reverse' : '']">
      <span
        :class="['grid size-9 shrink-0 place-items-center rounded-full font-mono text-xs font-medium', m.is_staff ? 'bg-accent text-accent-ink' : 'bg-surface-2 text-fg']"
        aria-hidden="true"
      >{{ m.is_staff ? 'TC' : initials(m.author) }}</span>
      <div :class="['grid min-w-0 max-w-[min(100%,40rem)] gap-1.5', m.mine ? 'justify-items-end' : '']">
        <div class="flex flex-wrap items-baseline gap-x-2 text-xs text-muted">
          <span class="font-medium text-fg">{{ m.is_staff && viewer !== 'staff' ? 'Tim TapCard' : m.author }}</span>
          <span v-if="m.internal" class="inline-flex items-center gap-1 text-warn"><Lock class="size-3" aria-hidden="true" /> Catatan internal</span>
          <time :datetime="m.created_at">{{ dateTime(m.created_at) }}</time>
        </div>
        <p :class="[
          'whitespace-pre-wrap break-words rounded-lg px-4 py-3 text-[15px] leading-relaxed',
          m.internal ? 'border border-dashed border-warn bg-surface text-fg' : m.mine ? 'rounded-br-sm bg-accent text-accent-ink' : 'rounded-bl-sm bg-surface-2 text-fg',
        ]">{{ m.body }}</p>
        <AttachmentList :files="m.attachments ?? []" :url="attachmentUrl" />
      </div>
    </li>
  </ol>
</template>
