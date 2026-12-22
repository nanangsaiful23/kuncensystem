<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\HargaBeliDasar;

/**
 * GET /admin/harga-beli-tidak-cocok
 * Laporan barang yang harga beli antarsatuannya tidak cocok dengan harga beli
 * dasar (per kg/pcs) x isi satuan, untuk toko aktif. Hanya laporan: tidak ada
 * yang diperbaiki otomatis; perbaiki lewat Ubah Harga atau Tambah Loading.
 */
class HargaBeliTidakCocokController extends Controller
{
    public function __construct()
    {
        $this->middleware('admin');
    }

    public function index()
    {
        abort_unless(canMenu('info.harga_beli'), 403);

        [$default['type'], $default['color'], $default['data']] = alert();
        $default['page_name'] = 'Harga Beli Antarsatuan Tidak Cocok';
        $default['page']      = 'harga-beli';
        $default['section']   = 'tidak-cocok';

        $toleransi = (float) config('harga.toleransi_tidak_cocok_persen', 1);
        $barang    = HargaBeliDasar::laporanTidakCocok($toleransi);

        return view('admin.layout.page', compact('default', 'barang', 'toleransi'));
    }
}
