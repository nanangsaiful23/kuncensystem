<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan AI (Pengaturan > Pengaturan AI) dan log pemakaiannya.
 *
 * ai_settings: satu baris per penyedia (gemini, ...), supaya key penyedia lain
 *   tetap tersimpan saat berganti. Hanya satu yang is_active = 1: itu yang
 *   dipakai fitur AI (sekarang: baca foto nota di Tambah Loading).
 *   api_key disimpan terenkripsi dengan APP_KEY (cast 'encrypted' di
 *   App\Models\AiSetting), jadi isinya di database tidak bisa dibaca langsung.
 *   fallback_model: dipakai kalau model utama sedang ramai/gagal (503, timeout).
 *   thinking      : tingkat "berpikir" model (minimal/low/medium/high), kosong =
 *                   bawaan model. Makin rendah makin cepat & murah.
 *
 * ai_usage_logs: satu baris per panggilan ke AI: penyedia, model, token,
 *   lama, berhasil/gagal. Foto notanya TIDAK disimpan.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_12_03_000002_create_ai_settings_tables.php
 * (pengganti tanpa artisan: docs/sql/2026-12-03-pengaturan-ai.sql, atau cukup
 *  buka Pengaturan AI sebagai superadmin: tabel dibuat otomatis)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('ai_settings')) {
            Schema::create('ai_settings', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('provider', 30)->unique();
                $table->string('model', 100)->nullable();
                $table->string('fallback_model', 100)->nullable();
                $table->string('thinking', 10)->nullable();
                $table->text('api_key')->nullable();
                $table->string('base_url', 255)->nullable();
                $table->unsignedSmallInteger('timeout')->default(90);
                $table->boolean('is_active')->default(false);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        // Tabel yang dibuat sebelum kolom ini ada (versi awal, 3 Des 2026).
        foreach (['fallback_model' => 100, 'thinking' => 10] as $kolom => $panjang) {
            if (! Schema::hasColumn('ai_settings', $kolom)) {
                Schema::table('ai_settings', function (Blueprint $table) use ($kolom, $panjang) {
                    $table->string($kolom, $panjang)->nullable()->after('model');
                });
            }
        }

        if (! Schema::hasTable('ai_usage_logs')) {
            Schema::create('ai_usage_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('feature', 30);
                $table->string('provider', 30);
                $table->string('model', 100)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('status', 10);
                $table->unsignedInteger('duration_ms')->default(0);
                $table->unsignedTinyInteger('images')->default(0);
                $table->unsignedInteger('input_tokens')->nullable();
                $table->unsignedInteger('output_tokens')->nullable();
                $table->unsignedInteger('total_tokens')->nullable();
                $table->string('error', 500)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index('created_at');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_settings');
    }
};
