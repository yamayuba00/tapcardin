<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex">
  <title>{{ $brand }} sedang dalam pemeliharaan</title>
  <style>
    :root { color-scheme: dark light; --bg: #0D0D0E; --surface: #151517; --surface-2: #1F1F22; --line: #2C2C30; --text: #FBF9F4; --muted: #9B978F; --accent: #C9A96E; --ok: #7FB8A4; }
    @media (prefers-color-scheme: light) { :root { --bg: #FBF9F4; --surface: #F3EFE6; --surface-2: #EAE4D6; --line: #D8D1C2; --text: #141210; --muted: #5B4F36; --accent: #7D6230; --ok: #2F6E58; } }
    * { box-sizing: border-box; }
    html { -webkit-text-size-adjust: 100%; }
    body { margin: 0; min-height: 100dvh; display: grid; place-items: center; padding: max(16px, env(safe-area-inset-top)) max(16px, env(safe-area-inset-right)) max(16px, env(safe-area-inset-bottom)) max(16px, env(safe-area-inset-left)); background: radial-gradient(120% 80% at 50% 0%, var(--surface) 0%, var(--bg) 60%); color: var(--text); font: 16px/1.6 system-ui, -apple-system, "Segoe UI", sans-serif; }
    main { width: 100%; max-width: 540px; min-width: 0; padding: clamp(24px, 6vw, 44px) clamp(18px, 5vw, 36px); border: 1px solid var(--line); border-radius: 20px; background: var(--surface); text-align: center; box-shadow: 0 20px 60px -30px rgba(0, 0, 0, .6); }

    .gears { position: relative; width: 92px; height: 72px; margin: 0 auto 18px; color: var(--accent); }
    .gears svg { position: absolute; fill: none; stroke: currentColor; }
    .gears .big { left: 0; top: 0; width: 56px; height: 56px; animation: spin 9s linear infinite; }
    .gears .small { right: 0; bottom: 0; width: 38px; height: 38px; animation: spin 6s linear infinite reverse; opacity: .85; }
    @keyframes spin { to { transform: rotate(360deg); } }

    .pill { display: inline-flex; align-items: center; gap: 8px; max-width: 100%; text-align: left; padding: 5px 14px; border: 1px solid var(--line); border-radius: 999px; background: var(--surface-2); font-size: 13px; letter-spacing: .02em; }
    .pill i { flex: none; width: 8px; height: 8px; border-radius: 50%; background: var(--accent); animation: pulse 1.8s ease-in-out infinite; }
    @keyframes pulse { 0%, 100% { box-shadow: 0 0 0 0 color-mix(in srgb, var(--accent) 55%, transparent); } 50% { box-shadow: 0 0 0 7px transparent; } }

    h1 { margin: 16px 0 10px; font-size: clamp(22px, 6.2vw, 29px); line-height: 1.25; overflow-wrap: anywhere; }
    .msg { margin: 0 0 22px; color: var(--muted); white-space: pre-line; overflow-wrap: anywhere; }

    .count { display: none; margin: 0 0 8px; }
    .count.on { display: block; }
    .count .label { margin: 0 0 10px; font-size: 13px; color: var(--muted); }
    .boxes { display: grid; grid-template-columns: repeat(var(--cols, 3), minmax(0, 1fr)); gap: clamp(6px, 2vw, 12px); }
    .box { min-width: 0; padding: 10px 4px 8px; border: 1px solid var(--line); border-radius: 12px; background: var(--surface-2); }
    .box b { display: block; font-size: clamp(26px, 9vw, 40px); line-height: 1.1; font-weight: 700; font-variant-numeric: tabular-nums; }
    .box span { display: block; margin-top: 2px; font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
    .bar { height: 6px; margin: 16px 0 6px; border-radius: 999px; background: var(--surface-2); overflow: hidden; }
    .bar > div { height: 100%; width: 0; border-radius: inherit; background: var(--accent); transition: width 1s linear; }
    .bar.wait > div { width: 40% !important; animation: slide 1.8s ease-in-out infinite; transition: none; }
    @keyframes slide { 0% { transform: translateX(-110%); } 100% { transform: translateX(260%); } }
    .eta { margin: 0; font-size: 13px; color: var(--muted); }
    .done { display: none; margin: 8px 0 0; color: var(--ok); font-weight: 600; }

    .foot { margin: 22px 0 0; font-size: 14px; color: var(--muted); overflow-wrap: anywhere; }
    a { color: var(--accent); }
    .sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    @media (max-width: 360px) { .gears { transform: scale(.85); margin-bottom: 10px; } .box span { font-size: 10px; letter-spacing: .04em; } }
    @media (prefers-reduced-motion: reduce) { .gears svg, .pill i, .bar.wait > div { animation: none; } .bar > div { transition: none; } }
  </style>
</head>
<body>
  <main>
    <div class="gears" aria-hidden="true">
      <svg class="big" viewBox="0 0 56 56"><circle cx="28" cy="28" r="22" stroke-width="7" stroke-dasharray="7.2 7.2"/><circle cx="28" cy="28" r="17" stroke-width="3.5"/><circle cx="28" cy="28" r="6" stroke-width="3.5"/></svg>
      <svg class="small" viewBox="0 0 38 38"><circle cx="19" cy="19" r="15" stroke-width="5.5" stroke-dasharray="5.9 5.9"/><circle cx="19" cy="19" r="11.5" stroke-width="3"/><circle cx="19" cy="19" r="4" stroke-width="3"/></svg>
    </div>

    <span class="pill"><i></i> Pemeliharaan sedang berlangsung</span>
    <h1>Sedang dalam pemeliharaan</h1>
    <p class="msg">{{ $message }}</p>

    @if ($until)
      <section class="count" id="count" role="timer" aria-live="off"
        data-until="{{ $until->copy()->utc()->toIso8601String() }}"
        data-since="{{ $since ? $since->copy()->utc()->toIso8601String() : '' }}"
        data-now="{{ now()->utc()->toIso8601String() }}">
        <p class="label">Perkiraan selesai dalam</p>
        <div class="boxes" id="boxes">
          <div class="box" id="b-d" hidden><b>00</b><span>hari</span></div>
          <div class="box"><b id="n-h">00</b><span>jam</span></div>
          <div class="box"><b id="n-m">00</b><span>menit</span></div>
          <div class="box"><b id="n-s">00</b><span>detik</span></div>
        </div>
        <div class="bar" id="bar"><div id="bar-fill"></div></div>
        <p class="eta">Perkiraan selesai: {{ $until->translatedFormat('j F Y, H.i') }}&nbsp;WIB</p>
        <p class="done" id="done">Hampir selesai — memeriksa ulang…</p>
      </section>
      <noscript><p class="eta">Perkiraan selesai: {{ $until->translatedFormat('j F Y, H.i') }} WIB</p></noscript>
    @else
      <div class="bar wait" aria-hidden="true"><div></div></div>
      <p class="eta">Halaman ini terbuka otomatis begitu pemeliharaan selesai.</p>
    @endif

    <p class="foot">Layanan lain tetap berjalan. Kartu TapCard Anda tetap bisa dibuka. <a href="{{ $statusUrl }}">Lihat status layanan</a></p>
  </main>

  <script>
    (function () {
      // Memeriksa tiap beberapa detik: begitu domain ini tidak lagi 503, muat ulang otomatis.
      function recheck() {
        fetch(location.href, { method: 'HEAD', cache: 'no-store', credentials: 'omit' })
          .then(function (r) { if (r.status !== 503) location.reload(); })
          .catch(function () {});
      }
      var el = document.getElementById('count');
      if (!el) { setInterval(recheck, 30000); return; }

      var until = Date.parse(el.dataset.until);
      var since = el.dataset.since ? Date.parse(el.dataset.since) : null;
      var skew = Date.parse(el.dataset.now) - Date.now(); // jam server vs jam perangkat
      var $ = function (id) { return document.getElementById(id); };
      var pad = function (n) { return String(n).padStart(2, '0'); };
      var checked = 0;

      el.classList.add('on');
      function tick() {
        var now = Date.now() + skew;
        var left = Math.max(0, until - now);
        var s = Math.floor(left / 1000);
        var d = Math.floor(s / 86400);
        $('b-d').hidden = d < 1;
        $('boxes').style.setProperty('--cols', d < 1 ? 3 : 4);
        if (d >= 1) $('b-d').querySelector('b').textContent = pad(d);
        $('n-h').textContent = pad(Math.floor(s % 86400 / 3600));
        $('n-m').textContent = pad(Math.floor(s % 3600 / 60));
        $('n-s').textContent = pad(s % 60);
        var total = since ? until - since : 0;
        if (total > 0) $('bar-fill').style.width = Math.min(100, Math.max(2, (now - since) / total * 100)) + '%';
        else $('bar').classList.add('wait');
        if (left === 0) {
          $('done').style.display = 'block';
          if (now - checked > 15000) { checked = now; recheck(); }
        }
      }
      tick();
      setInterval(tick, 1000);
    })();
  </script>
</body>
</html>
