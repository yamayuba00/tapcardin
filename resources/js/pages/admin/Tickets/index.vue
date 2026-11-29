<script setup>
import { ref, computed, watch } from 'vue'
import { AlertCircle, MessageSquare, ChevronRight } from 'lucide-vue-next'
import AppBadge from '@/components/ui/AppBadge/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import DataTable from '@/components/ui/DataTable/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { http } from '@/api/client'
import { usePagedList } from '@/composables/usePagedList'
import { dateTime } from '@/lib/format'

const view = ref('list')
const selectedTicket = ref(null)
const statusFilter = ref('')
const assigneeFilter = ref('')
const replyText = ref('')
const updateData = ref({ status: null, priority: null, assignee_user_id: null })
const loading = ref(false)
const error = ref(null)
const dashboard = ref(null)

const COLUMNS = [
  { key: 'subject', label: 'Topik', sortable: true },
  { key: 'user', label: 'User' },
  { key: 'status', label: 'Status' },
  { key: 'priority', label: 'Prioritas', sortable: true },
  { key: 'assignee', label: 'Assigned' },
  { key: 'messages_count', label: 'Pesan', sortable: true },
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

const listParams = computed(() => ({
  status: statusFilter.value,
  assignee: assigneeFilter.value,
}))

const list = usePagedList(
  () => http.get('/api/admin/tickets', Object.fromEntries(Object.entries(listParams.value).filter(([, v]) => v))),
  listParams.value,
  { sort: '-created_at', perPage: 20 }
)

watch(listParams.value, () => list.refresh(), { deep: true })

async function loadDashboard() {
  try {
    const res = await http.get('/api/admin/tickets/dashboard')
    dashboard.value = res.data
  } catch (e) {
    console.error(e)
  }
}

async function viewTicket(ticket) {
  selectedTicket.value = await http.get(`/api/tickets/${ticket.id}`)
  updateData.value = {
    status: selectedTicket.value.status,
    priority: selectedTicket.value.priority,
    assignee_user_id: selectedTicket.value.assignee?.id || null,
  }
  view.value = 'detail'
}

async function updateTicket() {
  loading.value = true
  try {
    const updates = {}
    if (updateData.value.status !== selectedTicket.value.status) updates.status = updateData.value.status
    if (updateData.value.priority !== selectedTicket.value.priority) updates.priority = updateData.value.priority
    if (updateData.value.assignee_user_id !== (selectedTicket.value.assignee?.id || null)) updates.assignee_user_id = updateData.value.assignee_user_id

    if (Object.keys(updates).length > 0) {
      selectedTicket.value = (await http.patch(`/api/tickets/${selectedTicket.value.id}`, updates)).data
    }
    list.refresh()
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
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

onMounted(() => {
  loadDashboard()
  list.refresh()
})

import { onMounted } from 'vue'
</script>

<template>
  <PageHeader eyebrow="Admin" title="Tiket Dukungan">
    <AppButton v-if="view === 'detail'" @click="view = 'list'" variant="outlined">Kembali</AppButton>
  </PageHeader>

  <!-- Dashboard KPIs -->
  <div v-if="dashboard && view === 'list'" class="grid grid-cols-3 gap-4 mb-6">
    <div class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 p-4">
      <div class="text-sm font-medium text-muted mb-1">Tiket Terbuka</div>
      <div class="text-3xl font-bold">{{ dashboard.open_count }}</div>
    </div>
    <div class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 p-4">
      <div class="text-sm font-medium text-muted mb-1">Assigned ke Saya</div>
      <div class="text-3xl font-bold">{{ dashboard.assigned_to_me }}</div>
    </div>
    <div class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 p-4">
      <div class="text-sm font-medium text-muted mb-1">Ditutup Minggu Ini</div>
      <div class="text-3xl font-bold">{{ dashboard.closed_this_week }}</div>
    </div>
  </div>

  <!-- Ticket Detail Modal -->
  <div v-if="view === 'detail' && selectedTicket" class="max-w-6xl mx-auto">
    <div class="grid grid-cols-3 gap-6">
      <!-- Main Content -->
      <div class="col-span-2">
        <div class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 p-6 mb-6">
          <h2 class="text-xl font-semibold mb-4">{{ selectedTicket.subject }}</h2>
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
              <button type="submit" :disabled="loading || !replyText.trim()" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg disabled:opacity-50"><MessageSquare class="size-4" /></button>
            </form>
          </div>
        </div>
      </div>

      <!-- Sidebar - Update Status/Priority/Assignee -->
      <div class="col-span-1">
        <div class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 p-6 sticky top-4">
          <h3 class="font-semibold mb-4">Update Tiket</h3>

          <div class="space-y-4">
            <div>
              <label class="block text-sm font-medium mb-1">Status</label>
              <select v-model="updateData.status" class="w-full px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800">
                <option value="open">Terbuka</option>
                <option value="in_progress">Dalam Proses</option>
                <option value="closed">Ditutup</option>
              </select>
            </div>

            <div>
              <label class="block text-sm font-medium mb-1">Prioritas</label>
              <select v-model="updateData.priority" class="w-full px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800">
                <option value="low">Rendah</option>
                <option value="medium">Sedang</option>
                <option value="high">Tinggi</option>
              </select>
            </div>

            <div>
              <label class="block text-sm font-medium mb-1">Assign ke</label>
              <select v-model.number="updateData.assignee_user_id" class="w-full px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800">
                <option :value="null">Tidak assigned</option>
                <option value="1">Saya</option>
              </select>
            </div>

            <button @click="updateTicket" :disabled="loading" class="w-full px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg disabled:opacity-50">
              Simpan Perubahan
            </button>
          </div>

          <div v-if="error" class="mt-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400">
            {{ error }}
          </div>

          <!-- User Info -->
          <div class="mt-6 pt-6 border-t border-gray-200 dark:border-slate-700">
            <div class="text-sm font-medium mb-2">User</div>
            <div class="text-sm text-gray-700 dark:text-gray-300">
              <div>{{ selectedTicket.user.name }}</div>
              <div class="text-muted">{{ selectedTicket.user.email }}</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Ticket List -->
  <div v-else class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 p-6">
    <div class="flex gap-4 mb-6">
      <div>
        <label class="block text-sm font-medium mb-1">Status</label>
        <select v-model="statusFilter" class="px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800">
          <option value="">Semua Status</option>
          <option value="open">Terbuka</option>
          <option value="in_progress">Dalam Proses</option>
          <option value="closed">Ditutup</option>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium mb-1">Assigned</label>
        <select v-model="assigneeFilter" class="px-3 py-2 border border-gray-300 dark:border-slate-600 rounded-lg dark:bg-slate-800">
          <option value="">Semua</option>
          <option value="me">Saya</option>
        </select>
      </div>
    </div>

    <DataTable
      :columns="COLUMNS"
      :rows="list.rows.value"
      :meta="list.meta.value"
      :sort="list.sort.value"
      :loading="list.loading.value"
      empty-text="Tidak ada tiket."
      @sort="list.toggleSort"
      @page="list.goto"
      @per-page="list.setPerPage"
      @row-click="viewTicket"
    >
      <template #cell-user="{ row }"><div class="text-sm"><div class="font-medium">{{ row.user.name }}</div><div class="text-muted text-xs">{{ row.user.email }}</div></div></template>
      <template #cell-status="{ row }"><AppBadge :tone="STATUS_BADGE[row.status]?.tone">{{ row.status }}</AppBadge></template>
      <template #cell-priority="{ row }"><AppBadge :tone="PRIORITY_BADGE[row.priority]?.tone">{{ row.priority }}</AppBadge></template>
      <template #cell-assignee="{ row }"><span class="text-sm">{{ row.assignee?.name || '-' }}</span></template>
      <template #cell-created_at="{ row }"><span class="whitespace-nowrap text-sm">{{ dateTime(row.created_at) }}</span></template>
    </DataTable>
  </div>
</template>
