<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use App\Models\AiUsageLog;

/** Pintu masuk fitur AI: adaptor penyedia dari pengaturan, dan log pemakaian. */
class Ai
{
    /** @throws AiGagal */
    public static function penyedia(AiSetting $setting): PenyediaAi
    {
        $kunci = $setting->kunci();
        if (! $kunci) {
            throw new AiGagal('API key ' . $setting->labelPenyedia() . ' belum diisi (atau perlu diisi ulang) di Pengaturan AI.');
        }

        return match ($setting->provider) {
            'gemini' => new GeminiAi(
                $kunci,
                (string) $setting->model,
                $setting->base_url,
                $setting->timeout ?: AiSetting::TIMEOUT_BAWAAN,
                $setting->tingkatBerpikir(),
                $setting->fallback_model ?? null,
            ),
            default  => throw new AiGagal('Penyedia AI "' . $setting->labelPenyedia() . '" belum didukung. Pilih Google Gemini di Pengaturan AI.'),
        };
    }

    /**
     * Panggil AI dengan gambar dan catat ke ai_usage_logs (berhasil atau gagal).
     * Gagal mencatat tidak menggagalkan panggilannya.
     *
     * @throws AiGagal
     */
    public static function jsonDariGambar(string $fitur, AiSetting $setting, array $gambar, string $instruksi, array $skema): array
    {
        $mulai = microtime(true);
        $log = [
            'feature'  => $fitur,
            'provider' => $setting->provider,
            'model'    => $setting->model,
            'admin_id' => optional(\Auth::user())->id,
            'images'   => count($gambar),
        ];

        try {
            $hasil = self::penyedia($setting)->jsonDariGambar($gambar, $instruksi, $skema);
        } catch (AiGagal $e) {
            self::catat($log + ['status' => 'gagal', 'duration_ms' => self::lama($mulai), 'error' => mb_substr($e->getMessage(), 0, 500)]);
            throw $e;
        }

        self::catat([
            'model'         => $hasil['model'] ?? $setting->model,
            'error'         => ($hasil['catatan'] ?? []) ? mb_substr('berhasil sesudah: ' . implode('; ', $hasil['catatan']), 0, 500) : null,
        ] + $log + [
            'status'        => 'ok',
            'duration_ms'   => self::lama($mulai),
            'input_tokens'  => $hasil['input_tokens'],
            'output_tokens' => $hasil['output_tokens'],
            'total_tokens'  => $hasil['total_tokens'],
        ]);

        return $hasil + ['duration_ms' => self::lama($mulai)];
    }

    private static function lama(float $mulai): int
    {
        return (int) round((microtime(true) - $mulai) * 1000);
    }

    private static function catat(array $data): void
    {
        try {
            if (AiSetting::punyaTabel()) {
                AiUsageLog::create($data);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
