<script setup>
// Balasan cepat: template jawaban untuk pertanyaan yang sering muncul. Dipakai di halaman tiket; {nama} diganti nama depan pengguna.
import { onMounted, reactive, ref } from 'vue'
import { Pencil, Plus, Trash2 } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppEmpty from '@/components/ui/AppEmpty/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { adminApi } from '@/api/admin'
import { useToastStore } from '@/stores/toast'

const toast = useToastStore()
const macros = ref(null)
const form = reactive({ id: null, title: '', body: '' })
const busy = ref(false)

const load = async () => { macros.value = (await adminApi.ticketMacros()).data }
onMounted(load)

const reset = () => Object.assign(form, { id: null, title: '', body: '' })
const edit = (m) => Object.assign(form, { id: m.id, title: m.title, body: m.body })

async function save() {
  if (!form.title.trim() || !form.body.trim()) return
  busy.value = true
  try {
    await adminApi.saveTicketMacro({ title: form.title, body: form.body }, form.id)
    toast.ok('Balasan cepat tersimpan.')
    reset()
    await load()
  } catch (e) {
    toast.error(e.message)
  } finally {
    busy.value = false
  }
}
async function remove(m) {
  try {
    await adminApi.deleteTicketMacro(m.id)
    if (form.id === m.id) reset()
    await load()
  } catch (e) {
    toast.error(e.message)
  }
}
</script>

<template>
  <PageHeader eyebrow="Dukungan" title="Balasan cepat" back="/tickets" back-label="Semua tiket" />

  <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
    <AppPanel title="Template tersimpan">
      <AppEmpty v-if="macros && !macros.length" text="Belum ada template. Buat jawaban untuk pertanyaan yang sering muncul agar tidak mengetik ulang." />
      <ul v-else class="grid gap-3">
        <li v-for="m in macros" :key="m.id" class="grid gap-2 rounded-md border border-line p-4">
          <div class="flex items-center justify-between gap-2">
            <h2 class="font-semibold">{{ m.title }}</h2>
            <div class="flex gap-1">
              <AppButton variant="ghost" icon :aria-label="`Ubah ${m.title}`" @click="edit(m)"><Pencil class="size-4" aria-hidden="true" /></AppButton>
              <AppButton variant="ghost" icon :aria-label="`Hapus ${m.title}`" @click="remove(m)"><Trash2 class="size-4" aria-hidden="true" /></AppButton>
            </div>
          </div>
          <p class="whitespace-pre-wrap text-sm text-muted">{{ m.body }}</p>
        </li>
      </ul>
    </AppPanel>

    <AppPanel :title="form.id ? 'Ubah template' : 'Template baru'">
      <form class="grid gap-4" @submit.prevent="save">
        <AppField label="Judul"><AppInput v-model="form.title" maxlength="80" placeholder="mis. Kartu tidak terbaca" /></AppField>
        <AppField label="Isi balasan" hint="Gunakan {nama} untuk nama depan pengguna.">
          <AppTextarea v-model="form.body" rows="7" maxlength="5000" placeholder="Halo {nama}, terima kasih sudah menghubungi kami…" />
        </AppField>
        <div class="flex flex-wrap gap-3">
          <AppButton type="submit" :loading="busy" :disabled="!form.title.trim() || !form.body.trim()"><Plus class="size-5" aria-hidden="true" /> {{ form.id ? 'Simpan perubahan' : 'Tambah template' }}</AppButton>
          <AppButton v-if="form.id" variant="ghost" @click="reset">Batal</AppButton>
        </div>
      </form>
    </AppPanel>
  </div>
</template>
