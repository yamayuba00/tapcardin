<script setup>
// Percakapan satu tiket untuk staf: balas pengguna, ubah status & prioritas.
import { nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { Send } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import TicketInfo from '@/components/tickets/TicketInfo/index.vue'
import TicketThread from '@/components/tickets/TicketThread/index.vue'
import { adminApi } from '@/api/admin'
import { useToastStore } from '@/stores/toast'
import { dateTime } from '@/lib/format'
import { PRIORITY_OPTIONS, STATUS } from '@/lib/tickets'

const route = useRoute()
const toast = useToastStore()
const ticket = ref(null)
const failed = ref(false)
const body = ref('')
const busy = ref(false)
const bottom = ref(null)
const STATUS_OPTIONS = [
  { value: 'open', label: 'Menunggu' },
  { value: 'in_progress', label: 'Diproses' },
  { value: 'closed', label: 'Selesai' },
]

onMounted(async () => {
  try {
    ticket.value = (await adminApi.ticket(route.params.id)).data
  } catch (e) {
    failed.value = true
    toast.error(e.message || 'Tiket tidak ditemukan.')
  }
})

async function run(fn, okMsg) {
  busy.value = true
  try {
    ticket.value = (await fn()).data
    if (okMsg) toast.ok(okMsg)
    await nextTick()
    bottom.value?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  } catch (e) {
    toast.error(e.message || 'Gagal memproses.')
  } finally {
    busy.value = false
  }
}
const send = () => body.value.trim() && run(async () => { const r = await adminApi.replyTicket(ticket.value.id, body.value); body.value = ''; return r }, 'Balasan terkirim ke pengguna.')
const patch = (field, value) => value !== ticket.value[field] && run(() => adminApi.updateTicket(ticket.value.id, { [field]: value }), 'Tiket diperbarui.')
</script>

<template>
  <PageHeader :title="ticket?.subject ?? 'Tiket'" :eyebrow="ticket ? `Tiket ${ticket.number}` : 'Tiket dukungan'" back="/tickets" back-label="Semua tiket">
    <template v-if="ticket" #meta>
      <p class="pt-1 text-sm text-muted">{{ ticket.user.name }} · {{ ticket.user.email }} · dibuat {{ dateTime(ticket.created_at) }}</p>
    </template>
    <AppBadge v-if="ticket" :tone="STATUS[ticket.status]?.tone">{{ STATUS[ticket.status]?.label }}</AppBadge>
  </PageHeader>

  <div v-if="failed" class="rounded-md border border-line bg-surface p-6 text-muted">Tiket tidak ditemukan.</div>
  <div v-else-if="!ticket" class="grid gap-3"><AppSkeleton class="!h-20" /><AppSkeleton class="!h-32" /></div>

  <div v-else class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_280px]">
    <div class="grid gap-5">
      <AppPanel>
        <TicketThread :ticket="ticket" viewer="staff" />
        <div ref="bottom"></div>
      </AppPanel>

      <form class="grid gap-3" @submit.prevent="send">
        <label class="text-sm font-medium text-muted" for="staff-reply">Balas pengguna</label>
        <AppTextarea id="staff-reply" v-model="body" rows="5" maxlength="5000" placeholder="Tulis balasan. Pengguna menerimanya di app dan lewat email." @keydown.ctrl.enter="send" />
        <div class="flex justify-end">
          <AppButton type="submit" :loading="busy" :disabled="!body.trim()"><Send class="size-5" aria-hidden="true" /> Kirim balasan</AppButton>
        </div>
      </form>
    </div>

    <div class="grid gap-5 lg:sticky lg:top-4">
      <AppPanel title="Penanganan">
      <div class="grid gap-5">
        <div class="grid gap-2">
          <span class="text-sm font-medium text-muted">Status</span>
          <AppSegmented :model-value="ticket.status" :options="STATUS_OPTIONS" label="Status" @update:model-value="patch('status', $event)" />
        </div>
        <div class="grid gap-2">
          <span class="text-sm font-medium text-muted">Prioritas</span>
          <AppSegmented :model-value="ticket.priority" :options="PRIORITY_OPTIONS" label="Prioritas" @update:model-value="patch('priority', $event)" />
        </div>
      </div>
      </AppPanel>
      <TicketInfo :ticket="ticket" staff />
    </div>
  </div>
</template>
