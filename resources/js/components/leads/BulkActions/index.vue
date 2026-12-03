<script setup>
// Bilah aksi massal untuk daftar koneksi: tag (tambah/hapus), ubah tahap, tugaskan (event `assign`), hapus.
// Server memeriksa izin tiap baris; yang tidak boleh dilewati dan dilaporkan ("N dilewati").
import { computed, ref } from 'vue'
import { Tags, Trash2, UserCheck, Workflow, X } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppModal from '@/components/ui/AppModal/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import { leadsApi } from '@/api/workspace'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'

const props = defineProps({
  ids: { type: Array, required: true },
  label: { type: String, default: 'koneksi' },
  stages: { type: Array, default: () => [] },
  tags: { type: Array, default: () => [] }, // [{ value, count }]
  canAssign: Boolean,
})
const emit = defineEmits(['done', 'clear', 'assign'])
const auth = useAuthStore()
const toast = useToastStore()

const dlg = ref(null) // 'tag_add' | 'tag_remove' | 'stage' | 'delete'
const busy = ref(false)
const typed = ref('')
const removeTags = ref([])
const stageId = ref('')
const reason = ref('')
const canEdit = computed(() => auth.can('leads.edit.*'))
const canDelete = computed(() => auth.can('leads.delete'))
const stage = computed(() => props.stages.find((s) => s.id === stageId.value))
const lostReasons = computed(() => (auth.workspace?.lost_reasons ?? []).map((r) => ({ value: r, label: r })))
const n = computed(() => props.ids.length)
const noun = computed(() => props.label.toLowerCase())

const parsedTags = computed(() => [...new Set(typed.value.split(',').map((t) => t.trim()).filter(Boolean))])
const ready = computed(() => ({
  tag_add: parsedTags.value.length > 0,
  tag_remove: removeTags.value.length > 0,
  stage: !!stage.value && (stage.value.kind !== 'lost' || !!reason.value),
  delete: true,
})[dlg.value])

function open(kind) {
  dlg.value = kind
  typed.value = ''
  removeTags.value = []
  stageId.value = ''
  reason.value = ''
}
async function run() {
  if (busy.value || !ready.value) return
  busy.value = true
  const extra = dlg.value === 'tag_add' ? { tags: parsedTags.value }
    : dlg.value === 'tag_remove' ? { tags: removeTags.value }
      : dlg.value === 'stage' ? { stage_id: stageId.value, lost_reason: stage.value.kind === 'lost' ? reason.value : undefined } : {}
  try {
    const { data } = await leadsApi.bulk(props.ids, dlg.value, extra)
    const verb = { tag_add: 'diberi tag', tag_remove: 'dicabut tagnya', stage: 'dipindah tahap', delete: 'dihapus' }[dlg.value]
    toast.ok(`${data.updated} ${noun.value} ${verb}.${data.skipped ? ` ${data.skipped} dilewati (tanpa izin).` : ''}`)
    dlg.value = null
    emit('done')
  } catch (e) {
    toast.error(e.fields ? Object.values(e.fields).flat()[0] ?? e.message : e.message)
  } finally {
    busy.value = false
  }
}
const TITLE = { tag_add: 'Tambah tag', tag_remove: 'Hapus tag', stage: 'Ubah tahap', delete: 'Hapus massal' }
</script>

<template>
  <div class="flex flex-wrap items-center gap-2 rounded-md border border-line-strong bg-surface-2 p-2" role="toolbar" aria-label="Aksi massal">
    <span class="px-2 text-sm font-medium">{{ n }} dipilih</span>
    <template v-if="canEdit">
      <AppButton variant="secondary" @click="open('tag_add')"><Tags class="size-5" aria-hidden="true" /> Tambah tag</AppButton>
      <AppButton v-if="tags.length" variant="secondary" @click="open('tag_remove')">Hapus tag</AppButton>
      <AppButton variant="secondary" @click="open('stage')"><Workflow class="size-5" aria-hidden="true" /> Ubah tahap</AppButton>
    </template>
    <AppButton v-if="canAssign" variant="secondary" @click="emit('assign')"><UserCheck class="size-5" aria-hidden="true" /> Tugaskan</AppButton>
    <AppButton v-if="canDelete" variant="ghost" class="!text-danger" @click="open('delete')"><Trash2 class="size-5" aria-hidden="true" /> Hapus</AppButton>
    <AppButton variant="ghost" class="ml-auto" @click="emit('clear')"><X class="size-5" aria-hidden="true" /> Batal pilih</AppButton>
  </div>

  <AppModal v-if="dlg" size="sm" :title="TITLE[dlg]" :description="`Berlaku untuk ${n} ${noun} yang dipilih.`" @close="dlg = null">
    <form id="bulk-form" class="grid gap-4" @submit.prevent="run">
      <AppField v-if="dlg === 'tag_add'" label="Tag" hint="Pisahkan dengan koma, mis. vip, pameran-2026">
        <AppInput v-model="typed" maxlength="200" placeholder="vip, event" autofocus />
      </AppField>
      <AppField v-else-if="dlg === 'tag_remove'" label="Tag yang dicabut">
        <AppSelect v-model="removeTags" multiple searchable placeholder="Pilih tag" :options="tags.map((t) => ({ value: t.value, label: t.value, description: `${t.count} ${noun}` }))" />
      </AppField>
      <template v-else-if="dlg === 'stage'">
        <AppField label="Pindahkan ke tahap"><AppSelect v-model="stageId" placeholder="Pilih tahap" :options="stages.map((s) => ({ value: s.id, label: s.name }))" /></AppField>
        <AppField v-if="stage?.kind === 'lost'" label="Alasan kalah"><AppSelect v-model="reason" placeholder="Pilih alasan" :options="lostReasons" /></AppField>
      </template>
      <p v-else class="text-sm">{{ n }} {{ noun }} akan dihapus. Tindakan ini tercatat di audit dan tidak bisa dibatalkan dari sini.</p>
    </form>
    <template #footer>
      <AppButton variant="secondary" @click="dlg = null">Batal</AppButton>
      <AppButton type="submit" form="bulk-form" :variant="dlg === 'delete' ? 'danger' : 'primary'" :loading="busy" :disabled="!ready">{{ dlg === 'delete' ? 'Hapus' : 'Terapkan' }}</AppButton>
    </template>
  </AppModal>
</template>
