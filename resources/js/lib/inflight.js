// Panggilan async yang sama dan sedang berjalan dipakai bersama — mis. router guard & halaman memanggil /api/me bersamaan.

/** @template T @param {() => Promise<T>} fn @returns {() => Promise<T>} */
export function shareInflight(fn) {
  let pending = null
  return () => (pending ??= Promise.resolve().then(fn).finally(() => (pending = null)))
}

/**
 * Seperti shareInflight, tapi per kunci (mis. URL GET): pemanggilan dengan kunci sama selama yang pertama belum selesai
 * memakai promise yang sama; kunci berbeda berjalan sendiri-sendiri.
 * @template T @param {(...args: any[]) => Promise<T>} fn @returns {(key: string, ...args: any[]) => Promise<T>}
 */
export function sharedByKey(fn) {
  const pending = new Map()
  return (key, ...args) => {
    let p = pending.get(key)
    if (!p) {
      p = Promise.resolve().then(() => fn(...args)).finally(() => pending.delete(key))
      pending.set(key, p)
    }
    return p
  }
}
