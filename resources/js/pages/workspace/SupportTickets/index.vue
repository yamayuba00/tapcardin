<script setup>
import { ref } from 'vue'
import { AlertCircle, MessageSquare, Plus } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { http } from '@/api/client'
import { usePagedList } from '@/composables/usePagedList'
import { dateTime } from '@/lib/format'

const view = ref('list')
const selectedTicket = ref(null)
const formData = ref({ subject: '', description: '', priority: 'medium' })
const replyText = ref('')
const loading = ref(false)
const error = ref(null)

const COLUMNS = [
  { key: 'subject', label: 'Topik', sortable: true },
  { key: 'status', label: 'Status' },
  { key: 'priority', label: 'Prioritas' },
  { key: 'created_at', label: 'Dibuat', sortable: true },
]

const STATUS_BADGE = {
  open: { tone: 'warn' },
  in_progress: { tone: 'info' },
  closed: { tone: 'pass' },
}

const PRIORITY_BADGE = {
  low: { tone: 'muted' },
  medium: { tone: 'warn' },
  high: { tone: 'error' },
}

const list = usePagedList(() => http.get('/api/tickets'), { status: '' }, { sort: '-created_at', perPage: 10 })

async function createTicket() {
  loading.value = true
  error.value = null
  try {
    await http.post('/api/tickets', {
      subject: formData.value.subject,
      description: formData.value.description,
      priority: formData.value.priority,
    })
    formData.value = { subject: '', description: '', priority: 'medium' }
    view.value = 'list'
    list.refresh()
  } catch (e) {
    error.value = e.message || 'Gagal membuat tiket'
  } finally {
    loading.value = false
  }
}

async function viewTicket(ticket) {
  selectedTicket.value = await http.get(`/api/tickets/${ticket.id}`)
  view.value = 'detail'
}

async function sendReply() {
  if (!replyText.value.trim()) return
  loading.value = true
  try {
    await http.post(`/api/tickets/${selectedTicket.value.id}/messages`, {
      body: replyText.value,
    })
    selectedTicket.value = await http.get(`/api/tickets/${selectedTicket.value.id}`)
    replyText.value = ''
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <PageHeader eyebrow="Layanan" title="Tiket Dukungan">
    <AppButton v-if="view === 'list'" @click="view = 'create'" :icon="Plus">Tiket Baru</AppButton>
    <AppButton v-else @click="view = 'list'" variant="outlined">Kembali</AppButton>
  </PageHeader>

  <!-- Create Ticket Form -->
  <div v-if="view === 'create'" class="max-w-2xl mx-auto">
    <div class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 p-6">
      <h2 class="text-lg font-semibold mb-4">Buat Tiket Baru</h2>
      <form @submit.prevent="createTicket" class="space-y-4">
        <div>
          <label class="block text-sm font-medium mb-1">Topik</label>
          <input v-model="formData.subject" type="text" class="w-full px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800" placeholder="Apa yang bisa kami bantu?" />
        </div>
        <div>
          <label class="block text-sm font-medium mb-1">Deskripsi</label>
          <textarea v-model="formData.description" class="w-full px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800 h-32" placeholder="Jelaskan masalah Anda..."></textarea>
        </div>
        <div>
          <label class="block text-sm font-medium mb-1">Prioritas</label>
          <select v-model="formData.priority" class="w-full px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800">
            <option value="low">Rendah</option>
            <option value="medium">Sedang</option>
            <option value="high">Tinggi</option>
          </select>
        </div>
        <div v-if="error" class="p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400 flex items-center gap-2">
          <AlertCircle class="size-4" /> {{ error }}
        </div>
        <div class="flex gap-3 pt-4">
          <AppButton type="submit" :loading="loading">Kirim Tiket</AppButton>
          <AppButton @click="view = 'list'" variant="outlined">Batal</AppButton>
        </div>
      </form>
    </div>
  </div>

  <!-- Ticket Detail -->
  <div v-else-if="view === 'detail' && selectedTicket" class="max-w-4xl mx-auto">
    <div class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 p-6 mb-6">
      <div class="flex items-start justify-between mb-6">
        <div>
          <h2 class="text-xl font-semibold mb-2">{{ selectedTicket.subject }}</h2>
          <div class="flex gap-3 items-center">
            <AppBadge :tone="STATUS_BADGE[selectedTicket.status]?.tone">{{ selectedTicket.status }}</AppBadge>
            <AppBadge :tone="PRIORITY_BADGE[selectedTicket.priority]?.tone">{{ selectedTicket.priority }}</AppBadge>
            <span class="text-sm text-muted">{{ dateTime(selectedTicket.created_at) }}</span>
          </div>
        </div>
      </div>
      <p class="text-gray-700 dark:text-gray-300 mb-6">{{ selectedTicket.description }}</p>

      <!-- Messages Thread -->
      <div class="space-y-4 mb-6 max-h-96 overflow-y-auto">
        <div v-for="message in selectedTicket.messages" :key="message.id" class="flex gap-3">
          <div class="flex-shrink-0 w-8 h-8 rounded-full bg-blue-100 dark:bg-blue-900/30 flex items-center justify-center text-xs font-semibold text-blue-700 dark:text-blue-400">
            {{ message.user.name.charAt(0) }}
          </div>
          <div class="flex-1 bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
            <div class="flex items-center justify-between mb-1">
              <span class="font-medium text-sm">{{ message.user.name }}</span>
              <span class="text-xs text-muted">{{ dateTime(message.created_at) }}</span>
            </div>
            <p class="text-sm text-gray-700 dark:text-gray-300">{{ message.body }}</p>
          </div>
        </div>
      </div>

      <!-- Reply Form -->
      <div class="pt-4 border-t border-gray-200 dark:border-slate-700">
        <form @submit.prevent="sendReply" class="flex gap-2">
          <textarea v-model="replyText" class="flex-1 px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800 text-sm h-20" placeholder="Ketik balasan Anda..." />
          <div class="flex flex-col gap-2">
            <button type="submit" :disabled="loading || !replyText.trim()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg disabled:opacity-50 h-10"><MessageSquare class="size-4" /></button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Ticket List -->
  <div v-else>
    <DataTable
      :columns="COLUMNS"
      :rows="list.rows.value"
      :meta="list.meta.value"
      :sort="list.sort.value"
      :loading="list.loading.value"
      empty-text="Belum ada tiket. Hubungi kami dengan membuat tiket baru."
      @sort="list.toggleSort"
      @page="list.goto"
      @per-page="list.setPerPage"
      @row-click="viewTicket"
    >
      <template #cell-status="{ row }"><AppBadge :tone="STATUS_BADGE[row.status]?.tone">{{ row.status }}</AppBadge></template>
      <template #cell-priority="{ row }"><AppBadge :tone="PRIORITY_BADGE[row.priority]?.tone">{{ row.priority }}</AppBadge></template>
      <template #cell-created_at="{ row }"><span class="whitespace-nowrap">{{ dateTime(row.created_at) }}</span></template>
    </DataTable>
  </div>
</template>
