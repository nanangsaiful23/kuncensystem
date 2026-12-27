// Menu Cek Stok (tugas cek stok rutin dari admin, mis. saat tutup toko).
// Pengecek tidak harus kasir: di HP toko pilih nama dulu, di HP pribadi otomatis pemiliknya.
// Daftar barang hari ini sama untuk semua pegawai toko; tiap barang dihitung fisiknya lalu
// langsung dikirim ke server (harus online). Stok sistem sengaja tidak ditampilkan.

import * as db from '../db.js';
import { go, session } from '../router.js';
import { api } from '../api.js';
import { openSheet, toast, confirmBox, beep } from '../ui.js';
import { esc, qtyText, parseQty, dayKey, fmtTime } from '../util.js';
import { findByCode, digitsKey } from '../catalog.js';
import { scan, stopScan } from '../scanner.js';
import { pegawaiCekStok, goHome } from '../menu.js';

const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

export function cekStokView(root, params, from) {
  const orang = pegawaiCekStok();
  // Kasir yang sedang masuk langsung dipakai kalau dicentang; bisa diganti lewat tombol Ganti.
  let who = orang.find((p) => session.cashier && p.id === session.cashier.id) || (orang.length === 1 ? orang[0] : null);
  root.innerHTML = `
  <div class="screen">
    <header class="topbar">
      <button type="button" class="icon-btn" data-a="back" aria-label="Kembali">←</button>
      <div class="tb-left"><div class="tb-title">Cek stok</div><div class="tb-sub" id="sub">Tugas harian</div></div>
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
  let alive = true;

  // Dibuka dari pengingat di layar transaksi: kembali ke transaksi itu.
  const back = () => (from === 'kasir' && session.cashier ? go('kasir') : goHome());

  const petugasHtml = () =>
    `<div class="cs-who"><span>👤 Dihitung oleh <b>${esc(who.name)}</b></span>${
      orang.length > 1 ? '<button type="button" class="btn btn-sm" data-a="who">Ganti</button>' : ''
    }</div>`;

  function renderWho() {
    $('#sub').textContent = 'Tugas harian';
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

  function renderTask() {
    const done = !!task.finished_at;
    const sisa = task.total - task.counted;
    $('[data-a="scan"]').hidden = done;
    $('#foot').hidden = done;
    $('#progress').textContent = `${task.counted}/${task.total}`;
    $('[data-a="finish"]').disabled = sisa > 0;
    $('#sub').textContent = `${task.counted}/${task.total} barang dihitung`;

    const head = done
      ? `<div class="alert a-green">✅ Selesai jam ${fmtTime(task.finished_at)}${task.counted_by ? ' oleh ' + esc(task.counted_by) : ''}. Terima kasih!</div>`
      : petugasHtml() +
        `<div class="alert a-yellow">Hitung jumlah fisik di rak/gudang untuk setiap barang (dalam satuan yang tertulis),
           lalu tekan barangnya untuk mengisi. Tekan 📷 untuk scan barcode.${sisa ? ` Sisa <b>${sisa}</b> barang.` : ' Semua sudah dihitung, tekan <b>Selesai</b>.'}</div>`;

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

  async function load() {
    try {
      const r = await api.cekStok(who.id);
      if (!alive) return;
      if (r.status === 'ada') {
        task = r.task;
        if (task.finished_at) await db.setKv('cekStokSelesai', dayKey());
        renderTask();
      } else if (r.status === 'belum') {
        renderInfo(`<div class="empty">⏰ Tugas cek stok hari ini muncul mulai jam <b>${esc(r.time)}</b>.</div>`);
      } else if (r.status === 'libur') {
        renderInfo(`<div class="empty">Hari ${HARI[new Date().getDay()]} tidak ada jadwal cek stok.</div>`);
      } else {
        renderInfo('<div class="empty">Jadwal cek stok sedang dimatikan admin.</div>');
      }
    } catch (e) {
      if (!alive) return;
      renderInfo(`<div class="alert a-red">${esc(e.message)}</div>
        <div class="center"><button type="button" class="btn" data-a="retry">↻ Coba lagi</button></div>
        <div class="muted small center">Menu Cek Stok butuh internet.</div>`);
    }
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
    const ok = await confirmBox(`Semua ${task.total} barang sudah dihitung. Tandai cek stok hari ini selesai? Sesudah ini angka tidak bisa diubah.`, {
      title: 'Selesai cek stok',
      ok: 'Selesai',
    });
    if (!ok) return;
    try {
      const r = await api.cekStokSelesai(task.id, who.id);
      task = r.task;
      await db.setKv('cekStokSelesai', dayKey());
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
      if (a.dataset.a === 'retry') mulai();
      if (a.dataset.a === 'who') renderWho();
      return;
    }
    const p = e.target.closest('[data-who]');
    if (p) {
      who = orang.find((x) => x.id === Number(p.dataset.who));
      return mulai();
    }
    const item = e.target.closest('[data-good]');
    if (item) openItem(Number(item.dataset.good));
  });

  function mulai() {
    $('#body').innerHTML = '<div class="empty">Memuat tugas…</div>';
    load();
  }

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
