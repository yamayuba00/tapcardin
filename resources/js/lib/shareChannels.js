// Saluran berbagi tautan kartu. Semua murni tautan (tanpa SDK/pelacak pihak ketiga): membuka aplikasi/situs tujuan dengan
// teks & URL yang sudah terisi. `key` dicatat sebagai channel (POST /api/cards/{token}/shared).

/** @param {{url: string, text: string, title?: string}} m */
export function shareChannels({ url, text, title = 'Kontak saya' }) {
  const u = encodeURIComponent(url)
  const t = encodeURIComponent(text)
  return [
    { key: 'whatsapp', label: 'WhatsApp', href: `https://wa.me/?text=${t}` },
    { key: 'telegram', label: 'Telegram', href: `https://t.me/share/url?url=${u}&text=${encodeURIComponent(title)}` },
    { key: 'sms', label: 'SMS', href: `sms:?&body=${t}` },
    { key: 'email', label: 'Email', href: `mailto:?subject=${encodeURIComponent(title)}&body=${t}` },
    { key: 'linkedin', label: 'LinkedIn', href: `https://www.linkedin.com/sharing/share-offsite/?url=${u}` },
    { key: 'x', label: 'X', href: `https://twitter.com/intent/tweet?text=${encodeURIComponent(title)}&url=${u}` },
    { key: 'facebook', label: 'Facebook', href: `https://www.facebook.com/sharer/sharer.php?u=${u}` },
  ]
}

/** SVG QR (URL same-origin) → PNG putih berukuran `size` px, untuk dibagikan sebagai gambar atau diunduh. */
export async function qrPngBlob(svgUrl, size = 1024) {
  const svg = await (await fetch(svgUrl, { credentials: 'same-origin' })).text()
  const img = new Image()
  const src = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }))
  try {
    await new Promise((resolve, reject) => { img.onload = resolve; img.onerror = reject; img.src = src })
    const pad = Math.round(size * 0.06)
    const c = document.createElement('canvas')
    c.width = c.height = size + pad * 2
    const g = c.getContext('2d')
    g.fillStyle = 'rgb(255, 255, 255)'
    g.fillRect(0, 0, c.width, c.height)
    g.drawImage(img, pad, pad, size, size)
    return await new Promise((resolve, reject) => c.toBlob((b) => (b ? resolve(b) : reject(new Error('png'))), 'image/png'))
  } finally {
    URL.revokeObjectURL(src)
  }
}
