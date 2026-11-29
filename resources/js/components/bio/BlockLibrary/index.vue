<script setup>
// Pustaka blok builder: klik untuk menambah (di posisi sisip yang dipilih) atau seret ke preview. Blok yang tidak
// termasuk paket tetap tampil dengan ikon gembok + "Tersedia di paket …" (BioPlan dari server). Di bawahnya templat bagian.
import { computed } from 'vue'
import { LayoutTemplate, Lock, Plus } from 'lucide-vue-next'
import BlockIcon from '@/components/bio/BlockIcon/index.vue'
import { BLOCK_GROUPS, BLOCK_TYPES, SECTION_TEMPLATES } from '@/lib/bioBlocks'

const props = defineProps({
  blocks: { type: Array, required: true },
  plan: { type: Object, default: null }, // { blocks: list|null, forms: int|null, upgrade }
  full: Boolean,
  singles: { type: Array, default: () => [] },
  dense: Boolean, // kolom samping builder: satu kolom
})
const emit = defineEmits(['add', 'template'])
const MIME = 'application/x-tapcard-block'

const taken = computed(() => new Set(props.blocks.filter((b) => props.singles.includes(b.type)).map((b) => b.type)))
const forms = computed(() => props.blocks.filter((b) => b.type === 'form').length)
function state(type) {
  if (props.plan?.blocks && !props.plan.blocks.includes(type)) return { locked: true, note: `Tersedia di paket ${props.plan.upgrade}` }
  if (type === 'form' && props.plan?.forms != null && forms.value >= props.plan.forms) {
    return { locked: true, note: props.plan.forms === 0 ? `Tersedia di paket ${props.plan.upgrade}` : `Maks. ${props.plan.forms} formulir di paket Anda` }
  }
  if (taken.value.has(type)) return { locked: false, disabled: true, note: 'Sudah ada (cukup satu)' }
  return { locked: false, disabled: props.full, note: null }
}
const groups = computed(() => BLOCK_GROUPS.map((g) => ({ name: g, types: BLOCK_TYPES.filter((t) => t.group === g).map((t) => ({ ...t, ...state(t.type) })) })))
const tplAllowed = (tpl) => tpl.blocks.every(([type]) => !state(type).locked) && props.blocks.length + tpl.blocks.length <= 30
function onDrag(e, t) {
  e.dataTransfer.effectAllowed = 'copy'
  e.dataTransfer.setData(MIME, t.type)
}
</script>

<template>
  <div class="grid gap-5">
    <section v-for="g in groups" :key="g.name" class="grid gap-2" :aria-label="g.name">
      <span class="label">{{ g.name }}</span>
      <div :class="['grid gap-2', dense ? 'grid-cols-1' : 'grid-cols-2']">
        <button
          v-for="t in g.types"
          :key="t.type"
          type="button"
          :draggable="!t.locked && !t.disabled"
          :disabled="t.locked || t.disabled"
          :title="t.note || t.hint"
          :aria-label="`Tambah ${t.label}${t.note ? ` — ${t.note}` : ''}`"
          class="grid min-h-14 min-w-0 cursor-pointer content-start gap-1 rounded-md border border-line bg-surface p-2.5 text-left hover:border-line-strong hover:bg-surface-2 disabled:cursor-not-allowed disabled:opacity-60"
          @click="emit('add', t.type)"
          @dragstart="(e) => onDrag(e, t)"
        >
          <span class="flex items-center gap-2 text-sm font-semibold">
            <BlockIcon :type="t.type" class="size-4 flex-none text-accent-text" />
            <span class="min-w-0 flex-1 truncate">{{ t.label }}</span>
            <Lock v-if="t.locked" class="size-4 flex-none text-muted" aria-hidden="true" />
            <Plus v-else class="size-4 flex-none text-muted" aria-hidden="true" />
          </span>
          <span :class="['text-xs text-muted', dense ? 'truncate' : 'line-clamp-2']">{{ t.note || t.hint }}</span>
        </button>
      </div>
    </section>

    <section class="grid gap-2" aria-label="Templat bagian">
      <span class="label">Templat bagian</span>
      <p class="text-sm text-muted">Sisipkan beberapa blok sekaligus berisi contoh teks — lalu ganti dengan milik Anda.</p>
      <button
        v-for="tpl in SECTION_TEMPLATES"
        :key="tpl.key"
        type="button"
        :disabled="!tplAllowed(tpl)"
        class="flex min-h-14 cursor-pointer items-center gap-3 rounded-md border border-line bg-surface px-3 py-2 text-left hover:border-line-strong hover:bg-surface-2 disabled:cursor-not-allowed disabled:opacity-60"
        @click="emit('template', tpl)"
      >
        <LayoutTemplate class="size-5 flex-none text-accent-text" aria-hidden="true" />
        <span class="grid min-w-0">
          <span class="text-sm font-semibold">{{ tpl.label }}</span>
          <span class="truncate text-xs text-muted">{{ tplAllowed(tpl) ? tpl.hint : `Sebagian blok tersedia di paket ${plan?.upgrade ?? 'lain'}` }}</span>
        </span>
      </button>
    </section>
  </div>
</template>
