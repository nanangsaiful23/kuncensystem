// Menu yang tampil di perangkat ini, diatur admin di halaman Kasir HP (Kasir / Absen).
// Server lama (belum mengirim daftar menu) = perangkat kasir.

import * as db from './db.js';
import { go } from './router.js';
import { goodsCount } from './catalog.js';

export const KASIR_VIEWS = ['download', 'lock', 'addCashier', 'kasir', 'bayar', 'selesai', 'riwayat', 'cekstok'];

export function menus() {
  const d = db.kv('device');
  return d && Array.isArray(d.menus) ? d.menus : ['kasir'];
}

export const hasMenu = (m) => menus().includes(m);

/** Pemilik HP (pegawai) untuk menu Absen: { id, name } atau null. */
export const owner = () => (db.kv('device') || {}).owner || null;

/** Buka layar awal sesuai menu perangkat. */
export function goHome() {
  if (!hasMenu('kasir')) return go('absen');
  if (!goodsCount() && !db.kv('catalogSince')) return go('download');
  return go('lock');
}

/** Jadwal cek stok rutin toko ini { time: 'HH:MM', days: [1..7], cashier_ids } atau null (diatur admin). */
export const cekStokJadwal = () => (db.kv('device') || {}).cek_stok || null;

/** Kasir ini boleh membuka menu Cek Stok? */
export function bolehCekStok(cashier) {
  const j = cekStokJadwal();
  return !!(j && cashier && Array.isArray(j.cashier_ids) && j.cashier_ids.includes(cashier.id));
}

/** Sudah waktunya tugas cek stok hari ini (hari jadwal & lewat jamnya, menurut jam HP)? */
export function cekStokWaktunya(now = new Date()) {
  const j = cekStokJadwal();
  if (!j) return false;
  const iso = now.getDay() === 0 ? 7 : now.getDay();
  const hhmm = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
  return (j.days || []).includes(iso) && hhmm >= j.time;
}
