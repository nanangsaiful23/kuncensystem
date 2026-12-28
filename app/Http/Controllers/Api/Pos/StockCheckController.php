<?php

namespace App\Http\Controllers\Api\Pos;

use App\Cashier;
use App\Http\Controllers\Controller;
use App\Models\Good;
use App\Models\GoodUnit;
use App\Models\StockCheckSchedule;
use App\Models\StockInspection;
use App\Models\StockInspectionDetail;
use App\Services\SkemaCekStokRutin;
use App\Services\StockService;
use App\Services\TokoAktif;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Menu Cek Stok di Kasir HP: tugas cek stok rutin hari ini (lihat StockCheckSchedule).
 * Satu toko boleh punya beberapa tugas; pegawai memilih dari daftar (tasks), lalu
 * membukanya (today + schedule_id). Tugas tidak dikunci ke satu pegawai.
 *
 * Pegawai menghitung fisik barang di daftar; stok sistem TIDAK dikirim ke HP
 * (hitung buta, supaya angka tidak disalin). Selisih dicatat di sesi Sidak dan
 * dilihat owner di Sidak Stok / halaman Cek Stok Rutin. Stok tidak diubah.
 *
 * Pengecek tidak harus kasir: siapa saja yang dicentang di jadwal. Di HP bersama (menu Kasir)
 * nama pengecek dipilih di aplikasi; di HP pribadi (tanpa menu Kasir) hanya pemilik HP.
 *
 * Kesalahan izin dijawab 422 (bukan 403): aplikasi menganggap 403 = perangkat dinonaktifkan.
 */
class StockCheckController extends Controller
{
    /** Daftar tugas hari ini untuk dipilih pegawai. Hanya membaca: sesi baru dibuat saat tugas dibuka. */
    public function tasks(Request $request)
    {
        $request->validate(['cashier_id' => 'required|integer']);

        if (! SkemaCekStokRutin::pastikan()) {
            return response()->json(['message' => 'Fitur cek stok belum siap di server.'], 503);
        }
        [$semua, $error] = $this->jadwalDanIzin($request);
        if ($error) {
            return $error;
        }

        $now    = now();
        $daftar = [];
        foreach ($semua as $schedule) {
            $sesi   = $schedule->tugasPada($now);
            $status = $schedule->statusPada($now, $sesi);
            if (in_array($status, ['off', 'libur'], true)) {
                continue;
            }
            $daftar[] = [
                'schedule_id' => (int) $schedule->id,
                'name'        => $schedule->namaTugas(),
                'time'        => $schedule->check_time,
                'status'      => $status,
                'total'       => $sesi ? $sesi->targets()->count() : count($schedule->barangTetap()) + $schedule->random_count,
                'counted'     => $sesi ? $sesi->targets()->whereIn('good_id', $sesi->details()->reorder()->select('good_id'))->count() : 0,
                'by'          => $sesi ? $this->namaPenghitung($sesi) : '',
            ];
        }

        return response()->json(['date' => $now->toDateString(), 'tasks' => $daftar]);
    }

    /**
     * Isi satu tugas hari ini (dibuat kalau sudah waktunya).
     * Tanpa schedule_id (aplikasi sebelum 1.5.0): tugas pertama yang belum selesai.
     */
    public function today(Request $request)
    {
        $request->validate(['cashier_id' => 'required|integer', 'schedule_id' => 'nullable|integer']);

        if (! SkemaCekStokRutin::pastikan()) {
            return response()->json(['message' => 'Fitur cek stok belum siap di server.'], 503);
        }
        [$semua, $error] = $this->jadwalDanIzin($request);
        if ($error) {
            return $error;
        }

        $now      = now();
        $schedule = $request->filled('schedule_id')
            ? $semua->firstWhere('id', (int) $request->schedule_id)
            : $this->tugasBerikutnya($semua, $now);
        if ($schedule === null) {
            return response()->json(['message' => 'Tugas ini sudah dihapus admin. Kembali lalu pilih tugas lain.'], 422);
        }
        $task = $schedule->ambilAtauBuatTugas($now);

        if ($task === null) {
            return response()->json(['status' => $schedule->statusPada($now, null), 'time' => $schedule->check_time, 'task' => null]);
        }

        return response()->json(['status' => 'ada', 'time' => $schedule->check_time, 'task' => $this->taskData($task)]);
    }

    /** Simpan hitungan fisik satu barang di daftar. */
    public function count(Request $request, $id)
    {
        $data = $request->validate([
            'cashier_id' => 'required|integer',
            'good_id'    => 'required|integer',
            'real_stock' => 'required|numeric|min:0|max:9999999',
        ]);
        [$task, $cashier, $error] = $this->tugasTerbuka($request, $id);
        if ($error) {
            return $error;
        }

        if (! $task->targets()->where('good_id', $data['good_id'])->exists()) {
            return response()->json(['message' => 'Barang ini tidak ada di daftar cek stok hari ini.'], 422);
        }
        $good = Good::findOrFail($data['good_id']);
        if (! GoodUnit::where('good_id', $good->id)->exists()) {
            return response()->json(['message' => 'Barang ini belum punya satuan.'], 422);
        }
        $unit = $good->getPcsSellingPrice();

        // Stok sistem saat disimpan (sama dengan Sidak di web).
        $systemStock = StockService::stock($good);
        $realStock   = round((float) $data['real_stock'], 3);

        StockInspectionDetail::updateOrCreate(
            ['stock_inspection_id' => $task->id, 'good_id' => $good->id],
            [
                'good_unit_id' => $unit->id,
                'unit_name'    => $unit->name,
                'system_stock' => $systemStock,
                'real_stock'   => $realStock,
                'difference'   => round($realStock - $systemStock, 3),
                'buy_price'    => (float) $unit->buy_price,
                'source'       => 'daftar',
                'cashier_id'   => $cashier->id,
            ]
        );

        return response()->json(['task' => $this->taskData($task->fresh())]);
    }

    /** Tandai selesai (semua barang di daftar harus sudah dihitung). */
    public function finish(Request $request, $id)
    {
        $request->validate(['cashier_id' => 'required|integer']);
        [$task, $cashier, $error] = $this->tugasTerbuka($request, $id);
        if ($error) {
            return $error;
        }

        $data = $this->taskData($task);
        if ($data['counted'] < $data['total']) {
            return response()->json(['message' => 'Masih ada ' . ($data['total'] - $data['counted']) . ' barang yang belum dihitung.'], 422);
        }

        $task->role_id     = $cashier->id;
        $task->finished_at = now();
        $task->counted_by  = mb_substr($this->namaPenghitung($task) ?: $cashier->name, 0, 100);
        $task->save();

        return response()->json(['task' => $this->taskData($task->fresh())]);
    }

    /** Tugas untuk aplikasi lama: yang belum selesai dulu, lalu yang selesai, belum jamnya, libur, nonaktif. */
    private function tugasBerikutnya(Collection $semua, $now): ?StockCheckSchedule
    {
        $urutan = array_flip(['berjalan', 'siap', 'selesai', 'belum', 'libur', 'off']);

        return $semua->sortBy(fn ($s) => $urutan[$s->statusPada($now, $s->tugasPada($now))])->first();
    }

    /** Nama pegawai yang sudah menghitung di sesi ini, urut abjad. */
    private function namaPenghitung(StockInspection $task): string
    {
        return Cashier::whereIn('id', $task->details()->whereNotNull('cashier_id')->pluck('cashier_id')->unique())
            ->orderBy('name')->pluck('name')->implode(', ');
    }

    /** Semua tugas toko perangkat, kalau pegawainya boleh. @return array{0: ?Collection, 1: ?JsonResponse} */
    private function jadwalDanIzin(Request $request): array
    {
        $tolak = fn (string $pesan, string $code = 'cek_stok_denied') => [null, response()->json(['message' => $pesan, 'code' => $code], 422)];

        $semua = StockCheckSchedule::semuaToko(TokoAktif::id());
        if ($semua->isEmpty()) {
            return $tolak('Tugas cek stok belum diatur untuk toko ini. Minta admin mengaturnya di Pengaturan › Kasir HP › Cek Stok Rutin.', 'cek_stok_off');
        }

        $cashier = Cashier::find((int) $request->cashier_id);
        if ($cashier === null || ! $cashier->is_active) {
            return $tolak('Akun pegawai tidak aktif.');
        }
        if (! $cashier->bolehDiToko(TokoAktif::id()) || ! $semua->contains(fn ($s) => $s->bolehDibuka($cashier->id))) {
            return $tolak('Akun ' . $cashier->name . ' tidak diberi akses menu Cek Stok. Minta admin mencentangnya di Cek Stok Rutin.');
        }

        $device = $request->attributes->get('pos_device');
        if (! $device->punyaMenu('kasir') && (int) $device->cashier_id !== (int) $cashier->id) {
            return $tolak('HP pribadi hanya bisa dipakai cek stok oleh pemiliknya.');
        }

        $request->attributes->set('cek_stok_cashier', $cashier);

        return [$semua, null];
    }

    /** @return array{0: ?StockInspection, 1: ?Cashier, 2: ?JsonResponse} */
    private function tugasTerbuka(Request $request, $id): array
    {
        if (! SkemaCekStokRutin::ada()) {
            return [null, null, response()->json(['message' => 'Fitur cek stok belum siap di server.'], 503)];
        }
        [$semua, $error] = $this->jadwalDanIzin($request);
        if ($error) {
            return [null, null, $error];
        }

        // Global scope toko: sesi toko lain tidak ditemukan.
        $task = StockInspection::where('id', (int) $id)->whereIn('stock_check_schedule_id', $semua->pluck('id'))->first();
        if ($task === null) {
            return [null, null, response()->json(['message' => 'Tugas cek stok tidak ditemukan. Buka ulang menu Cek Stok.'], 422)];
        }
        if ($task->isFinished()) {
            return [null, null, response()->json(['message' => 'Tugas cek stok ini sudah diselesaikan.', 'task' => $this->taskData($task)], 422)];
        }

        return [$task, $request->attributes->get('cek_stok_cashier'), null];
    }

    /** Daftar barang + hasil hitung (tanpa stok sistem). */
    private function taskData(StockInspection $task): array
    {
        $targets = $task->targets()->with('good')->get();
        $details = StockInspectionDetail::where('stock_inspection_id', $task->id)->get()->keyBy('good_id');
        $nama    = Cashier::whereIn('id', $details->pluck('cashier_id')->filter()->unique())->pluck('name', 'id');

        $items = $targets->map(function ($t) use ($details, $nama) {
            $good = $t->good;
            $d    = $details->get($t->good_id);
            $unit = $good && GoodUnit::where('good_id', $good->id)->exists() ? $good->getPcsSellingPrice()->name : '-';

            return [
                'no'         => (int) $t->position,
                'good_id'    => (int) $t->good_id,
                'code'       => $good->code ?? '-',
                'name'       => $good ? $good->getFullName() : '(barang dihapus)',
                'unit'       => $d->unit_name ?? $unit,
                'real_stock' => $d ? (float) $d->real_stock : null,
                'by'         => $d && $d->cashier_id ? ($nama[$d->cashier_id] ?? null) : null,
            ];
        })->values();

        return [
            'id'          => $task->id,
            'date'        => substr((string) $task->task_date, 0, 10),
            'finished_at' => $task->finished_at?->toIso8601String(),
            'counted_by'  => $task->counted_by,
            'total'       => $items->count(),
            'counted'     => $items->whereNotNull('real_stock')->count(),
            'items'       => $items->all(),
        ];
    }
}
