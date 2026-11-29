<script setup>
// Percakapan tiket: keluhan awal + balasan. `viewer` menentukan sisi mana yang "milik saya" (kanan, warna aksen).
import { computed } from 'vue'
import { dateTime, initials } from '@/lib/format'

const props = defineProps({
  ticket: { type: Object, required: true },
  viewer: { type: String, default: 'user' }, // user | staff
})

const items = computed(() => [
  { id: 'first', body: props.ticket.description, is_staff: false, author: props.ticket.user?.name || 'Pengguna', created_at: props.ticket.created_at },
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
      <div :class="['grid min-w-0 max-w-[min(100%,36rem)] gap-1', m.mine ? 'justify-items-end' : '']">
        <div class="flex flex-wrap items-baseline gap-x-2 text-xs text-muted">
          <span class="font-medium text-fg">{{ m.is_staff ? 'Tim TapCard' : m.author }}</span>
          <span v-if="m.is_staff && viewer === 'staff'">· {{ m.author }}</span>
          <time :datetime="m.created_at">{{ dateTime(m.created_at) }}</time>
        </div>
        <p :class="['whitespace-pre-wrap break-words rounded-lg px-4 py-3 text-[15px] leading-relaxed', m.mine ? 'rounded-br-sm bg-accent text-accent-ink' : 'rounded-bl-sm bg-surface-2 text-fg']">{{ m.body }}</p>
      </div>
    </li>
  </ol>
</template>
