// Menu Cek Stok (tugas cek stok rutin dari admin, mis. saat tutup toko).
// Pengecek tidak harus kasir: di HP toko pilih nama dulu, di HP pribadi otomatis pemiliknya.
// Satu hari bisa punya beberapa tugas (mis. Rokok, Sembako); pegawai memilih mau mengerjakan yang mana.
// Tugas tidak dikunci ke satu pegawai: hitungan yang sudah masuk tersimpan dan bisa dilanjutkan orang lain.
// Tiap barang dihitung fisiknya lalu langsung dikirim ke server (harus online). Stok sistem sengaja tidak ditampilkan.
//
//   (pilih nama) › daftar tugas (hanya bila lebih dari satu) › isi tugas

import { go, session } from '../router.js';
import { api } from '../api.js';
import { openSheet, toast, confirmBox, beep } from '../ui.js';
import { esc, qtyText, parseQty, fmtTime } from '../util.js';
import { findByCode, digitsKey } from '../catalog.js';
import { scan, stopScan } from '../scanner.js';
import { pegawaiCekStok, cekStokBanyak, catatCekStok, goHome } from '../menu.js';

const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

export function cekStokView(root, params, from) {
  const orang = pegawaiCekStok();
  // Kasir yang sedang masuk langsung dipakai kalau dicentang; bisa diganti lewat tombol Ganti.
  let who = orang.find((p) => session.cashier && p.id === session.cashier.id) || (orang.length === 1 ? orang[0] : null);
  root.innerHTML = `
  <div class="screen">
    <header class="topbar">
      <button type="button" class="icon-btn" data-a="back" aria-label="Kembali">←</button>
      <div class="tb-left"><div class="tb-title" id="title">Cek stok</div><div class="tb-sub" id="sub">Tugas harian</div></div>
      <div class="tb-right"><button type="button" class="icon-btn big" data-a="scan" aria-label="Scan barcode" hidden>📷</button></div>
    </header>
    <div class="content" id="body"><div class="empty">Memuat tugas…</div></div>
    <footer class="paybar" id="foot" hidden>
      <div class="paybar-total"><div class="muted small">Sudah dihitung</div><div class="total" id="progress">0/0</div></div>
      <button type="button" class="btn btn-primary big" data-a="finish">Selesai</button>
    </footer>
  </div>`;
  const $ = (s) => root.querySelector(s);
  let task = null;
  let daftar = []; // tugas hari ini: [{ schedule_id, name, time, status, total, counted, by }]
  let tugas = null; // tugas yang sedang dibuka (null = di daftar tugas, atau server lama)
  let alive = true;
  let muat = 0; // nomor permintaan terakhir; jawaban yang terlambat diabaikan

  // Naik satu tingkat: isi tugas › daftar tugas › asal (transaksi kalau dibuka dari pengingat, selain itu Beranda).
  function back() {
    if (tugas && daftar.length > 1) return mulai();
    return from === 'kasir' && session.cashier ? go('kasir') : goHome();
  }

  function judul(title, sub) {
    $('#title').textContent = title;
    $('#sub').textContent = sub;
  }

  const petugasHtml = () =>
    `<div class="cs-who"><span>👤 Dihitung oleh <b>${esc(who.name)}</b></span>${
      orang.length > 1 ? '<button type="button" class="btn btn-sm" data-a="who">Ganti</button>' : ''
    }</div>`;

  function renderWho() {
    muat++;
    judul(tugas ? tugas.name : 'Cek stok', 'Tugas harian');
    renderInfo(`
      <div class="card">
        <div class="card-title">Siapa yang mengecek stok?</div>
        <div class="cashier-list">${orang
          .map(
            (p) => `<button type="button" class="cashier" data-who="${p.id}"><span class="avatar">${esc(p.name.slice(0, 1).toUpperCase())}</span>
              <b>${esc(p.name)}</b></button>`
          )
          .join('')}</div>
      </div>`);
  }

  const STATUS = {
    siap: () => 'Belum dikerjakan',
    berjalan: (t) => (t.counted ? `Sudah ${t.counted}/${t.total} barang${t.by ? ' oleh ' + esc(t.by) : ''}` : 'Belum dikerjakan'),
    selesai: (t) => `✓ Selesai${t.by ? ' oleh ' + esc(t.by) : ''}`,
    belum: (t) => `Mulai jam ${esc(t.time)}`,
  };

  function renderDaftar() {
    judul('Cek stok', 'Tugas harian');
    const sisa = daftar.filter((t) => t.status === 'siap' || t.status === 'berjalan').length;
    renderInfo(
      petugasHtml() +
        `<div class="alert ${sisa ? 'a-yellow' : 'a-green'}">${sisa ? 'Pilih tugas yang mau dikerjakan. Tugas yang sudah dimulai boleh dilanjutkan siapa saja.' : 'Tidak ada tugas yang menunggu dikerjakan sekarang.'}</div>` +
        `<div class="cs-list">${daftar
          .map(
            (t) => `<button type="button" class="cs-item ${t.status === 'selesai' ? 'done' : ''}" data-tugas="${t.schedule_id}" ${t.status === 'belum' ? 'disabled' : ''}>
              <span class="cs-name">${esc(t.name)}<small>${STATUS[t.status](t)}</small></span>
              <span class="cs-qty">${t.total} barang</span>
            </button>`
          )
          .join('')}</div>`
    );
  }

  function renderTask() {
    const done = !!task.finished_at;
    const sisa = task.total - task.counted;
    $('[data-a="scan"]').hidden = done;
    $('#foot').hidden = done;
    $('#progress').textContent = `${task.counted}/${task.total}`;
    $('[data-a="finish"]').disabled = sisa > 0;
    judul(tugas ? tugas.name : 'Cek stok', `${task.counted}/${task.total} barang dihitung`);

    const head = done
      ? `<div class="alert a-green">✅ Selesai jam ${fmtTime(task.finished_at)}${task.counted_by ? ' oleh ' + esc(task.counted_by) : ''}. Terima kasih!</div>` +
        (daftar.length > 1 ? '<div class="center"><button type="button" class="btn" data-a="daftar">Lihat tugas lain</button></div>' : '')
      : petugasHtml() +
        `<div class="alert a-yellow">Hitung jumlah fisik di rak/gudang untuk setiap barang (dalam satuan yang tertulis),
           lalu tekan barangnya untuk mengisi. Tekan 📷 untuk scan barcode.${sisa ? ` Sisa <b>${sisa}</b> barang.` : ' Semua sudah dihitung, tekan <b>Selesai</b>.'}</div>` +
        (sisa ? '<div class="muted small center">Tidak jadi? Tekan ← saja. Hitungan tersimpan dan bisa dilanjutkan pegawai lain.</div>' : '');

    const rows = task.items
      .map(
        (it) => `
        <button type="button" class="cs-item ${it.real_stock !== null ? 'done' : ''}" data-good="${it.good_id}" ${done ? 'disabled' : ''}>
          <span class="cs-no">${it.no}.</span>
          <span class="cs-name">${esc(it.name)}<small>${esc(it.code)}${it.by ? ' · ' + esc(it.by) : ''}</small></span>
          <span class="cs-qty">${it.real_stock !== null ? `<b>${qtyText(it.real_stock)}</b> ${esc(it.unit)}` : `<em>${esc(it.unit)}</em>`}</span>
        </button>`
      )
      .join('');
    $('#body').innerHTML = head + `<div class="cs-list">${rows || '<div class="empty">Daftar kosong.</div>'}</div>`;
  }

  function renderInfo(html) {
    $('[data-a="scan"]').hidden = true;
    $('#foot').hidden = true;
    $('#body').innerHTML = html;
  }

  /** Ambil daftar tugas; kalau hanya satu, langsung dibuka. Server lama: langsung ke tugasnya. */
  async function loadDaftar() {
    const n = ++muat;
    try {
      const r = await api.cekStokDaftar(who.id);
      if (!alive || n !== muat) return;
      daftar = r.tasks;
      await catatCekStok(Object.fromEntries(daftar.map((t) => [t.schedule_id, t.status === 'selesai'])));
      if (!alive || n !== muat) return;
      if (daftar.length === 1) return buka(daftar[0]);
      if (daftar.length) return renderDaftar();
      renderInfo(`<div class="empty">Hari ${HARI[new Date().getDay()]} tidak ada jadwal cek stok.</div>`);
    } catch (e) {
      if (alive && n === muat) renderGagal(e);
    }
  }

  function buka(t) {
    tugas = t;
    judul(t.name, 'Memuat…');
    $('#body').innerHTML = '<div class="empty">Memuat tugas…</div>';
    load();
  }

  async function load() {
    const n = ++muat;
    try {
      const r = await api.cekStok(who.id, tugas ? tugas.schedule_id : undefined);
      if (!alive || n !== muat) return;
      if (r.status === 'ada') {
        task = r.task;
        await catatCekStok({ [tugas ? tugas.schedule_id : 0]: !!task.finished_at });
        if (!alive || n !== muat) return;
        renderTask();
      } else if (r.status === 'belum') {
        renderInfo(`<div class="empty">⏰ Tugas cek stok hari ini muncul mulai jam <b>${esc(r.time)}</b>.</div>`);
      } else if (r.status === 'libur') {
        renderInfo(`<div class="empty">Hari ${HARI[new Date().getDay()]} tidak ada jadwal cek stok.</div>`);
      } else {
        renderInfo('<div class="empty">Jadwal cek stok sedang dimatikan admin.</div>');
      }
    } catch (e) {
      if (alive && n === muat) renderGagal(e);
    }
  }

  function renderGagal(e) {
    renderInfo(`<div class="alert a-red">${esc(e.message)}</div>
      <div class="center"><button type="button" class="btn" data-a="retry">↻ Coba lagi</button></div>
      <div class="muted small center">Menu Cek Stok butuh internet.</div>`);
  }

  function openItem(goodId) {
    const it = task && task.items.find((x) => x.good_id === goodId);
    if (!it || task.finished_at) return;
    const s = openSheet({
      title: `${it.no}. ${it.name}`,
      html: `
        <div class="muted small">${esc(it.code)}</div>
        <label class="cs-label">Jumlah fisik (${esc(it.unit)})</label>
        <input id="cs-qty" class="cs-input" type="text" inputmode="decimal" autocomplete="off"
          value="${it.real_stock !== null ? qtyText(it.real_stock) : ''}" placeholder="0">
        <div class="muted small">Hitung semua yang ada di toko (rak, etalase, gudang). Kosong di rak = isi 0.</div>
        <button type="button" class="btn btn-primary btn-block big" data-s="save">Simpan</button>`,
    });
    const input = s.body.querySelector('#cs-qty');
    setTimeout(() => input.focus(), 50);
    const save = async () => {
      const qty = parseQty(input.value);
      if (Number.isNaN(qty) || qty < 0) {
        toast('Isi jumlah dengan angka (boleh 0).', 'warn');
        return;
      }
      const btn = s.body.querySelector('[data-s="save"]');
      btn.disabled = true;
      try {
        const r = await api.cekStokHitung(task.id, who.id, it.good_id, qty);
        task = r.task;
        s.close();
        renderTask();
        toast(`${it.name}: ${qtyText(qty)} ${it.unit} ✓`, 'ok');
      } catch (e) {
        btn.disabled = false;
        toast(e.message, 'error', 4000);
        if (e.data && e.data.task) {
          task = e.data.task;
          s.close();
          renderTask();
        }
      }
    };
    s.body.querySelector('[data-s="save"]').onclick = save;
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') save();
    });
  }

  async function doScan() {
    try {
      await scan({
        title: 'Scan barang yang mau dihitung',
        onCode: async (code) => {
          // Cocokkan ke daftar tugas dulu: HP pribadi tidak mengunduh data barang.
          const c = String(code).trim().toLowerCase();
          const k = digitsKey(c);
          const it =
            task.items.find((x) => String(x.code).trim().toLowerCase() === c) ||
            (k && task.items.find((x) => digitsKey(String(x.code).trim()) === k));
          const g = it ? null : findByCode(code);
          if (!it) {
            beep(false);
            toast(g ? `${g.name} tidak ada di daftar cek stok hari ini.` : `Barcode ${code} tidak ada di daftar cek stok hari ini.`, 'warn', 3500);
            return;
          }
          beep(true);
          stopScan();
          openItem(it.good_id);
        },
      });
    } catch (e) {
      toast(e.message, 'error', 4000);
    }
  }

  async function finish() {
    if (!task || task.counted < task.total) return;
    const ok = await confirmBox(`Semua ${task.total} barang sudah dihitung. Tandai ${tugas && daftar.length > 1 ? `tugas ${tugas.name}` : 'cek stok hari ini'} selesai? Sesudah ini angka tidak bisa diubah.`, {
      title: 'Selesai cek stok',
      ok: 'Selesai',
    });
    if (!ok) return;
    try {
      const r = await api.cekStokSelesai(task.id, who.id);
      task = r.task;
      await catatCekStok({ [tugas ? tugas.schedule_id : 0]: true });
      renderTask();
      toast('Cek stok selesai, terima kasih ✓', 'ok', 3500);
    } catch (e) {
      toast(e.message, 'error', 4000);
    }
  }

  root.addEventListener('click', (e) => {
    const a = e.target.closest('[data-a]');
    if (a) {
      if (a.dataset.a === 'back') back();
      if (a.dataset.a === 'scan') doScan();
      if (a.dataset.a === 'finish') finish();
      if (a.dataset.a === 'retry') lanjut();
      if (a.dataset.a === 'daftar') mulai();
      if (a.dataset.a === 'who') renderWho();
      return;
    }
    const p = e.target.closest('[data-who]');
    if (p) {
      who = orang.find((x) => x.id === Number(p.dataset.who));
      return lanjut(); // ganti pengecek di tengah tugas: tetap di tugas yang sama
    }
    const t = e.target.closest('[data-tugas]');
    if (t) return buka(daftar.find((x) => x.schedule_id === Number(t.dataset.tugas)));
    const item = e.target.closest('[data-good]');
    if (item) openItem(Number(item.dataset.good));
  });

  /** Mulai dari daftar tugas (server lama: langsung tugasnya). */
  function mulai() {
    tugas = null;
    task = null;
    judul('Cek stok', 'Tugas harian');
    renderInfo('<div class="empty">Memuat tugas…</div>');
    if (cekStokBanyak()) loadDaftar();
    else load();
  }

  const lanjut = () => (tugas ? buka(tugas) : mulai());

  if (who) mulai();
  else if (orang.length) renderWho();
  else renderInfo('<div class="empty">Belum ada pegawai yang diberi akses Cek Stok di HP ini. Minta admin mencentangnya di Pengaturan › Kasir HP › Cek Stok Rutin.</div>');

  return {
    cleanup: () => {
      alive = false;
    },
    back,
  };
}
