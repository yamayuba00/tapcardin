<script setup>
// Form tiket baru: kategori, topik, penjelasan, referensi (opsional), dan seberapa mendesak. Panel samping memberi tips & estimasi balasan.
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Clock, Lightbulb, Send } from 'lucide-vue-next'
import AttachmentInput from '@/components/tickets/AttachmentInput/index.vue'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { ticketsApi } from '@/api/workspace'
import { useToastStore } from '@/stores/toast'
import { CATEGORY_OPTIONS, PRIORITY_OPTIONS, toForm } from '@/lib/tickets'

const router = useRouter()
const toast = useToastStore()
const form = reactive({ category: '', subject: '', description: '', reference: '', priority: 'medium' })
const errors = reactive({ category: '', subject: '', description: '' })
const busy = ref(false)
const files = ref([])
const refs = ref([])
onMounted(async () => { refs.value = (await ticketsApi.references().catch(() => ({ data: [] }))).data })
const MAX = 5000

async function submit() {
  errors.category = form.category ? '' : 'Pilih kategori kendala.'
  errors.subject = form.subject.trim().length < 5 ? 'Tulis topik minimal 5 karakter.' : ''
  errors.description = form.description.trim().length < 10 ? 'Jelaskan kendala Anda minimal 10 karakter.' : ''
  if (errors.category || errors.subject || errors.description) return
  busy.value = true
  try {
    const res = await ticketsApi.create(toForm({ ...form, reference: form.reference.trim(), attachments: files.value }))
    toast.ok(`Tiket ${res.data.number} terkirim. Kami akan membalas secepatnya.`)
    router.replace(`/tickets/${res.data.id}`)
  } catch (e) {
    for (const k of ['category', 'subject', 'description']) errors[k] = e.fields?.[k]?.[0] ?? ''
    if (!Object.values(errors).some(Boolean)) toast.error(e.message || 'Tiket gagal dikirim.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <PageHeader eyebrow="Bantuan" title="Tiket baru" back="/tickets" back-label="Semua tiket" />

  <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
    <form class="grid gap-5" novalidate @submit.prevent="submit">
      <AppPanel title="Ceritakan kendala Anda">
        <div class="grid gap-5">
          <div class="grid gap-5 sm:grid-cols-2">
            <AppField label="Kategori" :error="errors.category">
              <AppSelect v-model="form.category" :options="CATEGORY_OPTIONS" placeholder="Pilih kategori" :invalid="!!errors.category" />
            </AppField>
            <AppField label="Referensi (opsional)" hint="Pilih pesanan/kartu Anda, atau ketik domain / nomor lain.">
              <AppInput v-model="form.reference" list="ticket-refs" maxlength="60" autocomplete="off" placeholder="mis. nomor pesanan atau kartu" />
              <datalist id="ticket-refs"><option v-for="r in refs" :key="r.value" :value="r.value">{{ r.label }}</option></datalist>
            </AppField>
          </div>

          <AppField label="Topik" :error="errors.subject">
            <AppInput v-model="form.subject" maxlength="150" autocomplete="off" :invalid="!!errors.subject" placeholder="mis. Kartu tidak terbaca di iPhone" />
          </AppField>

          <AppField label="Penjelasan" :error="errors.description" :hint="`${form.description.length}/${MAX}`">
            <AppTextarea v-model="form.description" rows="8" :maxlength="MAX" :invalid="!!errors.description" placeholder="Apa yang terjadi, kapan mulai terjadi, dan apa yang sudah Anda coba?" />
          </AppField>

          <div class="grid gap-2">
            <span class="text-sm font-medium text-muted">Lampiran (opsional)</span>
            <AttachmentInput v-model="files" />
          </div>

          <div class="grid gap-2">
            <span class="text-sm font-medium text-muted">Seberapa mendesak?</span>
            <AppSegmented v-model="form.priority" :options="PRIORITY_OPTIONS" label="Prioritas" />
            <span class="text-sm text-muted">Pilih “Mendesak” hanya bila kartu atau akun Anda tidak bisa dipakai sama sekali.</span>
          </div>
        </div>
      </AppPanel>

      <div class="flex flex-wrap items-center gap-3">
        <AppButton type="submit" :loading="busy"><Send class="size-5" aria-hidden="true" /> Kirim tiket</AppButton>
        <AppButton variant="ghost" to="/tickets">Batal</AppButton>
      </div>
    </form>

    <aside class="grid gap-5">
      <AppPanel title="Agar cepat tertangani">
        <ul class="grid gap-3 text-sm text-muted">
          <li class="flex gap-2"><Lightbulb class="mt-0.5 size-4 shrink-0 text-accent-text" aria-hidden="true" /> Sebutkan perangkat (mis. iPhone 15, iOS 18) bila terkait kartu NFC.</li>
          <li class="flex gap-2"><Lightbulb class="mt-0.5 size-4 shrink-0 text-accent-text" aria-hidden="true" /> Cantumkan nomor pesanan atau nama kartu di kolom referensi.</li>
          <li class="flex gap-2"><Lightbulb class="mt-0.5 size-4 shrink-0 text-accent-text" aria-hidden="true" /> Ceritakan langkah yang sudah dicoba supaya tidak diulang.</li>
        </ul>
      </AppPanel>
      <AppPanel title="Estimasi balasan">
        <p class="flex gap-2 text-sm text-muted"><Clock class="mt-0.5 size-4 shrink-0 text-accent-text" aria-hidden="true" /> Tim kami membalas pada hari kerja, biasanya dalam 1×24 jam. Balasan muncul di halaman tiket dan dikirim ke email Anda.</p>
      </AppPanel>
    </aside>
  </div>
</template>
