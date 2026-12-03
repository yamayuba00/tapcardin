<script setup>
// Aksi untuk satu blok yang sedang dipilih: naik/turun, sembunyikan, duplikat, hapus. Dipakai di panel pengaturan blok
// (desktop & lembar ponsel) supaya blok yang dipilih dari preview tetap bisa dihapus tanpa mencari di daftar susunan.
import { ArrowDown, ArrowUp, CopyPlus, Eye, EyeOff, Trash2 } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'

defineProps({
  block: { type: Object, required: true },
  index: { type: Number, required: true },
  count: { type: Number, required: true },
  canDuplicate: Boolean,
})
const emit = defineEmits(['move', 'toggle', 'duplicate', 'remove'])
const small = '!min-h-9 !w-9'
</script>

<template>
  <div class="mb-4 flex flex-wrap items-center gap-1 rounded-md border border-line bg-surface-2 p-1" role="toolbar" aria-label="Aksi blok">
    <AppButton variant="ghost" icon :class="small" :disabled="index === 0" aria-label="Naikkan blok" title="Naikkan" @click="emit('move', index - 1)"><ArrowUp class="size-4" /></AppButton>
    <AppButton variant="ghost" icon :class="small" :disabled="index === count - 1" aria-label="Turunkan blok" title="Turunkan" @click="emit('move', index + 1)"><ArrowDown class="size-4" /></AppButton>
    <AppButton variant="ghost" icon :class="small" :aria-label="block.is_visible ? 'Sembunyikan blok' : 'Tampilkan blok'" :title="block.is_visible ? 'Sembunyikan' : 'Tampilkan'" @click="emit('toggle')">
      <component :is="block.is_visible ? Eye : EyeOff" class="size-4" />
    </AppButton>
    <AppButton variant="ghost" icon :class="small" :disabled="!canDuplicate" aria-label="Duplikat blok" title="Duplikat" @click="emit('duplicate')"><CopyPlus class="size-4" /></AppButton>
    <span class="flex-1"></span>
    <AppButton variant="ghost" class="!min-h-9 !px-3 !text-danger" aria-label="Hapus blok" title="Hapus (tombol Delete)" @click="emit('remove')"><Trash2 class="size-4" /> Hapus blok</AppButton>
  </div>
</template>
