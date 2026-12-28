<?php

namespace App\Models;

use App\Cashier;
use App\Services\TokoAktif;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Satu tugas cek stok rutin (menu Cek Stok di Kasir HP). Satu toko boleh punya beberapa
 * tugas (mis. Rokok, Sembako); pegawai memilih mau mengerjakan yang mana. Daftar pegawai
 * yang boleh (cashier_ids) sama untuk semua tugas satu toko.
 *
 * Diatur sekali oleh owner, berlaku terus sampai diubah/dimatikan. Pada hari
 * jadwal, sesudah jam check_time, pegawai yang boleh (cashier_ids) membuka
 * menu Cek Stok (kasir atau bukan) -> dibuat SATU sesi Sidak untuk hari itu berisi barang tetap
 * (fixed_good_ids) + random_count barang acak yang masih berstok. Sesi yang
 * sama dipakai semua pegawai toko itu, jadi bisa dilanjutkan pegawai lain.
 *
 * Tidak ada cron: tugas dibuat saat menu dibuka (produksi tanpa terminal).
 */
class StockCheckSchedule extends Model
{
    public const MAX_FIXED  = 50;
    public const MAX_RANDOM = 30;
    public const MAX_TUGAS  = 10;

    public const HARI = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    protected $fillable = [
        'store_id', 'name', 'is_active', 'check_time', 'days', 'fixed_good_ids', 'random_count', 'cashier_ids',
    ];

    protected $casts = [
        'is_active'      => 'boolean',
        'fixed_good_ids' => 'array',
        'cashier_ids'    => 'array',
        'random_count'   => 'integer',
    ];

    /** Semua tugas satu toko, urut jam. @return Collection<int, self> */
    public static function semuaToko(int $storeId): Collection
    {
        return self::where('store_id', $storeId)->orderBy('check_time')->orderBy('id')->get();
    }

    public function namaTugas(): string
    {
        return trim((string) $this->name) ?: 'Cek stok';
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
     * Data semua tugas aktif satu toko untuk aplikasi Kasir HP (respons ping): menu & pengingat.
     * Null kalau tidak ada tugas aktif.
     *
     * time & days: gabungan semua tugas, dipakai aplikasi sebelum 1.5.0 (mengenal satu tugas saja).
     * pegawai: nama untuk pilihan "Siapa yang mengecek?" di HP bersama.
     * tugas[].selesai: tanggal hari ini kalau tugas itu sudah selesai hari ini.
     */
    public static function untukAplikasi(int $storeId, Carbon $now): ?array
    {
        $semua = self::semuaToko($storeId)->where('is_active', true)->values();
        if ($semua->isEmpty()) {
            return null;
        }
        $pegawai = $semua->flatMap(fn ($t) => $t->pegawai())->unique()->values()->all();
        $hariIni = $now->toDateString();
        $selesai = TokoAktif::pakai($storeId, fn () => StockInspection::whereIn('stock_check_schedule_id', $semua->pluck('id'))
            ->whereDate('task_date', $hariIni)->whereNotNull('finished_at')->pluck('stock_check_schedule_id')
            ->map(fn ($id) => (int) $id)->all());

        return [
            'time'        => $semua->min('check_time'),
            'days'        => $semua->flatMap(fn ($t) => $t->daftarHari())->unique()->sort()->values()->all(),
            'cashier_ids' => $pegawai,
            'pegawai'     => Cashier::whereIn('id', $pegawai)->where('is_active', 1)->orderBy('name')
                ->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name])->all(),
            'tugas'       => $semua->map(fn ($t) => [
                'id'      => (int) $t->id,
                'name'    => $t->namaTugas(),
                'time'    => $t->check_time,
                'days'    => $t->daftarHari(),
                'selesai' => in_array((int) $t->id, $selesai, true) ? $hariIni : null,
            ])->all(),
        ];
    }

    /**
     * Keadaan tugas ini pada hari $now: selesai / berjalan (sesi sudah dibuat), siap (boleh dibuka),
     * belum (belum jamnya), libur (bukan hari jadwal), off (dimatikan).
     */
    public function statusPada(Carbon $now, ?StockInspection $sesi): string
    {
        return match (true) {
            $sesi !== null             => $sesi->isFinished() ? 'selesai' : 'berjalan',
            ! $this->is_active         => 'off',
            ! $this->hariJadwal($now) => 'libur',
            ! $this->sudahJam($now)   => 'belum',
            default                    => 'siap',
        };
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
        // Sesi hari ini pernah dibuang admin (Selesai Sidak saat masih kosong): pakai lagi.
        // Indeks unik jadwal + tanggal tetap menghitung sesi yang dibuang, jadi tidak bisa dibuat baru.
        $dibuang = StockInspection::onlyTrashed()->where('stock_check_schedule_id', $this->id)
            ->whereDate('task_date', $now->toDateString())->first();
        if ($dibuang) {
            $dibuang->restore();

            return $dibuang;
        }

        $inspection = new StockInspection([
            'role' => 'cashier',
            'note' => 'Cek stok rutin ' . $now->format('d/m/Y') . (trim((string) $this->name) !== '' ? ': ' . $this->namaTugas() : ''),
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
            $kecuali = array_values(array_unique(array_merge($tetap, $this->barangTugasLain($now))));
            $acak = Good::denganStokToko()
                ->where('goods.is_discontinued', 0)
                ->whereRaw(Good::sqlStok() . ' > 0')
                ->when($kecuali, fn ($q) => $q->whereNotIn('goods.id', $kecuali))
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

    /** Barang tetap tugas lain toko ini + barang yang sudah masuk tugas lain hari ini (supaya acaknya tidak dobel). */
    private function barangTugasLain(Carbon $now): array
    {
        $lain = self::semuaToko((int) $this->store_id)->where('id', '!=', $this->id);
        if ($lain->isEmpty()) {
            return [];
        }
        $hariIni = StockInspectionTarget::whereIn('stock_inspection_id', StockInspection::select('id')
            ->whereIn('stock_check_schedule_id', $lain->pluck('id'))->whereDate('task_date', $now->toDateString()))
            ->pluck('good_id')->map(fn ($id) => (int) $id)->all();

        return array_merge($lain->flatMap(fn ($t) => $t->barangTetap())->all(), $hariIni);
    }
}
