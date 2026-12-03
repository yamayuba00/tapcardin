<script setup>
// Percakapan satu tiket untuk staf: balas / catatan internal, balasan cepat, lampiran, penugasan, status & prioritas, konteks akun.
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { Send, UserCheck } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppSkeleton from '@/components/ui/AppSkeleton/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import AttachmentInput from '@/components/tickets/AttachmentInput/index.vue'
import TicketInfo from '@/components/tickets/TicketInfo/index.vue'
import TicketThread from '@/components/tickets/TicketThread/index.vue'
import { adminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { date, rupiah } from '@/lib/format'
import { PRIORITY_OPTIONS, STATUS, toForm } from '@/lib/tickets'

const route = useRoute()
const toast = useToastStore()
const auth = useAuthStore()
const ticket = ref(null)
const failed = ref(false)
const body = ref('')
const files = ref([])
const mode = ref('reply') // reply | note
const busy = ref(false)
const bottom = ref(null)
const staff = ref([])
const macros = ref([])
const macro = ref('')
const ctx = computed(() => ticket.value?.context)
const fileUrl = (id) => adminApi.ticketAttachmentUrl(ticket.value.id, id)

const STATUS_OPTIONS = [
  { value: 'open', label: 'Menunggu' },
  { value: 'in_progress', label: 'Diproses' },
  { value: 'closed', label: 'Selesai' },
]
const MODES = [{ value: 'reply', label: 'Balas pengguna' }, { value: 'note', label: 'Catatan internal' }]
const assigneeOptions = computed(() => [{ value: '', label: 'Belum ditugaskan' }, ...staff.value.map((s) => ({ value: s.id, label: s.me ? `${s.name} (saya)` : s.name }))])
const macroOptions = computed(() => macros.value.map((m) => ({ value: String(m.id), label: m.title })))
const me = computed(() => staff.value.find((s) => s.me))

onMounted(async () => {
  try {
    ticket.value = (await adminApi.ticket(route.params.id)).data
  } catch (e) {
    failed.value = true
    toast.error(e.message || 'Tiket tidak ditemukan.')
    return
  }
  staff.value = (await adminApi.ticketStaff().catch(() => ({ data: [] }))).data
  macros.value = (await adminApi.ticketMacros().catch(() => ({ data: [] }))).data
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
    id: `tmp-${Date.now()}`, body: text, is_staff: true, internal: mode.value === 'note', author: auth.me?.name ?? 'Staf',
    attachments: sentFiles.map((f, i) => ({ id: `tmp-${i}`, name: f.name, mime: f.type || 'application/octet-stream', size: f.size })), created_at: new Date().toISOString(),
  }
  ticket.value = { ...before, messages: [...(before.messages ?? []), temp] }
  body.value = ''
  files.value = []
  await nextTick()
  bottom.value?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  busy.value = true
  try {
    ticket.value = (await adminApi.replyTicket(before.id, toForm({ body: text, internal: mode.value === 'note', attachments: sentFiles }))).data
    toast.ok(temp.internal ? 'Catatan internal tersimpan.' : 'Balasan terkirim ke pengguna.')
  } catch (e) {
    ticket.value = before
    body.value = text
    files.value = sentFiles
    toast.error(e.fields ? Object.values(e.fields).flat()[0] ?? e.message : e.message || 'Balasan gagal dikirim.')
  } finally {
    busy.value = false
  }
}
const patch = (field, value) => value !== (field === 'assignee' ? ticket.value.assignee?.id ?? '' : ticket.value[field]) && run(() => adminApi.updateTicket(ticket.value.id, { [field]: value || null }), 'Tiket diperbarui.')

function useMacro(id) {
  const m = macros.value.find((x) => String(x.id) === String(id))
  if (!m) return
  const first = (ticket.value.user?.name || '').split(' ')[0]
  body.value = (body.value ? `${body.value}\n\n` : '') + m.body.replaceAll('{nama}', first)
  nextTick(() => (macro.value = ''))
}
</script>

<template>
  <PageHeader :title="ticket?.subject ?? 'Tiket'" :eyebrow="ticket ? `Tiket ${ticket.number}` : 'Tiket dukungan'" back="/tickets" back-label="Semua tiket" />

  <div v-if="failed" class="rounded-md border border-line bg-surface p-6 text-muted">Tiket tidak ditemukan.</div>
  <div v-else-if="!ticket" class="grid gap-3"><AppSkeleton class="!h-20" /><AppSkeleton class="!h-32" /></div>

  <div v-else class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
    <div class="grid gap-5">
      <AppPanel title="Percakapan">
        <TicketThread :ticket="ticket" viewer="staff" :attachment-url="fileUrl" />
        <div ref="bottom"></div>
      </AppPanel>

      <form class="grid gap-3" @submit.prevent="send">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <AppSegmented v-model="mode" :options="MODES" label="Jenis pesan" />
          <div v-if="mode === 'reply' && macroOptions.length" class="w-full sm:w-64">
            <AppSelect v-model="macro" :options="macroOptions" placeholder="Balasan cepat…" @update:model-value="useMacro" />
          </div>
        </div>
        <AppTextarea v-model="body" rows="5" maxlength="5000" :placeholder="mode === 'note' ? 'Catatan untuk sesama staf — tidak terlihat pengguna.' : 'Tulis balasan. Pengguna menerimanya di app dan lewat email. Gunakan {nama} untuk nama depan.'" @keydown.ctrl.enter="send" />
        <AttachmentInput v-model="files" />
        <div class="flex justify-end">
          <AppButton type="submit" :loading="busy" :disabled="!body.trim()"><Send class="size-5" aria-hidden="true" /> {{ mode === 'note' ? 'Simpan catatan' : 'Kirim balasan' }}</AppButton>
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
          <div class="grid gap-2">
            <span class="text-sm font-medium text-muted">Penanggung jawab</span>
            <AppSelect :model-value="ticket.assignee?.id ?? ''" :options="assigneeOptions" @update:model-value="patch('assignee', $event)" />
            <AppButton v-if="me && ticket.assignee?.id !== me.id" variant="secondary" :loading="busy" @click="patch('assignee', me.id)"><UserCheck class="size-5" aria-hidden="true" /> Ambil tiket ini</AppButton>
          </div>
        </div>
      </AppPanel>

      <AppPanel v-if="ctx" title="Pengguna">
        <dl class="grid gap-3 text-sm">
          <div class="grid gap-0.5"><dt class="text-muted">Nama</dt><dd class="font-medium"><RouterLink :to="`/users/${ctx.user.id}`">{{ ctx.user.name }}</RouterLink></dd></div>
          <div class="grid gap-0.5"><dt class="text-muted">Email</dt><dd class="break-all font-medium">{{ ctx.user.email }}</dd></div>
          <div class="grid gap-0.5"><dt class="text-muted">Paket</dt><dd class="font-medium">{{ ctx.plan ?? '—' }}</dd></div>
          <div class="grid gap-0.5"><dt class="text-muted">Bergabung · Kartu</dt><dd class="font-medium">{{ date(ctx.user.joined_at) }} · {{ ctx.cards }} kartu</dd></div>
        </dl>
        <div v-if="ctx.orders.length" class="mt-4 grid gap-2 border-t border-line pt-4 text-sm">
          <span class="text-muted">Pesanan terakhir</span>
          <p v-for="o in ctx.orders" :key="o.number" class="flex justify-between gap-2"><span class="font-mono">{{ o.number }}<span class="block font-sans text-xs text-muted">{{ o.status }}</span></span><span class="font-mono">{{ rupiah(o.total) }}</span></p>
        </div>
        <div v-if="ctx.other_tickets.length" class="mt-4 grid gap-2 border-t border-line pt-4 text-sm">
          <span class="text-muted">Tiket lain dari pengguna ini</span>
          <RouterLink v-for="o in ctx.other_tickets" :key="o.id" :to="`/tickets/${o.id}`" class="flex justify-between gap-2"><span class="truncate">{{ o.subject }}</span><span class="shrink-0 text-xs text-muted">{{ STATUS[o.status]?.label }}</span></RouterLink>
        </div>
      </AppPanel>

      <TicketInfo :ticket="ticket" staff />
    </div>
  </div>
</template>
