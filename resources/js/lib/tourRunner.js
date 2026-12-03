// Menjalankan tur dengan Driver.js — dimuat malas (library + CSS baru terunduh saat tur benar-benar dimulai).
/**
 * @param {{element: string|Element|(() => Element|null)|null, title: string, description: string}[]} steps // `element` boleh fungsi: kunci yang sama dipakai sidebar & tab ponsel, jadi harus elemen yang terlihat
 * @param {(status: 'done'|'skipped') => void} onFinish
 */
export async function startTour(steps, onFinish) {
  const [{ driver }] = await Promise.all([import('driver.js'), import('driver.js/dist/driver.css')])
  let completed = false
  const d = driver({
    showProgress: true,
    progressText: '{{current}} dari {{total}}',
    nextBtnText: 'Lanjut',
    prevBtnText: 'Kembali',
    doneBtnText: 'Selesai',
    allowClose: true,
    allowKeyboardControl: true,
    overlayOpacity: 0.72,
    stagePadding: 6,
    stageRadius: 10,
    popoverClass: 'tc-tour',
    animate: !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches,
    steps: steps.map((s) => ({ ...(s.element ? { element: s.element } : {}), popover: { title: s.title, description: s.description } })),
    onNextClick: (_el, _step, { driver: dr }) => {
      if (dr.isLastStep()) completed = true // "Selesai" di langkah terakhir; menutup lewat X/Esc = dilewati
      dr.moveNext()
    },
    onDestroyed: () => onFinish(completed ? 'done' : 'skipped'),
  })
  d.drive()

  return d
}
