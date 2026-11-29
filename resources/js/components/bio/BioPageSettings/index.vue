<script setup>
// Pengaturan halaman di builder bio (bukan per blok): identitas (dipakai bersama semua bio link kartu), tampilan halaman
// ini, kontak & tautan, serta privasi & bahasa. Mengubah objek `form`, `page`, dan `fields` milik editor secara langsung.
import { computed, ref } from 'vue'
import { Activity, Lock, Pencil, RotateCcw, Share2 } from 'lucide-vue-next'
import ImageInput from '@/components/bio/ImageInput/index.vue'
import { config } from '@/config'
import { useAuthStore } from '@/stores/auth'
import AppField from '@/components/ui/AppField/index.vue'
import AppInput from '@/components/ui/AppInput/index.vue'
import AppSegmented from '@/components/ui/AppSegmented/index.vue'
import AppSelect from '@/components/ui/AppSelect/index.vue'
import AppTextarea from '@/components/ui/AppTextarea/index.vue'
import AppToggle from '@/components/ui/AppToggle/index.vue'
import ContactFieldsEditor from '@/components/profile/ContactFieldsEditor/index.vue'
import PlanLock from '@/components/billing/PlanLock/index.vue'
import { themeStyle } from '@/lib/bioTheme'
import { initials } from '@/lib/format'

const fields = defineModel('fields', { type: Array, required: true })
const props = defineProps({
  form: { type: Object, required: true },
  page: { type: Object, required: true },
  profile: { type: Object, required: true },
  catalog: { type: Object, required: true },
  contactCatalog: { type: Object, default: null },
  profileId: { type: String, required: true },
  errors: { type: Object, default: () => ({}) },
  plan: { type: Object, default: null },
})
const emit = defineEmits(['upload'])
const tab = ref('look')
const TABS = [{ value: 'look', label: 'Tampilan' }, { value: 'identity', label: 'Identitas' }, { value: 'contacts', label: 'Kontak' }, { value: 'more', label: 'Lainnya' }]
const LAYOUT = [
  { key: 'header', label: 'Header', options: [{ value: 'center', label: 'Tengah' }, { value: 'left', label: 'Kiri' }, { value: 'cover', label: 'Sampul' }] },
  { key: 'avatar', label: 'Bentuk foto', options: [{ value: 'circle', label: 'Bulat' }, { value: 'rounded', label: 'Membulat' }, { value: 'square', label: 'Kotak' }] },
  { key: 'corners', label: 'Sudut tombol', options: [{ value: 'rounded', label: 'Membulat' }, { value: 'sharp', label: 'Tajam' }, { value: 'pill', label: 'Kapsul' }] },
  { key: 'button', label: 'Tombol utama', options: [{ value: 'solid', label: 'Penuh' }, { value: 'outline', label: 'Garis' }] },
  { key: 'links', label: 'Tampilan tautan', options: [{ value: 'list', label: 'Daftar' }, { value: 'buttons', label: 'Tombol' }, { value: 'grid', label: 'Grid' }] },
]
const FONTS = [{ value: 'Syne', label: 'Syne' }, { value: 'IBM Plex Sans', label: 'Plex Sans' }, { value: 'IBM Plex Mono', label: 'Plex Mono' }]
const custom = () => props.plan?.theme_custom !== false
// Gratis: hanya tema bawaan (Onyx) + tema yang sudah tersimpan; pilihan tema mulai Basic
const presetLocked = (key) => props.plan?.theme_presets === false && key !== 'onyx' && key !== savedPreset
const savedPreset = props.page.theme?.preset
const presetOf = (key) => props.catalog.presets.find((p) => p.key === key)
const auth = useAuthStore()
const seoLock = computed(() => (auth.workspace?.locked && 'pixel_seo' in auth.workspace.locked ? (auth.workspace.locked.pixel_seo ?? { name: 'Pro+' }) : null))
const shareHost = computed(() => { try { return new URL(config.resolverUrl).host } catch { return 'tap' } })
</script>

<template>
  <div class="grid gap-5">
    <AppSegmented v-model="tab" label="Bagian pengaturan" :options="TABS" class="w-full [&>*]:flex-1" />

    <div v-if="tab === 'look'" class="grid gap-5">
      <AppField label="Nama bio link ini" hint="Hanya untuk Anda, mis. Kerja, Pameran, Personal." :error="errors.name?.[0]">
        <AppInput v-model="page.name" maxlength="40" :invalid="!!errors.name" />
      </AppField>
      <div class="grid gap-2">
        <span class="label">Tema</span>
        <PlanLock v-if="plan?.theme_presets === false" inline text="Pilihan tema" :unlock="plan.unlock?.theme_presets" />
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-3 2xl:grid-cols-4">
          <button
            v-for="p in catalog.presets"
            :key="p.key"
            type="button"
            :disabled="presetLocked(p.key)"
            :aria-pressed="page.theme.preset === p.key"
            class="grid cursor-pointer gap-2 rounded-md border border-line p-1.5 text-left text-sm aria-pressed:border-accent aria-pressed:outline-2 aria-pressed:outline-accent disabled:cursor-not-allowed disabled:opacity-50"
            @click="Object.assign(page.theme, { preset: p.key, accent: null })"
          >
            <span :data-theme="p.mode" :style="themeStyle(p)" class="grid h-14 content-between rounded-sm bg-bg p-2 text-fg">
              <span class="font-display text-base leading-none font-bold">Aa</span>
              <span class="flex gap-1"><span class="h-2 w-8 rounded-full bg-accent"></span><span class="h-2 w-4 rounded-full bg-line-strong"></span></span>
            </span>
            <span class="flex items-center gap-1 px-1 font-medium">{{ p.name }}<Lock v-if="presetLocked(p.key)" class="size-3.5 text-muted" aria-hidden="true" /></span>
          </button>
        </div>
      </div>

      <div class="grid gap-2">
        <span class="label flex items-center gap-1.5">Warna aksen <Lock v-if="!custom()" class="size-3.5" aria-hidden="true" /></span>
        <PlanLock v-if="!custom()" inline text="Warna & font bebas" :unlock="plan.unlock?.theme_custom ?? { name: plan.upgrade }" />
        <div class="flex flex-wrap gap-2">
          <button type="button" :disabled="!custom()" :aria-pressed="!page.theme.accent" class="inline-flex h-9 cursor-pointer items-center gap-1 rounded-full border border-line px-3 text-sm aria-pressed:border-accent aria-pressed:text-accent-text disabled:cursor-not-allowed disabled:opacity-50" @click="page.theme.accent = null">
            <RotateCcw class="size-4" /> Bawaan
          </button>
          <button
            v-for="a in catalog.accents"
            :key="a"
            type="button"
            :title="a"
            :disabled="!custom()"
            :aria-label="`Aksen ${a}`"
            :aria-pressed="page.theme.accent === a"
            class="size-9 cursor-pointer rounded-full border border-line-strong aria-pressed:outline-2 aria-pressed:outline-offset-2 aria-pressed:outline-accent disabled:cursor-not-allowed disabled:opacity-40"
            :style="{ background: `var(--color-${a})` }"
            @click="page.theme.accent = a"
          ></button>
        </div>
        <p v-if="page.theme.accent && presetOf(page.theme.preset)?.accent_vars[page.theme.accent]?.accent !== page.theme.accent" class="text-sm text-muted">
          Warna ini terlalu mirip dengan latar, jadi tombol memakai warna teks agar tetap terbaca.
        </p>
        <p v-if="errors['theme.accent']" class="text-sm text-danger" role="alert">{{ errors['theme.accent'][0] }}</p>
      </div>

      <div class="grid gap-4">
        <div v-for="o in LAYOUT" :key="o.key" class="grid gap-2">
          <span class="label">{{ o.label }}</span>
          <AppSegmented v-model="page.theme[o.key]" :label="o.label" :options="o.options" class="flex-wrap" />
        </div>
        <div class="grid gap-2">
          <span class="label flex items-center gap-1.5">Font nama <Lock v-if="!custom()" class="size-3.5" aria-hidden="true" /></span>
          <AppSegmented v-if="custom()" v-model="page.theme.font" label="Font nama" :options="FONTS" class="flex-wrap" />
          <PlanLock v-else inline :text="`${page.theme.font} · font lain`" :unlock="plan.unlock?.theme_custom ?? { name: plan.upgrade }" />
          <p v-if="errors['theme.font']" class="text-sm text-danger" role="alert">{{ errors['theme.font'][0] }}</p>
        </div>
      </div>
      <AppToggle :model-value="page.theme.decoration === 'rings'" @update:model-value="(v) => (page.theme.decoration = v ? 'rings' : 'none')">Hiasan cincin sinyal di header</AppToggle>
    </div>

    <div v-else-if="tab === 'identity'" class="grid gap-4">
      <p class="text-sm text-muted">Foto, nama, dan bio dipakai bersama oleh semua bio link kartu ini.</p>
      <div class="flex flex-wrap items-center gap-4">
        <img v-if="profile.avatar_url" :src="profile.avatar_url" alt="Foto profil" class="size-20 flex-none rounded-full object-cover" />
        <span v-else class="grid size-20 flex-none place-items-center rounded-full bg-surface-2 font-display text-[28px] font-semibold text-muted">{{ initials(form.display_name) }}</span>
        <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-line-strong px-5 font-semibold hover:bg-surface-2">
          <Pencil class="size-5" /> Ganti foto
          <input class="sr-only" type="file" accept="image/jpeg,image/png,image/webp" @change="(e) => emit('upload', e)" />
        </label>
      </div>
      <AppField label="Nama tampil" :error="errors.display_name?.[0]"><AppInput v-model="form.display_name" maxlength="120" required /></AppField>
      <AppField label="Jabatan"><AppInput v-model="form.title" maxlength="120" /></AppField>
      <AppField label="Perusahaan"><AppInput v-model="form.company" maxlength="120" /></AppField>
      <AppField label="Bio" :hint="`${form.bio.length}/500`"><AppTextarea v-model="form.bio" maxlength="500" rows="4" /></AppField>
    </div>

    <div v-else-if="tab === 'contacts'" class="grid gap-3">
      <p class="text-sm text-muted">Dipakai bersama semua bio link dan ikut tersimpan lewat tombol "Simpan ke Kontak HP". Tampil di halaman lewat blok <b class="text-fg">Kontak & tautan</b>.</p>
      <ContactFieldsEditor v-if="contactCatalog" v-model="fields" :catalog="contactCatalog" :profile-id="profileId" :errors="errors" />
    </div>

    <div v-else class="grid gap-4">
      <AppField label="Bahasa bio"><AppSelect v-model="form.locale" :options="[{ value: 'id', label: 'Indonesia' }, { value: 'en', label: 'English' }]" /></AppField>
      <AppToggle v-model="form.show_exchange_form">Tampilkan tombol Tukar Kontak</AppToggle>
      <AppToggle v-model="form.is_indexable">Izinkan mesin pencari mengindeks bio ini</AppToggle>

      <!-- Pixel & SEO (Pro+): teks biasa & ID saja; snippet resmi dipasang TapCard -->
      <section class="grid gap-4 border-t border-line pt-4" aria-labelledby="seo-h">
        <div class="grid gap-1">
          <span id="seo-h" class="flex items-center gap-2 font-semibold"><Share2 class="size-4 text-accent-text" aria-hidden="true" /> SEO & pratinjau tautan</span>
          <span class="text-sm text-muted">Tampil saat tautan dibagikan di WhatsApp, media sosial, dan di hasil mesin pencari.</span>
        </div>
        <PlanLock v-if="seoLock" inline text="Judul, deskripsi & gambar pratinjau sendiri" :unlock="seoLock" />
        <AppField label="Judul" :hint="`${form.seo_title.length}/70 · kosongkan = nama & jabatan`" :error="errors.seo_title?.[0]">
          <AppInput v-model="form.seo_title" maxlength="70" :disabled="!!seoLock" :placeholder="form.display_name" :invalid="!!errors.seo_title" />
        </AppField>
        <AppField label="Deskripsi" :hint="`${form.seo_description.length}/200 · kosongkan = bio`" :error="errors.seo_description?.[0]">
          <AppTextarea v-model="form.seo_description" maxlength="200" rows="3" :disabled="!!seoLock" :invalid="!!errors.seo_description" />
        </AppField>
        <div class="grid gap-2">
          <span class="label">Gambar pratinjau</span>
          <ImageInput v-if="!seoLock" v-model="form.seo_image" :profile-id="profileId" label="Unggah gambar (1200 × 630)" :error="errors.seo_image?.[0]" />
          <span v-else class="text-sm text-muted">Bawaan: foto profil.</span>
        </div>
        <!-- pratinjau kartu tautan -->
        <div class="grid overflow-hidden rounded-md border border-line bg-surface-2" aria-label="Pratinjau tautan saat dibagikan">
          <img v-if="form.seo_image?.url || profile.avatar_url" :src="form.seo_image?.url || profile.avatar_url" alt="" class="aspect-[1200/630] w-full object-cover" />
          <div class="grid gap-0.5 p-3">
            <span class="truncate text-xs text-muted">{{ shareHost }}</span>
            <span class="line-clamp-2 font-semibold [overflow-wrap:anywhere]">{{ form.seo_title || form.display_name }}</span>
            <span class="line-clamp-2 text-sm text-muted [overflow-wrap:anywhere]">{{ form.seo_description || form.bio || `Simpan kontak ${form.display_name} dengan satu ketukan.` }}</span>
          </div>
        </div>
      </section>

      <section class="grid gap-4 border-t border-line pt-4" aria-labelledby="px-h">
        <div class="grid gap-1">
          <span id="px-h" class="flex items-center gap-2 font-semibold"><Activity class="size-4 text-accent-text" aria-hidden="true" /> Pixel & analitik</span>
          <span class="text-sm text-muted">Isi ID saja — kode resmi Meta & Google dipasang otomatis oleh TapCard di halaman kartu ini.</span>
        </div>
        <PlanLock v-if="seoLock" inline text="Meta Pixel & Google Analytics 4" :unlock="seoLock" />
        <AppField label="Meta Pixel ID" hint="15–16 angka, dari Meta Events Manager." :error="errors.meta_pixel_id?.[0]">
          <AppInput v-model.trim="form.meta_pixel_id" inputmode="numeric" maxlength="16" placeholder="123456789012345" :disabled="!!seoLock" :invalid="!!errors.meta_pixel_id || (!!form.meta_pixel_id && !/^\d{15,16}$/.test(form.meta_pixel_id))" autocomplete="off" spellcheck="false" />
        </AppField>
        <AppField label="Google Analytics 4 — Measurement ID" hint="Bentuk G-XXXXXXXXXX, dari Admin › Aliran data." :error="errors.ga4_id?.[0]">
          <AppInput v-model.trim="form.ga4_id" maxlength="14" placeholder="G-ABC123XYZ9" :disabled="!!seoLock" :invalid="!!errors.ga4_id || (!!form.ga4_id && !/^G-[A-Z0-9]{6,12}$/i.test(form.ga4_id))" autocomplete="off" spellcheck="false" />
        </AppField>
        <p v-if="!form.is_indexable" class="text-sm text-muted">Bio ini tidak diindeks mesin pencari (pengaturan di atas); pixel & pratinjau tautan tetap berjalan.</p>
      </section>
    </div>
  </div>
</template>
