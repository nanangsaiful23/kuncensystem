<?php

namespace App\Http\Controllers\Admin;

use App\Admin;
use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan > Akun Admin (superadmin): buat akun admin baru, ubah nama,
 * login (kolom email, boleh bukan alamat email), role, password, dan toko
 * tiap akun (admins.store_id). Toko kosong = semua toko (owner, admin barang:
 * bisa berpindah toko di header); diisi = akun hanya melihat dan bekerja di
 * toko itu (mis. supervisor toko). Akun nonaktif tidak bisa login, kecuali
 * superadmin (lihat Admin::bolehLogin).
 */
class AkunAdminController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Akun Admin hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index()
    {
        return view('admin.akun-admin', [
            'admins'   => Admin::orderByDesc('is_active')->orderBy('name')->get(),
            'toko'     => Store::aktif(),
            'namaToko' => Store::namaPerId(),
        ]);
    }

    public function store(Request $request)
    {
        $admin = new Admin();
        $admin->is_active = 1;
        $this->simpan($request, $admin);

        return redirect()->route('admin.akun-admin.index')->with('akun_admin_ok', 'Akun ' . $admin->name . ' dibuat. Login: ' . $admin->email . '.');
    }

    /** Ubah nama, login, role, password (kosong = tetap), dan toko akun. */
    public function ubah(Request $request, Admin $admin)
    {
        $this->simpan($request, $admin);

        return redirect()->route('admin.akun-admin.index')->with('akun_admin_ok', 'Data ' . $admin->name . ' disimpan.');
    }

    /** Nonaktif = tidak bisa login (lihat Admin::bolehLogin). Superadmin tidak bisa dinonaktifkan. */
    public function toggle(Admin $admin)
    {
        abort_if($admin->role === 'superadmin', 422, 'Akun superadmin tidak bisa dinonaktifkan. Ubah role-nya dulu.');

        $admin->is_active = $admin->is_active ? 0 : 1;
        $admin->save();

        return redirect()->route('admin.akun-admin.index')->with('akun_admin_ok', $admin->name . ($admin->is_active
            ? ' diaktifkan. Akun ini bisa login lagi.'
            : ' dinonaktifkan. Akun ini tidak bisa login dan langsung keluar di halaman berikutnya.'));
    }

    private function simpan(Request $request, Admin $admin): void
    {
        $baru = ! $admin->exists;
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'max:255', 'regex:/^\S+$/', Rule::unique('admins', 'email')->ignore($admin->id)],
            'role'     => ['required', Rule::in(array_keys(Admin::ROLES))],
            'password' => [$baru ? 'required' : 'nullable', 'string', 'min:6', 'max:100'],
            'store_id' => ['nullable', 'integer', Store::aturanAktif()],
        ], [
            'email.unique'      => 'Login itu sudah dipakai akun admin lain.',
            'email.regex'       => 'Login tidak boleh berisi spasi.',
            'password.required' => 'Akun baru butuh password.',
            'password.min'      => 'Password minimal 6 karakter.',
            'store_id.exists'   => 'Toko tidak ditemukan atau sudah nonaktif.',
        ]);

        // Superadmin tidak bisa menurunkan role-nya sendiri: mencegah tidak ada lagi yang bisa membuka halaman ini.
        if ($admin->exists && $admin->id === Auth::id() && $data['role'] !== 'superadmin') {
            throw ValidationException::withMessages(['role' => 'Role akun Anda sendiri tidak bisa diturunkan dari superadmin.']);
        }

        $admin->name     = trim($data['name']);
        $admin->email    = trim($data['email']);
        $admin->role     = $data['role'];
        $admin->store_id = ($data['store_id'] ?? null) ?: null;
        if (($data['password'] ?? '') !== '') {
            $admin->password = Hash::make($data['password'] . Admin::PASSWORD_SUFFIX);
        }
        $admin->save();
    }

    public function update(Request $request, Admin $admin)
    {
        $data = $request->validate([
            'store_id' => ['nullable', 'integer', Store::aturanAktif()],
        ], [
            'store_id.exists' => 'Toko tidak ditemukan atau sudah nonaktif.',
        ]);

        $admin->store_id = ($data['store_id'] ?? null) ?: null;
        $admin->save();

        $toko = $admin->store_id ? 'hanya toko ' . (Store::find($admin->store_id)?->name ?? $admin->store_id) : 'semua toko';

        return redirect()->route('admin.akun-admin.index')->with('akun_admin_ok', $admin->name . ' sekarang ' . $toko . '.');
    }
}
