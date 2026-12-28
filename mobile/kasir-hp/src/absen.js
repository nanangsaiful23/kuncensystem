// Absen pegawai dari HP pribadi (menu Absen).
// Setiap tekan tombol disimpan dulu di HP, lalu dikirim ke server (langsung bila online).
// Server memakai jam server; jam HP hanya untuk menghitung berapa lama catatan tertahan di HP.

import * as db from './db.js';
import { api } from './api.js';
import { bus } from './bus.js';
import { uuidv4, isoLocal, dayKey } from './util.js';

export const LABEL = {
  masuk: 'Mulai kerja',
  istirahat: 'Istirahat',
  kembali: 'Kembali kerja',
  perjalanan: 'Perjalanan',
  sampai: 'Sampai',
  pulang: 'Pulang',
};

const LOCATE_MS = 10000; // batas menunggu GPS
const KEEP_DAYS = 3; // catatan terkirim disimpan di HP selama ini

export const absenInfo = { pending: 0, sending: false, error: null, errorKind: null };

/** Lokasi sekarang (bila diizinkan). null kalau ditolak / tidak dapat. */
function locate() {
  return new Promise((resolve) => {
    if (!navigator.geolocation) return resolve(null);
    let done = false;
    const finish = (v) => {
      if (!done) {
        done = true;
        resolve(v);
      }
    };
    setTimeout(() => finish(null), LOCATE_MS + 500);
    try {
      navigator.geolocation.getCurrentPosition(
        (p) => finish({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: Math.round(p.coords.accuracy || 0) }),
        () => finish(null),
        { enableHighAccuracy: true, timeout: LOCATE_MS, maximumAge: 60000 }
      );
    } catch (e) {
      finish(null);
    }
  });
}

/** Catatan hari ini: dari server (termasuk koreksi admin) + yang belum terkirim dari HP ini. */
export async function todayList() {
  const today = dayKey();
  const server = db.kv('absenToday');
  const list = server && server.day === today ? server.list.map((x) => ({ ...x, pending: false })) : [];
  const known = new Set(list.map((x) => x.client_uuid).filter(Boolean));
  for (const a of await db.allByIndex('absen', 'day', today)) {
    if (known.has(a.client_uuid)) continue;
    if (a.status === 'rejected') continue;
    list.push({ client_uuid: a.client_uuid, type: a.type, at: a.at || a.tapped_at, pending: a.status !== 'sent', offline: false });
  }
  return list.sort((a, b) => Date.parse(a.at) - Date.parse(b.at));
}

/**
 * Status dari urutan catatan: belum | kerja | istirahat | perjalanan | pulang,
 * plus total istirahat & perjalanan hari ini (ms; yang sedang berjalan dihitung sampai sekarang).
 */
export function stateOf(list, now = Date.now()) {
  let status = 'belum';
  let breakStart = null;
  let istirahat = 0;
  let jumlah = 0;
  let tripStart = null;
  let perjalanan = 0;
  let jumlahPerjalanan = 0;
  let masukAt = null;
  for (const x of list) {
    const t = Date.parse(x.at);
    if (x.type === 'masuk') {
      status = 'kerja';
      if (!masukAt) masukAt = t;
    } else if (x.type === 'istirahat') {
      if (status !== 'istirahat') {
        breakStart = t;
        jumlah++;
      }
      tripStart = null;
      status = 'istirahat';
    } else if (x.type === 'kembali') {
      if (status === 'istirahat' && breakStart) istirahat += t - breakStart;
      breakStart = null;
      status = 'kerja';
    } else if (x.type === 'perjalanan') {
      if (status !== 'perjalanan') {
        tripStart = t;
        jumlahPerjalanan++;
      }
      breakStart = null;
      status = 'perjalanan';
    } else if (x.type === 'sampai') {
      if (status === 'perjalanan' && tripStart) {
        perjalanan += t - tripStart;
        status = 'kerja';
      }
      tripStart = null;
    } else if (x.type === 'pulang') {
      tripStart = null;
      breakStart = null; // istirahat tanpa "kembali kerja": tidak dihitung (owner yang mengoreksi)
      status = 'pulang';
    }
  }
  if (status === 'istirahat' && breakStart) istirahat += Math.max(0, now - breakStart);
  if (status === 'perjalanan' && tripStart) perjalanan += Math.max(0, now - tripStart);
  return { status, istirahatMs: istirahat, jumlah, breakStart, perjalananMs: perjalanan, jumlahPerjalanan, tripStart, masukAt };
}

export async function refreshPending() {
  absenInfo.pending = await db.count('absen', 'status', 'pending');
  bus.emit('absen');
}

/** Tekan tombol: simpan dulu di HP, ambil lokasi, lalu kirim. */
export async function tap(type) {
  const now = new Date();
  const rec = {
    client_uuid: uuidv4(),
    type,
    tapped_at: isoLocal(now),
    at: now.toISOString(),
    day: dayKey(now),
    status: 'pending',
    locating: true,
    created: Date.now(),
  };
  await db.put('absen', rec);
  await refreshPending();

  const loc = await locate();
  const cur = (await db.get('absen', rec.client_uuid)) || rec;
  cur.locating = false;
  if (loc) Object.assign(cur, loc);
  await db.put('absen', cur);
  return send();
}

let sending = null;

/** Kirim semua catatan yang belum terkirim. Gagal karena offline: dicoba lagi otomatis. */
export function send() {
  if (sending) return sending;
  sending = doSend().finally(() => {
    sending = null;
    absenInfo.sending = false;
    bus.emit('absen');
  });
  return sending;
}

async function doSend() {
  const pending = (await db.allByIndex('absen', 'status', 'pending'))
    // Tunggu lokasi sebentar (maks. 15 detik) sebelum dikirim.
    .filter((a) => !a.locating || Date.now() - a.created > 15000)
    .sort((a, b) => a.created - b.created)
    .slice(0, 50);
  if (!pending.length) {
    await refreshPending();
    return { sent: 0 };
  }
  absenInfo.sending = true;
  bus.emit('absen');
  try {
    const r = await api.absen(
      pending.map((a) => ({
        client_uuid: a.client_uuid,
        type: a.type,
        tapped_at: a.tapped_at,
        lat: a.lat ?? null,
        lng: a.lng ?? null,
        accuracy: a.accuracy ?? null,
      }))
    );
    const byUuid = new Map((r.results || []).map((x) => [x.client_uuid, x]));
    let sent = 0;
    for (const a of pending) {
      const x = byUuid.get(a.client_uuid);
      if (!x) continue;
      if (x.status === 'saved' || x.status === 'duplicate') {
        a.status = 'sent';
        a.at = x.at || a.at;
        sent++;
      } else if (x.status === 'rejected') {
        a.status = 'rejected';
        a.message = x.message || 'Ditolak server';
      }
    }
    await db.bulk('absen', pending);
    if (Array.isArray(r.today)) await db.setKv('absenToday', { day: dayKey(), list: r.today });
    absenInfo.error = null;
    absenInfo.errorKind = null;
    await refreshPending();
    return { sent };
  } catch (e) {
    absenInfo.error = e.message;
    absenInfo.errorKind = e.kind;
    await refreshPending();
    return { sent: 0, error: e };
  }
}

/** Ambil catatan hari ini dari server (mis. koreksi admin, atau aplikasi baru dipasang ulang). */
export async function pullToday() {
  try {
    const r = await api.absenToday();
    if (Array.isArray(r.today)) await db.setKv('absenToday', { day: dayKey(), list: r.today });
    absenInfo.error = null;
    absenInfo.errorKind = null;
    bus.emit('absen');
    return true;
  } catch (e) {
    if (e.kind !== 'network' && e.kind !== 'timeout') {
      absenInfo.error = e.message;
      absenInfo.errorKind = e.kind;
      bus.emit('absen');
    }
    return false;
  }
}

/** Hapus catatan terkirim yang sudah lama. */
export async function pruneAbsen() {
  const cutoff = Date.now() - KEEP_DAYS * 86400000;
  const old = (await db.all('absen')).filter((a) => a.status !== 'pending' && a.created < cutoff).map((a) => a.client_uuid);
  if (old.length) await db.bulk('absen', [], old);
}
