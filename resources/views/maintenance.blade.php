<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>{{ $brand }} sedang dalam pemeliharaan</title>
  <style>
    :root { color-scheme: dark light; --bg: #0D0D0E; --surface: #151517; --line: #2C2C30; --text: #FBF9F4; --muted: #9B978F; --accent: #C9A96E; }
    @media (prefers-color-scheme: light) { :root { --bg: #FBF9F4; --surface: #F3EFE6; --line: #D8D1C2; --text: #141210; --muted: #5B4F36; --accent: #7D6230; } }
    * { box-sizing: border-box; }
    body { margin: 0; min-height: 100dvh; display: grid; place-items: center; padding: 24px; background: var(--bg); color: var(--text); font: 16px/1.6 system-ui, -apple-system, "Segoe UI", sans-serif; }
    main { width: 100%; max-width: 520px; padding: 40px 32px; border: 1px solid var(--line); border-radius: 16px; background: var(--surface); text-align: center; }
    .mark { width: 56px; height: 56px; margin: 0 auto 20px; border-radius: 14px; border: 2px solid var(--accent); display: grid; place-items: center; font-weight: 700; font-size: 24px; color: var(--accent); }
    h1 { margin: 0 0 12px; font-size: 26px; line-height: 1.25; }
    p { margin: 0 0 16px; color: var(--muted); white-space: pre-line; }
    .until { display: inline-block; margin: 4px 0 20px; padding: 6px 14px; border: 1px solid var(--line); border-radius: 999px; font-size: 14px; color: var(--text); }
    a { color: var(--accent); }
  </style>
</head>
<body>
  <main>
    <div class="mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($brand, 0, 1)) }}</div>
    <h1>Sedang dalam pemeliharaan</h1>
    <p>{{ $message }}</p>
    @if ($until)
      <span class="until">Perkiraan selesai: {{ $until->translatedFormat('j F Y, H.i') }} WIB</span>
    @endif
    <p style="margin-bottom:0;font-size:14px">Layanan lain tetap berjalan. Kartu TapCard Anda tetap bisa dibuka. <a href="{{ $statusUrl }}">Lihat status layanan</a></p>
  </main>
</body>
</html>
