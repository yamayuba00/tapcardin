<script setup>
import AppDatePicker from '@/components/ui/AppDatePicker/index.vue'
// Pengaturan SATU blok bio yang sedang dipilih di builder. Mengubah `block.data` langsung (reaktif); simpan lewat
// tombol Simpan editor. Pesan galat server per kolom: errors[`blocks.{index}.data.{field}`].
import { computed, ref } from 'vue'
import { ArrowDown, ArrowUp, Clock, GripVertical, Inbox, MailCheck, Plus, X } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppCheckbox from '@/components/ui/AppCheckbox/index.vue'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import BlockIcon from '@/components/bio/BlockIcon/index.vue'
import ImageInput from '@/components/bio/ImageInput/index.vue'
import ItemsEditor from '@/components/bio/ItemsEditor/index.vue'
import AppToggle from '@/components/ui/AppToggle/index.vue'
import PlanLock from '@/components/billing/PlanLock/index.vue'
import { useAuthStore } from '@/stores/auth'
import {
  BLOCK_META, COUNTDOWN_ENDED, DAYS, FIELD_TYPES, FORM_SUCCESS, GRID_ICONS, MAX_FAQ, MAX_FIELDS, MAX_GALLERY, MAX_ITEMS, PRODUCT_BUTTON, PRODUCT_MESSAGE,
  AUTOREPLY, AUTOREPLY_BODY, AUTOREPLY_SUBJECT, SAVE_LABEL, SOCIAL_NETWORKS, countdownTarget, hasOptions, newField, newItem, parseVideo, safeLink,
  scheduleLabel, scheduleState, wibTime,
} from '@/lib/bioBlocks'

const props = defineProps({
  block: { type: Object, required: true },
  index: { type: Number, required: true },
  errors: { type: Object, default: () => ({}) },
  profileId: { type: String, required: true },
})
const b = computed(() => props.block)
const err = (field) => props.errors[`blocks.${props.index}.data.${field}`]?.[0] ?? (field === 'type' ? props.errors[`blocks.${props.index}.type`]?.[0] : undefined)
const PROVIDER = { youtube: 'YouTube', vimeo: 'Vimeo', tiktok: 'TikTok', spotify: 'Spotify' }
const STYLE = [{ value: 'primary', label: 'Menonjol' }, { value: 'secondary', label: 'Biasa' }]
const ALIGN = [{ value: 'left', label: 'Kiri' }, { value: 'center', label: 'Tengah' }]
const ICON_OPTIONS = GRID_ICONS.map((v) => ({ value: v, label: v.replace('-', ' ') }))
const NETWORK_OPTIONS = SOCIAL_NETWORKS.map((n) => ({ value: n.key, label: n.label }))
const NETWORK_HINT = Object.fromEntries(SOCIAL_NETWORKS.map((n) => [n.key, n.placeholder]))
const FIELD_OPTIONS = FIELD_TYPES.map((t) => ({ value: t.type, label: t.label }))

// ── pertanyaan formulir ──
const dragFromField = ref(null)
const overField = ref(null)
function addField() {
  if (b.value.data.fields.length < MAX_FIELDS) b.value.data.fields = [...b.value.data.fields, newField()]
}
function moveField(k, d) {
  const j = k + d
  const list = [...b.value.data.fields]
  if (j < 0 || j >= list.length) return
  ;[list[k], list[j]] = [list[j], list[k]]
  b.value.data.fields = list
}
function dropField(i) {
  if (dragFromField.value !== null && dragFromField.value !== i) {
    const list = [...b.value.data.fields]
    const [field] = list.splice(dragFromField.value, 1)
    list.splice(i, 0, field)
    b.value.data.fields = list
  }
  dragFromField.value = null
  overField.value = null
}
function setFieldType(f, type) {
  f.type = type
  if (hasOptions(type) && f.options.length < 2) f.options = [...f.options, '', ''].slice(0, Math.max(2, f.options.length))
}
// ── galeri ──
function addImage(img) {
  if (img && b.value.data.items.length < MAX_GALLERY) b.value.data.items = [...b.value.data.items, { ...img, alt: '', key: crypto.randomUUID() }]
}
function moveImage(i, d) {
  const j = i + d
  const list = [...b.value.data.items]
  if (j < 0 || j >= list.length) return
  ;[list[i], list[j]] = [list[j], list[i]]
  b.value.data.items = list
}
// ── fitur Pro+ (terkunci → "Buka di paket Pro+"; isian yang sudah tersimpan tetap terlihat) ──
const auth = useAuthStore()
const lockOf = (f) => (auth.workspace?.locked && f in auth.workspace.locked ? (auth.workspace.locked[f] ?? { name: 'Pro+' }) : null)
const scheduleLock = computed(() => lockOf('block_schedule'))
const replyLock = computed(() => lockOf('form_autoreply'))
const schedErr = (f) => props.errors[`blocks.${props.index}.${f}`]?.[0]
const SCHEDULE_TEXT = { upcoming: 'Belum tampil — menunggu waktu mulai.', live: 'Sedang tampil.', ended: 'Sudah berakhir — tidak tampil lagi.' }
const scheduleBad = computed(() => (b.value.show_from && wibTime(b.value.show_from) === null) || (b.value.show_until && wibTime(b.value.show_until) === null)
  || (wibTime(b.value.show_from) !== null && wibTime(b.value.show_until) !== null && wibTime(b.value.show_until) <= wibTime(b.value.show_from)))
if (b.value.type === 'form') b.value.data.autoreply ??= { ...AUTOREPLY }
const linkHint = (url) => (url && !safeLink(url) ? 'Pakai alamat web (https://…), mailto:, atau tel:.' : undefined)
</script>

<template>
  <div class="grid gap-5">
    <div class="flex items-center gap-3">
      <span class="grid size-10 flex-none place-items-center rounded-md bg-surface-2"><BlockIcon :type="b.type" class="size-5 text-accent-text" /></span>
      <div class="grid min-w-0">
        <span class="font-semibold">{{ BLOCK_META[b.type]?.label }}</span>
        <span class="truncate text-sm text-muted">{{ BLOCK_META[b.type]?.hint }}</span>
      </div>
    </div>
    <p v-if="err('type')" class="text-sm text-danger" role="alert">{{ err('type') }}</p>

    <template v-if="b.type === 'heading'">
      <AppField label="Judul bagian" :error="err('text')"><AppInput v-model="b.data.text" maxlength="80" placeholder="mis. Layanan saya" :invalid="!!err('text')" /></AppField>
      <AppSegmented v-model="b.data.size" label="Ukuran" :options="[{ value: 'lg', label: 'Besar' }, { value: 'md', label: 'Sedang' }]" />
      <AppSegmented v-model="b.data.align" label="Perataan" :options="ALIGN" />
    </template>

    <template v-else-if="b.type === 'button'">
      <AppField label="Teks tombol" :error="err('label')"><AppInput v-model="b.data.label" maxlength="60" placeholder="mis. Ajak Kolaborasi" :invalid="!!err('label')" /></AppField>
      <AppField label="Tautan" :error="err('url')" :hint="linkHint(b.data.url)"><AppInput v-model.trim="b.data.url" maxlength="500" inputmode="url" placeholder="https://… atau wa.me/62812…" :invalid="!!err('url')" /></AppField>
      <AppSegmented v-model="b.data.style" label="Gaya tombol" :options="STYLE" />
    </template>

    <template v-else-if="b.type === 'text'">
      <AppField label="Judul (opsional)"><AppInput v-model="b.data.title" maxlength="80" placeholder="mis. Tentang saya" /></AppField>
      <AppField label="Teks" :hint="`${(b.data.body || '').length}/1000`" :error="err('body')"><AppTextarea v-model="b.data.body" maxlength="1000" rows="5" :invalid="!!err('body')" /></AppField>
      <AppSegmented v-model="b.data.align" label="Perataan" :options="ALIGN" />
    </template>

    <template v-else-if="b.type === 'grid'">
      <AppSegmented :model-value="String(b.data.columns)" label="Jumlah kolom" :options="[{ value: '2', label: '2 kolom' }, { value: '3', label: '3 kolom' }]" @update:model-value="(v) => (b.data.columns = Number(v))" />
      <ItemsEditor v-model="b.data.items" noun="petak" :min="2" :max="MAX_ITEMS" :error="err('items')" :create="() => newItem('grid')" :title="(it, i) => it.label || `Petak ${i + 1}`">
        <template #default="{ item, index }">
          <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px]">
            <AppField label="Teks" :error="err(`items.${index}.label`)"><AppInput v-model="item.label" maxlength="30" placeholder="mis. Katalog" :invalid="!!err(`items.${index}.label`)" /></AppField>
            <AppField label="Ikon"><AppSelect v-model="item.icon" :options="ICON_OPTIONS" :aria-label="`Ikon petak ${index + 1}`" /></AppField>
          </div>
          <AppField label="Tautan" :error="err(`items.${index}.url`)" :hint="linkHint(item.url)"><AppInput v-model.trim="item.url" maxlength="500" inputmode="url" placeholder="https://…" :invalid="!!err(`items.${index}.url`)" /></AppField>
        </template>
      </ItemsEditor>
    </template>

    <template v-else-if="b.type === 'image'">
      <ImageInput v-model="b.data.image" :profile-id="profileId" :error="err('image')" />
      <AppField label="Deskripsi gambar (untuk pembaca layar)"><AppInput v-model="b.data.alt" maxlength="120" placeholder="mis. Suasana toko kami" /></AppField>
      <AppField label="Tautan saat gambar diketuk (opsional)" :error="err('url')" :hint="linkHint(b.data.url)"><AppInput v-model.trim="b.data.url" maxlength="500" inputmode="url" placeholder="https://…" :invalid="!!err('url')" /></AppField>
    </template>

    <template v-else-if="b.type === 'gallery'">
      <div class="grid gap-2">
        <span class="label">Gambar ({{ b.data.items.length }}/{{ MAX_GALLERY }})</span>
        <p v-if="err('items')" class="text-sm text-danger" role="alert">{{ err('items') }}</p>
        <ol class="grid grid-cols-1 gap-2">
          <li v-for="(img, i) in b.data.items" :key="img.key ?? i" class="flex items-center gap-2 rounded-md border border-line bg-surface-2 p-2">
            <img :src="img.url" :width="img.w" :height="img.h" alt="" class="size-14 flex-none rounded-sm object-cover" />
            <AppInput v-model="img.alt" maxlength="120" placeholder="Deskripsi (opsional)" class="min-w-0 flex-1" :aria-label="`Deskripsi gambar ${i + 1}`" />
            <AppButton variant="ghost" icon class="!min-h-9 !w-9" :disabled="i === 0" :aria-label="`Naikkan gambar ${i + 1}`" @click="moveImage(i, -1)"><ArrowUp class="size-4" /></AppButton>
            <AppButton variant="ghost" icon class="!min-h-9 !w-9" :disabled="i === b.data.items.length - 1" :aria-label="`Turunkan gambar ${i + 1}`" @click="moveImage(i, 1)"><ArrowDown class="size-4" /></AppButton>
            <AppButton variant="ghost" icon class="!min-h-9 !w-9" :aria-label="`Hapus gambar ${i + 1}`" @click="b.data.items.splice(i, 1)"><X class="size-4" /></AppButton>
          </li>
        </ol>
        <ImageInput v-if="b.data.items.length < MAX_GALLERY" :model-value="null" :profile-id="profileId" label="Tambah gambar" @update:model-value="addImage" />
      </div>
    </template>

    <template v-else-if="b.type === 'video'">
      <AppField label="Tautan video / musik" :error="err('url')"
        :hint="parseVideo(b.data.url) ? `Terdeteksi: ${PROVIDER[parseVideo(b.data.url).provider]}` : 'Tempel tautan YouTube, TikTok, Vimeo, atau Spotify.'">
        <AppInput v-model.trim="b.data.url" maxlength="500" inputmode="url" placeholder="https://youtu.be/…" :invalid="!!err('url') || (!!b.data.url && !parseVideo(b.data.url))" />
      </AppField>
    </template>

    <template v-else-if="b.type === 'map'">
      <AppField label="Alamat" hint="Peta Google Maps dibuat dari alamat ini." :error="err('address')"><AppTextarea v-model="b.data.address" maxlength="200" rows="2" placeholder="mis. Jl. Contoh No. 1, Bandung" :invalid="!!err('address')" /></AppField>
      <AppField label="Nama tempat (opsional)"><AppInput v-model="b.data.label" maxlength="60" placeholder="mis. Toko kami" /></AppField>
    </template>

    <template v-else-if="b.type === 'social'">
      <ItemsEditor v-model="b.data.items" noun="tautan" :max="MAX_ITEMS" :error="err('items')" :create="() => newItem('social')" :title="(it, i) => SOCIAL_NETWORKS.find((n) => n.key === it.network)?.label ?? `Tautan ${i + 1}`">
        <template #default="{ item, index }">
          <div class="grid gap-3 sm:grid-cols-[150px_minmax(0,1fr)]">
            <AppField label="Jaringan" :error="err(`items.${index}.network`)"><AppSelect v-model="item.network" :options="NETWORK_OPTIONS" :aria-label="`Jaringan ${index + 1}`" /></AppField>
            <AppField label="Akun" :error="err(`items.${index}.value`)"><AppInput v-model.trim="item.value" maxlength="190" :placeholder="NETWORK_HINT[item.network]" :invalid="!!err(`items.${index}.value`)" /></AppField>
          </div>
        </template>
      </ItemsEditor>
    </template>

    <template v-else-if="b.type === 'product'">
      <AppField label="Nomor WhatsApp penerima pesanan" :error="err('whatsapp')"><AppInput v-model.trim="b.data.whatsapp" maxlength="32" inputmode="tel" placeholder="0812…" :invalid="!!err('whatsapp')" /></AppField>
      <AppField label="Pesan otomatis" :hint="'{produk} diganti nama produk; harga ditambahkan otomatis.'"><AppInput v-model="b.data.message" maxlength="200" :placeholder="PRODUCT_MESSAGE" /></AppField>
      <AppField label="Teks tombol"><AppInput v-model="b.data.button" maxlength="30" :placeholder="PRODUCT_BUTTON" /></AppField>
      <ItemsEditor v-model="b.data.items" noun="produk" :max="MAX_ITEMS" :error="err('items')" :create="() => newItem('product')" :title="(it, i) => it.name || `Produk ${i + 1}`">
        <template #default="{ item, index }">
          <AppField label="Nama produk" :error="err(`items.${index}.name`)"><AppInput v-model="item.name" maxlength="60" :invalid="!!err(`items.${index}.name`)" /></AppField>
          <div class="grid gap-3 sm:grid-cols-2">
            <AppField label="Harga (Rp, opsional)" :error="err(`items.${index}.price`)"><AppInput v-model.trim="item.price" inputmode="numeric" maxlength="11" placeholder="150000" :invalid="!!err(`items.${index}.price`)" /></AppField>
            <AppField label="Keterangan (opsional)"><AppInput v-model="item.note" maxlength="120" /></AppField>
          </div>
          <ImageInput v-model="item.image" :profile-id="profileId" label="Foto produk" compact :error="err(`items.${index}.image`)" />
        </template>
      </ItemsEditor>
    </template>

    <template v-else-if="b.type === 'faq'">
      <ItemsEditor v-model="b.data.items" noun="pertanyaan" :max="MAX_FAQ" :error="err('items')" :create="() => newItem('faq')" :title="(it, i) => it.q || `Pertanyaan ${i + 1}`">
        <template #default="{ item, index }">
          <AppField label="Pertanyaan" :error="err(`items.${index}.q`)"><AppInput v-model="item.q" maxlength="120" :invalid="!!err(`items.${index}.q`)" /></AppField>
          <AppField label="Jawaban" :error="err(`items.${index}.a`)"><AppTextarea v-model="item.a" maxlength="600" rows="3" :invalid="!!err(`items.${index}.a`)" /></AppField>
        </template>
      </ItemsEditor>
    </template>

    <template v-else-if="b.type === 'pricing'">
      <ItemsEditor v-model="b.data.items" noun="layanan" :max="MAX_ITEMS" :error="err('items')" :create="() => newItem('pricing')" :title="(it, i) => it.name || `Layanan ${i + 1}`">
        <template #default="{ item, index }">
          <AppField label="Nama layanan" :error="err(`items.${index}.name`)"><AppInput v-model="item.name" maxlength="80" :invalid="!!err(`items.${index}.name`)" /></AppField>
          <div class="grid gap-3 sm:grid-cols-2">
            <AppField label="Harga (Rp)" :error="err(`items.${index}.price`)" hint="Kosong = tampil &quot;Hubungi kami&quot;."><AppInput v-model="item.price" inputmode="numeric" maxlength="11" placeholder="150000" :invalid="!!err(`items.${index}.price`)" /></AppField>
            <AppField label="Satuan (opsional)"><AppInput v-model="item.unit" maxlength="20" placeholder="/jam, /sesi, /bulan" /></AppField>
          </div>
          <AppField label="Keterangan (opsional)"><AppInput v-model="item.note" maxlength="160" placeholder="mis. sudah termasuk revisi 2x" /></AppField>
        </template>
      </ItemsEditor>
    </template>

    <template v-else-if="b.type === 'hours'">
      <p v-if="err('days')" class="text-sm text-danger" role="alert">{{ err('days') }}</p>
      <div class="grid gap-2">
        <div v-for="(d, i) in b.data.days" :key="i" class="grid grid-cols-[4.5rem_1fr] items-center gap-x-3 gap-y-1">
          <span class="text-sm font-medium">{{ DAYS[i] }}</span>
          <div class="flex flex-wrap items-center gap-2">
            <AppToggle v-model="d.closed" label="Libur" />
            <template v-if="!d.closed">
              <AppDatePicker v-model="d.open" type="time" compact class="!w-28" :aria-label="`Buka ${DAYS[i]}`" :clearable="false" />
              <span class="text-muted" aria-hidden="true">–</span>
              <AppDatePicker v-model="d.close" type="time" compact class="!w-28" :aria-label="`Tutup ${DAYS[i]}`" :clearable="false" />
            </template>
          </div>
          <p v-if="err(`days.${i}`)" class="col-span-2 text-sm text-danger" role="alert">{{ err(`days.${i}`) }}</p>
        </div>
      </div>
      <AppField label="Catatan (opsional)"><AppInput v-model="b.data.note" maxlength="120" placeholder="mis. Tutup di hari libur nasional" /></AppField>
    </template>

    <template v-else-if="b.type === 'testimonial'">
      <ItemsEditor v-model="b.data.items" noun="testimoni" :max="MAX_ITEMS" :error="err('items')" :create="() => newItem('testimonial')" :title="(it, i) => it.name || `Testimoni ${i + 1}`">
        <template #default="{ item, index }">
          <div class="grid gap-3 sm:grid-cols-2">
            <AppField label="Nama" :error="err(`items.${index}.name`)"><AppInput v-model="item.name" maxlength="60" :invalid="!!err(`items.${index}.name`)" /></AppField>
            <AppField label="Peran (opsional)"><AppInput v-model="item.role" maxlength="60" placeholder="mis. Pemilik usaha" /></AppField>
          </div>
          <AppField label="Testimoni" :error="err(`items.${index}.quote`)"><AppTextarea v-model="item.quote" maxlength="300" rows="3" :invalid="!!err(`items.${index}.quote`)" /></AppField>
        </template>
      </ItemsEditor>
    </template>

    <template v-else-if="b.type === 'countdown'">
      <AppField label="Judul (opsional)"><AppInput v-model="b.data.label" maxlength="60" placeholder="mis. Promo berakhir dalam" /></AppField>
      <AppField label="Tanggal & jam (WIB)" :error="err('target')" :hint="b.data.target && !countdownTarget(b.data.target) ? 'Tanggal belum valid.' : undefined">
        <AppDatePicker v-model="b.data.target" type="datetime" :invalid="!!err('target')" />
      </AppField>
      <AppField label="Teks setelah waktu habis"><AppInput v-model="b.data.ended" maxlength="80" :placeholder="COUNTDOWN_ENDED" /></AppField>
    </template>

    <template v-else-if="b.type === 'divider'">
      <AppSegmented v-model="b.data.style" label="Jenis pemisah" :options="[{ value: 'line', label: 'Garis' }, { value: 'space', label: 'Jarak kosong' }]" />
    </template>

    <template v-else-if="b.type === 'save_contact'">
      <AppField label="Teks tombol"><AppInput v-model="b.data.label" maxlength="40" :placeholder="SAVE_LABEL" /></AppField>
      <p class="text-sm text-muted">Pengunjung langsung diarahkan ke "Tambah kontak" di HP-nya — nama, nomor, email, dan perusahaan sudah terisi.</p>
    </template>

    <p v-else-if="b.type === 'contacts'" class="text-sm text-muted">Menampilkan daftar dari <b class="text-fg">Kontak & tautan</b> di pengaturan halaman, dengan gaya "Tampilan tautan".</p>

    <template v-else-if="b.type === 'form'">
      <AppButton v-if="b.id" variant="secondary" class="w-fit" :to="`/forms/${b.id}/responses`"><Inbox class="size-5" /> Lihat jawaban</AppButton>
      <p v-else class="text-sm text-muted">Simpan dulu untuk melihat jawaban formulir ini.</p>
      <AppField label="Teks tombol" :error="err('label')"><AppInput v-model="b.data.label" maxlength="40" placeholder="mis. Ajak Kolaborasi" :invalid="!!err('label')" /></AppField>
      <AppField label="Judul formulir (opsional)"><AppInput v-model="b.data.title" maxlength="80" :placeholder="b.data.label || 'Sama dengan teks tombol'" /></AppField>
      <AppField label="Keterangan (opsional)"><AppTextarea v-model="b.data.description" maxlength="300" rows="2" placeholder="mis. Ceritakan kebutuhan Anda, saya balas maks. 1×24 jam." /></AppField>
      <div class="grid gap-2">
        <span class="label">Kontak pengirim (selalu diminta)</span>
        <AppSegmented v-model="b.data.contact" label="Kontak pengirim" :options="[{ value: 'both', label: 'WA atau email' }, { value: 'whatsapp', label: 'WhatsApp' }, { value: 'email', label: 'Email' }]" />
        <span class="text-sm text-muted">Nama selalu wajib. Jawaban masuk ke <b class="text-fg">Koneksi</b> & Anda mendapat notifikasi.</span>
      </div>

      <div class="grid gap-2">
        <span class="label">Pertanyaan ({{ b.data.fields.length }}/{{ MAX_FIELDS }})</span>
        <p v-if="err('fields')" class="text-sm text-danger" role="alert">{{ err('fields') }}</p>
        <ol class="grid grid-cols-1 gap-2" aria-label="Urutan pertanyaan">
          <li v-for="(f, k) in b.data.fields" :key="f.id || f.key"
            :class="['grid grid-cols-1 gap-3 rounded-md border bg-surface-2 p-3',
              overField === k ? 'border-t-accent border-t-2' : 'border-line']"
            draggable="true"
            @dragstart="(e) => { dragFromField = k; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(k)) }"
            @dragover.prevent="overField = k"
            @dragleave="overField = overField === k ? null : overField"
            @drop.prevent="dropField(k)"
            @dragend="dragFromField = null; overField = null">
            <div class="flex items-center gap-1">
              <span class="grid h-9 w-5 flex-none cursor-grab place-items-center text-muted" aria-hidden="true" title="Seret untuk mengurutkan"><GripVertical class="size-4" /></span>
              <span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ k + 1 }}. {{ f.label || 'Pertanyaan baru' }}</span>
              <AppButton variant="ghost" icon class="!min-h-9 !w-9" :disabled="k === 0" aria-label="Naikkan pertanyaan" @click="moveField(k, -1)"><ArrowUp class="size-4" /></AppButton>
              <AppButton variant="ghost" icon class="!min-h-9 !w-9" :disabled="k === b.data.fields.length - 1" aria-label="Turunkan pertanyaan" @click="moveField(k, 1)"><ArrowDown class="size-4" /></AppButton>
              <AppButton variant="ghost" icon class="!min-h-9 !w-9" aria-label="Hapus pertanyaan" @click="b.data.fields.splice(k, 1)"><X class="size-4" /></AppButton>
            </div>
            <AppField label="Pertanyaan" :error="err(`fields.${k}.label`)"><AppInput v-model="f.label" maxlength="80" placeholder="mis. Nama brand" :invalid="!!err(`fields.${k}.label`)" /></AppField>
            <AppField label="Jenis isian"><AppSelect :model-value="f.type" :options="FIELD_OPTIONS" :searchable="false" :aria-label="`Jenis isian ${k + 1}`" @update:model-value="(v) => setFieldType(f, v)" /></AppField>
            <AppField v-if="hasOptions(f.type)" label="Pilihan (satu per baris)" :error="err(`fields.${k}.options`)">
              <AppTextarea :model-value="f.options.join('\n')" rows="3" :invalid="!!err(`fields.${k}.options`)" placeholder="Endorse&#10;Review&#10;Event" @update:model-value="(v) => (f.options = v.split('\n'))" />
            </AppField>
            <AppField v-else-if="f.type !== 'date'" label="Contoh isian (opsional)"><AppInput v-model="f.placeholder" maxlength="80" /></AppField>
            <AppCheckbox v-model="f.required">Wajib dijawab</AppCheckbox>
          </li>
        </ol>
        <AppButton v-if="b.data.fields.length < MAX_FIELDS" variant="secondary" class="w-fit" @click="addField"><Plus class="size-5" /> Tambah pertanyaan</AppButton>
        <p class="text-sm text-muted">Mengubah atau menghapus pertanyaan tidak menghapus jawaban lama.</p>
      </div>

      <AppField label="Pesan setelah terkirim (opsional)"><AppInput v-model="b.data.success" maxlength="200" :placeholder="FORM_SUCCESS" /></AppField>
      <AppSegmented v-model="b.data.style" label="Gaya tombol" :options="STYLE" />

      <section class="grid gap-3 rounded-md border border-line p-3" aria-label="Balasan otomatis">
        <div class="flex items-center gap-2"><MailCheck class="size-4 flex-none text-accent-text" aria-hidden="true" /><span class="font-semibold">Balasan otomatis</span></div>
        <PlanLock v-if="replyLock" inline text="Email balasan otomatis ke pengisi" :unlock="replyLock" />
        <AppToggle v-if="!replyLock || b.data.autoreply.enabled" v-model="b.data.autoreply.enabled">Kirim email balasan ke pengisi formulir</AppToggle>
        <p v-if="err('autoreply.enabled')" class="text-sm text-danger" role="alert">{{ err('autoreply.enabled') }}</p>
        <p v-if="err('autoreply')" class="text-sm text-danger" role="alert">{{ err('autoreply') }}</p>
        <template v-if="b.data.autoreply.enabled">
          <p v-if="b.data.contact === 'whatsapp'" class="text-sm text-warn" role="alert">Balasan dikirim lewat email — pilih "WA atau email" atau "Email" di Kontak pengirim.</p>
          <AppField label="Subjek email" :error="err('autoreply.subject')"><AppInput v-model="b.data.autoreply.subject" :maxlength="AUTOREPLY_SUBJECT" placeholder="mis. Terima kasih, pesan Anda sudah saya terima" :invalid="!!err('autoreply.subject')" /></AppField>
          <AppField label="Isi pesan" :hint="`Teks biasa, baris baru dipertahankan · ${(b.data.autoreply.body || '').length}/${AUTOREPLY_BODY}`" :error="err('autoreply.body')">
            <AppTextarea v-model="b.data.autoreply.body" :maxlength="AUTOREPLY_BODY" rows="6" :invalid="!!err('autoreply.body')" placeholder="Halo! Terima kasih sudah menghubungi saya. Saya akan membalas maks. 1×24 jam." />
          </AppField>
          <p class="text-sm text-muted">Hanya dikirim bila pengisi menulis email, maks. sekali per alamat per hari. Pengirim tampil sebagai nama Anda "via TapCard", dengan keterangan bahwa email dikirim karena mengisi formulir ini.</p>
        </template>
      </section>
    </template>

    <!-- jadwal tampil (semua jenis blok, Pro+) -->
    <section class="grid gap-3 border-t border-line pt-4" aria-label="Jadwal tampil">
      <div class="flex items-center gap-2"><Clock class="size-4 flex-none text-accent-text" aria-hidden="true" /><span class="font-semibold">Jadwal tampil</span></div>
      <PlanLock v-if="scheduleLock" inline text="Jadwal tampil blok" :unlock="scheduleLock" />
      <p class="text-sm text-muted">Kosongkan bila blok selalu tampil. Waktu dalam WIB; di luar jadwal, blok tidak dikirim ke pengunjung.</p>
      <AppField label="Mulai tampil" :error="schedErr('show_from')"><AppDatePicker v-model="b.show_from" type="datetime" :disabled="!!scheduleLock" :invalid="!!schedErr('show_from')" /></AppField>
      <AppField label="Berhenti tampil" :error="schedErr('show_until')" :hint="scheduleBad ? 'Waktu berakhir harus setelah waktu mulai.' : undefined"><AppDatePicker v-model="b.show_until" type="datetime" :disabled="!!scheduleLock" :invalid="!!schedErr('show_until') || scheduleBad" /></AppField>
      <p v-if="scheduleState(b)" :class="['text-sm', scheduleState(b) === 'live' ? 'text-ok' : 'text-warn']">{{ scheduleLabel(b) }} · {{ SCHEDULE_TEXT[scheduleState(b)] }}</p>
      <AppButton v-if="b.show_from || b.show_until" variant="ghost" class="w-fit" @click="b.show_from = ''; b.show_until = ''"><X class="size-4" /> Hapus jadwal</AppButton>
    </section>
  </div>
</template>
