<?php

namespace App\Http\Controllers;

use App\Services\BroadcastHarga;

/**
 * Pesan harga harian tanpa login, untuk dibuka dari HP / widget lalu disalin ke WA.
 *   GET /harga-wa                halaman dengan tombol Salin & Kirim ke WA
 *   GET /api/widget/harga-wa     JSON {tanggal, toko, teks, barang[]}
 * Toko bawaan toko 1, atau ?toko=<id/kode>. Isinya hanya harga jual barang pilihan.
 */
class HargaWaController extends Controller
{
    public function halaman()
    {
        return response()->view('harga-wa', ['pesan' => BroadcastHarga::pesanTersimpan(tokoAktif())])
            ->header('Cache-Control', 'no-store');
    }

    public function json()
    {
        return response()->json(BroadcastHarga::pesanTersimpan(tokoAktif()), 200, ['Cache-Control' => 'no-store']);
    }
}
