<?php

namespace App\Support\Bio;

use App\Support\Contacts\ContactValue;
use App\Support\Phone;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Jenis blok bio link + validasi isi per jenis + bentuk publiknya. Yang disimpan hanya data mentah yang sudah
 * dirapikan; URL embed video dibangun di sini dari daftar penyedia yang diizinkan (tanpa HTML/iframe bebas).
 * Pengurai video harus sama dengan resources/js/lib/bioBlocks.js (preview editor).
 *
 * Keamanan: semua teks disimpan apa adanya dan selalu dirender sebagai teks (Vue {{ }}, tanpa v-html). Setiap URL dari
 * pengguna lewat link() (http/https/mailto/tel saja), tautan sosial dibangun dari template tetap + handle tervalidasi,
 * tautan WhatsApp & embed peta dibangun di server (rawurlencode), dan gambar hanya path di disk `bio` (bukan URL bebas).
 */
final class BioBlocks
{
    public const TYPES = [
        'save_contact', 'contacts', 'button', 'text', 'video', 'divider', 'form',
        'heading', 'grid', 'image', 'gallery', 'social', 'product', 'map', 'faq', 'testimonial', 'countdown', 'pricing', 'hours',
    ];

    /** Jenis isian formulir (tanpa unggah file/gambar). */
    public const FIELD_TYPES = ['text', 'textarea', 'email', 'phone', 'number', 'select', 'multi', 'date'];

    public const MAX_FIELDS = 12;

    public const MAX_OPTIONS = 20;

    public const FORM_SUCCESS = 'Terima kasih! Pesan Anda sudah terkirim.';

    public const AUTOREPLY_SUBJECT = 120;

    public const AUTOREPLY_BODY = 2000;

    /** Jenis yang cukup satu per halaman. */
    public const SINGLE = ['save_contact' => 'Simpan kontak', 'contacts' => 'Kontak & tautan'];

    public const SAVE_LABEL = 'Simpan ke Kontak HP';

    public const MAX_PAGES = 3;

    public const MAX_BLOCKS = 30;

    /** Ikon petak grid (nama lucide; peta ke komponen ada di resources/js/lib/bioBlocks.js). */
    public const GRID_ICONS = [
        'link', 'globe', 'shopping-bag', 'calendar', 'phone', 'mail', 'map-pin', 'message-circle', 'star',
        'gift', 'book-open', 'briefcase', 'camera', 'music', 'play', 'file-text', 'heart', 'store',
    ];

    /** Jaringan sosial → template URL ({h} = handle tervalidasi). whatsapp/email/website dibangun khusus. */
    public const SOCIAL = [
        'instagram' => 'https://www.instagram.com/{h}', 'tiktok' => 'https://www.tiktok.com/@{h}', 'youtube' => 'https://www.youtube.com/@{h}',
        'facebook' => 'https://www.facebook.com/{h}', 'linkedin' => 'https://www.linkedin.com/in/{h}', 'x' => 'https://x.com/{h}',
        'threads' => 'https://www.threads.net/@{h}', 'github' => 'https://github.com/{h}', 'telegram' => 'https://t.me/{h}',
        'whatsapp' => null, 'email' => null, 'website' => null,
    ];

    /** Path gambar di disk `bio` (root = folder bio/): {Y}/{m}/{32 acak}.{jpg|png|webp} — nama & ekstensi dipilih server. */
    public const IMAGE_PATH = '#^\d{4}/\d{2}/[a-z0-9]{32}\.(jpg|png|webp)$#';

    /** Lebar versi kecil gambar (srcset); dibuat saat unggah bila gambar asli lebih lebar. */
    public const VARIANTS = [480, 960];

    public const MAX_GALLERY = 10;

    public const MAX_ITEMS = 12;

    public const MAX_FAQ = 20;

    public const PRODUCT_MESSAGE = 'Halo, saya mau pesan {produk}.';

    public const PRODUCT_BUTTON = 'Pesan via WA';

    public const COUNTDOWN_ENDED = 'Acara sudah dimulai';

    public const TIMEZONE = 'Asia/Jakarta';

    /** Asal iframe yang boleh dimuat (dipakai juga oleh CSP frame-src). Google = embed peta. */
    public const EMBED_ORIGINS = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com', 'https://www.tiktok.com', 'https://open.spotify.com', 'https://www.google.com'];

    private const BAD_LINK = 'Tautan tidak valid. Pakai alamat web (https://…), mailto:, atau tel:.';

    /**
     * Rapikan & validasi isi satu blok.
     *
     * @throws ValidationException
     */
    public static function normalize(string $type, array $data, string $key): array
    {
        $fail = fn (string $field, string $msg) => throw ValidationException::withMessages(["$key.$field" => $msg]);
        $str = fn (string $field, int $max) => self::clip($data[$field] ?? '', $max);
        $pick = fn (string $field, array $allowed) => in_array($data[$field] ?? null, $allowed, true) ? $data[$field] : $allowed[0];

        return match ($type) {
            'save_contact' => ['label' => $str('label', 40) ?: self::SAVE_LABEL],
            'contacts' => [],
            'button' => (function () use ($str, $pick, $fail, $data) {
                $label = $str('label', 60);
                if ($label === '') {
                    $fail('label', 'Isi teks tombol.');
                }
                $url = self::link((string) ($data['url'] ?? '')) ?? $fail('url', self::BAD_LINK);

                return ['label' => $label, 'url' => $url, 'style' => $pick('style', ['primary', 'secondary'])];
            })(),
            'text' => (function () use ($str, $pick, $fail) {
                $title = $str('title', 80);
                $body = $str('body', 1000);
                if ($title === '' && $body === '') {
                    $fail('body', 'Isi judul atau teks.');
                }

                return ['title' => $title, 'body' => $body, 'align' => $pick('align', ['left', 'center'])];
            })(),
            'video' => (function () use ($data, $fail) {
                $url = trim((string) ($data['url'] ?? ''));
                $v = self::video($url) ?? $fail('url', 'Tautan video belum didukung. Pakai YouTube, TikTok, Vimeo, atau Spotify.');

                return ['url' => mb_substr($url, 0, 500)] + $v;
            })(),
            'divider' => ['style' => $pick('style', ['line', 'space'])],
            'form' => self::form($data, $key),
            'heading' => (function () use ($str, $pick, $fail) {
                $text = $str('text', 80);
                if ($text === '') {
                    $fail('text', 'Isi judul bagian.');
                }

                return ['text' => $text, 'size' => $pick('size', ['lg', 'md']), 'align' => $pick('align', ['left', 'center'])];
            })(),
            'grid' => [
                'columns' => in_array((int) ($data['columns'] ?? 2), [2, 3], true) ? (int) ($data['columns'] ?? 2) : 2,
                'items' => self::items($data, $key, 2, self::MAX_ITEMS, 'petak', function (array $it, string $k, callable $f) {
                    $label = self::clip($it['label'] ?? '', 30);
                    if ($label === '') {
                        $f('label', 'Isi teks petak.');
                    }
                    $url = self::link((string) ($it['url'] ?? '')) ?? $f('url', self::BAD_LINK);

                    return ['label' => $label, 'url' => $url, 'icon' => in_array($it['icon'] ?? null, self::GRID_ICONS, true) ? $it['icon'] : 'link'];
                }),
            ],
            'image' => (function () use ($data, $key, $str, $fail) {
                $raw = trim((string) ($data['url'] ?? ''));
                $url = $raw === '' ? null : (self::link($raw) ?? $fail('url', self::BAD_LINK));

                return ['image' => self::image($data['image'] ?? null, "$key.image", true), 'alt' => $str('alt', 120), 'url' => $url];
            })(),
            'gallery' => ['items' => self::items($data, $key, 1, self::MAX_GALLERY, 'gambar',
                fn (array $it, string $k) => self::image($it, $k, true) + ['alt' => self::clip($it['alt'] ?? '', 120)])],
            'social' => ['items' => self::items($data, $key, 1, self::MAX_ITEMS, 'tautan', fn (array $it, string $k, callable $f) => self::social($it, $f))],
            'product' => (function () use ($data, $key, $str, $fail) {
                $wa = Phone::toE164((string) ($data['whatsapp'] ?? '')) ?? $fail('whatsapp', 'Isi nomor WhatsApp untuk menerima pesanan.');
                $items = self::items($data, $key, 1, self::MAX_ITEMS, 'produk', function (array $it, string $k, callable $f) {
                    $name = self::clip($it['name'] ?? '', 60);
                    if ($name === '') {
                        $f('name', 'Isi nama produk.');
                    }
                    $price = $it['price'] ?? null;
                    $price = is_string($price) ? trim($price) : $price;
                    if ($price !== null && $price !== '' && (! preg_match('/^\d{1,11}$/', (string) $price) || (int) $price > 10_000_000_000)) {
                        $f('price', 'Harga berupa angka rupiah tanpa titik, mis. 150000.');
                    }

                    return [
                        'name' => $name,
                        'price' => $price === null || $price === '' ? null : (int) $price,
                        'note' => self::clip($it['note'] ?? '', 120),
                        'image' => empty($it['image']) ? null : self::image($it['image'], "$k.image"),
                    ];
                });

                return ['whatsapp' => $wa, 'message' => $str('message', 200) ?: self::PRODUCT_MESSAGE, 'button' => $str('button', 30) ?: self::PRODUCT_BUTTON, 'items' => $items];
            })(),
            'map' => (function () use ($str, $fail) {
                $address = (string) preg_replace('/\s+/u', ' ', $str('address', 200));
                if (mb_strlen($address) < 5) {
                    $fail('address', 'Isi alamat lengkap (min. 5 karakter).');
                }

                return ['address' => $address, 'label' => $str('label', 60)];
            })(),
            'faq' => ['items' => self::items($data, $key, 1, self::MAX_FAQ, 'pertanyaan', function (array $it, string $k, callable $f) {
                $q = self::clip($it['q'] ?? '', 120);
                $a = self::clip($it['a'] ?? '', 600);
                if ($q === '') {
                    $f('q', 'Isi pertanyaannya.');
                }
                if ($a === '') {
                    $f('a', 'Isi jawabannya.');
                }

                return ['q' => $q, 'a' => $a];
            })],
            'testimonial' => ['items' => self::items($data, $key, 1, self::MAX_ITEMS, 'testimoni', function (array $it, string $k, callable $f) {
                $name = self::clip($it['name'] ?? '', 60);
                $quote = self::clip($it['quote'] ?? '', 300);
                if ($name === '') {
                    $f('name', 'Isi nama pemberi testimoni.');
                }
                if ($quote === '') {
                    $f('quote', 'Isi testimoninya.');
                }

                return ['name' => $name, 'role' => self::clip($it['role'] ?? '', 60), 'quote' => $quote];
            })],
            'pricing' => ['items' => self::items($data, $key, 1, self::MAX_ITEMS, 'layanan', function (array $it, string $k, callable $f) {
                $name = self::clip($it['name'] ?? '', 80);
                if ($name === '') {
                    $f('name', 'Isi nama layanan.');
                }
                $price = $it['price'] ?? null;
                $price = is_string($price) ? trim($price) : $price;
                if ($price !== null && $price !== '' && (! preg_match('/^\d{1,11}$/', (string) $price) || (int) $price > 10_000_000_000)) {
                    $f('price', 'Harga berupa angka rupiah tanpa titik, mis. 150000.');
                }

                return ['name' => $name, 'price' => $price === null || $price === '' ? null : (int) $price,
                    'unit' => self::clip($it['unit'] ?? '', 20), 'note' => self::clip($it['note'] ?? '', 160)];
            })],
            'hours' => (function () use ($data, $str, $fail) {
                $days = array_values((array) ($data['days'] ?? []));
                if (count($days) !== 7) {
                    $fail('days', 'Isi jam untuk ketujuh hari.');
                }
                $time = fn ($v) => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
                $out = [];
                $open = 0;
                foreach ($days as $i => $d) {
                    $d = is_array($d) ? $d : [];
                    $closed = filter_var($d['closed'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $o = $time($d['open'] ?? null);
                    $c = $time($d['close'] ?? null);
                    if (! $closed) {
                        if (! $o || ! $c) {
                            $fail("days.$i", 'Isi jam buka dan tutup (HH:MM), atau tandai libur.');
                        }
                        $open++;
                    }
                    $out[] = ['closed' => $closed, 'open' => $closed ? ($o ?? '09:00') : $o, 'close' => $closed ? ($c ?? '17:00') : $c];
                }
                if ($open === 0) {
                    $fail('days', 'Minimal satu hari buka.');
                }

                return ['days' => $out, 'note' => $str('note', 120)];
            })(),
            'countdown' => (function () use ($data, $str, $fail) {
                $raw = is_string($data['target'] ?? null) ? trim($data['target']) : '';
                $at = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $raw)
                    ? \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw, new \DateTimeZone(self::TIMEZONE)) : false;
                if (! $at || $at->format('Y-m-d\TH:i') !== $raw || (int) $at->format('Y') < 2000 || (int) $at->format('Y') > 2100) {
                    $fail('target', 'Isi tanggal & jam yang valid.');
                }

                return ['label' => $str('label', 60), 'target' => $raw, 'ended' => $str('ended', 80) ?: self::COUNTDOWN_ENDED];
            })(),
        };
    }

    /**
     * Formulir buatan pemilik: teks tombol, judul, keterangan, pesan terima kasih, kontak wajib (nama + WhatsApp/email),
     * dan maks. 12 pertanyaan. ID pertanyaan stabil (dipakai sebagai kunci jawaban); yang baru diberi ID acak.
     */
    private static function form(array $data, string $key): array
    {
        $fail = fn (string $field, string $msg) => throw ValidationException::withMessages(["$key.$field" => $msg]);
        $str = fn (mixed $v, int $max) => self::clip($v, $max);
        $label = $str($data['label'] ?? '', 40);
        if ($label === '') {
            $fail('label', 'Isi teks tombol formulir.');
        }
        $fields = array_values(array_filter((array) ($data['fields'] ?? []), 'is_array'));
        if (count($fields) > self::MAX_FIELDS) {
            $fail('fields', 'Maksimal '.self::MAX_FIELDS.' pertanyaan per formulir.');
        }
        $out = [];
        $ids = [];
        foreach ($fields as $i => $f) {
            $type = in_array($f['type'] ?? null, self::FIELD_TYPES, true) ? $f['type'] : $fail("fields.$i.type", 'Jenis isian tidak dikenal.');
            $q = $str($f['label'] ?? '', 80);
            if ($q === '') {
                $fail("fields.$i.label", 'Isi pertanyaannya.');
            }
            $id = preg_match('/^[a-z0-9]{6,12}$/', (string) ($f['id'] ?? '')) && ! isset($ids[$f['id']]) ? $f['id'] : strtolower(Str::random(8));
            $ids[$id] = true;
            $field = ['id' => $id, 'type' => $type, 'label' => $q, 'required' => (bool) ($f['required'] ?? false)];
            if (in_array($type, ['select', 'multi'], true)) {
                $opts = array_values(array_unique(array_filter(array_map(fn ($o) => $str($o, 60), (array) ($f['options'] ?? [])), fn ($o) => $o !== '')));
                if (count($opts) < 2) {
                    $fail("fields.$i.options", 'Isi minimal 2 pilihan (satu per baris).');
                }
                if (count($opts) > self::MAX_OPTIONS) {
                    $fail("fields.$i.options", 'Maksimal '.self::MAX_OPTIONS.' pilihan.');
                }
                $field['options'] = $opts;
            }
            $hint = $str($f['placeholder'] ?? '', 80);
            if ($hint !== '' && ! in_array($type, ['select', 'multi', 'date'], true)) {
                $field['placeholder'] = $hint;
            }
            $out[] = $field;
        }

        $contact = in_array($data['contact'] ?? null, ['both', 'whatsapp', 'email'], true) ? $data['contact'] : 'both';

        return [
            'label' => $label,
            'style' => in_array($data['style'] ?? null, ['primary', 'secondary'], true) ? $data['style'] : 'primary',
            'title' => $str($data['title'] ?? '', 80) ?: $label,
            'description' => $str($data['description'] ?? '', 300),
            'success' => $str($data['success'] ?? '', 200) ?: self::FORM_SUCCESS,
            'contact' => $contact,
            'fields' => $out,
            'autoreply' => self::autoreply($data['autoreply'] ?? null, $contact, $key),
        ];
    }

    /**
     * Balasan otomatis ke pengisi formulir (Pro+): subjek satu baris + isi teks biasa (baris baru dipertahankan,
     * karakter kontrol lain dibuang). Selalu dirender sebagai teks (di-escape) — bukan HTML/Markdown.
     */
    private static function autoreply(mixed $v, string $contact, string $key): array
    {
        $v = is_array($v) ? $v : [];
        $enabled = (bool) ($v['enabled'] ?? false);
        $subject = self::clip(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_scalar($v['subject'] ?? null) ? (string) $v['subject'] : ''), self::AUTOREPLY_SUBJECT);
        $body = is_scalar($v['body'] ?? null) ? str_replace(["\r\n", "\r"], "\n", (string) $v['body']) : '';
        $body = mb_substr(trim((string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $body)), 0, self::AUTOREPLY_BODY);
        if ($enabled) {
            $fail = fn (string $f, string $m) => throw ValidationException::withMessages(["$key.autoreply.$f" => $m]);
            if ($contact === 'whatsapp') {
                $fail('enabled', 'Balasan otomatis dikirim lewat email — ubah "Kontak pengirim" agar email bisa diisi.');
            }
            $subject === '' && $fail('subject', 'Isi subjek email balasan.');
            $body === '' && $fail('body', 'Isi pesan balasan.');
        }

        return ['enabled' => $enabled, 'subject' => $subject, 'body' => $body];
    }

    private static function clip(mixed $v, int $max): string
    {
        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    }

    /**
     * Daftar isi blok (`data.items`): jumlah min/maks, tiap butir divalidasi $each(butir, kunciGalat, gagal(field, pesan)).
     *
     * @param  callable(array, string, callable): array  $each
     */
    private static function items(array $data, string $key, int $min, int $max, string $noun, callable $each): array
    {
        $items = array_values(array_filter((array) ($data['items'] ?? []), 'is_array'));
        if (count($items) < $min) {
            throw ValidationException::withMessages(["$key.items" => "Tambahkan minimal $min $noun."]);
        }
        if (count($items) > $max) {
            throw ValidationException::withMessages(["$key.items" => "Maksimal $max $noun."]);
        }

        return array_map(fn (array $it, int $i) => $each($it, "$key.items.$i", function (string $field, string $msg) use ($key, $i) {
            throw ValidationException::withMessages(["$key.items.$i.$field" => $msg]);
        }), $items, array_keys($items));
    }

    /** Gambar = path hasil unggah ke disk `bio` + ukuran asli (width/height mencegah lompatan tata letak). URL tidak diterima. */
    private static function image(mixed $v, string $key, bool $required = false): ?array
    {
        $path = is_array($v) && is_string($v['path'] ?? null) ? $v['path'] : '';
        if (! preg_match(self::IMAGE_PATH, $path)) {
            if (! $required && $path === '') {
                return null;
            }
            throw ValidationException::withMessages([$key => $path === '' ? 'Unggah gambarnya dulu.' : 'Gambar tidak valid. Unggah ulang.']);
        }
        $w = (int) ($v['w'] ?? 0);
        $h = (int) ($v['h'] ?? 0);

        $v = array_values(array_intersect(self::VARIANTS, array_map('intval', is_array($v['v'] ?? null) ? $v['v'] : [])));

        return ['path' => $path, 'w' => $w >= 1 && $w <= 4000 ? $w : 1200, 'h' => $h >= 1 && $h <= 4000 ? $h : 800] + ($v ? ['v' => $v] : []);
    }

    private static function social(array $it, callable $f): array
    {
        $network = is_string($it['network'] ?? null) && array_key_exists($it['network'], self::SOCIAL) ? $it['network'] : $f('network', 'Jaringan tidak dikenal.');
        $value = is_scalar($it['value'] ?? null) ? trim((string) $it['value']) : '';
        $bad = fn () => $f('value', match ($network) {
            'whatsapp' => 'Nomor WhatsApp belum valid.',
            'email' => 'Email belum valid.',
            'website' => 'Alamat web tidak valid (https://…).',
            default => 'Isi username (huruf, angka, titik, garis bawah).',
        });
        [$value, $url] = match ($network) {
            'whatsapp' => ($e = Phone::toE164($value)) ? [$e, 'https://wa.me/'.Phone::waDigits($e)] : $bad(),
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) && mb_strlen($value) <= 190 ? [$value, 'mailto:'.$value] : $bad(),
            'website' => ($u = self::link($value)) && preg_match('#^https?://#i', $u) ? [$u, $u] : $bad(),
            default => ($h = ContactValue::handle(['key' => $network], $value)) ? [$h, str_replace('{h}', rawurlencode($h), self::SOCIAL[$network])] : $bad(),
        };

        return ['network' => $network, 'value' => $value, 'url' => $url];
    }

    /** URL publik satu gambar di disk `bio` (absolut, juga untuk disk lokal). */
    /** Path versi kecil: 2026/12/abc.webp + 480 → 2026/12/abc-480.webp. */
    public static function variantPath(string $path, int $side): string
    {
        return preg_replace('/\.(jpg|png|webp)$/', "-$side.$1", $path);
    }

    /** Nilai atribut srcset dari URL asli + lebar versi yang ada ("a-480.webp 480w, a.webp 1600w"); null bila tidak ada versi kecil. */
    private static function srcset(string $path, int $w, array $variants): ?string
    {
        $variants = array_values(array_filter($variants, fn ($s) => in_array($s, self::VARIANTS, true) && $s < $w));
        if (! $variants) {
            return null;
        }

        return implode(', ', [...array_map(fn ($s) => self::imageUrl(self::variantPath($path, $s))." {$s}w", $variants), self::imageUrl($path)." {$w}w"]);
    }

    public static function imageUrl(string $path): string
    {
        $url = Storage::disk('bio')->url($path);

        return preg_match('~^https?://~', $url) ? $url : rtrim((string) config('app.url'), '/').'/'.ltrim($url, '/');
    }

    private static function withUrl(?array $img): ?array
    {
        return $img && is_string($img['path'] ?? null) ? $img + ['url' => self::imageUrl($img['path'])] : null;
    }

    /** Data blok untuk editor: gambar diberi URL agar preview langsung menampilkannya (URL diabaikan saat simpan). */
    public static function editor(string $type, array $data): array
    {
        return match ($type) {
            'image' => ['image' => self::withUrl($data['image'] ?? null)] + $data,
            'gallery' => ['items' => array_map(fn ($i) => self::withUrl($i), $data['items'] ?? [])] + $data,
            'product' => ['items' => array_map(fn ($i) => ['image' => self::withUrl($i['image'] ?? null)] + $i, $data['items'] ?? [])] + $data,
            default => $data,
        };
    }

    /** Tautan pesan WhatsApp satu produk — dibangun server dari nomor E.164 + teks yang di-encode. */
    public static function orderUrl(string $e164, string $template, string $name, ?int $price): string
    {
        $text = str_contains($template, '{produk}') ? str_replace('{produk}', $name, $template) : trim($template.' '.$name);
        if ($price !== null) {
            $text .= ' (Rp'.number_format($price, 0, ',', '.').')';
        }

        return 'https://wa.me/'.Phone::waDigits($e164).'?text='.rawurlencode($text);
    }

    /** Embed & tautan Google Maps dari alamat (tanpa kunci API, tidak pernah dari URL/HTML pengguna). */
    public static function mapUrls(string $address): array
    {
        $q = rawurlencode($address);

        return ['embed_url' => "https://www.google.com/maps?q=$q&output=embed", 'open_url' => "https://www.google.com/maps/search/?api=1&query=$q"];
    }

    /** Isi halaman bio baru: tombol simpan kontak di atas, lalu daftar kontak. */
    public static function starter(): array
    {
        return [['type' => 'save_contact', 'data' => ['label' => self::SAVE_LABEL]], ['type' => 'contacts', 'data' => []]];
    }

    /** Tautan tombol: http(s) dengan host valid, mailto:, atau tel:. Tanpa skema → dianggap https://. */
    public static function link(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 500) {
            return null;
        }
        if (preg_match('/^mailto:[^\s@]+@[^\s@]+\.[^\s@]+$/i', $url) || preg_match('/^tel:\+?[0-9][0-9 ()-]{4,20}$/i', $url)) {
            return $url;
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            $url = 'https://'.$url;
        }
        $parts = parse_url($url);
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');

        return str_contains($host, '.') && ! isset($parts['user']) ? $url : null;
    }

    /**
     * Kenali tautan video/audio dari penyedia yang diizinkan.
     *
     * @return array{provider:string, id:string, kind:string}|null
     */
    public static function video(string $url): ?array
    {
        $p = parse_url(trim($url));
        if (! $p || ! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) {
            return null;
        }
        $host = preg_replace('/^(www|m|music)\./', '', strtolower($p['host']));
        $path = $p['path'] ?? '/';
        parse_str($p['query'] ?? '', $q);
        $yt = fn (?string $id, string $kind = 'video') => is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)
            ? ['provider' => 'youtube', 'id' => $id, 'kind' => $kind] : null;

        return match (true) {
            $host === 'youtu.be' => $yt(explode('/', trim($path, '/'))[0] ?? null),
            in_array($host, ['youtube.com', 'youtube-nocookie.com'], true) => match (true) {
                $path === '/watch' => $yt($q['v'] ?? null),
                (bool) preg_match('#^/shorts/([^/]+)#', $path, $m) => $yt($m[1], 'short'),
                (bool) preg_match('#^/(embed|live)/([^/]+)#', $path, $m) => $yt($m[2]),
                default => null,
            },
            $host === 'vimeo.com' => preg_match('#^/(?:.*/)?(\d{6,12})/?$#', $path, $m) ? ['provider' => 'vimeo', 'id' => $m[1], 'kind' => 'video'] : null,
            $host === 'player.vimeo.com' => preg_match('#^/video/(\d{6,12})/?$#', $path, $m) ? ['provider' => 'vimeo', 'id' => $m[1], 'kind' => 'video'] : null,
            $host === 'tiktok.com' => preg_match('#^/@[^/]+/video/(\d{10,25})/?$#', $path, $m) ? ['provider' => 'tiktok', 'id' => $m[1], 'kind' => 'video'] : null,
            $host === 'open.spotify.com' => preg_match('#^/(?:intl-[a-z-]+/)?(track|album|playlist|episode|show|artist)/([A-Za-z0-9]{22})/?$#', $path, $m)
                ? ['provider' => 'spotify', 'id' => $m[2], 'kind' => $m[1]] : null,
            default => null,
        };
    }

    /** URL iframe + ukuran untuk video yang sudah dikenali. */
    public static function embed(string $provider, string $id, string $kind): array
    {
        return match ($provider) {
            'youtube' => ['embed_url' => "https://www.youtube-nocookie.com/embed/$id", 'ratio' => $kind === 'short' ? '9/16' : '16/9', 'height' => null],
            'vimeo' => ['embed_url' => "https://player.vimeo.com/video/$id", 'ratio' => '16/9', 'height' => null],
            'tiktok' => ['embed_url' => "https://www.tiktok.com/embed/v2/$id", 'ratio' => null, 'height' => 740],
            'spotify' => ['embed_url' => "https://open.spotify.com/embed/$kind/$id", 'ratio' => null, 'height' => in_array($kind, ['track', 'episode'], true) ? 152 : 352],
        };
    }

    /** Bentuk publik satu blok (resolver & preview). */
    public static function present(string $id, string $type, array $data): array
    {
        return ['id' => $id, 'type' => $type] + match ($type) {
            'video' => ['provider' => $data['provider']] + self::embed($data['provider'], $data['id'], $data['kind']),
            'image' => ['image' => self::publicImage($data['image'] ?? null), 'alt' => $data['alt'] ?? '', 'url' => $data['url'] ?? null],
            'gallery' => ['items' => array_values(array_filter(array_map(fn ($i) => self::publicImage($i, $i['alt'] ?? ''), $data['items'] ?? [])))],
            'product' => ['button' => $data['button'] ?? self::PRODUCT_BUTTON, 'items' => array_map(fn ($i) => [
                'name' => $i['name'], 'price' => $i['price'], 'note' => $i['note'] ?? '', 'image' => self::publicImage($i['image'] ?? null),
                'order_url' => self::orderUrl($data['whatsapp'], $data['message'] ?? self::PRODUCT_MESSAGE, $i['name'], $i['price']),
            ], $data['items'] ?? [])],
            'map' => ['address' => $data['address'], 'label' => $data['label'] ?? ''] + self::mapUrls($data['address']),
            'social' => ['items' => array_map(fn ($i) => ['network' => $i['network'], 'url' => $i['url']], $data['items'] ?? [])],
            // balasan otomatis hanya untuk server (tidak dikirim ke pengunjung)
            'form' => array_diff_key($data, ['autoreply' => true]),
            'countdown' => ['label' => $data['label'] ?? '', 'ended' => $data['ended'] ?? self::COUNTDOWN_ENDED,
                'target' => (new \DateTimeImmutable($data['target'], new \DateTimeZone(self::TIMEZONE)))->format(DATE_ATOM)],
            default => $data,
        };
    }

    /** Gambar versi publik: URL disk `bio` + ukuran; path tidak valid → tidak ditampilkan. */
    private static function publicImage(?array $img, ?string $alt = null): ?array
    {
        if (! $img || ! is_string($img['path'] ?? null) || ! preg_match(self::IMAGE_PATH, $img['path'])) {
            return null;
        }

        $srcset = self::srcset($img['path'], (int) $img['w'], (array) ($img['v'] ?? []));

        return ['url' => self::imageUrl($img['path']), 'w' => (int) $img['w'], 'h' => (int) $img['h']]
            + ($srcset ? ['srcset' => $srcset] : []) + ($alt === null ? [] : ['alt' => $alt]);
    }
}
