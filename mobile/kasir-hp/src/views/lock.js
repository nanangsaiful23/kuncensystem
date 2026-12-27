// Layar: pilih kasir + PIN (bisa offline), dan tambah kasir (login online email + password, lalu buat PIN).

import * as db from '../db.js';
import { api } from '../api.js';
import { go, session } from '../router.js';
import { openSheet, busy, toast, alertBox } from '../ui.js';
import { esc, hashPin } from '../util.js';
import { restoreDraft } from '../cart.js';
import { conn } from '../sync.js';
import { connBadgeHtml } from '../status.js';
import { bus } from '../bus.js';
import { punyaBeranda, goHome } from '../menu.js';

const MAX_FAIL = 5;
const LOCK_SECONDS = 60;
const LOGIN_WAIT_SECONDS = 60; // server membatasi percobaan login (throttle 10 kali per menit)

const EYE_SVG =
  '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
  '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
const EYE_OFF_SVG =
  '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
  '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-7 0-11-7-11-7a18.45 18.45 0 0 1 5.06-5.94"/>' +
  '<path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 7 11 7a18.5 18.5 0 0 1-2.16 3.19"/>' +
  '<path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

/**
 * Papan angka PIN di dalam el.
 * opts: { title, subtitle, fixedLength (auto-kirim), min, max, onSubmit(pin) -> Promise<string|null> (pesan salah),
 *         lockUntil() -> waktu (ms) sampai PIN boleh dicoba lagi, footerHtml (tombol tambahan di bawah papan) }
 */
function pinPad(el, { title, subtitle = '', fixedLength = null, min = 4, max = 6, onSubmit, lockUntil = null, footerHtml = '' }) {
  let pin = '';
  let show = false;
  el.innerHTML = `
    <div class="pin">
      <div class="pin-title">${esc(title)}</div>
      <div class="pin-sub">${esc(subtitle)}</div>
      <div class="pin-dots"></div>
      <button type="button" class="pin-eye" aria-pressed="false"></button>
      <div class="pin-err error"></div>
      <div class="pin-keys">
        ${[1, 2, 3, 4, 5, 6, 7, 8, 9].map((n) => `<button type="button" data-k="${n}">${n}</button>`).join('')}
        <button type="button" data-k="del" class="k-fn">⌫</button>
        <button type="button" data-k="0">0</button>
        <button type="button" data-k="ok" class="k-ok">OK</button>
      </div>
      ${footerHtml ? `<div class="pin-foot">${footerHtml}</div>` : ''}
    </div>`;
  const box = el.querySelector('.pin');
  const dots = el.querySelector('.pin-dots');
  const eye = el.querySelector('.pin-eye');
  const err = el.querySelector('.pin-err');
  let busyNow = false;
  let timer = null;
  const draw = () => {
    const n = fixedLength || Math.max(min, pin.length);
    dots.innerHTML = Array.from({ length: n }, (_, i) =>
      i >= pin.length ? '<i></i>' : show ? `<i class="d">${pin[i]}</i>` : '<i class="on"></i>'
    ).join('');
    eye.innerHTML = show ? `${EYE_OFF_SVG}<span>Sembunyikan PIN</span>` : `${EYE_SVG}<span>Lihat PIN</span>`;
    eye.setAttribute('aria-pressed', String(show));
  };
  // Sisa waktu kunci (detik); selama terkunci papan angka tidak menerima input dan hitung mundur tampil.
  const lockLeft = () => (lockUntil ? Math.max(0, Math.ceil((lockUntil() - Date.now()) / 1000)) : 0);
  const showLock = () => {
    const left = lockLeft();
    if (left > 0) {
      err.textContent = `Terlalu banyak salah. Coba lagi dalam ${left} detik.`;
      box.classList.add('locked');
      if (!timer) {
        timer = setInterval(() => {
          if (!box.isConnected) {
            clearInterval(timer);
            timer = null;
            return;
          }
          showLock();
        }, 1000);
      }
      return true;
    }
    if (timer) {
      clearInterval(timer);
      timer = null;
      err.textContent = 'Silakan coba lagi.';
    }
    box.classList.remove('locked');
    return false;
  };
  const submit = async () => {
    if (busyNow || showLock()) return;
    if (pin.length < min) {
      err.textContent = `PIN minimal ${min} angka.`;
      return;
    }
    busyNow = true;
    const msg = await onSubmit(pin);
    busyNow = false;
    if (msg) {
      pin = '';
      draw();
      if (!showLock()) err.textContent = msg;
    }
  };
  el.querySelector('.pin-keys').addEventListener('click', (e) => {
    const k = e.target.closest('[data-k]');
    if (!k || busyNow || showLock()) return;
    err.textContent = '';
    const v = k.dataset.k;
    if (v === 'del') pin = pin.slice(0, -1);
    else if (v === 'ok') return submit();
    else if (pin.length < (fixedLength || max)) pin += v;
    draw();
    if (fixedLength && pin.length === fixedLength) submit();
  });
  eye.addEventListener('click', () => {
    show = !show;
    draw();
  });
  draw();
  showLock();
}

/** Tombol mata di kolom password: lihat / sembunyikan isi kolom. */
function passwordToggle(input, btn) {
  let keepFocus = false;
  const draw = () => {
    const shown = input.type === 'text';
    btn.innerHTML = shown ? EYE_OFF_SVG : EYE_SVG;
    btn.setAttribute('aria-label', shown ? 'Sembunyikan password' : 'Lihat password');
    btn.setAttribute('aria-pressed', String(shown));
  };
  // Jangan pindahkan fokus dari kolom (keyboard HP tetap terbuka saat tombol mata ditekan).
  btn.addEventListener('mousedown', (e) => e.preventDefault());
  btn.addEventListener('pointerdown', () => (keepFocus = document.activeElement === input));
  btn.addEventListener('click', () => {
    input.type = input.type === 'password' ? 'text' : 'password';
    draw();
    if (keepFocus) {
      input.focus();
      const n = input.value.length;
      try {
        input.setSelectionRange(n, n);
      } catch (x) {
        /* sebagian browser tidak mengizinkan */
      }
    }
  });
  draw();
}

export function lockView(root) {
  session.cashier = null;
  const atas = punyaBeranda();
  const device = db.kv('device') || {};
  root.innerHTML = `
  <div class="screen">
    <header class="topbar">
      ${atas ? '<button type="button" class="icon-btn" data-a="back" aria-label="Kembali">←</button>' : ''}
      <div class="tb-left"><div class="tb-title">${atas ? 'Masuk kasir' : 'Kasir HP'} <span class="dev-code">${esc(device.code || '')}</span></div>
        <div class="tb-sub">${esc(device.name || '')}</div></div>
      <div class="tb-right"><span data-conn>${connBadgeHtml()}</span>
        ${atas ? '' : '<button type="button" class="icon-btn" data-a="settings" aria-label="Pengaturan">⚙</button>'}</div>
    </header>
    <div class="content">
      <div class="card">
        <div class="card-title">Pilih kasir</div>
        <div id="list" class="cashier-list"></div>
        <button type="button" class="btn btn-block" data-a="add">+ Tambah kasir / lupa PIN (perlu internet)</button>
      </div>
    </div>
  </div>`;

  const off = bus.on('conn', () => (root.querySelector('[data-conn]').innerHTML = connBadgeHtml()));

  db.all('cashiers').then((list) => {
    if (!list.length) return go('addCashier');
    list.sort((a, b) => a.name.localeCompare(b.name));
    root.querySelector('#list').innerHTML = list
      .map((c) => `<button type="button" class="cashier" data-id="${c.id}"><span class="avatar">${esc(c.name.slice(0, 1).toUpperCase())}</span>
        <span><b>${esc(c.name)}</b><br><small class="muted">${esc(c.email)}</small></span></button>`)
      .join('');
  });

  root.addEventListener('click', async (e) => {
    const a = e.target.closest('[data-a]');
    if (a && a.dataset.a === 'add') return go('addCashier', { canCancel: true });
    if (a && a.dataset.a === 'settings') return go('pengaturan');
    if (a && a.dataset.a === 'back') return goHome();
    const c = e.target.closest('.cashier');
    if (c) openPin(Number(c.dataset.id));
  });

  async function openPin(id) {
    const c = await db.get('cashiers', id);
    if (!c) return;
    const failKey = 'pinFail-' + id;
    const s = openSheet({ title: c.name, full: true });
    pinPad(s.body, {
      title: 'Masukkan PIN',
      subtitle: c.name,
      fixedLength: c.pin.len || null,
      lockUntil: () => (db.kv(failKey) || {}).until || 0,
      footerHtml:
        '<button type="button" class="btn btn-block" data-a="reset-pin">Lupa PIN / terkunci? Buat PIN baru</button>' +
        '<div class="hint">Login ulang dengan password akun kasir (perlu internet), lalu buat PIN baru. Kunci salah PIN ikut hilang.</div>',
      onSubmit: async (pin) => {
        const f = db.kv(failKey) || { n: 0, until: 0 };
        if (f.until > Date.now()) return null; // papan PIN menampilkan hitung mundur
        const h = await hashPin(pin, c.pin.salt, c.pin.iterations);
        if (h.hash !== c.pin.hash) {
          f.n += 1;
          if (f.n >= MAX_FAIL) {
            f.n = 0;
            f.until = Date.now() + LOCK_SECONDS * 1000;
          }
          await db.setKv(failKey, f);
          return f.n > 0 ? `PIN salah. Sisa ${MAX_FAIL - f.n} kali coba sebelum terkunci ${LOCK_SECONDS} detik.` : 'PIN salah.';
        }
        await db.setKv(failKey, null);
        session.cashier = { id: c.id, name: c.name, email: c.email };
        await db.setKv('lastCashierId', c.id);
        s.close();
        restoreDraft();
        go('kasir');
        return null;
      },
    });
    s.body.querySelector('[data-a="reset-pin"]').addEventListener('click', () =>
      go('addCashier', { canCancel: true, email: c.email, resetPin: true })
    );
  }

  return { cleanup: off, back: atas ? goHome : undefined };
}

// Batas percobaan login dari server (429): disimpan di luar layar supaya hitung mundur tetap jalan bila layar dibuka ulang.
let loginWaitUntil = 0;

export function addCashierView(root, { canCancel = false, email = '', resetPin = false } = {}) {
  const atas = punyaBeranda();
  const back = canCancel ? () => go('lock') : atas ? goHome : undefined;
  root.innerHTML = `
  <div class="screen">
    <header class="topbar">
      ${back ? '<button type="button" class="icon-btn" data-a="back" aria-label="Kembali">←</button>' : ''}
      <div class="tb-left"><div class="tb-title">${resetPin ? 'Buat PIN baru' : 'Tambah kasir'}</div><div class="tb-sub">Login akun kasir (perlu internet)</div></div>
      <div class="tb-right"><span data-conn>${connBadgeHtml()}</span></div>
    </header>
    <div class="content">
      <form class="card" id="f" autocomplete="off">
        ${
          resetPin
            ? `<p class="muted">Lupa PIN atau terkunci karena salah PIN? Masukkan password akun kasir ini, lalu buat PIN baru.
          PIN lama dan kunci salah PIN langsung diganti.</p>`
            : `<p class="muted">Pakai akun kasir yang sama dengan kasir komputer. Setelah berhasil, buat PIN untuk membuka aplikasi
          (PIN hanya disimpan di HP ini dan tetap bisa dipakai saat offline).</p>`
        }
        <label for="email">Email / username kasir</label>
        <input id="email" autocapitalize="off" spellcheck="false" required value="${esc(email)}">
        <label for="pw">Password</label>
        <div class="pw-wrap">
          <input id="pw" type="password" required autocapitalize="off" autocorrect="off" spellcheck="false">
          <button type="button" class="pw-eye"></button>
        </div>
        <div id="err" class="error" hidden></div>
        <button type="submit" class="btn btn-primary btn-block" id="go">Masuk</button>
        ${back ? '' : '<button type="button" class="btn btn-block" data-a="settings">Pengaturan</button>'}
      </form>
    </div>
  </div>`;
  const $ = (s) => root.querySelector(s);
  const off = bus.on('conn', () => ($('[data-conn]').innerHTML = connBadgeHtml()));
  passwordToggle($('#pw'), $('.pw-eye'));
  if (email) setTimeout(() => $('#pw').isConnected && $('#pw').focus(), 50);

  // Hitung mundur di tombol Masuk selama server menolak karena terlalu banyak percobaan.
  let waitTimer = null;
  const showWait = () => {
    const left = Math.ceil((loginWaitUntil - Date.now()) / 1000);
    if (left > 0 && root.contains($('#go'))) {
      $('#go').disabled = true;
      $('#go').textContent = `Coba lagi dalam ${left} detik`;
      $('#err').hidden = false;
      $('#err').textContent = 'Terlalu banyak percobaan login yang salah. Tunggu sebentar lalu coba lagi.';
      if (!waitTimer) waitTimer = setInterval(showWait, 1000);
      return;
    }
    clearInterval(waitTimer);
    waitTimer = null;
    if (!$('#go')) return;
    if ($('#go').disabled) {
      $('#err').hidden = true;
      $('#err').textContent = '';
    }
    $('#go').disabled = false;
    $('#go').textContent = 'Masuk';
  };
  showWait();

  root.addEventListener('click', (e) => {
    const a = e.target.closest('[data-a]');
    if (a && a.dataset.a === 'back') back();
    if (a && a.dataset.a === 'settings') go('pengaturan');
  });

  $('#f').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (loginWaitUntil > Date.now()) return showWait();
    $('#err').hidden = true;
    const b = busy('Memeriksa akun…');
    let cashier;
    try {
      const r = await api.login($('#email').value.trim(), $('#pw').value);
      cashier = r.cashier;
    } catch (err) {
      b.done();
      if (err.kind === 'rate') {
        loginWaitUntil = Date.now() + LOGIN_WAIT_SECONDS * 1000;
        return showWait();
      }
      $('#err').hidden = false;
      $('#err').textContent =
        err.kind === 'network' || err.kind === 'timeout'
          ? err.message + ' Login kasir baru harus online; kasir yang sudah ada di HP cukup pakai PIN.'
          : err.message;
      return;
    }
    b.done();
    $('#pw').value = '';
    createPin(cashier);
  });

  function createPin(cashier) {
    let first = null;
    const s = openSheet({ title: 'Buat PIN untuk ' + cashier.name, full: true });
    const step1 = () =>
      pinPad(s.body, {
        title: 'Buat PIN baru (4–6 angka)',
        subtitle: 'Tekan OK setelah selesai',
        onSubmit: async (pin) => {
          first = pin;
          step2();
          return null;
        },
      });
    const step2 = () =>
      pinPad(s.body, {
        title: 'Ulangi PIN',
        subtitle: 'Masukkan PIN yang sama sekali lagi',
        fixedLength: first.length,
        onSubmit: async (pin) => {
          if (pin !== first) {
            toast('PIN tidak sama, ulangi dari awal.', 'error');
            step1();
            return null;
          }
          const h = await hashPin(pin);
          await db.put('cashiers', {
            id: cashier.id,
            name: cashier.name,
            email: cashier.email,
            pin: { ...h, len: pin.length },
            addedAt: Date.now(),
          });
          await db.setKv('pinFail-' + cashier.id, null);
          session.cashier = { id: cashier.id, name: cashier.name, email: cashier.email };
          s.close();
          toast(cashier.name + ' siap dipakai ✓', 'ok');
          restoreDraft();
          go('kasir');
          return null;
        },
      });
    step1();
  }

  if (conn.state === 'offline' || conn.state === 'denied') {
    setTimeout(() => alertBox(conn.error || 'Tidak ada internet.', { title: 'Perlu internet' }), 300);
  }

  return {
    cleanup: () => {
      off();
      clearInterval(waitTimer);
    },
    back,
  };
}
