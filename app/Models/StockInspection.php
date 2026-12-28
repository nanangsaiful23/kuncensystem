<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

use App\Admin;
use App\Cashier;

/**
 * Satu sesi sidak stok toko. Hanya catatan pemeriksaan: tidak mengubah stok.
 */
class StockInspection extends Model
{
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    // Multi-toko 3e: lewat model hanya terlihat data toko aktif; baris baru milik toko aktif.
    use \App\Models\Concerns\MilikToko;

    protected $fillable = [
        'role', 'role_id', 'note', 'counted_by', 'finished_at', 'stock_opname_id',
    ];

    protected $casts = [
        'finished_at' => 'datetime',
    ];

    public function details()
    {
        return $this->hasMany(StockInspectionDetail::class)->orderBy('updated_at', 'desc');
    }

    /** Daftar barang yang harus dicek (tugas cek stok), urut nomor. Kosong = sidak bebas. */
    public function targets()
    {
        return $this->hasMany(StockInspectionTarget::class)->orderBy('position');
    }

    public function actor()
    {
        return $this->role == 'admin' ? Admin::find($this->role_id) : Cashier::find($this->role_id);
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    /** Sesi tugas cek stok rutin (dikerjakan di Kasir HP)? Lihat StockCheckSchedule. */
    public function isTugasRutin(): bool
    {
        return $this->stock_check_schedule_id !== null;
    }

    /** Tugas cek stok rutin hari ini (masih bisa dibuka di Kasir HP)? */
    public function isTugasHariIni(): bool
    {
        return $this->isTugasRutin() && substr((string) $this->task_date, 0, 10) === now()->toDateString();
    }

    /** Ringkasan sesi: jumlah barang dicek, yang selisih, dan nilai selisihnya. */
    public function summary(): array
    {
        $details = $this->details;

        $minus = $details->filter(fn ($d) => (float) $d->difference < 0);
        $plus  = $details->filter(fn ($d) => (float) $d->difference > 0);

        return [
            'total'       => $details->count(),
            'match'       => $details->count() - $minus->count() - $plus->count(),
            'minus'       => $minus->count(),
            'plus'        => $plus->count(),
            'minus_value' => $minus->sum(fn ($d) => $d->valueDifference()),
            'plus_value'  => $plus->sum(fn ($d) => $d->valueDifference()),
        ];
    }
}
