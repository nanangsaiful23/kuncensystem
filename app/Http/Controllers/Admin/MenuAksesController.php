<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MenuAkses;
use App\Services\MenuSidebar;
use Illuminate\Http\Request;

/** Pengaturan > Hak Akses Menu: superadmin membuka/menutup menu per role. */
class MenuAksesController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Hak Akses Menu hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index()
    {
        // Dibuat di GET (bukan di POST): CREATE TABLE di MySQL menutup
        // transaksi yang dibuka AtomicRequest untuk POST.
        $tabelAda = MenuAkses::pastikanTabel();

        $roles = MenuAkses::roles();
        $menus = MenuAkses::menus();
        $letak = array_intersect_key(MenuSidebar::letakKunci(), $menus);
        $grup  = [];
        // Urutan, kelompok, dan nama sama dengan sidebar; yang tidak punya menu ikut config.
        foreach ($letak + $menus as $key => $dasar) {
            $menu = $dasar + $menus[$key];
            $menu['boleh'] = [];
            foreach (array_keys($roles) as $role) {
                $menu['boleh'][$role] = MenuAkses::boleh($key, $role);
            }
            $grup[$menu['grup'] ?? 'Lain'][$key] = $menu;
        }
        // Yang tidak punya menu induk di atas kelompoknya.
        foreach ($grup as &$isi) {
            uasort($isi, fn ($a, $b) => isset($a['induk']) <=> isset($b['induk']));
        }
        unset($isi);

        return view('admin.menu-akses', [
            'roles'        => $roles,
            'grup'         => $grup,
            'tabelAda'     => $tabelAda,
            'lihatSebagai' => MenuAkses::lihatSebagai(),
        ]);
    }

    public function update(Request $request)
    {
        if (! MenuAkses::tabelAda()) {
            return back()->with('menu_akses_error', 'Tabel menu_permissions belum ada dan gagal dibuat otomatis. Jalankan docs/sql/2026-11-18-tambah-hak-akses-menu.sql di phpMyAdmin.');
        }

        if ($request->input('aksi') === 'bawaan') {
            MenuAkses::kembalikanBawaan();

            return redirect()->route('admin.menu-akses.index')->with('menu_akses_ok', 'Semua hak akses dikembalikan ke bawaan.');
        }

        MenuAkses::simpan((array) $request->input('akses', []));

        return redirect()->route('admin.menu-akses.index')->with('menu_akses_ok', 'Hak akses menu disimpan. Superadmin tetap melihat semua menu; pakai tombol "Lihat sebagai" untuk mencoba hasilnya.');
    }

    /** Superadmin mencoba sidebar & akses sebagai role lain ('selesai' = kembali). */
    public function lihatSebagai(string $role)
    {
        if (array_key_exists($role, MenuAkses::roles())) {
            session([MenuAkses::SESSION_LIHAT_SEBAGAI => $role]);

            return redirect('/admin')->with('menu_akses_ok', 'Sekarang melihat sebagai ' . MenuAkses::roles()[$role] . '.');
        }

        session()->forget(MenuAkses::SESSION_LIHAT_SEBAGAI);

        return redirect()->route('admin.menu-akses.index');
    }
}
