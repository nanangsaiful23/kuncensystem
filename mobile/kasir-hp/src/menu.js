// Menu yang tampil di perangkat ini, diatur admin di halaman Kasir HP (Kasir / Absen).
// Server lama (belum mengirim daftar menu) = perangkat kasir.

import * as db from './db.js';
import { go } from './router.js';
import { goodsCount } from './catalog.js';

export const KASIR_VIEWS = ['download', 'lock', 'addCashier', 'kasir', 'bayar', 'selesai', 'riwayat'];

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
