<?php

namespace App\Http\Controllers\Admin;

use App\Admin;
use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;

/**
 * Pengaturan > Akun Admin (superadmin): toko tiap akun admin (admins.store_id).
 * Kosong = semua toko (owner, admin barang: bisa berpindah toko di header);
 * diisi = akun hanya melihat dan bekerja di toko itu (mis. supervisor toko).
 * Akun admin sendiri (nama, email, role) belum diatur di sini.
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
