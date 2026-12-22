<?php

namespace Tests\Feature\Stock;

use App\Models\BankMutation;
use App\Models\BankMutationRule;
use App\Models\Journal;
use App\Services\BacaMutasi;
use App\Services\MutasiBank;
use App\Services\TokoAktif;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Keuangan > Mutasi Bank: baca file mutasi, cocokkan dengan jurnal
 * yang sudah ada, jurnalkan sisanya, aturan kata kunci, per toko.
 */
class MutasiBankTest extends StockTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TokoAktif::reset();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        parent::tearDown();
    }

    private function baris(string $tgl, string $ket, string $arah, float $jumlah, ?float $saldo = null, ?string $jam = null): array
    {
        return ['tanggal' => $tgl, 'waktu' => $jam, 'keterangan' => $ket, 'arah' => $arah, 'jumlah' => $jumlah, 'saldo' => $saldo];
    }

    private function jurnal(string $tgl, string $debit, string $kredit, float $nilai, string $type = 'transaction', int $toko = 1): int
    {
        return DB::table('journals')->insertGetId([
            'store_id' => $toko, 'type' => $type, 'journal_date' => $tgl, 'name' => 'uji ' . $type,
            'debit_account_id' => $this->acc[$debit], 'debit' => $nilai,
            'credit_account_id' => $this->acc[$kredit], 'credit' => $nilai,
        ]);
    }

    public function test_angka_dan_tanggal_format_bank(): void
    {
        $this->assertSame(1250000.0, BacaMutasi::angka('1.250.000'));
        $this->assertSame(1250000.5, BacaMutasi::angka('1.250.000,50'));
        $this->assertSame(1250000.5, BacaMutasi::angka('1,250,000.50'));
        $this->assertSame(-50000.0, BacaMutasi::angka('-Rp50.000'));
        $this->assertSame(-50000.0, BacaMutasi::angka('(50.000)'));
        $this->assertSame(50000.0, BacaMutasi::angka('50,000.00 CR'));
        $this->assertSame(12.5, BacaMutasi::angka('12,5'));
        $this->assertNull(BacaMutasi::angka('-'));

        $this->assertSame(['2026-12-05', null], BacaMutasi::tanggal('05/12/2026'));
        $this->assertSame(['2026-12-05', '14:30'], BacaMutasi::tanggal('05 Des 2026 14:30'));
        $this->assertSame(['2026-12-05', '09:05'], BacaMutasi::tanggal('2026-12-05 09:05:12'));
        $this->assertSame(['2026-12-05', null], BacaMutasi::tanggal('5 December 2026'));
        $this->assertSame(['2026-12-05', null], BacaMutasi::tanggal('05.12.2026'));
        $this->assertSame([null, null], BacaMutasi::tanggal('Saldo Awal'));
    }

    public function test_csv_jumlah_bertanda_dan_kolom_debit_kredit(): void
    {
        // Gaya riwayat Bank Jago: jumlah bertanda, beberapa kolom keterangan.
        $jago = "Rekening;Kantong Utama\n\nTanggal & Waktu;Sumber/Tujuan;Rincian Transaksi;Catatan;Jumlah;Saldo\n"
            . "01 Des 2026 08:10;BUDI SANTOSO;Transfer Masuk;bayar belanja;+150.000;1.150.000\n"
            . "01 Des 2026 09:00;;Biaya Admin;;-6.500;1.143.500\n";
        $hasil = BacaMutasi::dariTabel(BacaMutasi::bacaCsv($jago));
        $this->assertCount(2, $hasil);
        $this->assertSame(['2026-12-01', '08:10', 'masuk', 150000.0, 1150000.0], [$hasil[0]['tanggal'], $hasil[0]['waktu'], $hasil[0]['arah'], $hasil[0]['jumlah'], $hasil[0]['saldo']]);
        $this->assertStringContainsString('BUDI SANTOSO', $hasil[0]['keterangan']);
        $this->assertStringContainsString('bayar belanja', $hasil[0]['keterangan']);
        $this->assertSame(['keluar', 6500.0], [$hasil[1]['arah'], $hasil[1]['jumlah']]);

        // Kolom Debit/Kredit terpisah, angka gaya Inggris, keterangan bersambung.
        $csv = "Tanggal,Keterangan,Debit,Kredit,Saldo\n"
            . "02/12/2026,TRSF E-BANKING,,\"200,000.00\",\"1,343,500.00\"\n"
            . ",DARI SITI,,,\n"
            . "03/12/2026,BAYAR LISTRIK,\"100,000.00\",,\"1,243,500.00\"\n"
            . ",SALDO AKHIR,,,\"1,243,500.00\"\n";
        $hasil = BacaMutasi::dariTabel(BacaMutasi::bacaCsv($csv));
        $this->assertCount(2, $hasil);
        $this->assertSame(['masuk', 200000.0, 'TRSF E-BANKING DARI SITI'], [$hasil[0]['arah'], $hasil[0]['jumlah'], $hasil[0]['keterangan']]);
        $this->assertSame(['keluar', 100000.0], [$hasil[1]['arah'], $hasil[1]['jumlah']]);

        // Gaya BCA: jumlah dengan penanda CR/DB.
        $bca = "Tanggal Transaksi,Keterangan,Cabang,Jumlah,Saldo\n'05/12,TRSF DARI ANI,0000,\"75,000.00 CR\",\"1,000,000.00\"\n05/12/2026,BIAYA ADM,0000,\"10,000.00 DB\",\"990,000.00\"\n";
        $hasil = BacaMutasi::dariTabel(BacaMutasi::bacaCsv($bca));
        $this->assertCount(1, $hasil, 'tanggal tanpa tahun dilewati');
        $this->assertSame(['keluar', 10000.0], [$hasil[0]['arah'], $hasil[0]['jumlah']]);
    }

    public function test_cek_saldo_berantai_dan_urutan_terbaru_dibalik(): void
    {
        $naik = [
            $this->baris('2026-12-01', 'a', 'masuk', 100, 1100),
            $this->baris('2026-12-01', 'b', 'keluar', 30, 1070),
            $this->baris('2026-12-02', 'c', 'masuk', 50, 1120),
        ];
        $cek = BacaMutasi::cekSaldo($naik, 1000, 1120);
        $this->assertSame([true, 0, true, false], [$cek['berantai'], $cek['salah'], $cek['total_cocok'], $cek['dibalik']]);

        $cek = BacaMutasi::cekSaldo(array_reverse($naik), null, null);
        $this->assertSame([0, true], [$cek['salah'], $cek['dibalik']]);
        $this->assertSame('a', $cek['baris'][0]['keterangan']);
        $this->assertSame(1000.0, $cek['saldo_awal']);

        // Salah baca nominal: baris itu ditandai.
        $salah = $naik;
        $salah[1]['jumlah'] = 300;
        $cek = BacaMutasi::cekSaldo($salah, 1000, 1120);
        $this->assertSame(1, $cek['salah']);
        $this->assertTrue($cek['baris'][1]['periksa']);
        $this->assertFalse($cek['total_cocok']);
    }

    public function test_cocokkan_jurnalkan_aturan_dan_batal(): void
    {
        $bank = $this->acc['1112'];
        $jualTransfer = $this->jurnal('2026-12-01', '1112', '4101', 150000);
        $loadingBank = $this->jurnal('2026-12-02', '1141', '1112', 300000, 'good_loading');
        $jauh = $this->jurnal('2026-11-20', '1112', '4101', 80000); // di luar jendela 3 hari
        $tokoLain = $this->jurnal('2026-12-01', '1112', '4101', 80000, 'transaction', 2);

        $baris = [
            $this->baris('2026-12-02', 'TRF DARI BUDI', 'masuk', 150000, 1150000),
            $this->baris('2026-12-02', 'TRF KE CV FAJAR', 'keluar', 300000, 850000),
            $this->baris('2026-12-02', 'Biaya Admin', 'keluar', 6500, 843500),
            $this->baris('2026-12-01', 'TRF DARI ANI', 'masuk', 80000, 923500),
        ];
        $this->assertSame(['baru' => 4, 'dobel' => 0], MutasiBank::simpan($bank, $baris, 'jago.pdf'));
        $this->assertSame(['baru' => 0, 'dobel' => 4], MutasiBank::simpan($bank, $baris, 'jago.pdf'), 'unggah ulang tidak dobel');

        $this->assertSame(2, MutasiBank::cocokkan($bank));
        $this->assertSame($jualTransfer, (int) BankMutation::where('description', 'TRF DARI BUDI')->value('journal_id'));
        $this->assertSame($loadingBank, (int) BankMutation::where('description', 'TRF KE CV FAJAR')->value('journal_id'));
        $this->assertSame('baru', BankMutation::where('description', 'TRF DARI ANI')->value('status'), 'jurnal toko lain / di luar jendela tidak dipakai');
        $this->assertSame(0, MutasiBank::cocokkan($bank), 'jurnal yang sudah dipakai tidak dipakai lagi');

        // Jurnal tanpa mutasi: jurnal 80.000 tanggal 20 Nov di luar rentang mutasi, jadi kosong.
        $this->assertCount(0, MutasiBank::jurnalTanpaMutasi($bank, '2026-12-01', '2026-12-02'));
        $this->assertSame([$jauh], MutasiBank::jurnalTanpaMutasi($bank, '2026-11-15', '2026-12-02')->pluck('id')->all());

        $saldoBank = $this->balance('1112');
        $admin = BankMutation::where('description', 'Biaya Admin')->first();
        $j = MutasiBank::jurnalkan($admin, $this->acc['5223'], 'Biaya admin Jago', 'biaya admin');
        $this->assertSame([MutasiBank::TYPE_JURNAL, $admin->id, '2026-12-02', $this->acc['5223'], $bank, 6500.0, 1],
            [$j->type, (int) $j->type_id, substr((string) $j->journal_date, 0, 10), (int) $j->debit_account_id, (int) $j->credit_account_id, (float) $j->debit, (int) DB::table('journals')->where('id', $j->id)->value('store_id')]);
        $this->assertEqualsWithDelta($saldoBank - 6500, $this->balance('1112'), 0.001);
        $this->assertSame(['jurnal', $j->id], [$admin->fresh()->status, (int) $admin->fresh()->journal_id]);

        $ani = BankMutation::where('description', 'TRF DARI ANI')->first();
        $j2 = MutasiBank::jurnalkan($ani, $this->acc['6101'], null, null);
        $this->assertSame([$bank, $this->acc['6101']], [(int) $j2->debit_account_id, (int) $j2->credit_account_id], 'uang masuk: D bank / K lawan');
        $this->assertSame('Mutasi bank: TRF DARI ANI', $j2->name);

        // Aturan tersimpan dan dipakai untuk mutasi berikutnya (huruf besar/kecil bebas).
        $this->assertSame(1, BankMutationRule::count());
        MutasiBank::simpan($bank, [$this->baris('2026-12-09', 'BIAYA ADMIN BULANAN', 'keluar', 6500, 837000)], null);
        $baru = BankMutation::where('status', 'baru')->get();
        $saran = MutasiBank::saran($baru);
        $this->assertSame($this->acc['5223'], (int) $saran[$baru->first()->id]->account_id);
        $this->assertSame('Biaya admin Jago', $saran[$baru->first()->id]->name);

        // Batal: jurnal dari mutasi dihapus, mutasi kembali baru.
        MutasiBank::batal($admin->fresh());
        $this->assertSoftDeleted('journals', ['id' => $j->id]);
        $this->assertSame('baru', $admin->fresh()->status);
        $this->assertEqualsWithDelta($saldoBank + 80000, $this->balance('1112'), 0.001);

        // Batal "cocok" hanya melepas; jurnalnya tetap.
        MutasiBank::batal(BankMutation::where('description', 'TRF DARI BUDI')->first());
        $this->assertNotNull(Journal::find($jualTransfer));

        // Toko lain tidak melihat mutasi toko 1.
        TokoAktif::pakai(2, function () use ($bank, $baris) {
            $this->assertSame(0, BankMutation::count());
            $this->assertSame(['baru' => 4, 'dobel' => 0], MutasiBank::simpan($bank, $baris, null), 'hash per toko');
        });
        $this->assertSame(4, DB::table('bank_mutations')->where('store_id', 2)->count(), 'disimpan ke toko 2');
    }

    public function test_halaman_unggah_pratinjau_simpan_dan_jurnalkan(): void
    {
        $admin = $this->admin('superadmin');
        DB::table('admins')->where('id', $admin->id)->update(['store_id' => null]);
        $admin = $admin->fresh();
        $bank = $this->acc['1112'];
        $this->jurnal('2026-12-01', '1112', '4101', 150000);

        $csv = "Tanggal;Keterangan;Jumlah;Saldo\n01/12/2026;TRF DARI BUDI;+150.000;1.150.000\n02/12/2026;Biaya Admin;-6.500;1.143.500\n";
        $file = UploadedFile::fake()->createWithContent('mutasi.csv', $csv);

        $this->actingAs($admin, 'admin')->get('/admin/mutasi-bank')->assertOk()->assertSee('Baca file mutasi');

        $this->actingAs($admin, 'admin')->post('/admin/mutasi-bank/baca', ['akun' => $bank, 'berkas' => [$file]])
            ->assertRedirect(route('admin.mutasi-bank.pratinjau'));
        $this->actingAs($admin, 'admin')->get('/admin/mutasi-bank/pratinjau')->assertOk()
            ->assertSee('TRF DARI BUDI')->assertSee('Hitungan saldo cocok')->assertSee('Simpan 2 mutasi baru');
        $this->assertSame(0, DB::table('bank_mutations')->count(), 'pratinjau belum menyimpan');

        $this->actingAs($admin, 'admin')->post('/admin/mutasi-bank/simpan')
            ->assertRedirect()->assertSessionHas('mutasi_pesan', '2 mutasi baru disimpan. 1 otomatis cocok dengan jurnal yang sudah ada.');

        $id = (int) DB::table('bank_mutations')->where('status', 'baru')->value('id');
        $this->actingAs($admin, 'admin')->get('/admin/mutasi-bank?status=baru')->assertOk()->assertSee('Biaya Admin');
        $this->actingAs($admin, 'admin')->post('/admin/mutasi-bank/proses', [
            'aksi' => 'jurnal', 'pilih' => [$id => 1], 'akun_lawan' => [$id => $this->acc['5223']], 'nama' => [$id => ''], 'kunci' => [$id => 'biaya admin'],
        ])->assertRedirect()->assertSessionHas('mutasi_pesan', '1 mutasi dijurnal.');
        $this->assertSame('jurnal', DB::table('bank_mutations')->where('id', $id)->value('status'));
        $this->assertSame(1, DB::table('journals')->where('type', 'bank_mutation')->where('type_id', $id)->count());

        $this->actingAs($admin, 'admin')->get('/admin/mutasi-bank?status=semua')->assertOk()->assertSee('Mutasi bank: Biaya Admin');
    }

    public function test_cocok_dengan_selisih_konfirmasi_tolak_dan_batal(): void
    {
        $admin = $this->admin('superadmin');
        DB::table('admins')->where('id', $admin->id)->update(['store_id' => null]);
        $admin = $admin->fresh();
        $bank = $this->acc['1112'];
        $jual85 = $this->jurnal('2026-12-01', '1112', '4101', 85000);
        $jual40 = $this->jurnal('2026-12-01', '1112', '4101', 40000);
        $jual50 = $this->jurnal('2026-12-02', '1112', '4101', 50000);
        $loading = $this->jurnal('2026-12-02', '1141', '1112', 300000, 'good_loading');

        MutasiBank::simpan($bank, [
            $this->baris('2026-12-01', 'TRF BUNGKUS KADO', 'masuk', 87000),   // +2.000 dari jual85
            $this->baris('2026-12-02', 'TRF KE CV FAJAR', 'keluar', 302500),  // +2.500 dari loading
            $this->baris('2026-12-01', 'TRF DARI ANI', 'masuk', 41000),       // +1.000 dari jual40 (nanti ditolak)
            $this->baris('2026-12-02', 'TRF DARI EKO', 'masuk', 46000),       // beda 6.000 > batas
            $this->baris('2026-12-02', 'TRF PAS', 'masuk', 50000),            // sama persis
            $this->baris('2026-12-02', 'TRF PAS LEBIH', 'masuk', 51000),      // jual50 sudah dipakai yang pas
            $this->baris('2026-12-01', 'BUNGA', 'masuk', 2000),
        ], null);

        $this->assertSame(1, MutasiBank::cocokkan($bank));
        $this->assertSame($jual50, (int) BankMutation::where('description', 'TRF PAS')->value('journal_id'));
        $this->assertSame(3, MutasiBank::cocokkanSelisih($bank));
        $status = BankMutation::pluck('status', 'description')->all();
        $this->assertSame(['selisih', 'selisih', 'selisih', 'baru', 'cocok', 'baru', 'baru'], array_values($status));
        $kado = BankMutation::where('description', 'TRF BUNGKUS KADO')->first();
        $this->assertSame([$jual85, 2000.0], [(int) $kado->journal_id, $kado->selisih()]);
        $this->assertSame(0, MutasiBank::cocokkanSelisih($bank), 'jurnal yang sudah diusulkan tidak dipakai lagi');

        // Halaman tab selisih.
        $this->actingAs($admin, 'admin')->get('/admin/mutasi-bank?status=baru')->assertOk()->assertSee('3 mutasi cocok dengan selisih kecil');
        $this->actingAs($admin, 'admin')->get('/admin/mutasi-bank?status=selisih')->assertOk()
            ->assertSee('TRF BUNGKUS KADO')->assertSee('+2.000')->assertSee('di bank lebih')->assertSee('di bank kurang');

        // Konfirmasi lewat halaman: hanya selisih 2.000 yang dijurnal, D bank / K Pendapatan Lain-lain.
        $saldoBank = $this->balance('1112');
        $saldoJual = $this->balance('4101');
        $this->actingAs($admin, 'admin')->post('/admin/mutasi-bank/selisih', [
            'aksi' => 'konfirmasi', 'pilih' => [$kado->id => 1], 'akun_selisih' => [$kado->id => $this->acc['6101']], 'nama' => [$kado->id => ''],
        ])->assertRedirect()->assertSessionHas('mutasi_pesan', '1 pasangan dikonfirmasi cocok.');
        $this->assertSame(['cocok', $jual85], [$kado->fresh()->status, (int) $kado->fresh()->journal_id]);
        $jKado = Journal::where('type', MutasiBank::TYPE_JURNAL)->where('type_id', $kado->id)->first();
        $this->assertSame([$bank, $this->acc['6101'], 2000.0, '2026-12-01', 'Selisih mutasi bank: TRF BUNGKUS KADO'],
            [(int) $jKado->debit_account_id, (int) $jKado->credit_account_id, (float) $jKado->debit, substr((string) $jKado->journal_date, 0, 10), $jKado->name]);
        $this->assertEqualsWithDelta($saldoBank + 2000, $this->balance('1112'), 0.001);
        $this->assertEqualsWithDelta($saldoJual, $this->balance('4101'), 0.001, 'penjualan tidak dobel');

        // Uang keluar lebih besar dari jurnal: D Biaya Lain-lain / K bank.
        $fajar = BankMutation::with('journal')->where('description', 'TRF KE CV FAJAR')->first();
        $this->assertSame(2500.0, $fajar->selisih());
        $jFajar = MutasiBank::konfirmasiSelisih($fajar, $this->acc['5223']);
        $this->assertSame([$this->acc['5223'], $bank, 2500.0], [(int) $jFajar->debit_account_id, (int) $jFajar->credit_account_id, (float) $jFajar->debit]);
        $this->assertEqualsWithDelta($saldoBank + 2000 - 2500, $this->balance('1112'), 0.001);

        // Jurnal selisih bukan calon pasangan dan tidak muncul di "jurnal tanpa mutasi".
        $this->assertSame(0, MutasiBank::cocokkan($bank));
        $this->assertSame('baru', BankMutation::where('description', 'BUNGA')->value('status'));
        $this->assertNotContains($jKado->id, MutasiBank::jurnalTanpaMutasi($bank, '2026-12-01', '2026-12-02')->pluck('id')->all());

        // Tolak: kembali baru, pasangan itu tidak diusulkan lagi.
        $ani = BankMutation::where('description', 'TRF DARI ANI')->first();
        $this->actingAs($admin, 'admin')->post('/admin/mutasi-bank/selisih', ['aksi' => 'tolak', 'pilih' => [$ani->id => 1]])
            ->assertRedirect()->assertSessionHas('mutasi_pesan', '1 pasangan ditolak; mutasinya kembali ke "Belum diurus".');
        $this->assertSame(['baru', null, [$jual40]], [$ani->fresh()->status, $ani->fresh()->journal_id, $ani->fresh()->ditolak()]);
        $this->assertSame(0, MutasiBank::cocokkanSelisih($bank));
        $this->assertSame('baru', $ani->fresh()->status);

        // Batas 0 = tahap selisih mati.
        $this->assertSame(0, MutasiBank::cocokkanSelisih($bank, 0));

        // Lepas pasangan yang sudah dikonfirmasi: jurnal selisih dihapus, jurnal penjualan tetap.
        MutasiBank::batal($kado->fresh());
        $this->assertSoftDeleted('journals', ['id' => $jKado->id]);
        $this->assertNotNull(Journal::find($jual85));
        $this->assertSame('baru', $kado->fresh()->status);
        $this->assertEqualsWithDelta($saldoBank - 2500, $this->balance('1112'), 0.001);
    }

    public function test_admin_biasa_tidak_boleh(): void
    {
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/mutasi-bank')->assertForbidden();
    }
}
