{{-- Gaya chip/garis toko untuk tampilan semua toko (sekali per halaman). --}}
@once
<style>
  .stok-semua-toko { display:flex; flex-wrap:wrap; gap:4px; margin-top:6px; justify-content:inherit; }
  .sst-chip { display:inline-flex; align-items:center; gap:4px; font-size:12px; line-height:1.3; padding:2px 7px; border-radius:20px;
              background:#f4f4f4; color:#333; border:1px solid transparent; white-space:nowrap; }
  .sst-chip i, .sst-harga i { display:inline-block; width:8px; height:8px; border-radius:50%; background:var(--sst); flex-shrink:0; }
  .sst-chip b { font-weight:700; }
  .sst-chip.aktif { border-color:var(--sst); background:#fff; }
  .sst-chip.habis b { color:#999; }
  .sst-chip.minus b { color:#dd4b39; }
  .sst-harga { display:flex; align-items:center; gap:4px; font-size:11.5px; color:#555; margin-top:2px; }
  .sst-sama { font-size:11px; color:#2a7a4b; margin-top:4px; }
</style>
@endonce
