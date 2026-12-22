// Keranjang belanja yang sedang dilayani + perhitungan total
// (rumus sama dengan server: baris = round(harga x jumlah, 2) - diskon baris), termasuk
// harga satuan besar otomatis seperti kasir web (tier.js): 6 PCS = 1 PAK5 + 1 PCS.

import { round2 } from './util.js';
import * as db from './db.js';
import { bus } from './bus.js';
import { tierPlan } from './tier.js';

export const cart = {
  lines: [], // [{ key, good_id, name, code, units, good_unit_id, unit, price, quantity, discount }]
  memberId: null,
  memberName: null,
  totalDiscount: 0,
  payment: 'cash',
  note: '',
  // Biaya tambahan nota (kantong plastik, jasa kado): [{ key, name, nominal, base?, unit?, qty? }].
  // base/unit/qty: baris dari pilihan cepat; pilihan yang sama ditekan lagi = "Kantong plastik x2".
  extras: [],
};

/** Paling banyak baris biaya tambahan per nota (sama dengan server, BiayaTambahan::MAKS_BARIS). */
export const MAX_EXTRAS = 10;

let seq = 0;

/** Harga baris sebelum potongan; memakai harga satuan besar bila jumlahnya cukup (harga grosir). */
export const lineGross = (l) => {
  const plan = tierPlan(l);
  return plan ? plan.total : round2(l.price * l.quantity);
};
/** Harga baris tanpa harga grosir (untuk menampilkan berapa yang dihemat). */
export const lineNormal = (l) => round2(l.price * l.quantity);
export const lineSum = (l) => round2(lineGross(l) - (l.discount || 0));
export const subtotal = () => round2(cart.lines.reduce((a, l) => a + lineSum(l), 0));
export const extraTotal = () => round2((cart.extras || []).reduce((a, x) => a + (Number(x.nominal) || 0), 0));
/** Total akhir = barang - potongan akhir + biaya tambahan (rumus server TransactionSyncController). */
export const grandTotal = () => round2(subtotal() - (cart.totalDiscount || 0) + extraTotal());
export const itemCount = () => cart.lines.length;

function changed() {
  bus.emit('cart', cart);
  saveDraft();
}

let draftTimer = null;
function saveDraft() {
  clearTimeout(draftTimer);
  draftTimer = setTimeout(() => {
    db.setKv('cartDraft', JSON.parse(JSON.stringify(cart))).catch(() => {});
  }, 300);
}

/** Pulihkan keranjang yang belum selesai (mis. aplikasi tertutup tiba-tiba). */
export function restoreDraft() {
  const d = db.kv('cartDraft');
  if (d && Array.isArray(d.lines)) {
    Object.assign(cart, d);
    if (!Array.isArray(cart.extras)) cart.extras = []; // draf dari versi lama
    seq = cart.lines.concat(cart.extras).reduce((m, l) => Math.max(m, l.key || 0), 0);
  }
}

export function resetCart() {
  cart.lines = [];
  cart.memberId = null;
  cart.memberName = null;
  cart.totalDiscount = 0;
  cart.payment = 'cash';
  cart.note = '';
  cart.extras = [];
  changed();
}

// ---- Biaya tambahan ----

/** Pilihan cepat dari admin (Transaksi > Biaya Tambahan), ikut diunduh bersama data barang. */
export const extraOptions = () => {
  const list = db.kv('extraOptions', []);
  return Array.isArray(list) ? list : [];
};

/** Tambah baris biaya tambahan; nominal 0 = belum diisi kasir. */
export function addExtra(name, nominal = 0, unit = 0) {
  if (cart.extras.length >= MAX_EXTRAS) return null;
  const x = { key: ++seq, name: String(name || '').slice(0, 40), nominal: round2(Number(nominal) || 0) };
  if (unit > 0) Object.assign(x, { base: x.name, unit, qty: 1 });
  cart.extras.push(x);
  changed();
  return x;
}

/** Pilihan cepat ditekan: yang sama sudah ada = jumlahnya bertambah ("Kantong plastik x2"), seperti kasir web. */
export function presetExtra(opt) {
  const unit = Number(opt.nominal) || 0;
  const same = unit > 0 && cart.extras.find((x) => x.base === opt.name && x.unit === unit);
  if (same) {
    same.qty += 1;
    same.name = `${opt.name} x${same.qty}`.slice(0, 40);
    same.nominal = round2(unit * same.qty);
    changed();
    return same;
  }
  return addExtra(opt.name, unit, unit);
}

export const findExtra = (key) => cart.extras.find((x) => x.key === key);

/** Diubah kasir: bukan lagi hitungan pilihan cepat. */
export function updateExtra(key, { name, nominal }) {
  const x = findExtra(key);
  if (!x) return;
  x.name = String(name || '').slice(0, 40);
  x.nominal = round2(Math.max(0, Number(nominal) || 0));
  delete x.base;
  delete x.unit;
  delete x.qty;
  changed();
}

export function removeExtra(key) {
  cart.extras = cart.extras.filter((x) => x.key !== key);
  changed();
}

/** Biaya tambahan yang disimpan/dikirim: [{name, nominal}] (baris kosong dibuang). */
export const extraCharges = () =>
  (cart.extras || [])
    .map((x) => ({ name: String(x.name || '').trim(), nominal: round2(Number(x.nominal) || 0) }))
    .filter((x) => x.name || x.nominal);

/** Tambah barang. Barang + satuan yang sama digabung (jumlah ditambah). */
export function addGood(good, unit, qty = 1) {
  unit = unit || good.units[0];
  if (!unit) return null;
  let line = cart.lines.find((l) => l.good_unit_id === unit.good_unit_id && !l.discount);
  if (line) {
    line.quantity = round2(line.quantity + qty);
    // pindahkan ke paling akhir supaya tampil di atas daftar
    cart.lines.splice(cart.lines.indexOf(line), 1);
    cart.lines.push(line);
  } else {
    line = {
      key: ++seq,
      good_id: good.id,
      name: good.name,
      code: good.code,
      units: good.units.map((u) => ({ good_unit_id: u.good_unit_id, unit: u.unit, quantity: u.quantity, selling_price: u.selling_price })),
      good_unit_id: unit.good_unit_id,
      unit: unit.unit,
      price: Number(unit.selling_price) || 0,
      quantity: qty,
      discount: 0,
    };
    cart.lines.push(line);
  }
  changed();
  return line;
}

export const findLine = (key) => cart.lines.find((l) => l.key === key);

export function updateLine(key, patch) {
  const l = findLine(key);
  if (!l) return;
  if (patch.good_unit_id && patch.good_unit_id !== l.good_unit_id) {
    const u = l.units.find((x) => x.good_unit_id === patch.good_unit_id);
    if (u) {
      l.good_unit_id = u.good_unit_id;
      l.unit = u.unit;
      l.price = Number(u.selling_price) || 0;
    }
  }
  if (patch.quantity !== undefined) l.quantity = round2(patch.quantity);
  if (patch.discount !== undefined) l.discount = Math.max(0, Number(patch.discount) || 0);
  changed();
}

export function removeLine(key) {
  cart.lines = cart.lines.filter((l) => l.key !== key);
  changed();
}

export function setCart(patch) {
  Object.assign(cart, patch);
  changed();
}

/** Pesan kesalahan keranjang, atau null bila boleh dibayar. */
export function cartProblem() {
  if (!cart.lines.length) return 'Keranjang masih kosong.';
  for (const l of cart.lines) {
    if (!(l.quantity > 0)) return `Jumlah "${l.name}" harus lebih dari 0.`;
    if (l.discount > lineGross(l)) return `Diskon "${l.name}" lebih besar dari harganya.`;
  }
  if (cart.totalDiscount > subtotal()) return 'Potongan akhir lebih besar dari subtotal.';
  const extras = extraCharges();
  if (extras.length > MAX_EXTRAS) return `Biaya tambahan paling banyak ${MAX_EXTRAS} baris.`;
  for (const x of extras) {
    if (!x.name) return `Ada biaya tambahan ${x.nominal} tanpa nama. Isi namanya atau hapus barisnya.`;
    if (!(x.nominal > 0)) return `Biaya tambahan "${x.name}" nominalnya harus lebih dari 0.`;
  }
  return null;
}
