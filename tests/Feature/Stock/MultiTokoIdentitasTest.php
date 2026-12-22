<?php

namespace Tests\Feature\Stock;

use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\Transaction;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;

/**
 * Multi-toko: (1) admin dan kasir login bersamaan di satu browser — halaman
 * admin memakai akun admin, halaman kasir memakai akun kasir; (2) identitas
 * toko di struk dan label harga mengikuti toko yang sedang dipakai. Toko 1
 * (NTN) tetap memakai teks lama.
 */
class MultiTokoIdentitasTest extends StockTestCase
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

    private function selesai(): void
    {
        $this->app['auth']->forgetGuards();
        TokoAktif::reset();
    }

    private function kasirToko(int $storeId)
    {
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => $storeId]);

        return $kasir->fresh();
    }

    private function adminToko(?int $storeId, string $role = 'superadmin')
    {
        $admin = $this->admin($role);
        DB::table('admins')->where('id', $admin->id)->update(['store_id' => $storeId, 'is_active' => 1]);

        return $admin->fresh();
    }

    private function stokToko(int $storeId, int $goodUnitId, float $qty): void
    {
        TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty) {
            $loading = new GoodLoading();
            $loading->forceFill([
                'role' => 'admin', 'role_id' => 1, 'checker' => 'test', 'loading_date' => date('Y-m-d'), 'type' => 'normal',
                'distributor_id' => 1, 'total_item_price' => $qty * 1000, 'payment' => '1111',
            ])->save();
            GoodLoadingDetail::create([
                'good_loading_id' => $loading->id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0,
                'quantity' => $qty, 'real_quantity' => $qty, 'price' => 1000, 'selling_price' => 1500,
            ]);
        });
        TokoAktif::reset();
    }

    /** Jual 1 pcs lewat kasir web toko $kasir; kembalikan id transaksi. */
    private function jual($kasir, int $goodUnitId, ?object $admin = null, ?int $tokoAdmin = null): int
    {
        $req = $this->actingAs($kasir, 'cashier');
        if ($admin) {
            $req = $req->actingAs($admin, 'admin')->withSession([TokoAktif::SESSION => $tokoAdmin]);
        }
        $req->post('/cashier/transaction/store', $this->saleForm([[$goodUnitId, 1, 1500]]))->assertRedirect();
        $this->selesai();

        return (int) Transaction::withoutGlobalScopes()->max('id');
    }

    public function test_admin_dan_kasir_di_browser_yang_sama_memakai_tokonya_masing_masing(): void
    {
        [, $pcs] = $this->makeGood('Gula', 1000, 1500);
        $this->stokToko(1, $pcs, 10);
        $this->stokToko(2, $pcs, 10);

        $owner = $this->adminToko(null);     // admin semua toko, memilih NTN di header
        $kasir = $this->kasirToko(2);        // kasir Jadigrosir

        // Halaman admin: toko pilihan admin (NTN), bukan toko kasir.
        $html = $this->actingAs($kasir, 'cashier')->actingAs($owner, 'admin')
            ->withSession([TokoAktif::SESSION => 1])->get('/admin/pegawai')->assertOk()->getContent();
        $this->assertStringContainsString('name="store_id" onchange="this.form.submit()"', $html);
        $this->assertMatchesRegularExpression('/<option value="1"\s+selected\s*>NTN<\/option>/', $html);
        $this->selesai();

        // Pilihan toko di header tetap berlaku.
        $html = $this->actingAs($kasir, 'cashier')->actingAs($owner, 'admin')
            ->withSession([TokoAktif::SESSION => 2])->get('/admin/pegawai')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="2"\s+selected\s*>Jadigrosir<\/option>/', $html);
        $this->selesai();

        // Label harga dari halaman admin memakai toko admin (NTN).
        $this->actingAs($kasir, 'cashier')->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->post('/admin/good/printDisplay', ['ids' => [$pcs], 'quantities' => [1], 'type' => 'rack'])
            ->assertOk()->assertSee('<span class="brand">ntnmart</span>', false);
        $this->selesai();

        // Halaman kasir: toko kasir (Jadigrosir), walau admin memilih NTN.
        $id = $this->jual($kasir, $pcs, $owner, 1);
        $this->assertSame(2, (int) DB::table('transactions')->where('id', $id)->value('store_id'));
        $this->assertSame(9.0, $this->stock(DB::table('good_units')->where('id', $pcs)->value('good_id'), 2));

        // Kasir tidak ikut hak admin semua toko: dokumen NTN lewat halaman kasir = 404.
        $kasirNtn = $this->kasirToko(1);
        $idNtn    = $this->jual($kasirNtn, $pcs);
        $this->actingAs($kasir, 'cashier')->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/cashier/transaction/' . $idNtn . '/print')->assertNotFound();
        $this->selesai();

        // Struk kasir sendiri tetap Jadigrosir.
        $this->actingAs($kasir, 'cashier')->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/cashier/transaction/' . $id . '/print')->assertOk()->assertSee('Jadigrosir');
        $this->selesai();
    }

    public function test_jurnal_dari_halaman_admin_masuk_toko_admin_walau_kasir_toko_lain_login(): void
    {
        $owner = $this->adminToko(null);
        $kasir = $this->kasirToko(2);
        [$debit, $kredit] = DB::table('accounts')->orderBy('id')->limit(2)->pluck('id')->all();

        foreach ([1, 2] as $pilihan) {
            $nama = 'Jurnal uji toko ' . $pilihan;
            $this->actingAs($kasir, 'cashier')->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => $pilihan])
                ->post('/admin/journal/store', [
                    'type' => 'journal', 'journal_date' => date('Y-m-d'), 'name' => $nama,
                    'debit_account_id' => $debit, 'credit_account_id' => $kredit, 'debit' => '1,000',
                ])->assertSessionHasNoErrors()->assertRedirect();
            $this->selesai();

            $this->assertSame($pilihan, (int) DB::table('journals')->where('name', $nama)->value('store_id'));
        }
    }

    public function test_admin_terikat_toko_tetap_terkunci_walau_kasir_toko_lain_login(): void
    {
        $spv   = $this->adminToko(2, 'supervisor');
        $kasir = $this->kasirToko(1);

        $html = $this->actingAs($kasir, 'cashier')->actingAs($spv, 'admin')
            ->withSession([TokoAktif::SESSION => 1])->get('/admin')->getContent();
        $this->assertStringNotContainsString('onchange="this.form.submit()" title="Ganti toko"', $html);
        $this->assertStringContainsString('<i class="fa fa-building" aria-hidden="true"></i> Jadigrosir', $html);
        $this->selesai();

        $this->actingAs($kasir, 'cashier')->actingAs($spv, 'admin')
            ->post('/admin/toko-aktif', ['store_id' => 1])->assertForbidden();
    }

    public function test_struk_dan_label_mengikuti_toko(): void
    {
        [, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $this->stokToko(1, $pcs, 10);
        $this->stokToko(2, $pcs, 10);
        $owner = $this->adminToko(null);

        $idNtn = $this->jual($this->kasirToko(1), $pcs);
        $idJg  = $this->jual($this->kasirToko(2), $pcs);

        // Toko 1: teks lama (config) tetap.
        $html = $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/admin/transaction/' . $idNtn . '/print')->assertOk()->getContent();
        $this->assertStringContainsString(e(config('app.name')) . '<br>', $html);
        $this->assertStringContainsString(e(config('app.offline_address')) . '<br>', $html);
        $this->assertStringContainsString('wa/telp ' . e(config('app.phone_number')), $html);
        $this->selesai();

        $html = $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/admin/internal-transaction/' . $idNtn . '/print')->assertOk()->getContent();
        $this->assertStringContainsString(e(config('app.name')) . '<br>', $html);
        $this->selesai();

        // Toko 2 dibuka admin yang sedang memilih NTN (toko.dokumen): identitas Jadigrosir,
        // alamat/telepon kosong disembunyikan, tidak jatuh ke data NTN.
        foreach (['/admin/transaction/', '/admin/internal-transaction/'] as $url) {
            $html = $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
                ->get($url . $idJg . '/print')->assertOk()->getContent();
            $this->assertStringContainsString('Jadigrosir<br>', $html);
            $this->assertStringNotContainsString(e(config('app.name')) . '<br>', $html);
            $this->assertStringNotContainsString('wa/telp', $html);
            $this->assertStringNotContainsString(e(config('app.offline_address')) . '<br>', $html);
            $this->selesai();
        }

        // Alamat, telepon, dan kaki struk Jadigrosir dari tabel stores.
        DB::table('stores')->where('id', 2)->update(['address' => 'Jl. Grosir 5', 'phone' => '0811-2222', 'receipt_footer' => 'Salam Jadigrosir']);
        $this->actingAs($this->kasirToko(2), 'cashier')->get('/cashier/transaction/' . $idJg . '/print')->assertOk()
            ->assertSee('Jl. Grosir 5<br>', false)->assertSee('wa/telp 0811-2222', false)->assertSee('Salam Jadigrosir');
        $this->selesai();

        // Transaksi lain (jurnal): toko 1 teks lama, toko 2 Jadigrosir.
        $jurnal = fn (int $toko) => TokoAktif::pakai($toko, fn () => \App\Models\Journal::create([
            'type' => 'other_transaction', 'type_id' => 0, 'journal_date' => date('Y-m-d'), 'name' => 'Biaya listrik',
            'debit_account_id' => $this->acc['5220'], 'debit' => 5000, 'credit_account_id' => $this->acc['1111'], 'credit' => 5000,
        ])->id);
        $j1 = $jurnal(1);
        $j2 = $jurnal(2);
        TokoAktif::reset();

        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/admin/other-transaction/' . $j1 . '/print')->assertOk()
            ->assertSee('NTN Mart<br>', false)->assertSee('Getasan, Semarang<br>', false)->assertSee('wa/telp 0823-2292-2654', false);
        $this->selesai();

        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2])
            ->get('/admin/other-transaction/' . $j2 . '/print')->assertOk()
            ->assertSee('Jadigrosir<br>', false)->assertSee('Jl. Grosir 5<br>', false)
            ->assertDontSee('NTN Mart')->assertDontSee('Getasan');
        $this->selesai();

        // Label rak & daftar harga.
        foreach ([1 => 'ntnmart', 2 => 'jadigrosir'] as $toko => $merek) {
            $rak = $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => $toko])
                ->post('/admin/good/printDisplay', ['ids' => [$pcs], 'quantities' => [1], 'type' => 'rack'])->assertOk()->getContent();
            $this->assertStringContainsString('<span class="brand">' . $merek . '</span>', $rak);
            $this->selesai();

            $daftar = $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => $toko])
                ->post('/admin/good/printDisplay', ['ids' => [$pcs], 'quantities' => [1], 'type' => 'list'])->assertOk()->getContent();
            $this->assertStringContainsString('<span class="brand">' . $merek . '<span>', $daftar);
            $this->assertStringContainsString('<div class="foot">' . $merek . ' ', $daftar);
            $this->selesai();

            // Label obral (data langsung ke view, toko dipaksa seperti halaman admin).
            $obral = TokoAktif::pakai($toko, fn () => view('layout.good.print-display-obral', [
                'role' => 'admin', 'goods' => [['name' => 'Teh', 'price' => [['unit' => 'pcs', 'price' => 1000, 'normal' => 1500]]]],
            ])->render());
            $this->assertStringContainsString('<span class="brand">' . $merek . '</span>', $obral);
            TokoAktif::reset();

            if ($toko === 2) {
                $this->assertStringNotContainsString('ntnmart', $rak . $daftar . $obral);
            }
        }
    }

    public function test_jurnal_toko_lain_dibuka_lewat_tautan_lama(): void
    {
        // Jurnal milik Jadigrosir, dibuka saat header admin masih NTN (mis. tautan lama
        // atau toko diganti di tab lain). Dulu: Journal::find() = null -> error 500.
        $j2 = TokoAktif::pakai(2, fn () => \App\Models\Journal::create([
            'type' => 'other_transaction', 'type_id' => 0, 'journal_date' => date('Y-m-d'), 'name' => 'Biaya listrik JG',
            'debit_account_id' => $this->acc['5220'], 'debit' => 5000, 'credit_account_id' => $this->acc['1111'], 'credit' => 5000,
        ])->id);
        TokoAktif::reset();

        // Admin semua toko: dialihkan ke toko pemilik jurnal.
        $owner = $this->adminToko(null);
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/admin/other-transaction/' . $j2 . '/print')->assertOk()->assertSee('Jadigrosir<br>', false);
        $this->selesai();

        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/admin/journal/' . $j2 . '/edit')->assertOk()->assertSee('Biaya listrik JG');
        $this->selesai();

        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->put('/admin/journal/' . $j2 . '/edit', ['name' => 'Biaya listrik JG', 'debit' => '7,000', 'journal_date' => date('Y-m-d')])
            ->assertRedirect();
        $this->selesai();
        $row = DB::table('journals')->where('id', $j2)->first();
        $this->assertSame(2, (int) $row->store_id);
        $this->assertEquals(7000, (float) $row->debit);
        $this->assertEquals(7000, (float) $row->credit);

        // Admin terikat NTN dan kasir NTN: jurnal toko lain = 404, bukan error 500.
        $this->actingAs($this->adminToko(1), 'admin')->get('/admin/journal/' . $j2 . '/edit')->assertNotFound();
        $this->selesai();
        $this->actingAs($this->kasirToko(1), 'cashier')->get('/cashier/other-transaction/' . $j2 . '/print')->assertNotFound();
        $this->selesai();
    }
}
