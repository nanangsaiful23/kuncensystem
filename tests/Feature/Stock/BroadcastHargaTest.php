<?php

namespace Tests\Feature\Stock;

use App\Services\BroadcastHarga;
use App\Services\TokoAktif;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Barang > Broadcast Harga WA: pesan harga barang pilihan untuk grup WA,
 * juga lewat /harga-wa dan /api/widget/harga-wa tanpa login.
 */
class BroadcastHargaTest extends StockTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TokoAktif::reset();
        Cache::flush();
        DB::table('stores')->updateOrInsert(['id' => 1], ['code' => 'NTN', 'name' => 'NTN Mart', 'is_active' => 1]);
        DB::table('stores')->updateOrInsert(['id' => 2], ['code' => 'JG', 'name' => 'Toko Jogja', 'is_active' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        TokoAktif::reset();
        parent::tearDown();
    }

    private function siapkanDaftar(): array
    {
        [, $beras] = $this->makeGood('Beras Rojolele', 60000, 75000);
        [, $telur] = $this->makeGood('Telur Ayam', 25000, 28500);
        [, $hapus] = $this->makeGood('Barang Hapus', 1000, 2000);
        DB::table('good_units')->where('id', $hapus)->delete();

        BroadcastHarga::simpan(1, "*Harga {toko}*\n{hari}, {tanggal}", 'Terima kasih', [
            ['good_unit_id' => null, 'label' => '🍚 BERAS'],
            ['good_unit_id' => $beras, 'label' => 'Beras Rojolele 5 kg'],
            ['good_unit_id' => $hapus, 'label' => ''],
            ['good_unit_id' => null, 'label' => '   '],
            ['good_unit_id' => null, 'label' => 'TELUR'],
            ['good_unit_id' => $telur, 'label' => ''],
        ]);

        return [$beras, $telur];
    }

    public function test_teks_pesan_urut_dengan_judul_dan_harga_terkini(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 06:30:00', 'Asia/Jakarta'));
        $this->siapkanDaftar();

        // satuan yang sudah dihapus & judul kosong tidak disimpan
        $this->assertSame(4, DB::table('price_broadcast_items')->where('store_id', 1)->count());

        $p = BroadcastHarga::pesan(1);
        $this->assertSame(implode("\n", [
            '*Harga NTN Mart*',
            'Senin, 21 Desember 2026',
            '',
            '*🍚 BERAS*',
            '▪️ Beras Rojolele 5 kg : Rp 75.000',
            '',
            '*TELUR*',
            '▪️ Telur Ayam pcs : Rp 28.500',
            '',
            'Terima kasih',
        ]), $p['teks']);
        $this->assertSame([['nama' => 'Beras Rojolele 5 kg', 'harga' => 75000.0], ['nama' => 'Telur Ayam pcs', 'harga' => 28500.0]], $p['barang']);
    }

    public function test_harga_ikut_harga_toko_masing_masing(): void
    {
        [$beras] = $this->siapkanDaftar();
        DB::table('good_unit_prices')->insert(['store_id' => 2, 'good_unit_id' => $beras, 'selling_price' => 77000, 'created_at' => now(), 'updated_at' => now()]);
        BroadcastHarga::simpan(2, '', '', [['good_unit_id' => $beras, 'label' => 'Beras 5kg']]);

        $this->assertSame('▪️ Beras 5kg : Rp 77.000', BroadcastHarga::pesan(2)['teks']);
        $this->assertStringContainsString('Rp 75.000', BroadcastHarga::pesan(1)['teks']);
    }

    public function test_halaman_publik_dan_json_widget_tanpa_login(): void
    {
        $this->siapkanDaftar();

        $r = $this->getJson('/api/widget/harga-wa')->assertOk()->json();
        $this->assertSame('NTN Mart', $r['toko']);
        $this->assertStringContainsString('Beras Rojolele 5 kg : Rp 75.000', $r['teks']);
        $this->assertCount(2, $r['barang']);

        $this->getJson('/api/widget/harga-wa?toko=JG')->assertOk()->assertJson(['toko' => 'Toko Jogja', 'barang' => []]);
        $this->get('/harga-wa')->assertOk()->assertSee('Beras Rojolele 5 kg : Rp 75.000')->assertSee('wa.me/?text=', false);
    }

    public function test_halaman_admin_simpan_dan_cari(): void
    {
        [, $gula] = $this->makeGood('Gula Pasir', 15000, 17500);
        $super = $this->admin('superadmin');

        $this->actingAs($super, 'admin')->getJson('/admin/broadcast-harga/cari?q=gula')->assertOk()
            ->assertJson([['good_unit_id' => $gula, 'nama' => 'Gula Pasir pcs', 'harga' => 17500]]);

        $this->actingAs($super, 'admin')->post('/admin/broadcast-harga', [
            'header' => 'Harga pagi', 'footer' => '',
            'items'  => json_encode([['good_unit_id' => $gula, 'label' => 'Gula 1 kg']]),
        ])->assertRedirect('/admin/broadcast-harga');

        $this->actingAs($super, 'admin')->get('/admin/broadcast-harga')->assertOk()
            ->assertSee('Gula 1 kg : Rp 17.500')->assertSee('Salin teks');
    }
}
