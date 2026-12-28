// Beranda: layar paling depan bila perangkat punya lebih dari satu menu (Kasir, Absen, Cek Stok).
// Semua menu dibuka dari sini dan tombol kembali selalu berakhir di sini.

import * as db from '../db.js';
import { go, session } from '../router.js';
import { bus } from '../bus.js';
import { esc, fmtTime } from '../util.js';
import { mountStatus } from '../status.js';
import { syncInfo, startMonitor } from '../sync.js';
import { itemCount } from '../cart.js';
import { todayList, stateOf } from '../absen.js';
import { menuUtama, bukaKasir, owner, cekStokHariIni } from '../menu.js';

export function homeView(root) {
  startMonitor();
  const device = db.kv('device') || {};
  root.innerHTML = `
  <div class="screen">
    <header class="topbar">
      <div class="tb-left"><div class="tb-title">${esc((device.store && device.store.name) || 'Kasir HP')} <span class="dev-code">${esc(device.code || '')}</span></div>
        <div class="tb-sub">${esc(device.name || '')}</div></div>
      <div class="tb-right"><span data-status="conn"></span>
        <button type="button" class="icon-btn" data-a="settings" aria-label="Pengaturan">⚙</button></div>
    </header>
    <div data-status="alerts"></div>
    <div class="content" id="tiles"></div>
  </div>`;
  let alive = true;

  const tile = (menu, icon, title, sub, warn = false) => `
    <button type="button" class="tile ${warn ? 'tile-warn' : ''}" data-menu="${menu}">
      <span class="tile-icon">${icon}</span>
      <span class="tile-main"><b>${title}</b><small>${sub}</small></span>
      <span class="tile-go">›</span>
    </button>`;

  function kasirTile() {
    const kirim = syncInfo.pending ? ` · ⏳ ${syncInfo.pending} belum terkirim` : '';
    if (!session.cashier) return tile('kasir', '🛒', 'Kasir', 'Pilih nama kasir, lalu PIN' + kirim);
    const isi = itemCount();
    return (
      tile('kasir', '🛒', 'Kasir', `👤 ${esc(session.cashier.name)}${isi ? ` · ${isi} barang di keranjang` : ''}${kirim}`) +
      '<button type="button" class="tile-sub" data-a="lock">🔒 Kunci / ganti kasir</button>'
    );
  }

  async function absenTile() {
    const who = owner();
    if (!who) return tile('absen', '🕒', 'Absen', 'HP ini belum ditautkan ke pegawai');
    const st = stateOf(await todayList(), Date.now());
    const status =
      st.status === 'kerja'
        ? `Sedang kerja${st.masukAt ? ' sejak ' + fmtTime(st.masukAt) : ''}`
        : st.status === 'istirahat'
          ? `Istirahat sejak ${fmtTime(st.breakStart)}`
          : st.status === 'perjalanan'
            ? `Dalam perjalanan sejak ${fmtTime(st.tripStart)}`
            : st.status === 'pulang'
              ? 'Sudah pulang'
              : 'Belum mulai kerja';
    return tile('absen', '🕒', 'Absen', `${esc(who.name)} · ${status}`);
  }

  function cekStokTile() {
    const { semua, belum, nanti } = cekStokHariIni();
    const t = (sub, warn) => tile('cekstok', '📋', 'Cek stok', sub, warn);
    if (!semua.length) return t('Tidak ada jadwal hari ini');
    if (belum.length) return t(semua.length === 1 ? 'Tugas hari ini belum selesai' : `${belum.length} tugas belum selesai`, true);
    if (!nanti.length) return t('✓ Selesai hari ini');
    const jam = nanti.map((x) => x.time).sort()[0];
    return t(nanti.length < semua.length ? `Tugas berikutnya jam ${esc(jam)}` : `Mulai jam ${esc(jam)}`);
  }

  async function draw() {
    const absen = menuUtama().includes('absen') ? await absenTile() : '';
    if (!alive) return;
    root.querySelector('#tiles').innerHTML = menuUtama()
      .map((m) => (m === 'kasir' ? kasirTile() : m === 'absen' ? absen : cekStokTile()))
      .join('');
  }

  root.addEventListener('click', (e) => {
    const m = e.target.closest('[data-menu]');
    if (m) return m.dataset.menu === 'kasir' ? bukaKasir() : go(m.dataset.menu);
    const a = e.target.closest('[data-a]');
    if (a && a.dataset.a === 'settings') go('pengaturan');
    if (a && a.dataset.a === 'lock') {
      session.cashier = null;
      draw();
    }
  });

  const offStatus = mountStatus(root, () => go('pengaturan'));
  const offs = ['device', 'sync', 'absen'].map((ev) => bus.on(ev, draw));
  const timer = setInterval(draw, 30000);
  draw();

  return {
    cleanup: () => {
      alive = false;
      offStatus();
      offs.forEach((off) => off());
      clearInterval(timer);
    },
  };
}
