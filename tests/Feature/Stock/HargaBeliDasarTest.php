<?php

namespace Tests\Feature\Stock;

use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\Journal;
use App\Services\HargaBeliDasar;
use Illuminate\Support\Facades\DB;

/**
 * Alur update harga beli lewat Tambah Loading dan Ubah Harga:
 *  - baris loading dikirim sebagai satu field JSON (rows_json) + row_count;
 *  - simpan ganda hanya ditolak kalau isi barangnya juga sama;
 *  - satu harga beli dasar (per kg/pcs) per barang: harga satuan = dasar x isi,
 *    jurnal selisih persediaan dari harga dasar, perubahan > batas % dikonfirmasi;
 *  - laporan harga beli antarsatuan yang tidak cocok.
 */
class HargaBeliDasarTest extends StockTestCase
{
    private function unit(string $code, string $name, float $qty, string $base): int
    {
        return DB::table('units')->where('code', $code)->value('id')
            ?? DB::table('units')->insertGetId(['code' => $code, 'name' => $name, 'quantity' => (string) $qty, 'base' => $base]);
    }

    /** Barang kiloan: [good_id, [unit_id => good_unit_id]]. $harga: [unit_id => [beli, jual]]; satuan dasar = 1 Kg. */
    private function barangKiloan(string $nama, array $harga, int $dasarUnit): array
    {
        $good = DB::table('goods')->insertGetId(['category_id' => 1, 'name' => $nama, 'code' => 'K-' . $nama, 'last_distributor_id' => 1]);
        $gu   = [];
        foreach ($harga as $unit => [$beli, $jual]) {
            $gu[$unit] = DB::table('good_units')->insertGetId(['good_id' => $good, 'unit_id' => $unit, 'buy_price' => $beli, 'selling_price' => $jual]);
        }
        DB::table('goods')->where('id', $good)->update(['base_unit_id' => $gu[$dasarUnit]]);

        return [$good, $gu];
    }

    /** Kepala form loading. */
    private function kepala(string $note = 'uji harga dasar', string $total = '0'): array
    {
        return ['distributor_name' => null, 'distributor_id' => 1, 'loading_date' => date('Y-m-d'), 'payment' => '1112',
                'checker' => 'test', 'note' => $note, 'total_item_price' => $total];
    }

    /** Kolom baris seperti packRows() di form. $baris: [good_id, unit_id, qty, beli, jual, acuan?] */
    private function kolom(array $baris): array
    {
        $c = [];
        foreach ($baris as $b) {
            [$good, $unit, $qty, $beli, $jual] = $b;
            $c['names'][]       = (string) $good;
            $c['name_temps'][]  = DB::table('goods')->where('id', $good)->value('name');
            $c['barcodes'][]    = DB::table('goods')->where('id', $good)->value('code');
            $c['units'][]       = (string) $unit;
            $c['quantities'][]  = (string) $qty;
            $c['prices'][]      = (string) $beli;
            $c['sell_prices'][] = (string) $jual;
            $c['old_stocks'][]  = '0';
            $c['exp_dates'][]   = '';
            $c['acuan'][]       = ! empty($b[5]) ? '1' : '';
        }

        return $c;
    }

    private function formJson(array $baris, array $kepala = [], ?int $rowCount = null): array
    {
        $kolom = $this->kolom($baris);
        // baris kosong paling atas, seperti di form
        foreach ($kolom as $k => $v) {
            array_unshift($kolom[$k], '');
        }

        return ($kepala ?: $this->kepala()) + ['rows_json' => json_encode($kolom), 'row_count' => (string) ($rowCount ?? count($kolom['names']))];
    }

    private function simpan(array $form)
    {
        return $this->actingAs($this->admin('supervisor'), 'admin')->post('/admin/good-loading/normal/store', $form);
    }

    private function beli(int $goodUnit): float
    {
        return (float) DB::table('good_units')->where('id', $goodUnit)->value('buy_price');
    }

    public function test_150_baris_lewat_json_tersimpan_lengkap(): void
    {
        $baris = [];
        for ($n = 1; $n <= 75; $n++) {
            [$good, $pcs, $box] = $this->makeGood('Barang' . $n, 1000, 1500, 10);
            $box10 = DB::table('good_units')->where('id', $box)->value('unit_id');
            $pcsU  = DB::table('good_units')->where('id', $pcs)->value('unit_id');
            $baris[] = [$good, $pcsU, 1, 1000, 1500];
            $baris[] = [$good, $box10, 2, 10000, 15000];
        }

        $this->simpan($this->formJson($baris, $this->kepala('besar', (string) (75 * 21000))))
             ->assertRedirect()->assertSessionHasNoErrors();

        $loading = GoodLoading::latest('id')->first();
        $this->assertSame(150, GoodLoadingDetail::where('good_loading_id', $loading->id)->count());
        $this->assertEquals(75 * 21000, (float) $loading->total_item_price);
    }

    public function test_jumlah_baris_tidak_sama_ditolak_dan_isian_dikembalikan(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $pcsU = DB::table('good_units')->where('id', $pcs)->value('unit_id');
        $form = $this->formJson([[$good, $pcsU, 1, 1000, 1500]], [], 5);

        $this->from('/admin/good-loading/normal/create')->simpan($form)
             ->assertRedirect('/admin/good-loading/normal/create')
             ->assertSessionHasErrors('rows')
             ->assertSessionHasInput('rows_json', $form['rows_json']);
        $this->assertSame(0, GoodLoading::count());
    }

    public function test_kiriman_lama_yang_terpotong_ditolak(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $pcsU = DB::table('good_units')->where('id', $pcs)->value('unit_id');
        $form = $this->kepala() + $this->kolom([[$good, $pcsU, 1, 1000, 1500], [$good, $pcsU, 1, 1000, 1500]]);
        array_pop($form['prices']); // seperti dipotong max_input_vars

        $this->simpan($form)->assertSessionHasErrors('rows');
        $this->assertSame(0, GoodLoading::count());
    }

    public function test_catatan_sama_barang_beda_dua_duanya_tersimpan_tapi_ganda_ditolak(): void
    {
        [$a, $aPcs] = $this->makeGood('Teh', 1000, 1500);
        [$b, $bPcs] = $this->makeGood('Kopi', 2000, 2500);
        $u = fn ($gu) => DB::table('good_units')->where('id', $gu)->value('unit_id');

        // ganti harga saja (jumlah 0): total Rp0, catatan sama
        $this->simpan($this->formJson([[$a, $u($aPcs), 0, 1100, 1500, true]], $this->kepala('ganti harga')))->assertSessionHasNoErrors();
        $this->simpan($this->formJson([[$b, $u($bPcs), 0, 2100, 2500, true]], $this->kepala('ganti harga')))->assertSessionHasNoErrors();
        $this->assertSame(2, GoodLoading::count());
        $this->assertEquals(2100, $this->beli($bPcs));

        // klik Simpan dua kali: isi sama persis -> ditolak dengan nomor loading yang sama
        $pertama = GoodLoading::latest('id')->first();
        $this->simpan($this->formJson([[$b, $u($bPcs), 0, 2100, 2500, true]], $this->kepala('ganti harga')))
             ->assertSessionHasErrors(['ganda' => 'Loading tidak disimpan: sama persis dengan loading ID ' . $pertama->id . ' yang sudah tersimpan (distributor, tanggal, total, catatan, dan semua barangnya sama). Buka /admin/good-loading/' . $pertama->id . '/detail untuk memeriksanya. Kalau ini memang pembelian kedua, ubah catatannya lalu simpan lagi.']);
        $this->assertSame(2, GoodLoading::count());
    }

    public function test_ganti_satuan_ke_100_gram_tidak_merusak_harga_bal(): void
    {
        $kg   = $this->unit('KG', '1 Kg', 1, 'kg');
        $g100 = $this->unit('G100', '100 Gram', 0.1, 'kg');
        $bal  = $this->unit('KG10', '10 Kg', 10, 'kg');
        [$good, $gu] = $this->barangKiloan('Tepung', [$kg => [33500, 40000], $bal => [335000, 380000]], $kg);

        // baris 1 Kg diganti ke 100 Gram, harga belinya diisi 3.350: bal tetap 335.000
        $this->simpan($this->formJson([
            [$good, $g100, 0, 3350, 4500, true],
            [$good, $bal, 0, 335000, 380000],
        ]))->assertSessionHasNoErrors();

        $this->assertEquals(335000, $this->beli($gu[$bal]));
        $this->assertEquals(33500, $this->beli($gu[$kg]));
        $g100Unit = DB::table('good_units')->where('good_id', $good)->where('unit_id', $g100)->value('id');
        $this->assertEquals(3350, $this->beli($g100Unit));
    }

    public function test_harga_bal_ikut_1_per_10_ditolak(): void
    {
        $kg   = $this->unit('KG', '1 Kg', 1, 'kg');
        $g100 = $this->unit('G100', '100 Gram', 0.1, 'kg');
        $bal  = $this->unit('KG10', '10 Kg', 10, 'kg');
        [$good, $gu] = $this->barangKiloan('Tepung', [$kg => [33500, 40000], $bal => [335000, 380000]], $kg);

        // kiriman dari form lama yang rusak: bal 33.500 padahal 100 gram 3.350
        $this->simpan($this->formJson([
            [$good, $g100, 0, 3350, 4500, true],
            [$good, $bal, 0, 33500, 380000],
        ]))->assertSessionHasErrors('harga');
        $this->assertEquals(335000, $this->beli($gu[$bal]));
    }

    public function test_perubahan_harga_dasar_lebih_dari_batas_harus_dikonfirmasi(): void
    {
        config(['harga.batas_perubahan_beli_persen' => 50]);
        $kg  = $this->unit('KG', '1 Kg', 1, 'kg');
        $bal = $this->unit('KG10', '10 Kg', 10, 'kg');
        [$good, $gu] = $this->barangKiloan('Gula', [$kg => [15000, 17000], $bal => [150000, 165000]], $kg);

        // 1 Kg diisi 1.500 (salah satuan): per kg turun 90%
        $baris = [[$good, $kg, 0, 1500, 17000, true], [$good, $bal, 0, 15000, 165000]];
        $this->simpan($this->formJson($baris))->assertSessionHasErrors('konfirmasi_harga');
        $this->assertEquals(15000, $this->beli($gu[$kg]));

        $this->simpan($this->formJson($baris) + ['konfirmasi_harga' => '1'])->assertSessionHasNoErrors();
        $this->assertEquals(1500, $this->beli($gu[$kg]));

        // naik 40%: di bawah batas, tanpa konfirmasi
        $this->simpan($this->formJson([[$good, $kg, 0, 2100, 17000, true], [$good, $bal, 0, 21000, 165000]], $this->kepala('naik')))
             ->assertSessionHasNoErrors();
    }

    public function test_makroni_jurnal_selisih_memakai_harga_dasar(): void
    {
        $kg   = $this->unit('KG', '1 Kg', 1, 'kg');
        $g100 = $this->unit('G100', '100 Gram', 0.1, 'kg');
        $kg3  = $this->unit('KG3', '3 Kg', 3, 'kg');
        // harga lama tidak konsisten: 100 g 3.600 (= 36.000/kg), 1 kg 28.000, 3 kg 84.000
        [$good, $gu] = $this->barangKiloan('Makroni', [$g100 => [3600, 4000], $kg => [28000, 35000], $kg3 => [84000, 94000]], $kg);
        $this->load($gu[$kg], 10, 28000); // stok 10 kg

        // bal 3 kg naik ke 88.000 (diketik), satuan lain dihitung dari harga dasar 29.333,33/kg
        $this->simpan($this->formJson([
            [$good, $g100, 0, 2933.33, 4000],
            [$good, $kg, 0, 29333.33, 35000],
            [$good, $kg3, 0, 88000, 94000, true],
        ]))->assertSessionHasNoErrors();

        $this->assertEquals(88000, $this->beli($gu[$kg3]));
        $this->assertEquals(29333.33, $this->beli($gu[$kg]));
        $this->assertEquals(2933.33, $this->beli($gu[$g100]));

        $jurnal = Journal::where('type', 'other_payment')->get();
        $this->assertCount(1, $jurnal, 'satu jurnal per barang, bukan penyusutan dari satuan 100 g');
        $this->assertSame($this->acc['1141'], (int) $jurnal[0]->debit_account_id); // nilai persediaan naik
        $this->assertSame($this->acc['5215'], (int) $jurnal[0]->credit_account_id);
        $this->assertEqualsWithDelta(10 * (88000 / 3 - 28000), (float) $jurnal[0]->debit, 0.01); // 13.333,33
    }

    public function test_ubah_harga_per_barang_memakai_harga_dasar(): void
    {
        $kg   = $this->unit('KG', '1 Kg', 1, 'kg');
        $g100 = $this->unit('G100', '100 Gram', 0.1, 'kg');
        $kg3  = $this->unit('KG3', '3 Kg', 3, 'kg');
        [$good, $gu] = $this->barangKiloan('Makroni', [$g100 => [3600, 4000], $kg => [28000, 35000], $kg3 => [84000, 94000]], $kg);
        $this->load($gu[$kg], 10, 28000);
        $admin = $this->admin('supervisor');

        $form = fn (array $beli) => ['good_unit_ids' => [$gu[$g100], $gu[$kg], $gu[$kg3]], 'buy_prices' => $beli,
                                     'selling_prices' => ['4000', '35000', '94000'], 'reason' => 'uji'];

        // tidak cocok antarsatuan: ditolak
        $this->actingAs($admin, 'admin')->put('/admin/good/' . $good . '/editPrice', $form(['3600', '30000', '90000']))
             ->assertSessionHasErrors('buy_prices');
        $this->assertEquals(28000, $this->beli($gu[$kg]));

        $this->actingAs($admin, 'admin')->put('/admin/good/' . $good . '/editPrice', $form(['3000', '30000', '90000']))
             ->assertSessionHasNoErrors();
        $this->assertEquals(3000, $this->beli($gu[$g100]));
        $jurnal = Journal::where('type', 'other_payment')->get();
        $this->assertCount(1, $jurnal);
        $this->assertEqualsWithDelta(10 * 2000, (float) $jurnal[0]->debit, 0.01);
        $this->assertSame($this->acc['1141'], (int) $jurnal[0]->debit_account_id);
    }

    public function test_laporan_harga_beli_tidak_cocok_hanya_membaca(): void
    {
        $kg   = $this->unit('KG', '1 Kg', 1, 'kg');
        $g100 = $this->unit('G100', '100 Gram', 0.1, 'kg');
        $kg3  = $this->unit('KG3', '3 Kg', 3, 'kg');
        [$makroni, $gu] = $this->barangKiloan('Makroni', [$g100 => [3600, 4000], $kg => [28000, 35000], $kg3 => [84000, 94000]], $kg);
        $this->barangKiloan('Gula', [$kg => [15000, 17000], $kg3 => [45000, 50000]], $kg);

        $laporan = HargaBeliDasar::laporanTidakCocok(1);
        $this->assertSame([$makroni], $laporan->pluck('good_id')->all());
        $this->assertEquals(28000, $laporan[0]['dasar']);
        $salah = collect($laporan[0]['satuan'])->where('cocok', false)->pluck('nama')->all();
        $this->assertSame(['100 Gram'], $salah);

        $this->actingAs($this->admin('supervisor'), 'admin')->get('/admin/harga-beli-tidak-cocok')
             ->assertOk()->assertSee('Makroni')->assertDontSee('Gula');
        $this->assertEquals(3600, $this->beli($gu[$g100])); // tidak diperbaiki otomatis
    }
}
