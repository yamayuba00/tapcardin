import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { billingApi } from '@/api/workspace'
import { useNotificationStore } from '@/stores/notifications'
import { payState, secondsLeft } from '@/lib/countdown'

/**
 * Pantau satu tagihan: hitung mundur ke `expires_at` (jam server) dan — bila `poll()` true — tanya status ke gateway
 * tiap 4 detik selama masih menunggu. Berhenti saat lunas/kedaluwarsa/keluar halaman; jeda saat tab tidak terlihat.
 * @param {import('vue').Ref<object|null>} inv invoice (diperbarui di tempat)
 * @param {() => boolean} poll
 */
export function usePaymentWatch(inv, poll = () => true) {
  const now = ref(Date.now())
  let fetchedAt = Date.now()
  watch(() => inv.value?.server_now, () => (fetchedAt = Date.now()))

  const left = computed(() => (inv.value ? secondsLeft(inv.value.expires_at, inv.value.server_now, fetchedAt, now.value) : null))
  const state = computed(() => (inv.value ? payState(inv.value.status, left.value) : null))

  const tick = setInterval(() => (now.value = Date.now()), 1000)
  let busy = false
  // pembayaran sudah dilaporkan gateway → tetap dipantau walau batas bayar kita lewat (kabar lunas bisa terlambat)
  const watching = () => state.value === 'pending' || !!inv.value?.payment_pending
  async function check() {
    if (busy || !inv.value) return
    busy = true
    try {
      inv.value = { ...inv.value, ...(await billingApi.check(inv.value.id, true)).data }
    } catch { /* coba lagi di putaran berikutnya */ } finally {
      busy = false
    }
  }
  // segera tanya begitu invoice termuat (tidak menunggu 4 detik) — sekaligus menandai invoice "menunggu konfirmasi" di server
  let stopFirst = null
  stopFirst = watch(() => inv.value?.id, (id) => { if (id && poll()) { check(); stopFirst?.() } }, { immediate: true })
  const notifications = useNotificationStore()
  let beat = 0
  const timer = setInterval(() => {
    // realtime aktif: kabar lunas datang lewat siaran, polling hanya cadangan (tiap 3 putaran = 12 dtk)
    if (document.hidden || !watching() || !poll() || (notifications.mode === 'realtime' && ++beat % 3)) return
    check()
  }, 4000)
  onBeforeUnmount(() => {
    clearInterval(tick)
    clearInterval(timer)
  })

  return { left, state }
}
