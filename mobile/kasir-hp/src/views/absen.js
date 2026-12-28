// Layar absen (menu Absen, HP pribadi pegawai): satu tombol besar yang berganti sendiri
// Mulai kerja -> Istirahat -> Kembali kerja -> ... -> Pulang.
// Toko yang memakai perjalanan (diatur admin): saat kerja ada tombol Perjalanan, lalu tombol besar
// menjadi Sampai. Tombol Sampai mengikuti status, jadi tetap ada walau admin mematikannya di tengah jalan.
// Pegawai hanya melihat catatannya sendiri hari ini dan lama istirahatnya.

import * as db from '../db.js';
import { go } from '../router.js';
import { bus } from '../bus.js';
import { esc, fmtTime } from '../util.js';
import { confirmBox, toast } from '../ui.js';
import { connBadgeHtml } from '../status.js';
import { owner, punyaBeranda, goHome, pakaiPerjalanan } from '../menu.js';
import { LABEL, absenInfo, todayList, stateOf, tap, send, pullToday, refreshPending } from '../absen.js';
import { canReachServer, startMonitor } from '../sync.js';

const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

function menit(ms) {
  const m = Math.floor(ms / 60000);
  if (m < 60) return `${m} menit`;
  return `${Math.floor(m / 60)} jam ${m % 60} menit`;
}

export function absenView(root) {
  startMonitor();
  const device = db.kv('device') || {};
  const atas = punyaBeranda();
  root.innerHTML = `
  <div class="screen">
    <header class="topbar">
      ${atas ? '<button type="button" class="icon-btn" data-a="back" aria-label="Kembali">←</button>' : ''}
      <div class="tb-left"><div class="tb-title">Absen</div><div class="tb-sub">${esc(device.name || '')}</div></div>
      <div class="tb-right"><span data-conn>${connBadgeHtml()}</span>
        ${atas ? '' : '<button type="button" class="icon-btn" data-a="settings" aria-label="Pengaturan">⚙</button>'}</div>
    </header>
    <div class="content" id="body"></div>
  </div>`;
  const body = root.querySelector('#body');
  let busyTap = false;
  let alive = true;

  async function draw() {
    if (!alive) return;
    const who = owner();
    const now = new Date();
    const list = await todayList();
    const st = stateOf(list, now.getTime());
    if (!alive) return;

    if (!who) {
      body.innerHTML = `
        <div class="card center">
          <p><b>HP ini belum ditautkan ke pegawai.</b></p>
          <p class="muted">Minta admin membuka <b>Pengaturan › Kasir HP</b>, tekan <b>Ubah</b> pada HP ini, lalu pilih pegawai pemiliknya.
          Setelah itu buka layar ini lagi saat ada internet.</p>
          <button type="button" class="btn btn-block" data-a="reload">Cek lagi</button>
        </div>`;
      return;
    }

    let statusText = 'Belum mulai kerja hari ini';
    let main = { type: 'masuk', cls: 'btn-primary', text: 'Mulai kerja' };
    let side = '';
    if (st.status === 'kerja') {
      statusText = `Sedang kerja${st.masukAt ? ` sejak <b>${fmtTime(st.masukAt)}</b>` : ''}`;
      main = { type: 'istirahat', cls: 'btn-istirahat', text: 'Istirahat' };
      side =
        (pakaiPerjalanan() ? `<button type="button" class="btn btn-block btn-perjalanan" data-tap="perjalanan" ${busyTap ? 'disabled' : ''}>Perjalanan</button>` : '') +
        '<button type="button" class="btn btn-block" data-tap="pulang">Pulang</button>';
    } else if (st.status === 'istirahat') {
      statusText = `Istirahat sejak <b>${fmtTime(st.breakStart)}</b> · ${menit(now - st.breakStart)}`;
      main = { type: 'kembali', cls: 'btn-primary', text: 'Kembali kerja' };
    } else if (st.status === 'perjalanan') {
      statusText = `Dalam perjalanan sejak <b>${fmtTime(st.tripStart)}</b> · ${menit(now - st.tripStart)}`;
      main = { type: 'sampai', cls: 'btn-perjalanan', text: 'Sampai' };
    } else if (st.status === 'pulang') {
      const last = list[list.length - 1];
      statusText = `Sudah pulang <b>${fmtTime(last && last.at)}</b>. Terima kasih!`;
      main = null;
      side = '<button type="button" class="btn btn-block" data-tap="masuk">Mulai kerja lagi</button>';
    }

    const pend = list.filter((x) => x.pending).length;
    let alert = '';
    if (absenInfo.errorKind && !['network', 'timeout'].includes(absenInfo.errorKind)) {
      alert = `<div class="alert a-red">${esc(absenInfo.error)}</div>`;
    } else if (pend) {
      alert = `<div class="alert a-yellow">⏳ ${pend} catatan belum terkirim. ${
        canReachServer() && !absenInfo.errorKind ? 'Sedang dikirim…' : 'Dikirim otomatis saat ada internet; jam tetap sesuai saat menekan tombol.'
      }</div>`;
    }

    body.innerHTML = `
      <div class="card absen-card">
        <div class="absen-hello">Halo, <b>${esc(who.name)}</b></div>
        <div class="muted small">${HARI[now.getDay()]}, ${now.getDate()} ${BULAN[now.getMonth()]} ${now.getFullYear()}</div>
        <div class="absen-status">${statusText}</div>
        ${main ? `<button type="button" class="btn ${main.cls} btn-block absen-main" data-tap="${main.type}" ${busyTap ? 'disabled' : ''}>${main.text}</button>` : ''}
        ${side}
      </div>
      ${alert}
      <div class="card">
        <div class="row-between"><span>Istirahat hari ini</span><b>${menit(st.istirahatMs)}${st.jumlah ? ` <small class="muted">(${st.jumlah}x)</small>` : ''}</b></div>
        ${
          pakaiPerjalanan() || st.jumlahPerjalanan
            ? `<div class="row-between"><span>Perjalanan hari ini</span><b>${menit(st.perjalananMs)}${st.jumlahPerjalanan ? ` <small class="muted">(${st.jumlahPerjalanan}x)</small>` : ''}</b></div>`
            : ''
        }
      </div>
      <div class="card">
        <div class="card-title">Catatan hari ini</div>
        ${
          list.length
            ? list
                .map(
                  (x) => `<div class="row-between absen-row"><span><b>${fmtTime(x.at)}</b> ${esc(LABEL[x.type] || x.type)}${
                    x.source === 'admin' ? ' <small class="muted">(koreksi admin)</small>' : ''
                  }</span><span class="small">${x.pending ? '<span class="st st-wait">⏳ belum terkirim</span>' : '<span class="st st-ok">✓</span>'}</span></div>`
                )
                .join('')
            : '<div class="muted small">Belum ada.</div>'
        }
      </div>
      <p class="muted small center">Lokasi HP dicatat saat menekan tombol.</p>`;
  }

  async function doTap(type) {
    if (busyTap) return;
    if (type === 'pulang') {
      const ok = await confirmBox('Catat pulang sekarang?', { ok: 'Pulang', title: 'Pulang' });
      if (!ok) return;
    }
    busyTap = true;
    draw();
    setTimeout(() => {
      busyTap = false;
      draw();
    }, 1500); // cegah tekan dua kali tanpa sengaja
    const r = await tap(type);
    if (r && r.sent) toast(`${LABEL[type]} tercatat`, 'ok');
    else if (r && r.error && ['network', 'timeout'].includes(r.error.kind)) toast(`${LABEL[type]} tersimpan di HP, dikirim saat online`, 'warn', 3500);
  }

  root.addEventListener('click', (e) => {
    const t = e.target.closest('[data-tap]');
    if (t) return doTap(t.dataset.tap);
    const a = e.target.closest('[data-a]');
    if (!a) return;
    if (a.dataset.a === 'settings') go('pengaturan');
    if (a.dataset.a === 'back') goHome();
    if (a.dataset.a === 'reload') pullToday().then(draw);
  });

  const offAbsen = bus.on('absen', draw);
  const offDevice = bus.on('device', draw);
  const offConn = bus.on('conn', () => {
    const c = root.querySelector('[data-conn]');
    if (c) c.innerHTML = connBadgeHtml();
  });
  const timer = setInterval(draw, 30000);

  refreshPending();
  draw();
  pullToday().then(draw);
  send();

  return {
    cleanup: () => {
      alive = false;
      offAbsen();
      offDevice();
      offConn();
      clearInterval(timer);
    },
    back: atas ? goHome : undefined,
  };
}
