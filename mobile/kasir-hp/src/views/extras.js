// Biaya tambahan nota (kantong plastik, jasa bungkus kado, ...): daftar di bawah keranjang +
// lembar pilihan cepat / ketik bebas. Dipakai Kasir HP (views/kasir.js) dan Kasir PC.
// Perilaku sama dengan kasir web (resources/views/layout/transaction/biaya-tambahan.blade.php):
// pilihan cepat dari admin, "Lainnya" ketik bebas, pilihan yang sama ditekan lagi = "x2".

import { openSheet, toast, moneyInput } from '../ui.js';
import { esc, rp } from '../util.js';
import { cart, extraOptions, addExtra, presetExtra, findExtra, updateExtra, removeExtra, extraTotal, MAX_EXTRAS } from '../cart.js';

/** Baris-baris biaya tambahan + tombol tambah. Klik: data-a="xadd" | "xedit" (dengan data-x) | "xdel". */
export function extrasHtml({ addLabel = '+ Biaya tambahan', hint = 'kantong, kado…' } = {}) {
  const rows = (cart.extras || [])
    .map(
      (x) => `
      <div class="extra" data-x="${x.key}">
        <span class="extra-name" data-a="xedit">🛍 ${x.name ? esc(x.name) : '<i class="muted">(tanpa nama)</i>'}</span>
        <b class="extra-nom" data-a="xedit">${x.nominal ? rp(x.nominal) : '<span class="disc">isi nominal</span>'}</b>
        <button type="button" class="extra-del" data-a="xdel" tabindex="-1" aria-label="Hapus biaya">✕</button>
      </div>`
    )
    .join('');
  return `<div class="extras">${rows}
    <button type="button" class="extra-add" data-a="xadd" tabindex="-1">${esc(addLabel)}${hint ? ` <small>(${esc(hint)})</small>` : ''}</button></div>`;
}

/** Klik di dalam extrasHtml(). true bila klik itu miliknya. */
export function handleExtrasClick(e) {
  const a = e.target.closest('[data-a]');
  if (!a || !['xadd', 'xedit', 'xdel'].includes(a.dataset.a)) return false;
  const row = e.target.closest('[data-x]');
  const key = row ? Number(row.dataset.x) : null;
  if (a.dataset.a === 'xadd') openExtras();
  if (a.dataset.a === 'xedit') editExtra(key);
  if (a.dataset.a === 'xdel') removeExtra(key);
  return true;
}

const full = () => cart.extras.length >= MAX_EXTRAS;

/**
 * Lembar tambah: tombol pilihan cepat (boleh ditekan berkali-kali) + Lainnya (ketik bebas).
 * name: nama yang langsung diisi di Lainnya (pilihan cepat tanpa nominal), lembar tertutup sesudah ditambah.
 */
export function openExtras({ onClose = null, name = '' } = {}) {
  const opts = extraOptions();
  const s = openSheet({
    title: 'Biaya tambahan',
    onClose,
    html: `
      ${
        opts.length
          ? `<div class="chips wrap" id="xo">${opts
              .map((o, i) => `<button type="button" class="chip" data-o="${i}">+ ${esc(o.name)}${o.nominal > 0 ? ` <b>${rp(o.nominal)}</b>` : ''}</button>`)
              .join('')}</div>`
          : '<div class="hint">Belum ada pilihan cepat. Admin bisa mengaturnya di web: Transaksi › Biaya Tambahan (lalu Sinkronkan).</div>'
      }
      <div id="xnow" class="hint"></div>
      <label for="xn">Lainnya</label>
      <div class="extra-form">
        <input id="xn" maxlength="40" placeholder="Nama biaya (mis. Jasa bungkus kado)" autocomplete="off">
        <input id="xv" inputmode="numeric" placeholder="Rp" autocomplete="off">
        <button type="button" class="btn" data-x="add">Tambah</button>
      </div>
      <div id="xerr" class="error" hidden></div>
      <div class="btn-row"><button type="button" class="btn btn-primary" data-x="done">Selesai</button></div>`,
  });
  const b = s.body;
  let typed = 0;
  moneyInput(b.querySelector('#xv'), (v) => (typed = v));
  const err = (m) => {
    const el = b.querySelector('#xerr');
    el.hidden = !m;
    el.textContent = m || '';
  };
  const paintNow = () => {
    b.querySelector('#xnow').innerHTML = cart.extras.length
      ? 'Sudah: ' + cart.extras.map((x) => `<b>${esc(x.name)}</b> ${rp(x.nominal)}`).join(' · ') + ` — jumlah <b>${rp(extraTotal())}</b>`
      : '';
  };
  paintNow();
  const closeAfterAdd = !!name;
  if (name) {
    b.querySelector('#xn').value = name;
    b.querySelector('#xv').focus();
  }
  const addTyped = () => {
    const name = b.querySelector('#xn').value.trim();
    if (!name) return err('Isi nama biayanya (mis. Jasa bungkus kado).');
    if (!(typed > 0)) return err('Isi nominalnya (lebih dari 0).');
    if (full()) return err(`Biaya tambahan paling banyak ${MAX_EXTRAS} baris.`);
    addExtra(name, typed);
    if (closeAfterAdd) return s.close();
    b.querySelector('#xn').value = '';
    b.querySelector('#xv').value = '';
    typed = 0;
    err(null);
    paintNow();
  };
  b.querySelector('#xn').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      b.querySelector('#xv').focus();
    }
  });
  b.querySelector('#xv').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      addTyped();
    }
  });
  b.addEventListener('click', (e) => {
    const o = e.target.closest('[data-o]');
    if (o) {
      const opt = opts[Number(o.dataset.o)];
      if (!(Number(opt.nominal) > 0)) {
        // nominal diisi kasir
        b.querySelector('#xn').value = opt.name;
        b.querySelector('#xv').focus();
        return;
      }
      if (full() && !cart.extras.some((x) => x.base === opt.name)) return err(`Biaya tambahan paling banyak ${MAX_EXTRAS} baris.`);
      presetExtra(opt);
      err(null);
      paintNow();
      return;
    }
    const x = e.target.closest('[data-x]');
    if (x && x.dataset.x === 'add') addTyped();
    if (x && x.dataset.x === 'done') {
      if (b.querySelector('#xn').value.trim() || typed > 0) {
        addTyped(); // yang sudah diketik ikut ditambahkan
        if (!b.querySelector('#xerr').hidden) return;
      }
      s.close();
    }
  });
  return s;
}

/** Ubah / hapus satu baris biaya tambahan. */
export function editExtra(key, { onClose = null } = {}) {
  const x = findExtra(key);
  if (!x) return null;
  const s = openSheet({
    title: 'Biaya tambahan',
    onClose,
    html: `
      <label for="en">Nama biaya</label>
      <input id="en" maxlength="40" value="${esc(x.name)}" autocomplete="off">
      <label for="ev">Nominal (Rp)</label>
      <input id="ev" inputmode="numeric" value="${x.nominal ? rp(x.nominal) : ''}" placeholder="0" autocomplete="off">
      <div id="eerr" class="error" hidden></div>
      <div class="btn-row">
        <button type="button" class="btn btn-danger" data-e="del">Hapus</button>
        <button type="button" class="btn btn-primary" data-e="ok">Simpan</button>
      </div>`,
  });
  const b = s.body;
  let nominal = x.nominal || 0;
  moneyInput(b.querySelector('#ev'), (v) => (nominal = v));
  const save = () => {
    const name = b.querySelector('#en').value.trim();
    const el = b.querySelector('#eerr');
    el.hidden = false;
    if (!name) return (el.textContent = 'Isi nama biayanya.');
    if (!(nominal > 0)) return (el.textContent = 'Nominal harus lebih dari 0.');
    if (name !== x.name || nominal !== x.nominal) updateExtra(key, { name, nominal });
    s.close();
  };
  b.querySelector('#ev').addEventListener('keydown', (e) => e.key === 'Enter' && (e.preventDefault(), save()));
  b.addEventListener('click', (e) => {
    const a = e.target.closest('[data-e]');
    if (a && a.dataset.e === 'del') {
      removeExtra(key);
      toast('Biaya tambahan dihapus.', 'ok');
      s.close();
    }
    if (a && a.dataset.e === 'ok') save();
  });
  b.querySelector(x.nominal ? '#en' : '#ev').focus(); // langsung: ketikan berikutnya tidak lari ke kolom cari (PC)
  return s;
}
