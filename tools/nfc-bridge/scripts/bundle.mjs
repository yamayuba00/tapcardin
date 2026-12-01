// Membuat paket siap pakai untuk PC operator Windows: node.exe + konektor + modul native yang sudah dikompilasi + file .bat.
// Dijalankan SEKALI di PC pembangun (butuh Node 20+, Python 3, Visual Studio Build Tools):
//   node scripts/bundle.mjs --origin https://panel.tapco.id
// Hasil: dist/TapCard-NFC-Konektor.zip — operator tinggal ekstrak lalu klik dua kali "Mulai-Konektor.bat".
import { execFileSync } from 'node:child_process'
import { cpSync, existsSync, mkdirSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

if (process.platform !== 'win32') {
  console.error('Paket ini untuk Windows: jalankan skrip ini di Windows (modul native dikompilasi per sistem operasi).')
  process.exit(1)
}

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const argAt = process.argv.indexOf('--origin')
const origin = (argAt > -1 ? process.argv[argAt + 1] : process.env.NFC_BRIDGE_ORIGINS || '').trim()
if (!/^https?:\/\/[^\s/]+$/.test(origin)) {
  console.error('Isi origin panel, mis.: node scripts/bundle.mjs --origin https://panel.tapco.id')
  process.exit(1)
}

const name = 'TapCard-NFC-Konektor'
const out = join(root, 'dist', name)
rmSync(join(root, 'dist'), { recursive: true, force: true })
mkdirSync(out, { recursive: true })
for (const f of ['bin', 'src', 'package.json']) cpSync(join(root, f), join(out, f), { recursive: true })

console.log('Memasang & mengompilasi dependensi (modul native)…')
execFileSync('npm', ['install', '--omit=dev', '--no-audit', '--no-fund'], { cwd: out, stdio: 'inherit', shell: true })
cpSync(process.execPath, join(out, 'node.exe'))

// buang sisa kompilasi; yang dipakai saat berjalan hanya berkas .node
const junk = /\.(pdb|ipdb|iobj|exp|lib|obj|tlog|log)$/i
;(function prune(dir) {
  for (const e of readdirSync(dir)) {
    const p = join(dir, e)
    if (statSync(p).isDirectory()) {
      if (e === 'obj') rmSync(p, { recursive: true, force: true })
      else prune(p)
    } else if (junk.test(e)) rmSync(p, { force: true })
  }
})(join(out, 'node_modules'))

const bat = (lines) => lines.join('\r\n') + '\r\n'
const files = {
  'Mulai-Konektor.bat': bat([
    '@echo off',
    'chcp 65001 >nul',
    'title Konektor NFC TapCard',
    'cd /d "%~dp0"',
    `set NFC_BRIDGE_ORIGINS=${origin}`,
    'sc query SCardSvr | find "RUNNING" >nul || (',
    '  echo Layanan Smart Card Windows belum aktif. Jalankan "Siapkan-Windows.bat" satu kali, lalu buka lagi.',
    '  echo.',
    ')',
    '"%~dp0node.exe" "%~dp0bin\\nfc-bridge.js" %*',
    'echo.',
    'echo Konektor berhenti.',
    'pause',
  ]),
  'Siapkan-Windows.bat': bat([
    '@echo off',
    'chcp 65001 >nul',
    'net session >nul 2>&1 || (',
    '  powershell -NoProfile -Command "Start-Process -FilePath \'%~f0\' -Verb RunAs"',
    '  exit /b',
    ')',
    'sc config SCardSvr start= auto',
    'sc start SCardSvr',
    'echo.',
    'echo Layanan Smart Card sudah diatur otomatis. Colok reader, lalu jalankan Mulai-Konektor.bat.',
    'pause',
  ]),
  'Pasang-Otomatis.bat': bat([
    '@echo off',
    'chcp 65001 >nul',
    'powershell -NoProfile -Command "$s=(New-Object -ComObject WScript.Shell).CreateShortcut([Environment]::GetFolderPath(\'Startup\')+\'\\Konektor NFC TapCard.lnk\'); $s.TargetPath=\'%~dp0Mulai-Konektor.bat\'; $s.WorkingDirectory=\'%~dp0\'; $s.WindowStyle=7; $s.Save()"',
    'echo Konektor akan menyala otomatis setiap kali Windows dibuka (jendelanya diminimalkan).',
    'echo Lihat kode pasangan kapan saja lewat "Lihat-Kode-Pasangan.bat".',
    'pause',
  ]),
  'Hapus-Otomatis.bat': bat([
    '@echo off',
    'chcp 65001 >nul',
    'powershell -NoProfile -Command "Remove-Item ([Environment]::GetFolderPath(\'Startup\')+\'\\Konektor NFC TapCard.lnk\') -ErrorAction SilentlyContinue"',
    'echo Konektor tidak lagi menyala otomatis.',
    'pause',
  ]),
  'Lihat-Kode-Pasangan.bat': bat([
    '@echo off',
    'chcp 65001 >nul',
    '"%~dp0node.exe" -e "try{console.log(\'KODE PASANGAN:\',JSON.parse(require(\'fs\').readFileSync(require(\'os\').homedir()+\'/.tapcard-nfc-bridge.json\',\'utf8\')).code)}catch{console.log(\'Belum ada kode. Jalankan Mulai-Konektor.bat dulu.\')}"',
    'pause',
  ]),
  'BACA-SAYA.txt': bat([
    'KONEKTOR NFC TAPCARD (reader USB ACR122U / ACR1252U)',
    '',
    'Pertama kali (satu kali per PC):',
    '  1. Ekstrak seluruh folder ini (jangan jalankan dari dalam zip).',
    '  2. Klik dua kali "Siapkan-Windows.bat" lalu setujui izin administrator.',
    '  3. Colok reader NFC ke USB.',
    '  4. Klik dua kali "Mulai-Konektor.bat". Catat KODE PASANGAN 6 angka di jendela hitam.',
    `  5. Buka panel (${origin}) > Stasiun encode > pilih "Reader USB", masukkan kode, tekan Pasangkan.`,
    '',
    'Setelahnya cukup buka "Mulai-Konektor.bat" sebelum meng-encode. Mau otomatis tiap Windows menyala? Klik "Pasang-Otomatis.bat".',
    'Lupa kode? Klik "Lihat-Kode-Pasangan.bat".',
    'Gunakan Chrome atau Edge.',
  ]),
}
for (const [f, body] of Object.entries(files)) writeFileSync(join(out, f), body)

const zip = join(root, 'dist', `${name}.zip`)
execFileSync('powershell', ['-NoProfile', '-Command', `Compress-Archive -Path '${out}\\*' -DestinationPath '${zip}' -Force`], { stdio: 'inherit' })
console.log(`\nSelesai: ${zip} (${(statSync(zip).size / 1024 / 1024).toFixed(1)} MB)`)
if (!existsSync(zip)) process.exit(1)
