<script setup>
// Tabel perbandingan lengkap paket kartu digital (DigitalTiers::comparison): baris per fitur, kolom per paket.
// Ponsel: tersembunyi di balik tombol "Bandingkan semua fitur" dan bisa digeser ke samping; layar lebar: langsung tampil.
import { computed, ref } from 'vue'
import { Check, ChevronDown, Minus } from 'lucide-vue-next'

const props = defineProps({
  plans: { type: Array, required: true }, // [{ key, name }]
  rows: { type: Array, required: true }, // [{ group, label, values: { [key]: true|false|string } }]
  selected: { type: String, default: null },
})
const open = ref(false)
const groups = computed(() => {
  const out = []
  for (const r of props.rows) {
    const g = out.find((x) => x.name === r.group) ?? (out.push({ name: r.group, rows: [] }), out[out.length - 1])
    g.rows.push(r)
  }
  return out
})
</script>

<template>
  <div class="grid gap-3">
    <button
      type="button"
      class="inline-flex min-h-11 cursor-pointer items-center justify-between gap-2 rounded-md border border-line bg-surface px-4 text-sm font-semibold md:hidden"
      :aria-expanded="open"
      aria-controls="plan-compare"
      @click="open = !open"
    >
      Bandingkan semua fitur <ChevronDown :class="['size-5 transition-transform', open ? 'rotate-180' : '']" aria-hidden="true" />
    </button>
    <h3 class="hidden text-lg md:block">Bandingkan semua fitur</h3>
    <div id="plan-compare" :class="['overflow-x-auto rounded-lg border border-line bg-surface', open ? 'block' : 'hidden md:block']">
      <table class="w-full min-w-[640px] border-collapse text-sm">
        <thead>
          <tr class="border-b border-line">
            <th scope="col" class="sticky left-0 bg-surface px-4 py-3 text-left font-semibold">Fitur</th>
            <th v-for="p in plans" :key="p.key" scope="col" :class="['px-3 py-3 text-center font-semibold', selected === p.key ? 'text-accent-text' : '']">{{ p.name }}</th>
          </tr>
        </thead>
        <tbody>
          <template v-for="g in groups" :key="g.name">
            <tr class="bg-surface-2"><th :colspan="plans.length + 1" scope="colgroup" class="px-4 py-2 text-left"><span class="label">{{ g.name }}</span></th></tr>
            <tr v-for="r in g.rows" :key="r.label" class="border-b border-line last:border-b-0">
              <th scope="row" class="sticky left-0 bg-surface px-4 py-2.5 text-left font-normal">{{ r.label }}</th>
              <td v-for="p in plans" :key="p.key" class="px-3 py-2.5 text-center">
                <Check v-if="r.values[p.key] === true" class="mx-auto size-5 text-ok" aria-label="Termasuk" />
                <Minus v-else-if="r.values[p.key] === false" class="mx-auto size-5 text-line-strong" aria-label="Tidak termasuk" />
                <span v-else class="whitespace-nowrap">{{ r.values[p.key] }}</span>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </div>
</template>
