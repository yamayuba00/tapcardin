<script setup>
// Percakapan satu tiket: balas, tutup bila sudah beres, atau buka kembali.
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { CircleCheck, RotateCcw, Send } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import TicketThread from '@/components/tickets/TicketThread/index.vue'
import { ticketsApi } from '@/api/workspace'
import { useToastStore } from '@/stores/toast'
import { dateTime } from '@/lib/format'
import { PRIORITY, STATUS } from '@/lib/tickets'

const route = useRoute()
const toast = useToastStore()
const ticket = ref(null)
const failed = ref(false)
const body = ref('')
const busy = ref(false)
const bottom = ref(null)
const closed = computed(() => ticket.value?.status === 'closed')

async function load() {
  try {
    ticket.value = (await ticketsApi.get(route.params.id)).data
  } catch (e) {
    failed.value = true
    toast.error(e.message || 'Tiket tidak ditemukan.')
  }
}
onMounted(load)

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
const send = () => body.value.trim() && run(async () => { const r = await ticketsApi.reply(ticket.value.id, body.value); body.value = ''; return r })
const setStatus = (s, msg) => run(() => ticketsApi.setStatus(ticket.value.id, s), msg)
</script>

<template>
  <PageHeader :title="ticket?.subject ?? 'Tiket'" eyebrow="Tiket bantuan" back="/tickets" back-label="Semua tiket">
    <template v-if="ticket" #meta>
      <div class="flex flex-wrap items-center gap-2 pt-1 text-sm text-muted">
        <AppBadge :tone="STATUS[ticket.status]?.tone">{{ STATUS[ticket.status]?.label }}</AppBadge>
        <AppBadge tone="outline">Prioritas {{ PRIORITY[ticket.priority]?.label.toLowerCase() }}</AppBadge>
        <span>Dibuat {{ dateTime(ticket.created_at) }}</span>
      </div>
    </template>
    <AppButton v-if="ticket && !closed" variant="secondary" :loading="busy" @click="setStatus('closed', 'Tiket ditutup. Terima kasih!')">
      <CircleCheck class="size-5" aria-hidden="true" /> Tandai selesai
    </AppButton>
  </PageHeader>

  <div v-if="failed" class="rounded-md border border-line bg-surface p-6 text-muted">Tiket tidak ditemukan atau bukan milik Anda.</div>
  <div v-else-if="!ticket" class="grid gap-3"><AppSkeleton class="!h-20" /><AppSkeleton class="!h-20" /><AppSkeleton class="!h-32" /></div>

  <div v-else class="grid gap-5">
    <AppPanel>
      <TicketThread :ticket="ticket" viewer="user" />
      <div ref="bottom"></div>
    </AppPanel>

    <AppPanel v-if="closed">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-muted">Tiket ini sudah selesai. Masih ada kendala? Buka kembali dan lanjutkan percakapan.</p>
        <AppButton variant="secondary" :loading="busy" @click="setStatus('open', 'Tiket dibuka kembali.')"><RotateCcw class="size-5" aria-hidden="true" /> Buka kembali</AppButton>
      </div>
    </AppPanel>

    <form v-else class="grid gap-3" @submit.prevent="send">
      <label class="text-sm font-medium text-muted" for="ticket-reply">Balas</label>
      <AppTextarea id="ticket-reply" v-model="body" rows="4" maxlength="5000" placeholder="Tulis balasan Anda…" @keydown.ctrl.enter="send" @keydown.meta.enter="send" />
      <div class="flex flex-wrap items-center justify-between gap-3">
        <span class="text-sm text-muted">Tim kami membalas lewat halaman ini dan email.</span>
        <AppButton type="submit" :loading="busy" :disabled="!body.trim()"><Send class="size-5" aria-hidden="true" /> Kirim balasan</AppButton>
      </div>
    </form>
  </div>
</template>
