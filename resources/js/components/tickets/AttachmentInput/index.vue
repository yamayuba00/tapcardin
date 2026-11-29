<script setup>
// Pemilih lampiran tiket: maksimal 3 file, 1 MB per file, gambar (JPG/PNG/WEBP) atau PDF. Memeriksa di sisi klien sebelum dikirim.
import { ref } from 'vue'
import { Paperclip, X } from 'lucide-vue-next'
import { FILE_ACCEPT, MAX_FILES, MAX_FILE_BYTES, fileSize } from '@/lib/tickets'

const files = defineModel({ type: Array, default: () => [] })
const error = ref('')
const input = ref(null)

function pick(e) {
  error.value = ''
  const next = [...files.value]
  for (const f of e.target.files) {
    if (next.length >= MAX_FILES) { error.value = `Maksimal ${MAX_FILES} file.`; break }
    if (f.size > MAX_FILE_BYTES) { error.value = `${f.name} lebih dari 1 MB.`; continue }
    if (!/\.(jpe?g|png|webp|pdf)$/i.test(f.name)) { error.value = `${f.name}: hanya JPG, PNG, WEBP, atau PDF.`; continue }
    next.push(f)
  }
  files.value = next
  e.target.value = ''
}
const remove = (i) => (files.value = files.value.filter((_, j) => j !== i))
</script>

<template>
  <div class="grid gap-2">
    <div class="flex flex-wrap items-center gap-2">
      <button type="button" class="inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-md border border-line-strong px-3 text-sm font-medium hover:bg-surface-2 disabled:cursor-not-allowed disabled:opacity-50" :disabled="files.length >= MAX_FILES" @click="input.click()">
        <Paperclip class="size-4" aria-hidden="true" /> Lampirkan file
      </button>
      <span class="text-xs text-muted">Maks. {{ MAX_FILES }} file · 1 MB per file · JPG, PNG, WEBP, PDF</span>
      <input ref="input" type="file" class="sr-only" tabindex="-1" :accept="FILE_ACCEPT" multiple @change="pick" />
    </div>
    <ul v-if="files.length" class="flex flex-wrap gap-2">
      <li v-for="(f, i) in files" :key="f.name + i" class="inline-flex max-w-full items-center gap-2 rounded-full bg-surface-2 py-1 pl-3 pr-1 text-sm">
        <span class="truncate">{{ f.name }}</span><span class="text-xs text-muted">{{ fileSize(f.size) }}</span>
        <button type="button" class="grid size-6 cursor-pointer place-items-center rounded-full hover:bg-line" :aria-label="`Hapus ${f.name}`" @click="remove(i)"><X class="size-3.5" aria-hidden="true" /></button>
      </li>
    </ul>
    <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
  </div>
</template>
