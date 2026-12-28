// Menu yang tampil di perangkat ini, dan aturan pindah layar.
//
//   Beranda                      (hanya bila ada lebih dari satu menu; kalau satu, menu itu langsung jadi layar depan)
//   ├─ Kasir: pilih kasir + PIN › transaksi › bayar / riwayat
//   ├─ Absen
//   ├─ Cek stok
//   └─ Pengaturan
//
// Tombol kembali (← dan tombol Android) selalu naik satu tingkat. ⚙ hanya ada di layar depan.
// Kasir & Absen diatur admin per perangkat (halaman Kasir HP). Cek Stok mengikuti pegawai yang
// dicentang di halaman Cek Stok Rutin, jadi tidak harus HP kasir atau pegawai kasir.
// Server lama (belum mengirim daftar menu) = perangkat kasir.

import * as db from './db.js';
import { go, session, punyaLayar } from './router.js';
import { goodsCount } from './catalog.js';
import { bus } from './bus.js';
import { dayKey } from './util.js';

export const KASIR_VIEWS = ['download', 'lock', 'addCashier', 'kasir', 'bayar', 'selesai', 'riwayat'];

export function menus() {
  const d = db.kv('device');
  return d && Array.isArray(d.menus) ? d.menus : ['kasir'];
}

export const hasMenu = (m) => menus().includes(m);

/** Pemilik HP (pegawai) untuk menu Absen: { id, name } atau null. */
export const owner = () => (db.kv('device') || {}).owner || null;

/** Absen memakai Perjalanan & Sampai? (diatur admin per toko; server lama tidak mengirimnya = tidak) */
export const pakaiPerjalanan = () => !!((db.kv('device') || {}).absen || {}).perjalanan;

/** Menu yang bisa dibuka di perangkat ini, urut tampil. */
export function menuUtama() {
  const out = ['kasir', 'absen'].filter(hasMenu);
  if (pegawaiCekStok().length) out.push('cekstok');
  return out;
}

/** Ada Beranda di atas layar menu? (Kasir PC tidak punya layar Beranda.) */
export const punyaBeranda = () => punyaLayar('home') && menuUtama().length > 1;

/** Buka layar paling depan. */
export function goHome() {
  if (punyaBeranda()) return go('home');
  return hasMenu('kasir') ? bukaKasir() : go('absen');
}

/** Buka menu Kasir: lanjutkan kasir yang masih masuk, kalau tidak pilih kasir + PIN. */
export function bukaKasir() {
  if (session.cashier) return go('kasir');
  if (!goodsCount() && !db.kv('catalogSince')) return go('download');
  return go('lock');
}

/** Jadwal cek stok rutin toko ini { tugas, cashier_ids, pegawai } atau null (diatur admin). */
export const cekStokJadwal = () => (db.kv('device') || {}).cek_stok || null;

/** Kasir ini boleh membuka menu Cek Stok? */
export function bolehCekStok(cashier) {
  const j = cekStokJadwal();
  return !!(j && cashier && Array.isArray(j.cashier_ids) && j.cashier_ids.includes(cashier.id));
}

/**
 * Yang bisa mengecek stok di perangkat ini [{ id, name }]; kosong = menu Cek Stok tidak tampil.
 * HP pribadi (tanpa menu Kasir): hanya pemiliknya. HP toko: semua pegawai yang dicentang admin.
 */
export function pegawaiCekStok() {
  const j = cekStokJadwal();
  if (!j) return [];
  // Server lama tidak mengirim nama dan hanya melayani HP kasir: pakai kasir yang sedang masuk.
  if (!Array.isArray(j.pegawai)) return hasMenu('kasir') && bolehCekStok(session.cashier) ? [session.cashier] : [];
  if (hasMenu('kasir')) return j.pegawai;
  const own = owner();
  return own && bolehCekStok(own) ? [own] : [];
}

/** Server mengenal beberapa tugas per hari? (Server lama: satu tugas, tanpa daftar.) */
export const cekStokBanyak = () => Array.isArray((cekStokJadwal() || {}).tugas);

/** Semua tugas cek stok [{ id, name, time: 'HH:MM', days: [1..7], selesai: 'YYYY-MM-DD' | null }]. */
function cekStokTugas() {
  const j = cekStokJadwal();
  if (!j) return [];
  if (Array.isArray(j.tugas)) return j.tugas;
  return [{ id: 0, name: 'Cek stok', time: j.time, days: j.days || [], selesai: j.selesai || null }];
}

/**
 * Tugas cek stok hari ini menurut jam HP:
 *   semua = tugas yang dijadwalkan hari ini, nanti = belum jamnya, belum = sudah waktunya tetapi belum selesai.
 */
export function cekStokHariIni(now = new Date()) {
  const hari = now.getDay() === 0 ? 7 : now.getDay();
  const hhmm = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
  const semua = cekStokTugas().filter((t) => (t.days || []).includes(hari));
  const sisa = semua.filter((t) => t.selesai !== dayKey(now));
  return { semua, belum: sisa.filter((t) => hhmm >= t.time), nanti: sisa.filter((t) => hhmm < t.time) };
}

/**
 * Catat keadaan tugas dari server ke data perangkat, supaya Beranda & pengingat langsung benar
 * tanpa menunggu ping berikutnya. selesai = { [id tugas]: true/false }.
 */
export async function catatCekStok(selesai) {
  const device = db.kv('device');
  const j = device && device.cek_stok;
  if (!j) return;
  const tanda = (id, lama) => (id in selesai ? (selesai[id] ? dayKey() : null) : lama || null);
  const cek_stok = Array.isArray(j.tugas)
    ? { ...j, tugas: j.tugas.map((t) => ({ ...t, selesai: tanda(t.id, t.selesai) })) }
    : { ...j, selesai: tanda(0, j.selesai) };
  const baru = { ...device, cek_stok };
  await db.setKv('device', baru);
  bus.emit('device', baru);
}
