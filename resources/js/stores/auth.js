import { defineStore } from 'pinia'
import { shareInflight } from '@/lib/inflight'
import { context } from '@/config'
import { authApi } from '@/api/auth'
import { meApi } from '@/api/workspace'
import { adminApi } from '@/api/admin'
import { ApiError } from '@/api/client'

const SNAPSHOT = 'tapcard:me'
const readSnapshot = () => { try { return JSON.parse(localStorage.getItem(SNAPSHOT) || 'null') } catch { return null } }
const writeSnapshot = (me) => { try { me ? localStorage.setItem(SNAPSHOT, JSON.stringify(me)) : localStorage.removeItem(SNAPSHOT) } catch { /* penyimpanan diblokir */ } }

let fetchShared = null

/** Sesi pengguna (workspace) atau staf (admin). `me` = null berarti tamu. */
export const useAuthStore = defineStore('auth', {
  state: () => ({ me: null, loaded: false, confirmingLogout: false, notMember: null, offline: false }),
  getters: {
    isLoggedIn: (s) => !!s.me,
    permissions: (s) => new Set(s.me?.permissions ?? []),
    workspace: (s) => s.me?.workspace ?? null,
    contactLabel: (s) => s.me?.workspace?.contact_label ?? 'Koneksi',
  },
  actions: {
    async load(force = false) {
      if (this.loaded && !force) return this.me
      // panggilan bersamaan (router guard + halaman) berbagi satu permintaan /api/me
      fetchShared ??= shareInflight(() => this.fetchMe())
      return fetchShared()
    },
    async fetchMe() {
      try {
        const res = context === 'admin' ? await adminApi.me() : await meApi.get()
        this.me = res.data
        this.notMember = null
        // salinan sesi terakhir (workspace saja): dipakai membuka Scan kartu saat tidak ada sinyal; dihapus saat keluar / sesi habis
        if (context !== 'admin') writeSnapshot(res.data)
      } catch (e) {
        if (context !== 'admin' && !(e instanceof ApiError) && readSnapshot()) {
          this.me = readSnapshot() // tanpa jaringan: tetap anggap masuk agar halaman offline (Scan) terbuka
          this.offline = true
          this.loaded = true
          return this.me
        }
        if (e instanceof ApiError) writeSnapshot(null)
        this.me = null
        // sudah login tetapi belum jadi anggota workspace perusahaan ini → pesan di halaman login
        this.notMember = e?.code === 'not_member' ? e.message : null
      }
      this.loaded = true
      return this.me
    },
    /** Izin dengan wildcard cakupan: `leads.view.*` cocok own/team/event/all. */
    can(permission) {
      if (permission.endsWith('.*')) {
        const prefix = permission.slice(0, -1)
        return [...this.permissions].some((p) => p.startsWith(prefix))
      }
      return this.permissions.has(permission)
    },
    /** Tombol "Keluar" di UI: tampilkan konfirmasi dulu (LogoutConfirm di App). */
    askLogout() {
      this.confirmingLogout = true
    },
    async logout() {
      await authApi.logout().catch(() => {})
      writeSnapshot(null)
      this.me = null
      window.location.href = '/login'
    },
    clear() {
      this.me = null
      this.loaded = true
    },
  },
})
