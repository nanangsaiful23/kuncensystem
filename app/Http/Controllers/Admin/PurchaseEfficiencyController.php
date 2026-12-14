<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CatatanStokBulanan;
use App\Services\EfisiensiBelanja;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Laporan Efisiensi Belanja: belanja tiap bulan dinilai dari status barang
 * saat dibeli, plus tren nilai Fast / Slow / Dead per akhir bulan.
 */
class PurchaseEfficiencyController extends Controller
{
    /** Kondisi stok hari ini & hasil laporan disimpan sementara, karena menghitungnya butuh beberapa detik. */
    const CACHE_MENIT = 30;

    public function __construct()
    {
        $this->middleware('admin');
    }

    public function index(Request $request)
    {
        $default = ['page_name' => 'Efisiensi Belanja'];

        // Tabel dibuat otomatis (produksi tidak punya terminal); hanya dari GET.
        if (! CatatanStokBulanan::pastikanTabel()) {
            return view('admin.purchase-efficiency', ['default' => $default, 'gagalTabel' => true]);
        }

        // Catatan akhir bulan yang belum ada dibuat dulu, satu per permintaan (lihat catat()).
        $kurang = CatatanStokBulanan::periodeBelumAda();
        if ($kurang) {
            return view('admin.purchase-efficiency', [
                'default' => $default,
                'siapkan' => array_map(fn ($p) => ['period' => $p, 'label' => EfisiensiBelanja::labelBulan($p)], $kurang),
            ]);
        }

        if ($request->boolean('segar')) {
            Cache::forget($this->kunciSekarang());
        }
        $sekarang = Cache::remember($this->kunciSekarang(), now()->addMinutes(self::CACHE_MENIT), fn () => [
            'at'   => Carbon::now()->toDateTimeString(),
            'rows' => CatatanStokBulanan::kondisiPada(),
        ]);

        $bulan = $request->get('bulan');
        $kunci = 'efisiensi_belanja:data:' . md5(json_encode([$bulan, $sekarang['at']]));
        if ($request->boolean('segar')) {
            Cache::forget($kunci);
        }
        $data = Cache::remember($kunci, now()->addMinutes(self::CACHE_MENIT),
            fn () => EfisiensiBelanja::data(is_string($bulan) ? $bulan : null, $sekarang['rows']));

        // Tabel distributor sudah memuat semua distributor belanja bulan itu.
        $d = $data['detail'];
        [$nama, $distributor] = EfisiensiBelanja::nama(
            array_merge(array_column($d['item'], 'good_id'), array_column($d['pindah']['deadBaru'], 'good_id')),
            array_column($d['distributor'], 'id')
        );

        return view('admin.purchase-efficiency', $data + [
            'default'     => $default,
            'dihitungPada' => $sekarang['at'],
            'nama'        => $nama,
            'namaDist'    => $distributor,
            'namaKat'     => EfisiensiBelanja::kategori(),
        ]);
    }

    /**
     * Buat catatan satu akhir bulan (dipanggil berurutan oleh halaman saat
     * menyiapkan). POST, jadi tabelnya harus sudah ada (dibuat di index()).
     */
    public function catat(Request $request)
    {
        $period = $request->input('period');
        if (! CatatanStokBulanan::tabelAda() || ! in_array($period, CatatanStokBulanan::periodeDibutuhkan(), true)) {
            return response()->json(['ok' => false, 'pesan' => 'Bulan tidak valid.'], 422);
        }

        @set_time_limit(300);
        \App\Services\BatasWaktuDatabase::longgarkan(240);   // pencatatan bulanan memang berat
        $mulai = microtime(true);
        $hasil = CatatanStokBulanan::catat($period);

        return response()->json(['ok' => true, 'label' => EfisiensiBelanja::labelBulan($period),
                                 'detik' => round(microtime(true) - $mulai, 1)] + $hasil);
    }

    /** Hapus catatan perkiraan supaya dihitung ulang (mis. sesudah memperbaiki data loading lama). */
    public function hitungUlang()
    {
        $n = CatatanStokBulanan::tabelAda() ? CatatanStokBulanan::hapusPerkiraan() : 0;
        Cache::forget($this->kunciSekarang());

        return redirect()->route('admin.reports.purchase-efficiency')
            ->with('pesan', $n . ' catatan perkiraan dihapus dan dihitung ulang.');
    }

    private function kunciSekarang(): string
    {
        // Kondisi sekarang memakai stok & harga toko aktif.
        return 'efisiensi_belanja:sekarang:' . tokoAktif() . ':' . Carbon::now()->toDateString();
    }
}
