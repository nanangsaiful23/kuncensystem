<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan AI per penyedia (tabel ai_settings, migrasi 2026_12_03_000002).
 * Diubah superadmin di Pengaturan > Pengaturan AI. Satu baris is_active = 1
 * adalah yang dipakai (App\Services\Ai\PenyediaAi::aktif()).
 *
 * api_key disimpan terenkripsi dengan APP_KEY. Kalau APP_KEY berganti, key
 * lama tidak bisa dibuka lagi: kunci() mengembalikan null dan halaman
 * pengaturan meminta key diisi ulang.
 */
class AiSetting extends Model
{
    protected $table = 'ai_settings';

    protected $fillable = ['provider', 'model', 'fallback_model', 'thinking', 'base_url', 'timeout', 'is_active', 'updated_by'];

    protected $casts = ['is_active' => 'boolean', 'timeout' => 'integer'];

    protected $hidden = ['api_key'];

    /** Penyedia yang dikenal. 'siap' = adaptornya sudah ada. */
    public const PENYEDIA = [
        'gemini'    => ['label' => 'Google Gemini', 'siap' => true],
        'openai'    => ['label' => 'OpenAI / OpenAI-compatible (OpenRouter, dll.)', 'siap' => false],
        'anthropic' => ['label' => 'Anthropic Claude', 'siap' => false],
    ];

    public const TIMEOUT_BAWAAN = 90;

    /** Tingkat berpikir model (Gemini thinkingLevel). Kosong di database = BERPIKIR_BAWAAN. */
    public const BERPIKIR = [
        'bawaan'  => 'Bawaan model (tanpa pengaturan)',
        'minimal' => 'Minimal (paling cepat & murah)',
        'low'     => 'Rendah (disarankan untuk nota)',
        'medium'  => 'Sedang',
        'high'    => 'Tinggi (paling lambat)',
    ];

    public const BERPIKIR_BAWAAN = 'low';

    /** Nilai thinkingLevel yang dikirim ke penyedia; '' = tidak dikirim (bawaan model). */
    public function tingkatBerpikir(): string
    {
        $t = $this->thinking ?: self::BERPIKIR_BAWAAN;

        return $t === 'bawaan' ? '' : $t;
    }

    private static ?bool $tabelAda = null;

    public static function punyaTabel(): bool
    {
        return self::$tabelAda ??= Schema::hasTable('ai_settings') && Schema::hasTable('ai_usage_logs');
    }

    /**
     * Buat tabelnya kalau belum ada. Hanya dari request GET: CREATE TABLE di
     * MySQL menutup transaksi yang dibuka AtomicRequest untuk POST.
     */
    public static function pastikanTabel(): bool
    {
        if (self::punyaTabel() && Schema::hasColumn('ai_settings', 'fallback_model') && Schema::hasColumn('ai_settings', 'thinking')) {
            return true;
        }
        try {
            (require database_path('migrations/2026_12_03_000002_create_ai_settings_tables.php'))->up();
        } catch (\Throwable $e) {
            report($e);
        }
        self::$tabelAda = null;

        return self::punyaTabel();
    }

    public static function lupakanTabel(): void
    {
        self::$tabelAda = null;
    }

    /** Pengaturan yang dipakai sekarang, kalau lengkap (penyedia siap, model & key terisi). */
    public static function aktif(): ?self
    {
        if (! self::punyaTabel()) {
            return null;
        }
        $s = self::where('is_active', 1)->first();
        if (! $s || ! (self::PENYEDIA[$s->provider]['siap'] ?? false) || ! $s->model || ! $s->kunci()) {
            return null;
        }

        return $s;
    }

    public function aturKunci(?string $kunci): void
    {
        $kunci = trim((string) $kunci);
        $this->attributes['api_key'] = $kunci === '' ? null : Crypt::encryptString($kunci);
    }

    public function kunci(): ?string
    {
        $isi = $this->attributes['api_key'] ?? null;
        if (! $isi) {
            return null;
        }
        try {
            return Crypt::decryptString($isi);
        } catch (\Throwable $e) {
            return null;   // APP_KEY berganti
        }
    }

    /** "AIzaSyA…x91f" untuk ditampilkan; null kalau belum ada / tidak bisa dibuka. */
    public function kunciTersamar(): ?string
    {
        $k = $this->kunci();
        if (! $k) {
            return null;
        }

        return mb_strlen($k) <= 10 ? str_repeat('•', mb_strlen($k)) : mb_substr($k, 0, 6) . '…' . mb_substr($k, -4);
    }

    public function adaKunciRusak(): bool
    {
        return ! empty($this->attributes['api_key']) && $this->kunci() === null;
    }

    public function labelPenyedia(): string
    {
        return self::PENYEDIA[$this->provider]['label'] ?? $this->provider;
    }
}
