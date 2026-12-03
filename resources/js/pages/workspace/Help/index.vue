<script setup>
// Pusat bantuan: jalan cepat ke tiket, status layanan & WhatsApp, plus jawaban pertanyaan yang paling sering muncul.
import { computed, onMounted, ref } from 'vue'
import { CircleHelp, ExternalLink, LifeBuoy, MessageCircle, Plus, Radio, Route } from 'lucide-vue-next'
import { useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton/index.vue'
import AppPanel from '@/components/ui/AppPanel/index.vue'
import PageHeader from '@/components/common/PageHeader/index.vue'
import { ticketsApi } from '@/api/workspace'
import { config } from '@/config'
import { useTour } from '@/composables/useTour'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()
const tour = useTour()
const open = ref(null)
async function replayTour() {
  await tour.reset('dashboard')
  router.push({ name: 'dashboard', query: { tour: '1' } })
}
const ordering = computed(() => auth.me?.features?.card_ordering ?? { open: true })
const wa = computed(() => (config.salesWhatsappWorkspace ? `https://wa.me/${config.salesWhatsappWorkspace}` : null))
onMounted(async () => { open.value = (await ticketsApi.list({ status: 'open', per_page: 10 }).catch(() => null))?.meta?.total ?? null })

const FAQ = computed(() => [
  { q: 'Kartu NFC saya tidak terbaca di ponsel.', a: 'Tempelkan kartu ke bagian belakang atas ponsel (iPhone: dekat kamera; Android: dekat logo NFC), lepas casing logam yang tebal, dan pastikan NFC aktif. Bila tetap gagal, buat tiket dengan menyebut tipe ponsel dan nama kartunya.' },
  { q: 'Bagaimana cara mengaktifkan kartu fisik yang baru tiba?', a: 'Tempelkan kartu ke ponsel Anda. Kartu dari pesanan Anda sudah tertaut ke akun, jadi tidak perlu kode. Kartu hasil beli di acara memakai kode aktivasi yang tercetak.' },
  { q: 'Bagaimana mengubah isi atau tautan profil bio saya?', a: 'Buka menu Kartu, pilih kartu, lalu Edit bio link. Perubahan langsung tampil di profil tanpa mengganti kartu.' },
  { q: 'Saya sudah membayar tetapi status masih "Menunggu".', a: 'Konfirmasi dari gateway biasanya masuk dalam hitungan menit; halaman pesanan memperbarui diri otomatis. Jangan membayar dua kali. Bila lebih dari 15 menit belum berubah, tim kami otomatis diberi tahu — atau buat tiket dengan nomor pesanan.' },
  { q: 'Di mana nomor resi dan status produksi pesanan saya?', a: 'Buka Pesanan lalu pilih pesanan. Halamannya menampilkan antrian, tahap cetak, encode NFC, QC, dan nomor resi begitu pesanan dikirim.' },
  { q: 'Bisakah pesanan dibatalkan atau desainnya diubah?', a: 'Pesanan yang belum dibayar bisa dibatalkan dari halaman pesanan. Setelah dipesan, desain terkunci supaya sama dengan yang dicetak; gandakan desain di Design Studio untuk membuat versi baru.' },
  { q: 'Bagaimana mengganti atau memperpanjang paket?', a: 'Buka Paket & tagihan, pilih paket dan masa aktif, lalu bayar lewat QRIS. Fitur paket baru aktif begitu pembayaran terkonfirmasi.' },
  { q: ordering.value.open ? 'Apakah saya bisa memesan kartu fisik?' : 'Kenapa pemesanan kartu fisik ditutup?', a: ordering.value.open ? 'Bisa. Buka Pesanan lalu Keranjang & pesan, pilih desain yang siap cetak, isi pengiriman, dan bayar.' : 'Pemesanan kartu fisik sedang ditutup sementara. Kartu digital online dan bio link tetap bisa dipakai seperti biasa; kami umumkan begitu pemesanan dibuka lagi.' },
])
</script>

<template>
  <PageHeader eyebrow="Layanan" title="Bantuan">
    <AppButton variant="secondary" @click="replayTour"><Route class="size-5" aria-hidden="true" /> Ulangi tur</AppButton>
    <AppButton to="/tickets/new"><Plus class="size-5" aria-hidden="true" /> Buat tiket</AppButton>
  </PageHeader>
  <p class="max-w-prose text-muted">Temukan jawaban cepat di bawah. Kalau belum ketemu, kirim tiket — tim kami membalas di aplikasi dan lewat email.</p>

  <div class="grid gap-3 sm:grid-cols-3">
    <RouterLink to="/tickets" class="grid gap-1 rounded-md border border-line bg-surface p-4 text-fg no-underline hover:bg-surface-2">
      <LifeBuoy class="size-5 text-accent-text" aria-hidden="true" />
      <span class="font-semibold">Tiket saya</span>
      <span class="text-sm text-muted">{{ open === null ? 'Lihat percakapan dengan tim' : open ? `${open} tiket masih terbuka` : 'Tidak ada tiket terbuka' }}</span>
    </RouterLink>
    <a v-if="config.statusUrl" :href="config.statusUrl" target="_blank" rel="noopener noreferrer" class="grid gap-1 rounded-md border border-line bg-surface p-4 text-fg no-underline hover:bg-surface-2">
      <Radio class="size-5 text-accent-text" aria-hidden="true" />
      <span class="flex items-center gap-1.5 font-semibold">Status layanan <ExternalLink class="size-3.5 text-muted" aria-hidden="true" /></span>
      <span class="text-sm text-muted">Cek apakah ada gangguan atau pemeliharaan</span>
    </a>
    <a v-if="wa" :href="wa" target="_blank" rel="noopener noreferrer" class="grid gap-1 rounded-md border border-line bg-surface p-4 text-fg no-underline hover:bg-surface-2">
      <MessageCircle class="size-5 text-accent-text" aria-hidden="true" />
      <span class="flex items-center gap-1.5 font-semibold">WhatsApp <ExternalLink class="size-3.5 text-muted" aria-hidden="true" /></span>
      <span class="text-sm text-muted">Untuk pertanyaan singkat; kendala teknis lebih baik lewat tiket</span>
    </a>
  </div>

  <AppPanel title="Pertanyaan yang sering muncul">
    <div class="grid divide-y divide-line">
      <details v-for="f in FAQ" :key="f.q" class="group py-1">
        <summary class="flex min-h-11 cursor-pointer list-none items-center gap-3 py-2 font-medium [&::-webkit-details-marker]:hidden">
          <CircleHelp class="size-5 flex-none text-muted group-open:text-accent-text" aria-hidden="true" />
          <span class="flex-1">{{ f.q }}</span>
        </summary>
        <p class="pb-3 pl-8 text-muted">{{ f.a }}</p>
      </details>
    </div>
  </AppPanel>
</template>
