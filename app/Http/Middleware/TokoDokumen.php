<?php

namespace App\Http\Middleware;

use App\Services\TokoAktif;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Multi-toko 3e: halaman satu dokumen (transaksi, loading, stok opname, sidak)
 * dijalankan di toko pemilik dokumen itu, mis. "toko.dokumen:transactions,transaction_id".
 *
 * Daftar dan model hanya melihat data toko aktif (trait MilikToko). Dokumen toko
 * lain lewat alamat langsung hanya boleh dibuka admin semua toko; seluruh
 * permintaannya (tampilan, ubah, batal, hapus, termasuk jurnal dan stoknya)
 * berjalan di toko dokumen. Akun yang terikat satu toko (kasir, supervisor)
 * mendapat 404.
 */
class TokoDokumen
{
    public function handle(Request $request, Closure $next, string $tabel, string $param): Response
    {
        $id = $request->route($param);
        $toko = is_numeric($id) ? (int) DB::table($tabel)->where('id', $id)->value('store_id') : 0;

        if (! $toko || $toko === TokoAktif::id()) {
            return $next($request);
        }

        abort_unless(TokoAktif::bisaPilih(), 404, 'Data ini milik toko lain.');

        return TokoAktif::pakai($toko, fn () => $next($request));
    }
}
