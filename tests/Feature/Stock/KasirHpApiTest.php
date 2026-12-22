<?php

namespace Tests\Feature\Stock;

use App\Cashier;
use App\Models\PosDevice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * API Kasir HP (docs/rancangan-kasir-hp-tahap1.md). Memakai database test
 * MySQL seperti tes stok lain; setiap tes di-rollback.
 *
 * Tabel Kasir HP dibuat sekali dari docs/sql/2026-11-23-kasir-hp-tahap1.sql
 * lewat koneksi PDO terpisah (DDL di koneksi tes akan meng-commit transaksi tes).
 */
class KasirHpApiTest extends StockTestCase
{
    use TabelTutupKasir; // stock_minus_logs: akun yang membuat stok minus

    private static bool $posTablesReady = false;

    private string $token;
    private PosDevice $device;

    protected function setUp(): void
    {
        // Sebelum parent::setUp(): DDL harus jalan sebelum transaksi tes dibuka,
        // kalau tidak ALTER TABLE menunggu metadata lock selamanya.
        if (! self::$posTablesReady) {
            self::$posTablesReady = true;
            try {
                $this->createPosTables();
            } catch (\PDOException $e) {
                // Database tes tidak ada: parent::setUp() akan melewati tes.
            }
        }
        $this->siapkanTabelTutupKasir();

        parent::setUp();

        DB::table('members')->where('id', 1)->update(['name' => 'Non Member']);

        $this->device = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP Test', 'code' => 'HP1', 'is_active' => true]);
        $this->token  = $this->device->issueToken();
    }

    private function createPosTables(): void
    {
        $pdo = new \PDO(
            'mysql:host=' . (getenv('TEST_DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('TEST_DB_PORT') ?: '3306') . ';dbname=' . (getenv('TEST_DB_DATABASE') ?: 'kuncen_test'),
            getenv('TEST_DB_USERNAME') ?: 'root', getenv('TEST_DB_PASSWORD') ?: ''
        );
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        if (! in_array('transactions', $pdo->query('show tables')->fetchAll(\PDO::FETCH_COLUMN))) {
            $pdo->exec(file_get_contents(dirname(__DIR__, 3) . '/database/schema/kuncen-schema.sql'));
        }
        $hasColumn = $pdo->query("show columns from transactions like 'client_uuid'")->fetch() !== false;

        $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__, 3) . '/docs/sql/2026-11-23-kasir-hp-tahap1.sql'));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            if (str_contains($statement, '`migrations`')) {
                continue;
            }
            if ($hasColumn && str_starts_with($statement, 'ALTER TABLE `transactions`')) {
                continue;
            }
            $pdo->exec($statement);
        }

        // Pegawai (kasir / non-kasir) & menu per perangkat.
        if ($pdo->query("show columns from cashiers like 'jenis'")->fetch() === false) {
            $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__, 3) . '/docs/sql/2026-12-06-pegawai-dan-menu-perangkat.sql'));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                if (! str_contains($statement, '`migrations`')) {
                    $pdo->exec($statement);
                }
            }
        }
    }

    private function api(): self
    {
        return $this->withHeader('Authorization', 'Bearer ' . $this->token);
    }

    /** Satu transaksi HP. $items: [good_unit_id, qty, price, discount]. */
    private function sale(array $items, array $extra = []): array
    {
        $cashierId = $extra['cashier_id'] ?? ($this->cashierId ??= $this->cashier()->id);
        $total = 0;
        $rows  = [];
        foreach ($items as $it) {
            [$gu, $qty, $price] = $it;
            $disc   = $it[3] ?? 0;
            $rows[] = ['good_unit_id' => $gu, 'quantity' => $qty, 'price' => $price, 'discount' => $disc];
            $total += $qty * $price - $disc;
        }
        $total -= $extra['total_discount'] ?? 0;

        return array_merge([
            'client_uuid'    => (string) Str::uuid(),
            'receipt_no'     => 'HP1-' . date('Ymd') . '-0001',
            'sold_at'        => now()->subMinutes(5)->toIso8601String(),
            'cashier_id'     => $cashierId,
            'member_id'      => null,
            'payment'        => 'cash',
            'items'          => $rows,
            'total_discount' => 0,
            'total'          => $total,
            'money_paid'     => $total,
            'money_returned' => 0,
            'note'           => null,
        ], $extra);
    }

    private ?int $cashierId = null;

    private function send(array ...$sales)
    {
        return $this->api()->postJson('/api/pos/v1/transactions', ['transactions' => $sales]);
    }

    public function test_tanpa_token_atau_hp_nonaktif_ditolak(): void
    {
        $this->getJson('/api/pos/v1/ping')->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer salah')->getJson('/api/pos/v1/ping')->assertStatus(401);

        $this->api()->getJson('/api/pos/v1/ping')->assertOk()->assertJsonPath('device.code', 'HP1');

        $this->device->update(['is_active' => false]);
        $this->api()->getJson('/api/pos/v1/ping')->assertStatus(403);
    }

    public function test_pasang_hp_dengan_kode_sekali_pakai(): void
    {
        $device = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP Baru', 'code' => 'HP2', 'is_active' => true]);
        $code   = $device->newPairCode();

        $token = $this->postJson('/api/pos/v1/pair', ['pair_code' => $code])
                      ->assertOk()->assertJsonPath('device.code', 'HP2')->json('token');

        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/pos/v1/ping')->assertOk();
        $this->postJson('/api/pos/v1/pair', ['pair_code' => $code])->assertStatus(422);

        // Kode kedaluwarsa
        $code = $device->newPairCode();
        $device->forceFill(['pair_expires_at' => now()->subMinute()])->save();
        $this->postJson('/api/pos/v1/pair', ['pair_code' => $code])->assertStatus(422);
    }

    public function test_login_kasir(): void
    {
        // Disimpan persis seperti akun kasir asli (password + PASSWORD_SUFFIX), bukan Hash::make polos.
        $id = DB::table('cashiers')->insertGetId(['store_id' => 1, 
            'name' => 'Rina', 'email' => 'rina@test', 'password' => Hash::make('rahasia' . Cashier::PASSWORD_SUFFIX), 'is_active' => 1,
        ]);

        // Login web kasir dan login Kasir HP/PC menerima password yang sama.
        $this->post('/cashier/login', ['email' => 'rina@test', 'password' => 'rahasia'])->assertRedirect('/cashier');
        $this->assertAuthenticated('cashier');

        $this->api()->postJson('/api/pos/v1/login', ['email' => 'rina@test', 'password' => 'rahasia'])
             ->assertOk()->assertJsonPath('cashier.id', $id)->assertJsonPath('cashier.name', 'Rina');
        $this->api()->postJson('/api/pos/v1/login', ['email' => 'rina@test', 'password' => 'salah'])->assertStatus(422);
        $this->api()->postJson('/api/pos/v1/login', ['email' => 'rina@test', 'password' => 'rahasia' . Cashier::PASSWORD_SUFFIX])->assertStatus(422);

        DB::table('cashiers')->where('id', $id)->update(['is_active' => 0]);
        $this->api()->postJson('/api/pos/v1/login', ['email' => 'rina@test', 'password' => 'rahasia'])->assertStatus(403);
    }

    public function test_katalog_penuh_dan_perubahan_tanpa_harga_beli(): void
    {
        [$good, $pcs, $box] = $this->makeGood('Indomie', 3000, 3500, 40);
        [$old]              = $this->makeGood('Lama', 1000, 1500);
        DB::table('goods')->update(['updated_at' => now()->subHour()]);
        DB::table('good_units')->update(['updated_at' => now()->subHour()]);

        $res = $this->api()->getJson('/api/pos/v1/catalog')->assertOk()->assertJsonPath('full', true);
        $this->assertCount(2, $res->json('goods'));
        $indomie = collect($res->json('goods'))->firstWhere('id', $good);
        $this->assertSame([$pcs, $box], array_column($indomie['units'], 'good_unit_id'));
        $this->assertEquals(3500, $indomie['units'][0]['selling_price']);
        $this->assertStringNotContainsString('buy_price', $res->getContent());

        // Harga berubah & barang dihapus setelah tarikan pertama
        $since = now()->subMinutes(10)->toIso8601String();
        DB::table('good_units')->where('id', $pcs)->update(['selling_price' => 3700, 'updated_at' => now()]);
        DB::table('goods')->where('id', $old)->update(['deleted_at' => now()]);

        $delta = collect($this->api()->getJson('/api/pos/v1/catalog?since=' . urlencode($since))
                              ->assertOk()->assertJsonPath('full', false)->json('goods'))->keyBy('id');
        $this->assertCount(2, $delta);
        $this->assertEquals(3700, $delta[$good]['units'][0]['selling_price']);
        $this->assertFalse($delta[$old]['is_active']);
        $this->assertSame([], $delta[$old]['units']);
    }

    public function test_member_hanya_daftar_yang_ada(): void
    {
        DB::table('members')->insert(['id' => 57, 'name' => 'Bu Sri']);

        $names = array_column($this->api()->getJson('/api/pos/v1/members')->assertOk()->json('members'), 'name');
        $this->assertContains('Bu Sri', $names);
    }

    public function test_transaksi_tersimpan_seperti_kasir_desktop(): void
    {
        [$good, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $this->load($pcs, 10, 1000);

        $sale = $this->sale([[$pcs, 3, 1500, 500]], ['payment' => 'cash', 'money_paid' => 5000]);

        $res = $this->send($sale)->assertOk()->assertJsonPath('results.0.status', 'saved');
        $id  = $res->json('results.0.transaction_id');

        $t = DB::table('transactions')->find($id);
        $this->assertSame($sale['client_uuid'], $t->client_uuid);
        $this->assertSame($this->device->id, (int) $t->pos_device_id);
        $this->assertSame('HP1-' . date('Ymd') . '-0001', $t->receipt_no);
        $this->assertSame('cashier', $t->role);
        $this->assertEquals(1, $t->member_id); // tanpa member = Non Member, sama dengan desktop
        $this->assertEquals(4000, $t->total_sum_price);
        $this->assertEquals(1000, $t->money_returned);

        $this->assertEquals(7, $this->stock($good));
        $this->assertEquals(4000, $this->balance('4101') * -1);
        $this->assertEquals(3000, $this->balance('5101'));     // HPP harga beli server
        $this->assertEquals(0, DB::table('journals')->where('type', 'piutang')->count());
    }

    public function test_kirim_ulang_tidak_dobel(): void
    {
        [$good, $pcs] = $this->makeGood('Gula', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $sale = $this->sale([[$pcs, 2, 1500]]);

        $first = $this->send($sale)->assertJsonPath('results.0.status', 'saved')->json('results.0.transaction_id');
        $this->send($sale)->assertJsonPath('results.0.status', 'duplicate')->assertJsonPath('results.0.transaction_id', $first);

        $this->assertSame(1, DB::table('transactions')->where('client_uuid', $sale['client_uuid'])->count());
        $this->assertEquals(8, $this->stock($good));
        $this->assertEquals(3000, $this->balance('4101') * -1);
    }

    public function test_transaksi_offline_kemarin_masuk_tanggal_kemarin(): void
    {
        [, $pcs] = $this->makeGood('Kopi', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $yesterday = now()->subDay()->setTime(19, 30);

        $id = $this->send($this->sale([[$pcs, 1, 1500]], ['sold_at' => $yesterday->toIso8601String(), 'payment' => 'transfer']))
                   ->assertJsonPath('results.0.status', 'saved')->json('results.0.transaction_id');

        $t = DB::table('transactions')->find($id);
        $this->assertSame($yesterday->format('Y-m-d H:i:s'), $t->created_at);
        $this->assertSame($yesterday->format('Y-m-d H:i:s'), $t->sold_at);
        $this->assertSame($yesterday->format('Y-m-d'), substr(DB::table('transaction_details')->where('transaction_id', $id)->value('created_at'), 0, 10));

        $journalDates = DB::table('journals')->whereIn('type', ['transaction', 'hpp'])->pluck('journal_date')->unique()->values()->all();
        $this->assertSame([$yesterday->format('Y-m-d')], $journalDates);
        $this->assertEquals(1500, $this->balance('1112')); // transfer -> Kas di Bank
    }

    public function test_bayar_kurang_ditolak_dan_dicatat_sekali(): void
    {
        [$good, $pcs] = $this->makeGood('Beras', 10000, 12000);
        $this->load($pcs, 10, 10000);
        $sale = $this->sale([[$pcs, 1, 12000]], ['money_paid' => 10000]);

        $this->send($sale)->assertJsonPath('results.0.status', 'rejected');
        $this->send($sale)->assertJsonPath('results.0.status', 'rejected');

        $this->assertSame(0, DB::table('transactions')->count());
        $this->assertSame(1, DB::table('pos_sync_rejects')->where('client_uuid', $sale['client_uuid'])->count());
        $this->assertStringContainsString('piutang', DB::table('pos_sync_rejects')->value('reason'));
        $this->assertEquals(10, $this->stock($good));
    }

    public function test_data_salah_ditolak(): void
    {
        [, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->load($pcs, 10, 1000);

        $cases = [
            'total'      => $this->sale([[$pcs, 1, 1500]], ['total' => 1000, 'money_paid' => 1500]),
            'lama'       => $this->sale([[$pcs, 1, 1500]], ['sold_at' => now()->subDays(8)->toIso8601String()]),
            'masa depan' => $this->sale([[$pcs, 1, 1500]], ['sold_at' => now()->addHour()->toIso8601String()]),
            'member'     => $this->sale([[$pcs, 1, 1500]], ['member_id' => 99999]),
            'barang'     => $this->sale([[999999, 1, 1500]]),
            'bayar'      => $this->sale([[$pcs, 1, 1500]], ['payment' => 'qris']),
            'kasir'      => $this->sale([[$pcs, 1, 1500]], ['cashier_id' => 99999]),
            'uuid'       => $this->sale([[$pcs, 1, 1500]], ['client_uuid' => 'bukan-uuid']),
        ];

        $results = $this->send(...array_values($cases))->assertOk()->json('results');

        foreach (array_keys($cases) as $i => $name) {
            $this->assertSame('rejected', $results[$i]['status'], $name);
        }
        $this->assertSame(0, DB::table('transactions')->count());
        $this->assertSame(count($cases), DB::table('pos_sync_rejects')->count());
    }

    public function test_kiriman_campuran_urutan_jawaban_tetap(): void
    {
        [$good, $pcs] = $this->makeGood('Roti', 1000, 2000);
        $this->load($pcs, 10, 1000);

        $later  = $this->sale([[$pcs, 1, 2000]], ['sold_at' => now()->subMinutes(1)->toIso8601String()]);
        $bad    = $this->sale([[$pcs, 1, 2000]], ['money_paid' => 0]);
        $earlier = $this->sale([[$pcs, 2, 2000]], ['sold_at' => now()->subMinutes(30)->toIso8601String()]);

        $results = $this->send($later, $bad, $earlier)->json('results');

        $this->assertSame([$later['client_uuid'], $bad['client_uuid'], $earlier['client_uuid']], array_column($results, 'client_uuid'));
        $this->assertSame(['saved', 'rejected', 'saved'], array_column($results, 'status'));
        // Yang lebih dulu dijual tersimpan lebih dulu
        $this->assertLessThan($results[0]['transaction_id'], $results[2]['transaction_id']);
        $this->assertEquals(7, $this->stock($good));
    }

    public function test_transaksi_dihapus_atau_dibatalkan_di_web_dilaporkan_ke_hp(): void
    {
        [$good, $pcs] = $this->makeGood('Mie', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $hapus = $this->sale([[$pcs, 1, 1500]]);
        $batal = $this->sale([[$pcs, 2, 1500]], ['receipt_no' => 'HP1-' . date('Ymd') . '-0002']);
        $tetap = $this->sale([[$pcs, 3, 1500]], ['receipt_no' => 'HP1-' . date('Ymd') . '-0003']);
        [$idHapus, $idBatal] = array_column($this->send($hapus, $batal, $tetap)->json('results'), 'transaction_id');

        $before = $this->api()->getJson('/api/pos/v1/transactions/cancelled')->assertOk()
                       ->assertJsonPath('full', true)->assertJsonCount(0, 'cancelled');
        $since = $before->json('server_time');

        $super = $this->admin('superadmin');
        $this->actingAs($super, 'admin')->delete('/admin/transaction/' . $idHapus . '/delete')->assertRedirect();
        $this->actingAs($super, 'admin')->put('/admin/transaction/' . $idBatal . '/reverse')->assertRedirect();
        $this->assertEquals(7, $this->stock($good)); // stok dua transaksi itu kembali

        // Tarikan penuh (HP baru diperbarui) dan tarikan perubahan sejak cek terakhir.
        foreach ([null, $since] as $s) {
            $list = $this->api()->getJson('/api/pos/v1/transactions/cancelled' . ($s ? '?since=' . urlencode($s) : ''))
                         ->assertOk()->json('cancelled');
            $this->assertEqualsCanonicalizing([
                ['client_uuid' => $hapus['client_uuid'], 'transaction_id' => $idHapus, 'receipt_no' => $hapus['receipt_no'], 'status' => 'deleted'],
                ['client_uuid' => $batal['client_uuid'], 'transaction_id' => $idBatal, 'receipt_no' => $batal['receipt_no'], 'status' => 'not valid'],
            ], $list);
        }

        // Tidak ada perubahan setelah itu: daftar kosong.
        $this->api()->getJson('/api/pos/v1/transactions/cancelled?since=' . urlencode(now()->addMinute()->toIso8601String()))
             ->assertOk()->assertJsonPath('full', false)->assertJsonCount(0, 'cancelled');

        // HP yang belum menerima jawaban lalu mengirim ulang: tetap tidak dobel, dan diberi tahu sudah dihapus.
        $results = $this->send($hapus, $tetap)->json('results');
        $this->assertSame(['duplicate', 'duplicate'], array_column($results, 'status'));
        $this->assertSame([true, false], array_column($results, 'cancelled'));
        $this->assertEquals(7, $this->stock($good));

        $this->withHeader('Authorization', 'Bearer salah')->getJson('/api/pos/v1/transactions/cancelled')->assertUnauthorized();
    }

    public function test_transaksi_diubah_di_web_dikirim_ke_hp_dengan_isi_terbaru(): void
    {
        [$good, $pcs] = $this->makeGood('Mie', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $ubah  = $this->sale([[$pcs, 2, 1500]]);
        $tetap = $this->sale([[$pcs, 3, 1500]], ['receipt_no' => 'HP1-' . date('Ymd') . '-0002']);
        $hapus = $this->sale([[$pcs, 1, 1500]], ['receipt_no' => 'HP1-' . date('Ymd') . '-0003']);
        $lama  = $this->sale([[$pcs, 1, 1500]], ['receipt_no' => 'HP1-' . date('Ymd', strtotime('-3 days')) . '-0001', 'sold_at' => now()->subDays(3)->toIso8601String()]);
        [$idUbah, , $idHapus] = array_column($this->send($ubah, $tetap, $hapus, $lama)->json('results'), 'transaction_id');

        $super = $this->admin('superadmin');
        $this->actingAs($super, 'admin')->delete('/admin/transaction/' . $idHapus . '/delete')->assertRedirect();

        // Tarikan penuh: transaksi HP hari ini & kemarin dengan isinya; yang dihapus dan yang lama tidak.
        $this->travel(1)->minutes();
        $full = $this->api()->getJson('/api/pos/v1/transactions/changed')->assertOk()->assertJsonPath('full', true);
        $this->assertEqualsCanonicalizing([$ubah['client_uuid'], $tetap['client_uuid']], array_column($full->json('changed'), 'client_uuid'));
        $awal = collect($full->json('changed'))->firstWhere('client_uuid', $ubah['client_uuid']);
        $this->assertSame(null, $awal['member_id']); // "Non Member" = tanpa member
        $this->assertEquals(3000, $awal['total']);
        $this->assertCount(1, $awal['items']);
        $this->assertSame(['good_id' => $good, 'good_unit_id' => $pcs, 'code' => 'T-Mie', 'name' => 'Mie', 'unit' => 'PCS'],
            array_intersect_key($awal['items'][0], array_flip(['good_id', 'good_unit_id', 'code', 'name', 'unit'])));
        $this->assertEquals([2, 1500, 0, 3000], [$awal['items'][0]['quantity'], $awal['items'][0]['price'], $awal['items'][0]['discount'], $awal['items'][0]['sum']]);
        $since = $full->json('server_time');

        // Admin mengubah jumlah, member, catatan, dan uang bayar di web.
        $this->travel(1)->minutes();
        $member   = \App\Models\Member::create(['name' => 'Budi']);
        $detailId = DB::table('transaction_details')->where('transaction_id', $idUbah)->value('id');
        $this->actingAs($super, 'admin')->put('/admin/transaction/' . $idUbah . '/edit', [
            'member_id' => $member->id, 'note' => 'dikoreksi admin',
            'total_item_price' => '6000', 'total_discount_price' => '0', 'total_sum_price' => '6000',
            'money_paid' => '10000', 'money_returned' => '4000',
            'ids' => [$detailId], 'quantities' => ['4'], 'sum_prices' => ['6000'],
        ])->assertRedirect();

        $list = $this->api()->getJson('/api/pos/v1/transactions/changed?since=' . urlencode($since))
                     ->assertOk()->assertJsonPath('full', false)->json('changed');
        $this->assertCount(1, $list);
        $baru = $list[0];
        $this->assertSame([$ubah['client_uuid'], $idUbah, $ubah['receipt_no'], $member->id, 'Budi', 'dikoreksi admin'],
            [$baru['client_uuid'], $baru['transaction_id'], $baru['receipt_no'], $baru['member_id'], $baru['member_name'], $baru['note']]);
        $this->assertEquals([6000, 6000, 10000, 4000], [$baru['total_item'], $baru['total'], $baru['money_paid'], $baru['money_returned']]);
        $this->assertEquals([4, 1500, 6000], [$baru['items'][0]['quantity'], $baru['items'][0]['price'], $baru['items'][0]['sum']]);
        $this->assertEquals(10 - 4 - 3 - 1, $this->stock($good));

        // Hanya baris barangnya yang berubah (angka transaksi sama): tetap terkirim.
        $since2 = $this->api()->getJson('/api/pos/v1/transactions/changed?since=' . urlencode($since))->json('server_time');
        $this->travel(1)->minutes();
        DB::table('transaction_details')->where('id', DB::table('transaction_details')->where('transaction_id', $idUbah)->value('id'))
            ->update(['quantity' => 4, 'updated_at' => now()]);
        $this->assertSame([$ubah['client_uuid']], array_column(
            $this->api()->getJson('/api/pos/v1/transactions/changed?since=' . urlencode($since2))->json('changed'), 'client_uuid'));

        // Tidak ada perubahan setelah itu: daftar kosong.
        $this->api()->getJson('/api/pos/v1/transactions/changed?since=' . urlencode(now()->addMinute()->toIso8601String()))
             ->assertOk()->assertJsonCount(0, 'changed');

        $this->withHeader('Authorization', 'Bearer salah')->getJson('/api/pos/v1/transactions/changed')->assertUnauthorized();
    }

    /** Transaksi HP dengan biaya tambahan nota: total = barang - potongan + biaya. */
    private function saleWithExtra(int $pcs, array $extras, array $extra = []): array
    {
        $sale  = $this->sale([[$pcs, 2, 1500]], $extra);
        $biaya = array_sum(array_map('floatval', array_column($extras, 'nominal')));
        $sale['extra_charges'] = $extras;
        $sale['total'] += $biaya;
        $sale['money_paid'] = $extra['money_paid'] ?? $sale['total'];

        return $sale;
    }

    public function test_katalog_mengirim_pilihan_biaya_tambahan_toko_perangkat(): void
    {
        DB::table('extra_charge_options')->insert([
            ['store_id' => 1, 'name' => 'Kantong plastik', 'nominal' => 500, 'sort' => 0],
            ['store_id' => 1, 'name' => 'Jasa kado', 'nominal' => 0, 'sort' => 1],
            ['store_id' => 2, 'name' => 'Toko lain', 'nominal' => 1000, 'sort' => 0],
        ]);

        $this->api()->getJson('/api/pos/v1/catalog')->assertOk()->assertJsonPath('extra_charge_options', [
            ['name' => 'Kantong plastik', 'nominal' => 500], ['name' => 'Jasa kado', 'nominal' => 0],
        ]);
    }

    public function test_biaya_tambahan_dari_hp_tersimpan_dan_dijurnal_seperti_kasir_web(): void
    {
        [$good, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $this->load($pcs, 10, 1000);

        $tunai = $this->saleWithExtra($pcs, [['name' => 'Kantong plastik x2', 'nominal' => 1000], ['name' => 'Jasa kado', 'nominal' => 5000]],
            ['total_discount' => 500, 'money_paid' => 10000]);
        $transfer = $this->saleWithExtra($pcs, [['name' => 'Kantong plastik', 'nominal' => 500]],
            ['payment' => 'transfer', 'receipt_no' => 'HP1-' . date('Ymd') . '-0002']);
        [$id] = array_column($this->send($tunai, $transfer)->assertOk()->assertJsonPath('results.0.status', 'saved')
            ->assertJsonPath('results.1.status', 'saved')->json('results'), 'transaction_id');

        $t = \App\Models\Transaction::findOrFail($id);
        $this->assertEquals(8500, $t->total_sum_price);    // 3.000 - 500 + 6.000
        $this->assertEquals(1500, $t->money_returned);
        $this->assertEquals(6000, $t->extra_charge);
        $this->assertSame([['name' => 'Kantong plastik x2', 'nominal' => 1000], ['name' => 'Jasa kado', 'nominal' => 5000]], $t->extra_charges);

        // Penjualan (4101) hanya barang; biaya tambahan ke 6101 lewat jurnal harian kas/bank.
        $this->assertEquals(-(2500 + 3000), $this->balance('4101'));
        $this->assertEquals(-6500, $this->balance('6101'));
        $this->assertEquals(8500, $this->balance('1111'));
        $this->assertEquals(3500, $this->balance('1112'));
        $jurnal = fn ($kas) => (float) DB::table('journals')->where('type', \App\Services\BiayaTambahan::JURNAL)
            ->where('debit_account_id', $this->acc[$kas])->where('credit_account_id', $this->acc['6101'])->sum('debit');
        $this->assertSame([6000.0, 500.0], [$jurnal('1111'), $jurnal('1112')]);
        $this->assertEquals(6, $this->stock($good));

        // Riwayat HP ikut menerima rinciannya.
        $changed = collect($this->api()->getJson('/api/pos/v1/transactions/changed')->json('changed'))->firstWhere('transaction_id', $id);
        $this->assertEquals([['name' => 'Kantong plastik x2', 'nominal' => 1000], ['name' => 'Jasa kado', 'nominal' => 5000]], $changed['extra_charges']);
        $this->assertEquals(8500, $changed['total']);
    }

    public function test_biaya_tambahan_tidak_valid_ditolak(): void
    {
        [, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->load($pcs, 10, 1000);

        $cases = [
            'tanpa nama'   => $this->saleWithExtra($pcs, [['name' => ' ', 'nominal' => 500]]),
            'nol'          => $this->saleWithExtra($pcs, [['name' => 'Kantong', 'nominal' => 0]]),
            'minus'        => $this->saleWithExtra($pcs, [['name' => 'Kantong', 'nominal' => -500]]),
            'bukan angka'  => $this->saleWithExtra($pcs, [['name' => 'Kantong', 'nominal' => 'abc']]),
            'bentuk salah' => array_merge($this->sale([[$pcs, 1, 1500]]), ['extra_charges' => 'kantong']),
            'kebanyakan'   => $this->saleWithExtra($pcs, array_fill(0, 11, ['name' => 'Kantong', 'nominal' => 100])),
            // total HP tidak memasukkan biaya tambahan
            'total'        => array_merge($this->sale([[$pcs, 1, 1500]], ['money_paid' => 5000]), ['extra_charges' => [['name' => 'Kado', 'nominal' => 2000]]]),
        ];

        $results = $this->send(...array_values($cases))->assertOk()->json('results');
        foreach (array_keys($cases) as $i => $name) {
            $this->assertSame('rejected', $results[$i]['status'], $name);
        }
        $this->assertStringContainsString('tanpa nama', $results[0]['message']);
        $this->assertStringNotContainsString('belum disimpan', $results[0]['message']);
        $this->assertSame(0, DB::table('transactions')->count());
        $this->assertSame(0, DB::table('journals')->where('type', \App\Services\BiayaTambahan::JURNAL)->count());
    }

    public function test_hp_lama_tanpa_biaya_tambahan_tetap_tersimpan(): void
    {
        [, $pcs] = $this->makeGood('Kopi', 1000, 1500);
        $this->load($pcs, 10, 1000);

        $id = $this->send($this->sale([[$pcs, 2, 1500]]), $this->sale([[$pcs, 1, 1500]], ['receipt_no' => 'X-2', 'extra_charges' => []]))
            ->assertJsonPath('results.0.status', 'saved')->assertJsonPath('results.1.status', 'saved')->json('results.0.transaction_id');

        $t = \App\Models\Transaction::findOrFail($id);
        $this->assertEquals(3000, $t->total_sum_price);
        $this->assertEquals(0, (float) $t->extra_charge);
        $this->assertSame(0, DB::table('journals')->where('type', \App\Services\BiayaTambahan::JURNAL)->count());
    }

    public function test_transaksi_hp_yang_membuat_stok_minus_dicatat_atas_nama_kasirnya(): void
    {
        [$good, $pcs] = $this->makeGood('Roti', 1000, 1500);
        $this->load($pcs, 1, 1000);
        $sari = $this->cashier();
        DB::table('cashiers')->where('id', $sari->id)->update(['name' => 'Sari']);

        $id = $this->send($this->sale([[$pcs, 3, 1500]], ['cashier_id' => $sari->id]))->assertOk()
                   ->assertJsonPath('results.0.status', 'saved')->json('results.0.transaction_id');

        $this->assertEquals(-2, $this->stock($good));
        $log = \App\Models\StockMinusLog::where('good_id', $good)->whereNull('ended_at')->sole();
        $this->assertSame(['kasir_hp', $id, 'cashier', $sari->id, 'Sari'],
            [$log->action, $log->transaction_id, $log->role, $log->role_id, $log->actor_name]);
        $this->assertStringStartsWith('Transaksi Kasir HP/PC oleh Sari (nota #' . $id . ')', $log->teks());
    }

    public function test_halaman_admin_kasir_hp_superadmin(): void
    {
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/kasir-hp')->assertForbidden();

        $super = $this->admin('superadmin');
        $this->actingAs($super, 'admin')->get('/admin/kasir-hp')->assertOk()->assertSee('HP Test');

        // HP baru bawaannya menu Absen saja, jadi wajib ada pegawai pemiliknya.
        $this->actingAs($super, 'admin')->post('/admin/kasir-hp', ['store_id' => 1, 'name' => 'HP Kasir 2'])->assertSessionHasErrors('cashier_id');
        $pemilik = $this->pegawaiNonKasir('Budi');
        $this->actingAs($super, 'admin')->post('/admin/kasir-hp', ['store_id' => 1, 'name' => 'HP Kasir 2', 'cashier_id' => $pemilik])->assertRedirect('/admin/kasir-hp');
        $device = PosDevice::where('name', 'HP Kasir 2')->first();
        $this->assertSame('HP2', $device->code);
        $this->assertNotNull($device->pair_code);
        $this->assertSame(['absen'], $device->daftarMenu());
        $this->assertSame($pemilik, (int) $device->cashier_id);

        $this->actingAs($super, 'admin')->get('/admin/kasir-hp')->assertOk()->assertSee($device->pair_code);

        // Kasir PC (aplikasi Windows) mendapat kode sendiri: PC1, PC2, ...
        $this->actingAs($super, 'admin')->post('/admin/kasir-hp', ['store_id' => 1, 'name' => 'PC Kasir Depan', 'jenis' => 'pc'])->assertRedirect('/admin/kasir-hp');
        $this->assertSame('PC1', PosDevice::where('name', 'PC Kasir Depan')->value('code'));
        $this->assertSame(['kasir'], PosDevice::where('name', 'PC Kasir Depan')->first()->daftarMenu());
        $this->actingAs($super, 'admin')->post('/admin/kasir-hp', ['store_id' => 1, 'name' => 'HP Kasir 3', 'jenis' => 'hp', 'cashier_id' => $pemilik])->assertRedirect('/admin/kasir-hp');
        $this->assertSame('HP3', PosDevice::where('name', 'HP Kasir 3')->value('code'));

        $this->actingAs($super, 'admin')->post('/admin/kasir-hp/' . $this->device->id . '/aktif')->assertRedirect();
        $this->assertFalse($this->device->fresh()->is_active);
    }

    private function pegawaiNonKasir(string $name): int
    {
        return DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => $name, 'jenis' => 'non_kasir', 'is_active' => 1]);
    }

    public function test_perangkat_lama_tetap_kasir_dan_ping_mengirim_menu(): void
    {
        // HP yang sudah ada sebelum kolom menus dibuat tetap bermenu Kasir.
        $this->assertSame('kasir', DB::table('pos_devices')->where('id', $this->device->id)->value('menus'));

        $this->api()->getJson('/api/pos/v1/ping')->assertOk()
             ->assertJsonPath('device.menus', ['kasir'])
             ->assertJsonPath('device.owner', null);
    }

    public function test_hp_tanpa_menu_kasir_tidak_bisa_login_atau_unduh_katalog(): void
    {
        $budi = $this->pegawaiNonKasir('Budi');
        DB::table('pos_devices')->where('id', $this->device->id)->update(['menus' => 'absen', 'cashier_id' => $budi]);

        $this->api()->getJson('/api/pos/v1/ping')->assertOk()
             ->assertJsonPath('device.menus', ['absen'])
             ->assertJsonPath('device.owner.name', 'Budi');

        $this->api()->getJson('/api/pos/v1/catalog')->assertStatus(403)->assertJsonPath('code', 'menu_off');
        $this->api()->getJson('/api/pos/v1/members')->assertStatus(403)->assertJsonPath('code', 'menu_off');
        $this->api()->postJson('/api/pos/v1/login', ['email' => 'x@test', 'password' => 'x'])->assertStatus(403)->assertJsonPath('code', 'menu_off');

        // Penjualan yang belum terkirim tetap diterima walaupun menu Kasir sudah dimatikan.
        [$good, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $this->send($this->sale([[$pcs, 1, 1500]]))->assertOk()->assertJsonPath('results.0.status', 'saved');

        DB::table('pos_devices')->where('id', $this->device->id)->update(['menus' => 'kasir,absen']);
        $this->api()->getJson('/api/pos/v1/catalog')->assertOk();
    }

    public function test_pegawai_non_kasir_tidak_bisa_login_kasir(): void
    {
        $id = DB::table('cashiers')->insertGetId(['store_id' => 1, 
            'name' => 'Rina', 'jenis' => 'non_kasir', 'email' => 'rina@test',
            'password' => Hash::make('rahasia' . Cashier::PASSWORD_SUFFIX), 'is_active' => 1,
        ]);

        $this->post('/cashier/login', ['email' => 'rina@test', 'password' => 'rahasia'])
             ->assertRedirect(route('cashier.login'))->assertSessionHasErrors('email');
        $this->assertGuest('cashier');

        $this->api()->postJson('/api/pos/v1/login', ['email' => 'rina@test', 'password' => 'rahasia'])->assertStatus(403);

        // Transaksi offline atas nama akun yang sudah dijadikan non-kasir ditolak (masuk daftar ditolak).
        [$good, $pcs] = $this->makeGood('Kopi', 1000, 1500);
        $this->send($this->sale([[$pcs, 1, 1500]], ['cashier_id' => $id]))->assertOk()->assertJsonPath('results.0.status', 'rejected');

        // Non-kasir tidak muncul di pilihan laci & filter user.
        $this->assertArrayNotHasKey('cashier:' . $id, \App\Services\TutupKasir::pilihanLaci());
        $this->assertArrayNotHasKey('cashier/' . $id, getUsers());
    }

    public function test_halaman_pegawai(): void
    {
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/pegawai')->assertForbidden();

        $super = $this->admin('superadmin');
        $this->actingAs($super, 'admin')->get('/admin/pegawai')->assertOk();

        // Non-kasir cukup nama.
        $this->actingAs($super, 'admin')->post('/admin/pegawai', ['store_id' => 1, 'name' => 'Budi Gudang', 'jenis' => 'non_kasir'])->assertRedirect('/admin/pegawai');
        $budi = Cashier::where('name', 'Budi Gudang')->first();
        $this->assertSame('non_kasir', $budi->jenis);
        $this->assertNull($budi->email);
        $this->assertTrue((bool) $budi->is_active);

        // Kasir wajib email & password; password disimpan dengan PASSWORD_SUFFIX supaya bisa login.
        $this->actingAs($super, 'admin')->post('/admin/pegawai', ['store_id' => 1, 'name' => 'Sari', 'jenis' => 'kasir'])->assertSessionHasErrors(['email', 'password']);
        $this->actingAs($super, 'admin')->post('/admin/pegawai', ['store_id' => 1, 'name' => 'Sari', 'jenis' => 'kasir', 'email' => 'sari@test.com', 'password' => 'rahasia'])->assertRedirect('/admin/pegawai');
        $sari = Cashier::where('email', 'sari@test.com')->first();
        $this->assertTrue(Hash::check('rahasia' . Cashier::PASSWORD_SUFFIX, $sari->password));

        // Non-kasir dijadikan kasir: butuh email & password.
        $this->actingAs($super, 'admin')->post('/admin/pegawai/' . $budi->id . '/ubah', ['store_id' => 1, 'name' => 'Budi', 'jenis' => 'kasir'])->assertSessionHasErrors(['email', 'password']);
        // Kasir dijadikan non-kasir: password lama tetap, tidak wajib diisi ulang.
        $this->actingAs($super, 'admin')->post('/admin/pegawai/' . $sari->id . '/ubah', ['store_id' => 1, 'name' => 'Sari', 'jenis' => 'non_kasir', 'email' => 'sari@test.com'])->assertRedirect('/admin/pegawai');
        $this->assertSame('non_kasir', $sari->fresh()->jenis);
        $this->actingAs($super, 'admin')->post('/admin/pegawai/' . $sari->id . '/ubah', ['store_id' => 1, 'name' => 'Sari', 'jenis' => 'kasir', 'email' => 'sari@test.com'])->assertRedirect('/admin/pegawai');
        $this->assertSame('kasir', $sari->fresh()->jenis);

        $this->actingAs($super, 'admin')->post('/admin/pegawai/' . $budi->id . '/aktif')->assertRedirect();
        $this->assertFalse((bool) $budi->fresh()->is_active);

        $this->actingAs($super, 'admin')->get('/admin/pegawai')->assertOk()->assertSee('Budi Gudang')->assertSee('Sari');
    }

    public function test_ubah_nama_menu_dan_pemilik_hp(): void
    {
        $super = $this->admin('superadmin');
        $budi  = $this->pegawaiNonKasir('Budi');
        $url   = '/admin/kasir-hp/' . $this->device->id . '/ubah';

        $this->actingAs($super, 'admin')->post($url, ['store_id' => 1, 'name' => 'HP Budi', 'menus' => []])->assertSessionHasErrors('menus');
        $this->actingAs($super, 'admin')->post($url, ['store_id' => 1, 'name' => 'HP Budi', 'menus' => ['absen']])->assertSessionHasErrors('cashier_id');
        $this->actingAs($super, 'admin')->post($url, ['store_id' => 1, 'name' => 'HP Budi', 'menus' => ['kasir', 'lain']])->assertSessionHasErrors('menus.1');

        $this->actingAs($super, 'admin')->post($url, ['store_id' => 1, 'name' => 'HP Budi', 'menus' => ['absen', 'kasir'], 'cashier_id' => $budi])->assertRedirect('/admin/kasir-hp');
        $device = $this->device->fresh();
        $this->assertSame('HP Budi', $device->name);
        $this->assertSame('kasir,absen', $device->menus);
        $this->assertSame($budi, (int) $device->cashier_id);

        $this->actingAs($super, 'admin')->get('/admin/kasir-hp')->assertOk()->assertSee('HP Budi')->assertSee('milik Budi');
        $this->api()->getJson('/api/pos/v1/ping')->assertJsonPath('device.name', 'HP Budi')->assertJsonPath('device.menus', ['kasir', 'absen']);

        // Kasir saja: pemilik boleh dikosongkan (HP toko).
        $this->actingAs($super, 'admin')->post($url, ['store_id' => 1, 'name' => 'HP Toko', 'menus' => ['kasir']])->assertRedirect('/admin/kasir-hp');
        $this->assertNull($this->device->fresh()->cashier_id);
    }
}
