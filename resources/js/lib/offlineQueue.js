// Antrean offline sederhana (IndexedDB; cadangan memori bila IndexedDB diblokir). Dipakai Scan kartu: hasil scan
// disimpan di perangkat saat tidak ada sinyal, lalu dikirim berurutan begitu online. Tiap butir punya `id` unik yang
// dikirim sebagai client_id — server mengabaikan kiriman ulang yang sama (aman bila respons hilang di tengah jalan).

export const memoryAdapter = () => {
  const m = new Map()
  return { all: async () => [...m.values()], put: async (item) => void m.set(item.id, item), del: async (id) => void m.delete(id) }
}

export function idbAdapter(name = 'tapcard-offline', store = 'scans') {
  let dbp
  const db = () => (dbp ??= new Promise((resolve, reject) => {
    const req = indexedDB.open(name, 1)
    req.onupgradeneeded = () => req.result.createObjectStore(store, { keyPath: 'id' })
    req.onsuccess = () => resolve(req.result)
    req.onerror = () => reject(req.error)
  }))
  const run = async (mode, fn) => {
    const d = await db()
    return new Promise((resolve, reject) => {
      const tx = d.transaction(store, mode)
      const r = fn(tx.objectStore(store))
      tx.oncomplete = () => resolve(r?.result)
      tx.onerror = () => reject(tx.error)
    })
  }
  return {
    all: () => run('readonly', (s) => s.getAll()),
    put: (item) => run('readwrite', (s) => s.put(item)),
    del: (id) => run('readwrite', (s) => s.delete(id)),
  }
}

/**
 * @param {{all:()=>Promise<any[]>, put:(i:any)=>Promise<void>, del:(id:string)=>Promise<void>}} adapter
 */
export function createQueue(adapter) {
  let flushing = null
  return {
    async add(payload) {
      const item = { id: crypto.randomUUID(), at: new Date().toISOString(), payload }
      await adapter.put(item)
      return item
    },
    async list() {
      return (await adapter.all()).sort((a, b) => a.at.localeCompare(b.at))
    },
    async count() {
      return (await adapter.all()).length
    },
    /**
     * Kirim berurutan lewat `send(item)`. Gagal jaringan (isNetworkError) → berhenti, butir tetap tersimpan.
     * Gagal lain (ditolak server) → butir dibuang dan dilaporkan di `rejected`. Hanya satu flush berjalan sekaligus.
     */
    flush(send, isNetworkError) {
      return (flushing ??= (async () => {
        const out = { sent: [], rejected: [], left: 0 }
        for (const item of await this.list()) {
          try {
            out.sent.push({ item, result: await send(item) })
            await adapter.del(item.id)
          } catch (e) {
            if (isNetworkError(e)) break
            out.rejected.push({ item, error: e })
            await adapter.del(item.id)
          }
        }
        out.left = await this.count()
        return out
      })().finally(() => (flushing = null)))
    },
  }
}
