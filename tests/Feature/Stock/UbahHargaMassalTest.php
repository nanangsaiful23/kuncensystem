<?php

namespace Tests\Feature\Stock;

use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Services\HargaToko;
use App\Services\SemuaToko;
use App\Services\TokoAktif;
use App\Services\UbahHargaMassal;
use Illuminate\Support\Facades\DB;

/**
 * Barang > Ubah Harga Massal: harga beli bal banyak barang sekaligus, satuan
 * lain ikut harga dasar, tanpa loading; jurnal selisih persediaan hanya untuk
 * barang berstok; riwayat + kembalikan; beberapa toko; usulan harga jual.
 */
class UbahHargaMassalTest extends StockTestCase
{
    private static bool $tabelSiap = false;

    protected function setUp(): void
    {
        $this->siapkanTabel();
        parent::setUp();
        TokoAktif::reset();
        HargaToko::lupakan();
        SemuaToko::lupakan();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        SemuaToko::lupakan();
        parent::tearDown();
    }

    /** Tabel dibuat lewat koneksi PDO terpisah sebelum transaksi tes (DDL meng-commit transaksi). */
    private function siapkanTabel(): void
    {
        if (self::$tabelSiap) {
            return;
        }
        self::$tabelSiap = true;
        try {
            $pdo = new \PDO('mysql:host=' . (getenv('TEST_DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('TEST_DB_PORT') ?: '3306') . ';dbname=' . (getenv('TEST_DB_DATABASE') ?: 'kuncen_test'),
                getenv('TEST_DB_USERNAME') ?: 'root', getenv('TEST_DB_PASSWORD') ?: '');
        } catch (\PDOException $e) {
            return;
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS price_changes (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, role VARCHAR(20) NULL, role_id BIGINT UNSIGNED NULL,
            reason VARCHAR(255) NOT NULL, store_ids VARCHAR(100) NOT NULL DEFAULT '', revert_of_id BIGINT UNSIGNED NULL, reverted_at TIMESTAMP NULL,
            reverted_by_change_id BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS price_change_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, price_change_id BIGINT UNSIGNED NOT NULL,
            store_id INT UNSIGNED NOT NULL, good_id BIGINT UNSIGNED NOT NULL, good_unit_id BIGINT UNSIGNED NOT NULL, old_buy_price DECIMAL(15,2) NULL,
            new_buy_price DECIMAL(15,2) NULL, old_selling_price DECIMAL(15,2) NULL, new_selling_price DECIMAL(15,2) NULL, stock DECIMAL(15,3) NULL,
            journal_id BIGINT UNSIGNED NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (`key` VARCHAR(100) PRIMARY KEY, value TEXT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL)");
    }

    private function unit(string $code, string $name, float $qty, string $base): int
    {
        return DB::table('units')->where('code', $code)->value('id')
            ?? DB::table('units')->insertGetId(['code' => $code, 'name' => $name, 'quantity' => (string) $qty, 'base' => $base]);
    }

    /** Kiloan: bal 3 Kg, 1 Kg (dasar), 100 Gram. Harga per kg 20.000. Hasil [good_id, bal, kg, gram]. */
    private function kiloan(string $nama = 'Makroni'): array
    {
        $bal  = $this->unit('KG3', '3 Kg', 3, 'kg');
        $kg   = $this->unit('KG1', '1 Kg', 1, 'kg');
        $gram = $this->unit('GR100', '100 Gram', 0.1, 'kg');
        $good = DB::table('goods')->insertGetId(['category_id' => 1, 'name' => $nama, 'code' => 'K-' . $nama, 'last_distributor_id' => 1]);
        $gu   = [];
        foreach ([[$bal, 60000, 75000], [$kg, 20000, 25000], [$gram, 2000, 2800]] as [$unit, $beli, $jual]) {
            $gu[] = DB::table('good_units')->insertGetId(['good_id' => $good, 'unit_id' => $unit, 'buy_price' => $beli, 'selling_price' => $jual]);
        }
        DB::table('goods')->where('id', $good)->update(['base_unit_id' => $gu[1]]);

        return [$good, ...$gu];
    }

    private function gu(int $id): object
    {
        return DB::table('good_units')->where('id', $id)->first();
    }

    private function simpan(array $form, $admin = null)
    {
        return $this->actingAs($admin ?? $this->admin('supervisor'), 'admin')
            ->postJson('/admin/ubah-harga-massal', $form + ['toko_ids' => [1]]);
    }

    /** Baris form: harga beli bal $beliBal, jual per satuan. */
    private function baris(int $good, int $acuan, float $beli, array $jual): array
    {
        return ['good_id' => $good, 'acuan' => $acuan, 'beli' => $beli, 'jual' => $jual];
    }

    private function jurnalSelisih(): \Illuminate\Support\Collection
    {
        return DB::table('journals')->where('type', 'other_payment')->where('name', 'like', '%harga barang%')->get();
    }

    public function test_harga_bal_satuan_lain_ikut_tanpa_loading_dan_jurnal_dari_stok(): void
    {
        [$good, $bal, $kg, $gram] = $this->kiloan();
        $this->load($kg, 10, 20000); // stok 10 kg
        $loading = GoodLoading::count();

        // bal 3 kg jadi 66.000 -> per kg 22.000
        $this->simpan(['alasan' => 'Nota 123', 'rows_json' => json_encode([
            $this->baris($good, $bal, 66000, [$bal => 81000, $kg => 26000, $gram => 2800]),
        ])])->assertOk()->assertJson(['ok' => true]);

        $this->assertEquals([66000, 81000], [(float) $this->gu($bal)->buy_price, (float) $this->gu($bal)->selling_price]);
        $this->assertEquals([22000, 26000], [(float) $this->gu($kg)->buy_price, (float) $this->gu($kg)->selling_price]);
        $this->assertEquals([2200, 2800], [(float) $this->gu($gram)->buy_price, (float) $this->gu($gram)->selling_price]);

        $this->assertSame($loading, GoodLoading::count(), 'tidak boleh membuat loading');
        $this->assertSame(0, DB::table('journals')->where('type', 'good_loading')->count());

        $jurnal = $this->jurnalSelisih();
        $this->assertCount(1, $jurnal);
        $this->assertEquals(20000, (float) $jurnal[0]->debit); // 10 kg x 2.000
        $this->assertEquals($this->acc['1141'], $jurnal[0]->debit_account_id);
        $this->assertStringContainsString('ubah harga massal #', $jurnal[0]->name);

        $change = DB::table('price_changes')->first();
        $this->assertSame('Nota 123', $change->reason);
        $items = DB::table('price_change_items')->where('price_change_id', $change->id)->get();
        $this->assertCount(3, $items);
        $this->assertSame(1, $items->whereNotNull('journal_id')->count());
        $this->assertEquals(10, (float) $items[0]->stock);
        $this->assertSame(3, DB::table('good_prices')->where('reason', 'like', 'Ubah harga massal #' . $change->id . ': Nota 123')->count());
    }

    public function test_barang_tanpa_stok_tanpa_jurnal_dan_satuan_tak_berubah_dilewati(): void
    {
        [$good, $bal, $kg, $gram] = $this->kiloan();
        [$sabun, $pcs] = $this->makeGood('Sabun', 1000, 1500);

        $this->simpan(['alasan' => 'harga naik', 'rows_json' => json_encode([
            $this->baris($good, $bal, 66000, [$bal => 81000, $kg => 26000, $gram => 2800]),
            $this->baris($sabun, $pcs, 1000, [$pcs => 1500]), // sama persis
        ])])->assertOk();

        $this->assertCount(0, $this->jurnalSelisih());
        $this->assertSame(3, DB::table('price_change_items')->count());
        $this->assertSame(0, DB::table('good_prices')->where('good_unit_id', $pcs)->count());
    }

    public function test_jual_di_bawah_modal_ditolak_tidak_ada_yang_tersimpan(): void
    {
        [$good, $bal, $kg, $gram] = $this->kiloan();

        $this->simpan(['alasan' => 'x', 'rows_json' => json_encode([
            $this->baris($good, $bal, 66000, [$bal => 81000, $kg => 21000, $gram => 2800]),
        ])])->assertStatus(422)->assertJsonValidationErrors('harga');

        $this->assertEquals(60000, (float) $this->gu($bal)->buy_price);
        $this->assertSame(0, DB::table('price_changes')->count());
    }

    public function test_perubahan_harga_beli_besar_harus_dikonfirmasi(): void
    {
        [$good, $bal, $kg, $gram] = $this->kiloan();
        $form = ['alasan' => 'x', 'rows_json' => json_encode([
            $this->baris($good, $bal, 180000, [$bal => 195000, $kg => 70000, $gram => 7000]), // per kg 60.000 (+200%)
        ])];

        $this->simpan($form)->assertStatus(422)->assertJsonValidationErrors('konfirmasi_harga');
        $this->assertSame(0, DB::table('price_changes')->count());

        $this->simpan($form + ['konfirmasi_harga' => '1'])->assertOk();
        $this->assertEquals(60000, (float) $this->gu($kg)->buy_price);
    }

    public function test_kembalikan_ke_harga_sebelumnya_dengan_jurnal_balik(): void
    {
        [$good, $bal, $kg, $gram] = $this->kiloan();
        $this->load($kg, 10, 20000);
        $admin = $this->admin('supervisor');
        $this->simpan(['alasan' => 'salah ketik', 'rows_json' => json_encode([
            $this->baris($good, $bal, 66000, [$bal => 81000, $kg => 26000, $gram => 2800]),
        ])], $admin)->assertOk();
        $id = DB::table('price_changes')->value('id');

        $this->actingAs($admin, 'admin')->post('/admin/ubah-harga-massal/' . $id . '/kembalikan')
             ->assertRedirect('/admin/ubah-harga-massal')->assertSessionHas('success');

        $this->assertEquals([60000, 75000], [(float) $this->gu($bal)->buy_price, (float) $this->gu($bal)->selling_price]);
        $this->assertEquals([20000, 25000], [(float) $this->gu($kg)->buy_price, (float) $this->gu($kg)->selling_price]);
        $this->assertEquals([2000, 2800], [(float) $this->gu($gram)->buy_price, (float) $this->gu($gram)->selling_price]);

        $jurnal = $this->jurnalSelisih();
        $this->assertCount(2, $jurnal);
        $this->assertEquals(20000, (float) $jurnal[1]->debit);
        $this->assertEquals($this->acc['1141'], $jurnal[1]->credit_account_id); // penyusutan

        $balik = DB::table('price_changes')->where('revert_of_id', $id)->first();
        $this->assertNotNull($balik);
        $this->assertSame($balik->id, (int) DB::table('price_changes')->where('id', $id)->value('reverted_by_change_id'));

        // tidak bisa dikembalikan dua kali, pengembalian juga tidak bisa dikembalikan
        $this->actingAs($admin, 'admin')->post('/admin/ubah-harga-massal/' . $id . '/kembalikan')->assertSessionHas('gagal');
        $this->actingAs($admin, 'admin')->post('/admin/ubah-harga-massal/' . $balik->id . '/kembalikan')->assertSessionHas('gagal');
    }

    public function test_kembalikan_melewati_barang_yang_sudah_diubah_lagi(): void
    {
        [$a, $aBal, $aKg, $aGram] = $this->kiloan('Makroni');
        [$b, $bPcs] = $this->makeGood('Sabun', 1000, 1500);
        $admin = $this->admin('supervisor');
        $this->simpan(['alasan' => 'pertama', 'rows_json' => json_encode([
            $this->baris($a, $aBal, 66000, [$aBal => 81000, $aKg => 26000, $aGram => 2800]),
            $this->baris($b, $bPcs, 1100, [$bPcs => 1600]),
        ])], $admin)->assertOk();
        $pertama = DB::table('price_changes')->value('id');
        $this->simpan(['alasan' => 'kedua', 'rows_json' => json_encode([$this->baris($b, $bPcs, 1200, [$bPcs => 1700])])], $admin)->assertOk();

        $this->actingAs($admin, 'admin')->post('/admin/ubah-harga-massal/' . $pertama . '/kembalikan')
             ->assertSessionHas('success', fn ($p) => str_contains($p, 'Dilewati') && str_contains($p, 'Sabun'));

        $this->assertEquals(60000, (float) $this->gu($aBal)->buy_price);
        $this->assertEquals([1200, 1700], [(float) $this->gu($bPcs)->buy_price, (float) $this->gu($bPcs)->selling_price]);
    }

    public function test_beberapa_toko_harga_dan_jurnal_milik_tiap_toko(): void
    {
        DB::table('stores')->updateOrInsert(['id' => 1], ['code' => 'NTN', 'name' => 'NTN Mart', 'is_active' => 1]);
        DB::table('stores')->updateOrInsert(['id' => 2], ['code' => 'JG', 'name' => 'Toko Jogja', 'is_active' => 1]);
        SemuaToko::lupakan();
        [$good, $bal, $kg, $gram] = $this->kiloan();
        $this->load($kg, 10, 20000); // toko 1: 10 kg
        TokoAktif::pakai(2, function () use ($kg) {      // toko 2: 4 kg
            $l = new GoodLoading();
            $l->forceFill(['role' => 'admin', 'role_id' => 1, 'checker' => 't', 'loading_date' => date('Y-m-d'), 'distributor_id' => 1, 'total_item_price' => 80000, 'payment' => '1111'])->save();
            GoodLoadingDetail::create(['good_loading_id' => $l->id, 'good_unit_id' => $kg, 'last_stock' => 0, 'quantity' => 4, 'real_quantity' => 4, 'price' => 20000, 'selling_price' => 25000]);
        });

        $this->simpan(['alasan' => 'dua toko', 'toko_ids' => [1, 2], 'rows_json' => json_encode([
            $this->baris($good, $bal, 66000, [$bal => 81000, $kg => 26000, $gram => 2800]),
        ])])->assertOk();

        $this->assertEquals(22000, (float) $this->gu($kg)->buy_price);
        $toko2 = DB::table('good_unit_prices')->where('store_id', 2)->where('good_unit_id', $kg)->first();
        $this->assertEquals([22000, 26000], [(float) $toko2->buy_price, (float) $toko2->selling_price]);

        $jurnal = DB::table('journals')->where('name', 'like', '%ubah harga massal%')->orderBy('store_id')->get();
        $this->assertEquals([1 => 20000, 2 => 8000], $jurnal->mapWithKeys(fn ($j) => [(int) $j->store_id => (float) $j->debit])->all());
        $this->assertSame(6, DB::table('price_change_items')->count());
    }

    public function test_tanpa_toko_dipilih_admin_semua_toko_ditolak(): void
    {
        DB::table('stores')->updateOrInsert(['id' => 1], ['code' => 'NTN', 'name' => 'NTN Mart', 'is_active' => 1]);
        DB::table('stores')->updateOrInsert(['id' => 2], ['code' => 'JG', 'name' => 'Toko Jogja', 'is_active' => 1]);
        SemuaToko::lupakan();
        [$good, $bal, $kg, $gram] = $this->kiloan();

        $this->actingAs($this->admin('supervisor'), 'admin')
             ->postJson('/admin/ubah-harga-massal', ['alasan' => 'x', 'rows_json' => json_encode([$this->baris($good, $bal, 66000, [$bal => 81000])])])
             ->assertStatus(422)->assertJsonValidationErrors('toko_ids');
    }

    public function test_usulan_dan_pengaturan_batas_margin(): void
    {
        UbahHargaMassal::siapkan();
        $a = UbahHargaMassal::aturan();
        $this->assertSame(['jenis' => 'rupiah', 'nilai' => 15000.0, 'bulat' => 1000.0], $a['besar']);

        // sama dengan tes rumus di public/js/ubah-harga-massal.js
        $this->assertEquals(81000, UbahHargaMassal::usulan($a['besar'], 66000, 60000, 75000));
        $this->assertEquals(72000, UbahHargaMassal::usulan($a['besar'], 66000, 60000, 66000));
        $this->assertEquals(26000, UbahHargaMassal::usulan($a['kilo'], 22000, 20000, 25000));
        $this->assertEquals(2800, UbahHargaMassal::usulan($a['gram'], 2200, 2000, 2800));
        $this->assertEquals(2400, UbahHargaMassal::usulan($a['gram'], 2200, 2000, 2200));
        $this->assertEquals(11000, UbahHargaMassal::usulan($a['kilo'], 10500, 10000, 10200));
        $this->assertEquals(26000, UbahHargaMassal::usulan($a['kilo'], 22000, 0, 0));
        $this->assertEquals(1700, UbahHargaMassal::usulan($a['lain'], 1250, 1000, 1400));

        $this->assertSame('besar', UbahHargaMassal::kelompok('kg', 3));
        $this->assertSame('kilo', UbahHargaMassal::kelompok('KG', 1));
        $this->assertSame('gram', UbahHargaMassal::kelompok('kg', 0.1));
        $this->assertSame('lain', UbahHargaMassal::kelompok('pcs', 12));

        $this->actingAs($this->admin('supervisor'), 'admin')->post('/admin/ubah-harga-massal/pengaturan', ['aturan' => [
            'besar' => ['jenis' => 'rupiah', 'nilai' => '10.000', 'bulat' => '500'],
            'kilo' => ['jenis' => 'persen', 'nilai' => '25', 'bulat' => '1000'],
        ]])->assertRedirect('/admin/ubah-harga-massal');
        $a = UbahHargaMassal::aturan();
        $this->assertSame(['jenis' => 'rupiah', 'nilai' => 10000.0, 'bulat' => 500.0], $a['besar']);
        $this->assertSame(25.0, $a['kilo']['nilai']);
        $this->assertSame(30.0, $a['gram']['nilai']); // tidak dikirim = tetap
    }

    public function test_halaman_dan_data_barang_hanya_untuk_yang_berhak(): void
    {
        [$good, $bal] = $this->kiloan();

        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/ubah-harga-massal')->assertForbidden();

        $sup = $this->admin('supervisor');
        $this->actingAs($sup, 'admin')->get('/admin/ubah-harga-massal')->assertOk()->assertSee('Ubah Harga Massal')->assertSee('Riwayat perubahan');
        $data = $this->actingAs($sup, 'admin')->getJson('/admin/ubah-harga-massal/barang?ids=' . $good)->assertOk()->json();
        $this->assertSame($bal, $data[0]['acuan']);
        $this->assertSame(['besar', 'kilo', 'gram'], array_column($data[0]['satuan'], 'kelompok'));
        $this->assertSame('kg', $data[0]['per']);
    }
}
