<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\Good;
use App\Models\GoodUnit;
use App\Services\BiayaTambahan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API Kasir HP: data yang disimpan di HP (barang + satuan + harga jual, member).
 *
 * Tanpa ?since= : semua data aktif (full).
 * Dengan ?since=<server_time sebelumnya> : hanya yang berubah sejak itu,
 * termasuk yang dihapus (is_active = false) supaya HP bisa menyembunyikannya.
 * Harga beli tidak pernah dikirim.
 *
 * Multi-toko: harga jual dan stok milik toko perangkat (pos_devices.store_id, lewat
 * TokoAktif). Daftar barang dan member sama untuk semua toko.
 */
class CatalogController extends Controller
{
    use ReadsSince;

    public function catalog(Request $request)
    {
        [$since, $serverTime] = $this->since($request);

        // Toko perangkat diganti sesudah tarikan terakhir: harga dan stok di perangkat masih
        // milik toko lama, jadi kirim penuh. Jawaban full = true mengganti seluruh data barang di HP/PC.
        if ($request->attributes->get('pos_device')?->tokoDigantiSejak($since)) {
            $since = null;
        }

        // Nama dikirim lengkap dengan jenisnya ("Buku tulis sidu 58"), sama
        // seperti di aplikasi web; lihat Good::formatName.
        // Stok = good_stocks toko perangkat (TokoAktif membaca pos_devices.store_id).
        $goods = DB::table('goods')
            ->leftJoin('types', 'types.id', '=', 'goods.type_id')
            ->tap(fn ($q) => Good::joinStokToko($q))
            ->select('goods.id', 'goods.code', 'goods.name', 'types.name as type_name', DB::raw(Good::sqlStok() . ' AS last_stock'), 'goods.is_discontinued', 'goods.deleted_at');

        if ($since) {
            $changedUnits = DB::table('good_units')
                ->where(fn ($q) => $q->where('updated_at', '>', $since)->orWhere('deleted_at', '>', $since))
                ->pluck('good_id')->unique()->values()->all();

            // Harga toko perangkat yang diubah (good_unit_prices) juga mengubah barangnya.
            if (tokoAktif() !== \App\Services\TokoAktif::BAWAAN) {
                $changedUnits = array_values(array_unique(array_merge($changedUnits, DB::table('good_unit_prices')
                    ->join('good_units', 'good_units.id', '=', 'good_unit_prices.good_unit_id')
                    ->where('good_unit_prices.store_id', tokoAktif())
                    ->where('good_unit_prices.updated_at', '>', $since)
                    ->pluck('good_units.good_id')->all())));
            }

            // Jenis yang diganti namanya ikut mengubah nama tampilan barangnya.
            $changedTypes = DB::table('types')->where('updated_at', '>', $since)->pluck('id')->all();

            // *IntegerInRaw: MariaDB 10.4 mengembalikan 0 baris untuk IN (?, ?, ...) berisi >= 1000
            // parameter (in_predicate_conversion_threshold). ID ditulis langsung sebagai angka.
            // Stok toko perangkat yang berubah (good_stocks.updated_at) ikut terkirim: sejak 3f
            // loading/transaksi tidak lagi menyentuh goods.updated_at (kolom stok goods dihapus).
            $goods->where(fn ($q) => $q->where('goods.updated_at', '>', $since)
                                       ->orWhere('gs.updated_at', '>', $since)
                                       ->orWhere('goods.deleted_at', '>', $since)
                                       ->orWhereIntegerInRaw('goods.id', $changedUnits)
                                       ->orWhereIntegerInRaw('goods.type_id', $changedTypes));
        } else {
            $goods->whereNull('goods.deleted_at');
        }

        $goods = $goods->orderBy('goods.id')->get();

        $units = DB::table('good_units')
            ->join('units', 'units.id', '=', 'good_units.unit_id')
            ->whereIntegerInRaw('good_units.good_id', $goods->pluck('id')->all())
            ->whereNull('good_units.deleted_at')
            ->orderBy('units.quantity')
            // Harga jual toko perangkat (multi-toko 3c).
            ->get(['good_units.id', 'good_units.good_id', DB::raw(GoodUnit::sqlHarga('selling_price') . ' AS selling_price'), 'units.code as unit_code', 'units.name as unit_name', 'units.quantity'])
            ->groupBy('good_id');

        return response()->json([
            'server_time' => $serverTime,
            'full'        => $since === null,
            'goods'       => $goods->map(fn ($g) => [
                'id'              => (int) $g->id,
                'code'            => $g->code,
                'name'            => Good::formatName($g->type_name, $g->name),
                'is_active'       => $g->deleted_at === null,
                'is_discontinued' => (bool) $g->is_discontinued,
                'stock_estimate'  => (float) $g->last_stock,
                'units'           => $g->deleted_at !== null ? [] : ($units[$g->id] ?? collect())->map(fn ($u) => [
                    'good_unit_id'  => (int) $u->id,
                    'unit'          => $u->unit_code ?: $u->unit_name,
                    'unit_name'     => $u->unit_name,
                    'quantity'      => (float) $u->quantity,
                    'selling_price' => (float) $u->selling_price,
                ])->values(),
            ])->values(),
            // Pilihan cepat biaya tambahan nota (kantong plastik, jasa kado) toko perangkat, selalu
            // lengkap (daftarnya pendek): perangkat mengganti seluruh daftarnya. Dipakai saat offline.
            'extra_charge_options' => BiayaTambahan::siapkan() ? array_map(
                fn ($p) => ['name' => $p['name'], 'nominal' => $p['nominal']], BiayaTambahan::pilihan()
            ) : [],
        ]);
    }

    public function members(Request $request)
    {
        [$since, $serverTime] = $this->since($request);

        $members = DB::table('members')->select('id', 'name', 'address', 'phone_number', 'store_name', 'deleted_at');

        if ($since) {
            $members->where(fn ($q) => $q->where('updated_at', '>', $since)->orWhere('deleted_at', '>', $since));
        } else {
            $members->whereNull('deleted_at');
        }

        return response()->json([
            'server_time' => $serverTime,
            'full'        => $since === null,
            'members'     => $members->orderBy('name')->get()->map(fn ($m) => [
                'id'           => (int) $m->id,
                'name'         => $m->name,
                'address'      => $m->address,
                'phone_number' => $m->phone_number,
                'store_name'   => $m->store_name,
                'is_active'    => $m->deleted_at === null,
            ])->values(),
        ]);
    }
}
