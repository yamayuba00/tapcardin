<script setup>
// DBD §11 Input — tinggi 48, isian ≥ 16 px, batas --line-strong; error = garis --danger.
import { useAttrs } from 'vue'

defineOptions({ inheritAttrs: false })
const model = defineModel({ type: [String, Number], default: '' })
defineProps({ invalid: Boolean, code: Boolean })
const attrs = useAttrs()

// Isian angka: tidak bisa minus kalau batas bawahnya ≥ 0 (mentok di `min`), tidak melewati `max`.
const isNum = () => attrs.type === 'number'
const bound = (k) => (attrs[k] === undefined || attrs[k] === '' ? null : Number(attrs[k]))
function onKeydown(e) {
  const min = bound('min')
  if (isNum() && min !== null && min >= 0 && ['-', '+', 'e', 'E'].includes(e.key)) e.preventDefault()
}
function clamp(final) {
  if (!isNum() || model.value === '' || model.value == null) return
  let n = Number(model.value)
  if (Number.isNaN(n)) return
  const [min, max] = [bound('min'), bound('max')]
  if (min !== null && n < min && (final || n < 0)) n = min // saat mengetik hanya tolak minus; batas penuh saat selesai
  if (max !== null && n > max) n = max
  if (n !== Number(model.value)) model.value = n
}
</script>

<template>
  <input
    v-model="model"
    v-bind="$attrs"
    @keydown="onKeydown"
    @input="clamp(false)"
    @blur="clamp(true)"
    :aria-invalid="invalid || undefined"
    :class="[
      'min-h-12 w-full rounded-md border bg-surface px-4 py-3 text-base text-fg placeholder:text-muted disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-accent',
      invalid ? 'border-danger' : 'border-line-strong focus-visible:border-accent',
      code ? 'text-center font-mono text-[22px] font-medium tracking-[.3em] uppercase' : '',
    ]"
  />
</template>
