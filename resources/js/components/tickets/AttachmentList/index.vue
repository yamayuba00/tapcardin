<script setup>
// Daftar lampiran yang bisa diunduh (lewat rute yang memeriksa pemilik/staf, bukan URL publik).
import { FileText, Image } from 'lucide-vue-next'
import { download } from '@/api/client'
import { useToastStore } from '@/stores/toast'
import { fileSize } from '@/lib/tickets'

const props = defineProps({ files: { type: Array, default: () => [] }, url: { type: Function, required: true } })
const toast = useToastStore()

const open = (f) => download(props.url(f.id), f.name).catch((e) => toast.error(e.message))
</script>

<template>
  <ul v-if="files.length" class="flex flex-wrap gap-2">
    <li v-for="f in files" :key="f.id">
      <button type="button" class="inline-flex max-w-full cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-3 py-1.5 text-sm text-fg hover:bg-surface-2" @click="open(f)">
        <component :is="f.mime.startsWith('image/') ? Image : FileText" class="size-4 flex-none text-muted" aria-hidden="true" />
        <span class="truncate">{{ f.name }}</span><span class="text-xs text-muted">{{ fileSize(f.size) }}</span>
      </button>
    </li>
  </ul>
</template>
