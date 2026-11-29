<script setup>
// Daftar butir dalam satu blok (petak grid, produk, FAQ, testimoni, tautan sosial): tambah, hapus, naik/turun.
// Isi tiap butir lewat slot default `{ item, index }`.
import { ArrowDown, ArrowUp, Plus, X } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'

const items = defineModel({ type: Array, required: true })
const props = defineProps({
  noun: { type: String, default: 'butir' },
  max: { type: Number, default: 12 },
  min: { type: Number, default: 1 },
  title: { type: Function, default: (it, i) => `${i + 1}` },
  error: { type: String, default: null },
  create: { type: Function, required: true },
})

function move(i, d) {
  const j = i + d
  if (j < 0 || j >= items.value.length) return
  const list = [...items.value]
  ;[list[i], list[j]] = [list[j], list[i]]
  items.value = list
}
const remove = (i) => (items.value = items.value.filter((_, k) => k !== i))
const add = () => (items.value = [...items.value, props.create()])
</script>

<template>
  <div class="grid gap-2">
    <span class="label">{{ noun[0].toUpperCase() + noun.slice(1) }} ({{ items.length }}/{{ max }})</span>
    <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>
    <ol class="grid grid-cols-1 gap-2">
      <li v-for="(it, i) in items" :key="it.key ?? i" class="grid grid-cols-1 gap-3 rounded-md border border-line bg-surface-2 p-3">
        <div class="flex items-center gap-1">
          <span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ title(it, i) }}</span>
          <AppButton variant="ghost" icon class="!min-h-9 !w-9" :disabled="i === 0" :aria-label="`Naikkan ${noun} ${i + 1}`" @click="move(i, -1)"><ArrowUp class="size-4" /></AppButton>
          <AppButton variant="ghost" icon class="!min-h-9 !w-9" :disabled="i === items.length - 1" :aria-label="`Turunkan ${noun} ${i + 1}`" @click="move(i, 1)"><ArrowDown class="size-4" /></AppButton>
          <AppButton variant="ghost" icon class="!min-h-9 !w-9" :disabled="items.length <= min" :aria-label="`Hapus ${noun} ${i + 1}`" @click="remove(i)"><X class="size-4" /></AppButton>
        </div>
        <slot :item="it" :index="i" />
      </li>
    </ol>
    <AppButton v-if="items.length < max" variant="secondary" class="w-fit" @click="add"><Plus class="size-5" /> Tambah {{ noun }}</AppButton>
  </div>
</template>
