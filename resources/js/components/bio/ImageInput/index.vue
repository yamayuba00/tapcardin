<script setup>
// Unggah satu gambar blok bio → { path, url, w, h } (server memvalidasi & meng-encode ulang ke WebP).
import { ref } from 'vue'
import { ImagePlus, LoaderCircle, Trash2 } from 'lucide-vue-next'
import { bioPagesApi } from '@/api/workspace'
import { useToastStore } from '@/stores/toast'

const model = defineModel({ type: Object, default: null })
const props = defineProps({
  profileId: { type: String, required: true },
  label: { type: String, default: 'Unggah gambar' },
  error: { type: String, default: null },
  compact: Boolean,
})
const busy = ref(false)
const toast = useToastStore()

async function pick(e) {
  const file = e.target.files?.[0]
  e.target.value = ''
  if (!file) return
  busy.value = true
  try {
    model.value = (await bioPagesApi.uploadImage(props.profileId, file)).data
  } catch (err) {
    toast.error(err.fields?.image?.[0] ?? err.message)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="grid gap-1.5">
    <div :class="['flex items-center gap-3', compact ? '' : 'flex-wrap']">
      <img v-if="model?.url" :src="model.url" :width="model.w" :height="model.h" alt="" :class="['flex-none rounded-sm border border-line bg-surface-2 object-cover', compact ? 'size-14' : 'h-20 w-28']" />
      <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-line-strong px-4 text-sm font-semibold hover:bg-surface-2">
        <LoaderCircle v-if="busy" class="size-5 animate-spin" /><ImagePlus v-else class="size-5" />
        {{ model?.url ? 'Ganti' : label }}
        <input class="sr-only" type="file" accept="image/jpeg,image/png,image/webp" :disabled="busy" @change="pick" />
      </label>
      <button v-if="model?.url" type="button" class="grid size-11 cursor-pointer place-items-center rounded-md text-danger hover:bg-surface-2" aria-label="Hapus gambar" @click="model = null"><Trash2 class="size-5" /></button>
    </div>
    <span v-if="!compact" class="text-sm text-muted">JPG, PNG, atau WebP, maks. 5 MB.</span>
    <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
  </div>
</template>
