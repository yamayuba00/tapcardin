<script setup>
// Form tiket baru: topik singkat, penjelasan, dan seberapa mendesak. Setelah terkirim langsung membuka percakapannya.
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Send } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { ticketsApi } from '@/api/workspace'
import { useToastStore } from '@/stores/toast'
import { PRIORITY_OPTIONS } from '@/lib/tickets'

const router = useRouter()
const toast = useToastStore()
const form = reactive({ subject: '', description: '', priority: 'medium' })
const errors = reactive({ subject: '', description: '' })
const busy = ref(false)
const MAX = 5000

async function submit() {
  errors.subject = form.subject.trim().length < 5 ? 'Tulis topik minimal 5 karakter.' : ''
  errors.description = form.description.trim().length < 10 ? 'Jelaskan kendala Anda minimal 10 karakter.' : ''
  if (errors.subject || errors.description) return
  busy.value = true
  try {
    const res = await ticketsApi.create({ ...form })
    toast.ok('Tiket terkirim. Kami akan membalas secepatnya.')
    router.replace(`/tickets/${res.data.id}`)
  } catch (e) {
    errors.subject = e.fields?.subject?.[0] ?? ''
    errors.description = e.fields?.description?.[0] ?? ''
    if (!errors.subject && !errors.description) toast.error(e.message || 'Tiket gagal dikirim.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <PageHeader eyebrow="Bantuan" title="Tiket baru" back="/tickets" back-label="Semua tiket" />

  <form class="grid gap-5" novalidate @submit.prevent="submit">
    <AppPanel>
      <div class="grid gap-5">
        <AppField label="Topik" :error="errors.subject" hint="Ringkas, mis. “Kartu tidak terbaca di iPhone”.">
          <AppInput v-model="form.subject" maxlength="150" autocomplete="off" :invalid="!!errors.subject" placeholder="Apa kendala Anda?" />
        </AppField>

        <AppField label="Ceritakan kendalanya" :error="errors.description" :hint="`${form.description.length}/${MAX} — sertakan langkah yang sudah dicoba, nomor pesanan, atau nama kartu bila ada.`">
          <AppTextarea v-model="form.description" rows="7" :maxlength="MAX" :invalid="!!errors.description" placeholder="Jelaskan apa yang terjadi dan apa yang Anda harapkan." />
        </AppField>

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
</template>
