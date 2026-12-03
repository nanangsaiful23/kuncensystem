<?php

namespace Tests\Unit;

use App\Services\PencarianBarang;
use App\Services\PencocokanLoading;
use PHPUnit\Framework\TestCase;

/** Kode barang di nota distributor → barcode barang (4 angka terakhir). */
class PencocokanKodeNotaTest extends TestCase
{
    public function test_empat_angka_terakhir_kode_nota(): void
    {
        $this->assertSame('0749', PencocokanLoading::digitKode('1010749'));
        $this->assertSame('1304', PencocokanLoading::digitKode('61304'));
        $this->assertSame('0749', PencocokanLoading::digitKode(' 101 0749 '));
        $this->assertNull(PencocokanLoading::digitKode('749'));
        $this->assertNull(PencocokanLoading::digitKode('AB12'));
        $this->assertNull(PencocokanLoading::digitKode(''));
        $this->assertNull(PencocokanLoading::digitKode(null));
    }

    public function test_kata_sama_menghitung_singkatan_tanpa_angka_dan_satuan(): void
    {
        $nota = 'SHAMPOO ZINC HAIRFALL TREATM DB SC 10ML';
        $this->assertSame(4, PencocokanLoading::kataSama($nota, 'Shampo Zinc Hairfall Treatment 10 ml renteng'));   // shampo, zinc, hairfall, treatm
        $this->assertSame(0, PencocokanLoading::kataSama($nota, 'Sabun Nuvo 72 gr'));
        $this->assertSame(0, PencocokanLoading::kataSama('KECAP 10ML', 'Minyak 10 ml'));   // 10 & ml tidak dihitung
    }

    public function test_kandidat_nama_yang_barcodenya_cocok_naik_paling_atas(): void
    {
        $dariNama = [
            ['id' => 1, 'cocok' => PencarianBarang::TEPAT],
            ['id' => 2, 'cocok' => PencarianBarang::SEBAGIAN],
        ];
        $hasil = PencocokanLoading::gabungKandidatKode($dariNama, [['id' => 2, 'nama' => 'Zinc hairfall']], 'ZINC HAIRFALL');

        $this->assertSame([2, 1], array_column($hasil, 'id'));
        $this->assertTrue($hasil[0]['kode']);
        $this->assertFalse($hasil[1]['kode']);
    }

    public function test_barang_hanya_dari_barcode_ikut_kalau_namanya_mirip(): void
    {
        $dariNama = [['id' => 1, 'cocok' => PencarianBarang::MIRIP]];
        $dariKode = [
            ['id' => 5, 'nama' => 'Shampo Zinc Hairfall 10 ml'],   // 3 kata sama
            ['id' => 6, 'nama' => 'Kopi Kapal Api'],                // kebetulan barcodenya berisi angka yang sama
        ];
        $hasil = PencocokanLoading::gabungKandidatKode($dariNama, $dariKode, 'SHAMPOO ZINC HAIRFALL TREATM DB SC 10ML');

        $this->assertSame([5, 1], array_column($hasil, 'id'));
        $this->assertSame('kode', $hasil[0]['cocok']);
    }

    public function test_tanpa_hasil_nama_barang_barcode_tetap_ditawarkan_kalau_sedikit(): void
    {
        $hasil = PencocokanLoading::gabungKandidatKode([], [['id' => 7, 'nama' => 'Emeron Hijab Clean Fresh']], 'EMERON HJB CLEANFRESH DB SC');
        $this->assertSame([7], array_column($hasil, 'id'));   // "emeron" sama

        $hasil = PencocokanLoading::gabungKandidatKode([], [['id' => 8, 'nama' => 'Kopi']], 'SHP XYZ');
        $this->assertSame([8], array_column($hasil, 'id'));   // tidak ada pilihan lain, hanya satu barang

        $banyak = array_map(fn ($i) => ['id' => $i, 'nama' => 'Barang ' . $i], range(10, 16));
        $this->assertSame([], PencocokanLoading::gabungKandidatKode([], $banyak, 'SHP XYZ'));   // terlalu banyak yang kebetulan
    }
}
