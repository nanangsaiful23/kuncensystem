<?php

namespace App\Models;

use App\Cashier;
use App\Services\TokoAktif;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Jadwal tugas cek stok rutin satu toko (menu Cek Stok di Kasir HP).
 *
 * Diatur sekali oleh owner, berlaku terus sampai diubah/dimatikan. Pada hari
 * jadwal, sesudah jam check_time, pegawai yang boleh (cashier_ids) membuka
 * menu Cek Stok (kasir atau bukan) -> dibuat SATU sesi Sidak untuk hari itu berisi barang tetap
 * (fixed_good_ids) + random_count barang acak yang masih berstok. Sesi yang
 * sama dipakai semua pegawai toko itu (siapa saja yang jaga).
 *
 * Tidak ada cron: tugas dibuat saat menu dibuka (produksi tanpa terminal).
 */
class StockCheckSchedule extends Model
{
    public const MAX_FIXED  = 50;
    public const MAX_RANDOM = 30;

    public const HARI = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    protected $fillable = [
        'store_id', 'is_active', 'check_time', 'days', 'fixed_good_ids', 'random_count', 'cashier_ids',
    ];

    protected $casts = [
        'is_active'      => 'boolean',
        'fixed_good_ids' => 'array',
        'cashier_ids'    => 'array',
        'random_count'   => 'integer',
    ];

    public static function untukToko(int $storeId): ?self
    {
        return self::where('store_id', $storeId)->first();
    }

    /** @return int[] hari ISO (1 = Senin ... 7 = Minggu) */
    public function daftarHari(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->days)), fn ($d) => $d >= 1 && $d <= 7));
    }

    /** @return int[] */
    public function barangTetap(): array
    {
        return array_values(array_map('intval', (array) $this->fixed_good_ids));
    }

    /** @return int[] */
    public function pegawai(): array
    {
        return array_values(array_map('intval', (array) $this->cashier_ids));
    }

    public function bolehDibuka(int $cashierId): bool
    {
        return in_array($cashierId, $this->pegawai(), true);
    }

    public function hariJadwal(Carbon $now): bool
    {
        return in_array($now->isoWeekday(), $this->daftarHari(), true);
    }

    public function sudahJam(Carbon $now): bool
    {
        return $now->format('H:i') >= $this->check_time;
    }

    /**
     * Data jadwal untuk aplikasi Kasir HP (respons ping): menu & pengingat.
     * pegawai: nama untuk pilihan "Siapa yang mengecek?" di HP bersama (aplikasi lama mengabaikannya).
     */
    public function untukAplikasi(): array
    {
        return [
            'time'        => $this->check_time,
            'days'        => $this->daftarHari(),
            'cashier_ids' => $this->pegawai(),
            'pegawai'     => Cashier::whereIn('id', $this->pegawai())->where('is_active', 1)->orderBy('name')
                ->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name])->all(),
        ];
    }

    /** Sesi tugas hari $now (sudah dibuat), atau null. */
    public function tugasPada(Carbon $now): ?StockInspection
    {
        return TokoAktif::pakai((int) $this->store_id, fn () => StockInspection::where('stock_check_schedule_id', $this->id)
            ->whereDate('task_date', $now->toDateString())->first());
    }

    /**
     * Sesi tugas hari ini; dibuat kalau belum ada dan sudah waktunya.
     * Null kalau bukan hari jadwal / belum jam / jadwal nonaktif (dan belum ada sesi).
     */
    public function ambilAtauBuatTugas(Carbon $now): ?StockInspection
    {
        if ($ada = $this->tugasPada($now)) {
            return $ada;
        }
        if (! $this->is_active || ! $this->hariJadwal($now) || ! $this->sudahJam($now)) {
            return null;
        }

        return TokoAktif::pakai((int) $this->store_id, function () use ($now) {
            try {
                return \DB::transaction(fn () => $this->buatTugas($now));
            } catch (QueryException $e) {
                // HP lain membuat sesi hari ini pada saat yang sama (indeks unik jadwal + tanggal).
                return $this->tugasPada($now) ?? throw $e;
            }
        });
    }

    /** Buat sesi Sidak hari ini: barang tetap (urut) lalu barang acak berstok. Dipanggil di dalam toko jadwal. */
    private function buatTugas(Carbon $now): StockInspection
    {
        $inspection = new StockInspection([
            'role' => 'cashier',
            'note' => 'Cek stok rutin ' . $now->format('d/m/Y'),
        ]);
        $inspection->stock_check_schedule_id = $this->id;
        $inspection->task_date               = $now->toDateString();
        $inspection->save();

        $tetap = $this->barangTetap();
        if ($tetap) {
            $ada   = array_flip(Good::whereIn('id', $tetap)->whereIn('id', GoodUnit::select('good_id'))->pluck('id')->all());
            $tetap = array_values(array_filter($tetap, fn ($id) => isset($ada[$id])));
        }

        $acak = [];
        if ($this->random_count > 0) {
            $acak = Good::denganStokToko()
                ->where('goods.is_discontinued', 0)
                ->whereRaw(Good::sqlStok() . ' > 0')
                ->when($tetap, fn ($q) => $q->whereNotIn('goods.id', $tetap))
                ->whereIn('goods.id', GoodUnit::select('good_id'))
                ->inRandomOrder()
                ->limit($this->random_count)
                ->pluck('goods.id')->map(fn ($id) => (int) $id)->all();
        }

        $rows = [];
        foreach (array_merge($tetap, $acak) as $goodId) {
            $rows[] = ['stock_inspection_id' => $inspection->id, 'good_id' => $goodId, 'position' => count($rows) + 1,
                       'created_at' => $now, 'updated_at' => $now];
        }
        if ($rows) {
            StockInspectionTarget::insert($rows);
        }

        return $inspection;
    }
}
