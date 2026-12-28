<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

/**
 * Satu tekan tombol absen dari HP pribadi pegawai (atau koreksi admin).
 * `at` memakai jam server: waktu terima dikurangi lama catatan tertahan di HP
 * (dihitung dari jam HP sendiri, jadi jam HP yang salah tidak menggeser waktunya).
 */
class AttendanceLog extends Model
{
    use SoftDeletes;

    public const TYPES = [
        'masuk'      => 'Mulai kerja',
        'istirahat'  => 'Istirahat',
        'kembali'    => 'Kembali kerja',
        'perjalanan' => 'Perjalanan', // berangkat ke toko lain di tengah jam kerja
        'sampai'     => 'Sampai',
        'pulang'     => 'Pulang',
    ];

    /** Tertahan di HP lebih lama dari ini = ditandai "offline" di rekap. */
    public const OFFLINE_SECONDS = 120;

    /** Catatan yang tertahan lebih lama dari ini ditolak (jam HP diubah / data basi). */
    public const MAX_DELAY_DAYS = 7;

    protected $fillable = [
        'client_uuid', 'cashier_id', 'pos_device_id', 'type', 'at', 'tapped_at', 'received_at',
        'delay_seconds', 'offline', 'lat', 'lng', 'accuracy', 'source', 'created_by', 'note',
    ];

    protected $casts = [
        'at'          => 'datetime',
        'tapped_at'   => 'datetime',
        'received_at' => 'datetime',
        'offline'     => 'boolean',
        'lat'         => 'float',
        'lng'         => 'float',
        'accuracy'    => 'integer',
        'cashier_id'  => 'integer',
    ];

    public static function tabelAda(): bool
    {
        return Schema::hasTable('attendance_logs') && Schema::hasTable('attendance_places');
    }

    /** Buat tabel kalau belum ada. Hanya dari request GET (ALTER/CREATE menutup transaksi AtomicRequest). */
    public static function pastikanTabel(): bool
    {
        if (! self::tabelAda()) {
            try {
                (require database_path('migrations/2026_12_08_000001_create_attendance_tables.php'))->up();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return self::tabelAda();
    }

    /** Kolom stores.absen_perjalanan (toko yang memakai Perjalanan & Sampai) sudah ada? */
    public static function kolomPerjalananAda(): bool
    {
        return Schema::hasColumn('stores', 'absen_perjalanan');
    }

    /** Buat kolom itu kalau belum ada. Hanya dari request GET, seperti pastikanTabel(). */
    public static function pastikanKolomPerjalanan(): bool
    {
        if (! self::kolomPerjalananAda()) {
            try {
                (require database_path('migrations/2026_12_29_000001_add_absen_perjalanan_to_stores.php'))->up();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return self::kolomPerjalananAda();
    }

    /** Pegawai ini memakai absen perjalanan? (salah satu tokonya dicentang owner di halaman Absensi) */
    public static function pakaiPerjalanan(\App\Cashier $pegawai): bool
    {
        return self::kolomPerjalananAda()
            && Store::whereIn('id', $pegawai->tokoIds())->where('is_active', true)->where('absen_perjalanan', true)->exists();
    }

    public function cashier()
    {
        return $this->belongsTo(\App\Cashier::class, 'cashier_id');
    }

    public function device()
    {
        return $this->belongsTo(PosDevice::class, 'pos_device_id');
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Untuk API HP. */
    public function toApi(): array
    {
        return [
            'client_uuid' => $this->client_uuid,
            'type'        => $this->type,
            'at'          => $this->at->toIso8601String(),
            'offline'     => (bool) $this->offline,
            'source'      => $this->source,
        ];
    }
}
