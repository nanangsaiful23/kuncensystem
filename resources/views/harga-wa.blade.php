<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#128C7E">
<title>Harga WA{{ $pesan['toko'] ? ' - ' . $pesan['toko'] : '' }}</title>
<style>
    * { box-sizing:border-box; }
    body { margin:0; font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; background:#ece5dd; color:#111; }
    .wrap { max-width:560px; margin:0 auto; padding:14px 14px 110px; }
    h1 { font-size:17px; margin:4px 2px 10px; color:#075E54; }
    .teks { white-space:pre-wrap; background:#dcf8c6; border-radius:10px; padding:14px; font-size:16px; line-height:1.45; box-shadow:0 1px 1px rgba(0,0,0,.15); }
    .bar { position:fixed; left:0; right:0; bottom:0; display:flex; gap:10px; padding:12px 14px calc(12px + env(safe-area-inset-bottom)); background:#fff; box-shadow:0 -2px 8px rgba(0,0,0,.12); justify-content:center; }
    .bar button, .bar a { flex:1; max-width:260px; font-size:17px; font-weight:600; border:0; border-radius:24px; padding:13px; text-align:center; text-decoration:none; cursor:pointer; }
    .salin { background:#128C7E; color:#fff; }
    .kirim { background:#25D366; color:#fff; }
    .kosong { color:#666; padding:20px; text-align:center; }
</style>
</head>
<body>
<div class="wrap">
    <h1>Harga hari ini{{ $pesan['toko'] ? ' · ' . $pesan['toko'] : '' }}</h1>
    @if(count($pesan['barang']))
        <div class="teks" id="teks">{{ $pesan['teks'] }}</div>
    @else
        <div class="kosong">Belum ada barang. Atur di sistem: Barang &rsaquo; Broadcast Harga WA.</div>
    @endif
</div>
@if(count($pesan['barang']))
<div class="bar">
    <button type="button" class="salin" onclick="salin(this)">Salin</button>
    <a class="kirim" href="https://wa.me/?text={{ rawurlencode($pesan['teks']) }}">Kirim ke WA</a>
</div>
<script>
function salin(btn) {
    var teks = document.getElementById('teks').innerText;
    var ok = function () { btn.textContent = '✓ Tersalin'; setTimeout(function () { btn.textContent = 'Salin'; }, 1500); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(teks).then(ok); return; }
    var ta = document.createElement('textarea'); ta.value = teks; document.body.appendChild(ta); ta.select();
    document.execCommand('copy'); document.body.removeChild(ta); ok();
}
</script>
@endif
</body>
</html>
