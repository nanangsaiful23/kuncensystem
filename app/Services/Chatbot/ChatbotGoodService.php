<?php

namespace App\Services\Chatbot;

use App\Models\Good;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Type;
use App\Models\GoodUnit;
use App\Models\Unit;
use App\Services\PencarianBarang;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ChatbotGoodService
 *
 * Kumpulan query Eloquent yang menjawab pertanyaan
 * umum pembeli melalui chatbot pelayanan toko.
 *
 * Pencarian barang memakai PencarianBarang: kata kunci tidak harus sama
 * persis dengan nama di database (urutan kata bebas, jenis/merek ikut
 * dicari, salah ketik kecil masih ketemu). Tiap barang hasil cari diberi
 * "cocok": tepat / mirip / sebagian. Barang stok 0 tetap ikut (status
 * "habis"); barang discontinue tidak pernah ikut.
 *
 * Cara pakai (dari ChatbotController):
 *   app(ChatbotGoodService::class)->searchByName('susu');
 */
class ChatbotGoodService
{
    protected $pencarian;

    public function __construct(PencarianBarang $pencarian)
    {
        $this->pencarian = $pencarian;
    }

    // ══════════════════════════════════════════════════════════
    //  BASE QUERY — fondasi semua query barang
    // ══════════════════════════════════════════════════════════

    private function baseQuery()
    {
        // Stok toko aktif (good_stocks) lewat kolom last_stock dkk.
        return Good::denganStokToko()
            ->whereNull('goods.deleted_at')
            ->where('goods.is_discontinued', 0)
            ->with([
                'category'     => function ($q) { $q->select('id', 'name', 'code', 'color'); },
                'brand'        => function ($q) { $q->select('id', 'name'); },
                'type'         => function ($q) { $q->select('id', 'name'); },
                'good_units'   => function ($q) {
                    $q->with(['unit' => function ($q2) {
                        $q2->select('id', 'name', 'code', 'quantity');
                    }]);
                },
                
            ]);
    }

    // ══════════════════════════════════════════════════════════
    //  PENCARIAN — dipakai cari barang, cek stok, tanya harga
    // ══════════════════════════════════════════════════════════

    /**
     * Cari barang dengan PencarianBarang lalu muat datanya.
     * Hasil: [daftar Good urut dari yang paling cocok, [id => cocok], kata kunci yang diabaikan].
     */
    private function cari($keyword, $limit)
    {
        $hasil = $this->pencarian->cari((string) $keyword, (int) $limit);
        $cocok = array_column($hasil['barang'], 'cocok', 'id');

        if (! $cocok) {
            return [collect(), [], $hasil['kata_diabaikan']];
        }

        $urutan = array_flip(array_keys($cocok));
        $goods  = $this->baseQuery()
            ->whereIntegerInRaw('goods.id', array_keys($cocok))
            ->get()
            ->sortBy(fn ($g) => $urutan[$g->id])
            ->values();

        return [$goods, $cocok, $hasil['kata_diabaikan']];
    }

    // ══════════════════════════════════════════════════════════
    //  1. CARI BARANG (nama / jenis / merek / kode)
    //     Contoh: "cari indomie" / "ada abc?"
    // ══════════════════════════════════════════════════════════

    public function searchByName($keyword, $limit = 10)
    {
        [$goods, $cocok, $diabaikan] = $this->cari($keyword, $limit);

        return [
            'barang' => $goods->map(function ($g) use ($cocok) {
                return ['cocok' => $cocok[$g->id]] + $this->formatForChat($g);
            }),
            'kata_diabaikan' => $diabaikan,
        ];
    }

    // ══════════════════════════════════════════════════════════
    //  2. DETAIL SATU BARANG (by id, kode/barcode, atau nama)
    //     Contoh: "info produk X"
    // ══════════════════════════════════════════════════════════

    public function getDetail($idOrCode)
    {
        $idOrCode = trim((string) $idOrCode);
        $good = null;

        if (ctype_digit($idOrCode)) {
            $good = $this->baseQuery()->where('goods.id', $idOrCode)->first();
        }
        // Barcode juga berupa angka: kalau bukan id, coba sebagai kode.
        if (! $good) {
            $good = $this->baseQuery()->where('goods.code', $idOrCode)->first();
        }
        // Nama: ambil barang yang paling cocok, asal semua katanya cocok persis.
        if (! $good) {
            $teratas = $this->pencarian->cari($idOrCode, 1)['barang'][0] ?? null;
            if ($teratas && $teratas['cocok'] === PencarianBarang::TEPAT) {
                $good = $this->baseQuery()->where('goods.id', $teratas['id'])->first();
            }
        }

        return $good ? $this->formatForChat($good, true) : null;
    }

    // ══════════════════════════════════════════════════════════
    //  3. TANYA STOK
    //     Contoh: "masih ada gula nggak?"
    // ══════════════════════════════════════════════════════════

    public function checkStock($keyword, $limit = 10)
    {
        [$goods, $cocok, $diabaikan] = $this->cari($keyword, $limit);

        return [
            'barang' => $goods->map(function ($g) use ($cocok) {
                return [
                    'id'          => $g->id,
                    'cocok'       => $cocok[$g->id],
                    'nama'        => $g->getFullName(),
                    'kode'        => $g->code,
                    'stok'        => (float) $g->last_stock,
                    'status_stok' => $this->labelStok($g->last_stock),
                    'harga_mulai' => $this->hargaMulai($g),
                ];
            }),
            'kata_diabaikan' => $diabaikan,
        ];
    }

    // ══════════════════════════════════════════════════════════
    //  4. TANYA HARGA
    //     Contoh: "harga beras 5kg?" / "berapa harga susu?"
    // ══════════════════════════════════════════════════════════

    public function getPrices($keyword, $limit = 5)
    {
        [$goods, $cocok, $diabaikan] = $this->cari($keyword, $limit);

        return [
            'barang' => $goods->map(function ($g) use ($cocok) {
                return [
                    'id'          => $g->id,
                    'cocok'       => $cocok[$g->id],
                    'nama'        => $g->getFullName(),
                    'kode'        => $g->code,
                    'status_stok' => $this->labelStok($g->last_stock),
                    'satuan'      => $g->good_units->map(function ($u) {
                        return [
                            'satuan'  => optional($u->unit)->name,
                            'isi'     => optional($u->unit)->quantity,
                            'harga'   => (float) $u->selling_price,
                            'display' => 'Rp ' . number_format((float) $u->selling_price, 0, ',', '.'),
                        ];
                    })->values(),
                ];
            }),
            'kata_diabaikan' => $diabaikan,
        ];
    }

    // ══════════════════════════════════════════════════════════
    //  5. BROWSING PER KATEGORI
    //     Contoh: "lihat produk minuman"
    // ══════════════════════════════════════════════════════════

    public function browseByCategory($categoryName, $limit = 15)
    {
        $category = Category::whereNull('deleted_at')
            ->where('name', 'like', '%' . $categoryName . '%')
            ->first(['id', 'name', 'code', 'color']);

        if (! $category) {
            return ['kategori' => null, 'barang' => []];
        }

        $goods = $this->baseQuery()
            ->where('goods.category_id', $category->id)
            ->whereRaw(Good::sqlStok() . ' > 0')
            ->orderBy('goods.name')
            ->limit($limit)
            ->get()
            ->map(function ($g) {
                return $this->formatForChat($g);
            });

        return [
            'kategori' => [
                'id'    => $category->id,
                'nama'  => $category->name,
                'kode'  => $category->code,
                'warna' => $category->color,
            ],
            'barang'         => $goods,
            'total_tersedia' => $goods->count(),
        ];
    }

    // ══════════════════════════════════════════════════════════
    //  6. BARANG TERLARIS
    //     Contoh: "rekomendasikan produk terlaris"
    // ══════════════════════════════════════════════════════════

    public function getBestSellers($days = 30, $limit = 8)
    {
        $since = Carbon::now()->subDays($days);

        $goods = Good::whereNull('goods.deleted_at')
            ->where('goods.is_discontinued', 0)
            ->join('good_units as gu', 'gu.good_id', '=', 'goods.id')
            ->tap(fn ($q) => Good::joinStokToko($q))
            ->whereNull('gu.deleted_at')
            ->join('transaction_details as td', 'td.good_unit_id', '=', 'gu.id')
            ->whereNull('td.deleted_at')
            ->join('transactions as t', 't.id', '=', 'td.transaction_id')
            ->whereNull('t.deleted_at')
            ->where('t.store_id', tokoAktif())
            ->where('t.created_at', '>=', $since)
            ->select(
                'goods.id',
                'goods.name',
                'goods.code',
                DB::raw(Good::sqlStok() . ' AS last_stock'),
                DB::raw((int) tokoAktif() . ' AS stok_toko_id')
            )
            ->selectRaw('SUM(td.quantity) as total_terjual')
            ->selectRaw('COUNT(DISTINCT td.transaction_id) as jumlah_transaksi')
            ->with([
                'good_units' => function ($q) {
                    $q->select('id', 'good_id', 'unit_id', 'selling_price')
                      ->with(['unit' => function ($q2) {
                          $q2->select('id', 'name', 'code');
                      }]);
                },
                'category' => function ($q) { $q->select('id', 'name'); },
            ])
            ->groupBy('goods.id', 'goods.name', 'goods.code', 'gs.last_stock')
            ->orderBy('total_terjual', 'desc')
            ->limit($limit)
            ->get();

        return $goods->map(function ($g) {
            return [
                'id'               => $g->id,
                'nama'             => $g->name,
                'kode'             => $g->code,
                'kategori'         => optional($g->category)->name,
                'harga_mulai'      => $this->hargaMulai($g),
                'status_stok'      => $this->labelStok($g->last_stock),
                'total_terjual'    => (int) $g->total_terjual,
                'jumlah_transaksi' => (int) $g->jumlah_transaksi,
            ];
        });
    }

    // ══════════════════════════════════════════════════════════
    //  7. FILTER HARGA (range)
    //     Contoh: "produk di bawah 10 ribu"
    // ══════════════════════════════════════════════════════════

    public function filterByPrice($keyword = null, $unitName = null, $min = null, $max = null, $limit = 400)
    {
        $query = Good::whereNull('goods.deleted_at')
            ->where('goods.is_discontinued', 0)
            ->join('good_units as gu', 'gu.good_id', '=', 'goods.id')
            ->tap(fn ($q) => Good::joinStokToko($q))
            ->join('units as u', 'u.id', '=', 'gu.unit_id')
            ->whereNull('gu.deleted_at')
            // ->where('goods.last_stock', '>', 0)
            ->select(
                'goods.id', 'goods.name', 'goods.code',
                DB::raw(Good::sqlStok() . ' AS last_stock'), DB::raw((int) tokoAktif() . ' AS stok_toko_id'), 'goods.category_id',
                'u.name as unit_name'
            )
            // harga jual toko aktif (multi-toko 3c)
            ->selectRaw('MIN(CAST(' . GoodUnit::sqlHarga('selling_price', 'gu') . ' AS DECIMAL)) as harga_min')
            ->selectRaw('MAX(CAST(' . GoodUnit::sqlHarga('selling_price', 'gu') . ' AS DECIMAL)) as harga_max')
            ->with([
                'category'     => function ($q) { $q->select('id', 'name'); },
            ])
            ->groupBy('goods.id', 'goods.name', 'goods.code', 'gs.last_stock', 'goods.category_id', 'u.name')
            ->orderBy('harga_min')
            ;

        if ($keyword) {
            $ids = $this->pencarian->cariId((string) $keyword, 100);
            if (! $ids) {
                return collect();
            }
            $query->whereIntegerInRaw('goods.id', $ids);
        }

        if ($unitName) {
            $query->where('u.name', 'like', '%' . $unitName . '%');
        }

        if ($min !== null) {
            $query->having('harga_max', '>=', $min);
        }
        if ($max !== null) {
            $query->having('harga_max', '<=', $max);
        }

        $goods = Good::applyFullNames($query->get());

        return $goods->map(function ($g) {
            return [
                'id'          => $g->id,
                'nama'        => $g->name,
                'satuan'      => $g->unit_name,
                'kategori'    => optional($g->category)->name,
                'harga_min'   => $g->harga_min,
                'harga_max'   => $g->harga_max,
                'display'     => 'Rp ' . number_format($g->harga_min, 0, ',', '.'),
                'status_stok' => $this->labelStok($g->last_stock),
            ];
        });
    }

    // ══════════════════════════════════════════════════════════
    //  8. DAFTAR SEMUA KATEGORI
    //     Contoh: "ada kategori apa aja?"
    // ══════════════════════════════════════════════════════════

    public function listCategories()
    {
        $categories = Category::whereNull('deleted_at')
            ->withCount(['goods as jumlah_barang' => function ($q) {
                $q->whereNull('goods.deleted_at')->whereExists(fn ($s) => $s->from('good_stocks')
                    ->whereColumn('good_stocks.good_id', 'goods.id')->where('good_stocks.store_id', tokoAktif())->where('good_stocks.last_stock', '>', 0));
            }])
            ->having('jumlah_barang', '>', 0)
            ->orderBy('jumlah_barang', 'desc')
            ->get(['id', 'name', 'code', 'color']);

        return $categories->map(function ($c) {
            return [
                'id'            => $c->id,
                'nama'          => $c->name,
                'kode'          => $c->code,
                'jumlah_barang' => $c->jumlah_barang,
            ];
        });
    }

    // ══════════════════════════════════════════════════════════
    //  PRIVATE — Format output untuk chatbot
    // ══════════════════════════════════════════════════════════

    /** "tersedia" kalau stok di atas 0, selain itu "habis" (stok minus juga dianggap habis). */
    private function labelStok($stok)
    {
        return (float) $stok > 0 ? 'tersedia' : 'habis';
    }

    /** Harga jual termurah dari semua satuan barang. */
    private function hargaMulai($g)
    {
        return $g->good_units->min(function ($u) {
            return (float) $u->selling_price;
        });
    }

    private function formatForChat($g, $detailed = false)
    {
        $data = [
            'id'          => $g->id,
            'kode'        => $g->code,
            'nama'        => $g->getFullName(),
            'kategori'    => optional($g->category)->name,
            'merek'       => optional($g->brand)->name,
            'tipe'        => optional($g->type)->name,
            'stok'        => (float) $g->last_stock,
            'status_stok' => $this->labelStok($g->last_stock),
            'satuan'      => $g->good_units->map(function ($u) {
                return [
                    'nama'    => optional($u->unit)->name,
                    'kode'    => optional($u->unit)->code,
                    'isi'     => optional($u->unit)->quantity,
                    'harga'   => (float) $u->selling_price,
                    'display' => 'Rp ' . number_format((float) $u->selling_price, 0, ',', '.'),
                ];
            })->values(),
            'harga_mulai' => $this->hargaMulai($g),
        ];

        if ($detailed) {
            // Kolom tanggal ini tidak di-cast di model Good, jadi isinya teks.
            $data['terakhir_restock'] = $g->last_loading
                ? Carbon::parse($g->last_loading)->format('d M Y') : null;
            $data['terakhir_terjual'] = $g->last_transaction
                ? Carbon::parse($g->last_transaction)->format('d M Y') : null;
        }

        return $data;
    }
}