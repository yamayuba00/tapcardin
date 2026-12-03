import { computed, nextTick } from 'vue'
import { meApi } from '@/api/workspace'
import { buildSteps, selector, tourKeys } from '@/lib/tour'
import { startTour } from '@/lib/tourRunner'
import { useAuthStore } from '@/stores/auth'

const visible = (el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden'
/** Elemen pertama yang benar-benar tampil (sidebar desktop atau tab ponsel memakai kunci yang sama). */
const firstVisible = (key) => [...document.querySelectorAll(selector(key))].find(visible)

let running = false

/** Tur produk: mulai otomatis sekali per pengguna (status di server), atau dipicu ulang dari halaman Bantuan. */
export function useTour() {
  const auth = useAuthStore()
  const orderingOpen = computed(() => auth.me?.features?.card_ordering?.open ?? true)

  async function save(name, status) {
    try {
      const res = await meApi.saveTour(name, status)
      auth.me = { ...auth.me, tour: res.data }
    } catch { /* gagal menyimpan: tur tampil lagi di kunjungan berikutnya, tidak mengganggu */ }
  }

  /** @returns {Promise<boolean>} true bila tur benar-benar dimulai */
  async function run(name = 'dashboard') {
    if (running) return false
    await nextTick()
    const present = new Set(tourKeys(name).filter((k) => firstVisible(k)))
    const steps = buildSteps(name, { name: auth.me?.name, orderingOpen: orderingOpen.value, present })
    if (steps.length < 2) return false // tidak ada yang bisa ditunjukkan
    // kunci yang sama dipakai sidebar (tersembunyi di ponsel) dan tab bawah: Driver.js harus diberi elemen yang terlihat, bukan selector
    const targets = steps.map((s) => ({ ...s, element: s.element ? () => firstVisible(s.key) : null }))
    running = true
    try {
      await startTour(targets, (status) => { running = false; save(name, status) })
    } catch {
      running = false
    }

    return true
  }

  /** Pertama kali masuk: tampilkan tur setelah halaman tenang sejenak. */
  function startIfDue(name = 'dashboard') {
    if (!auth.me?.id || auth.me.tour?.[name]) return
    setTimeout(() => { if (!auth.me?.tour?.[name]) run(name) }, 1200)
  }

  /** Dari Bantuan: hapus status lalu buka lagi di Beranda. */
  async function reset(name = 'dashboard') {
    await save(name, 'reset')
  }

  return { run, startIfDue, reset }
}
