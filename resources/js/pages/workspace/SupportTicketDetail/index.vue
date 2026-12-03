<script setup>
// Percakapan satu tiket: balas (dengan lampiran), tutup bila sudah beres, buka kembali, dan beri nilai layanan.
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { CircleCheck, RotateCcw, Send, Star } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import AttachmentInput from '@/components/tickets/AttachmentInput/index.vue'
import TicketInfo from '@/components/tickets/TicketInfo/index.vue'
import TicketThread from '@/components/tickets/TicketThread/index.vue'
import { ticketsApi } from '@/api/workspace'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { toForm } from '@/lib/tickets'

const route = useRoute()
const toast = useToastStore()
const auth = useAuthStore()
const ticket = ref(null)
const failed = ref(false)
const body = ref('')
const files = ref([])
const busy = ref(false)
const bottom = ref(null)
const closed = computed(() => ticket.value?.status === 'closed')
const fileUrl = (id) => ticketsApi.attachmentUrl(ticket.value.id, id)

const stars = ref(0)
const comment = ref('')
const canRate = computed(() => closed.value && !ticket.value?.rating)

onMounted(async () => {
  try {
    ticket.value = (await ticketsApi.get(route.params.id)).data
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
    toast.error(e.fields ? Object.values(e.fields).flat()[0] ?? e.message : e.message || 'Gagal memproses.')
  } finally {
    busy.value = false
  }
}

// Optimis: balasan langsung muncul di percakapan, lalu diganti data server; gagal → dikembalikan ke kotak balasan.
async function send() {
  const text = body.value.trim()
  if (!text || busy.value) return
  const sentFiles = files.value
  const before = ticket.value
  const temp = {
    id: `tmp-${Date.now()}`, body: text, is_staff: false, internal: false, author: auth.me?.name ?? 'Anda',
    attachments: sentFiles.map((f, i) => ({ id: `tmp-${i}`, name: f.name, mime: f.type || 'application/octet-stream', size: f.size })), created_at: new Date().toISOString(),
  }
  ticket.value = { ...before, messages: [...(before.messages ?? []), temp] }
  body.value = ''
  files.value = []
  await nextTick()
  bottom.value?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  busy.value = true
  try {
    ticket.value = (await ticketsApi.reply(before.id, toForm({ body: text, attachments: sentFiles }))).data
    
  } catch (e) {
    ticket.value = before
    body.value = text
    files.value = sentFiles
    toast.error(e.fields ? Object.values(e.fields).flat()[0] ?? e.message : e.message || 'Balasan gagal dikirim.')
  } finally {
    busy.value = false
  }
}
const setStatus = (s, msg) => run(() => ticketsApi.setStatus(ticket.value.id, s), msg)
const rate = () => stars.value && run(() => ticketsApi.rate(ticket.value.id, stars.value, comment.value.trim() || null), 'Terima kasih atas penilaian Anda!')
</script>

<template>
  <PageHeader :title="ticket?.subject ?? 'Tiket'" :eyebrow="ticket ? `Tiket ${ticket.number}` : 'Tiket bantuan'" back="/tickets" back-label="Semua tiket">
    <AppButton v-if="ticket && !closed" variant="secondary" :loading="busy" @click="setStatus('closed', 'Tiket ditutup. Terima kasih!')">
      <CircleCheck class="size-5" aria-hidden="true" /> Tandai selesai
    </AppButton>
  </PageHeader>

  <div v-if="failed" class="rounded-md border border-line bg-surface p-6 text-muted">Tiket tidak ditemukan atau bukan milik Anda.</div>
  <div v-else-if="!ticket" class="grid gap-3"><AppSkeleton class="!h-20" /><AppSkeleton class="!h-20" /><AppSkeleton class="!h-32" /></div>

  <div v-else class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
    <div class="grid gap-5">
      <AppPanel title="Percakapan">
        <TicketThread :ticket="ticket" viewer="user" :attachment-url="fileUrl" />
        <div ref="bottom"></div>
      </AppPanel>

      <AppPanel v-if="canRate" title="Bagaimana layanan kami?">
        <div class="grid gap-3">
          <div class="flex gap-1" role="radiogroup" aria-label="Penilaian">
            <button v-for="n in 5" :key="n" type="button" role="radio" :aria-checked="stars === n" :aria-label="`${n} bintang`" class="cursor-pointer rounded-md p-1 text-accent-text hover:bg-surface-2" @click="stars = n">
              <Star :class="['size-7', n <= stars ? 'fill-current' : 'opacity-40']" aria-hidden="true" />
            </button>
          </div>
          <AppTextarea v-model="comment" rows="2" maxlength="500" placeholder="Komentar (opsional)" />
          <div><AppButton :loading="busy" :disabled="!stars" @click="rate">Kirim penilaian</AppButton></div>
        </div>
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
        <AttachmentInput v-model="files" />
        <div class="flex flex-wrap items-center justify-between gap-3">
          <span class="text-sm text-muted">Ctrl + Enter untuk kirim. Balasan tim juga dikirim ke email Anda.</span>
          <AppButton type="submit" :loading="busy" :disabled="!body.trim()"><Send class="size-5" aria-hidden="true" /> Kirim balasan</AppButton>
        </div>
      </form>
    </div>

    <TicketInfo :ticket="ticket" class="lg:sticky lg:top-4" />
  </div>
</template>
