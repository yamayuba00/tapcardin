# Render gambar untuk aplikasi mobile (server)

`GET /api/mobile/v1/cards/{id}/image` dan `qr.*` dirender server. SVG dan QR PNG bekerja tanpa tambahan apa pun. **Kartu PNG** butuh penerjemah SVG:

```bash
# Ubuntu/Debian — pilih salah satu
sudo apt install librsvg2-bin            # biner rsvg-convert (ringan, disarankan)
sudo apt install php8.3-imagick          # Imagick; pastikan delegasi SVG aktif: php -r 'print_r(Imagick::queryFormats("SVG"));'
sudo systemctl reload php8.3-fpm
```

Cek: `php artisan tinker --execute="var_dump(App\Support\Mobile\SvgRasterizer::driver());"` → `imagick` / `rsvg` (null = belum ada; endpoint menjawab `501 png_unavailable`).

## Font pada PNG
Penerjemah memakai **font sistem**, bukan `@font-face` woff2 di SVG. Agar PNG sama dengan SVG, pasang font TTF yang sama di server
(Syne, IBM Plex Sans/Mono, dan font desain yang dipakai pelanggan) ke `/usr/local/share/fonts` lalu `fc-cache -f`. Tanpa itu teks jatuh ke font cadangan sistem.
Alternatif tanpa font server: aplikasi menampilkan SVG dengan `?embed_fonts=1` atau mendaftarkan font dari `GET /fonts`.
