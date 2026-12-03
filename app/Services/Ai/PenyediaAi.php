<?php

namespace App\Services\Ai;

/**
 * Satu penyedia AI (Gemini, ...). Fitur memakai Ai::penyedia($setting) lalu
 * jsonDariGambar(); penyedia baru cukup menambah kelas yang mengimplementasikan
 * ini dan mendaftarkannya di Ai::penyedia() + AiSetting::PENYEDIA.
 */
interface PenyediaAi
{
    /**
     * Kirim gambar + instruksi, minta jawaban JSON sesuai $skema (JSON Schema).
     *
     * @param array<int, array{mime: string, data: string}> $gambar data = isi file (biner)
     * @return array{json: array, input_tokens: ?int, output_tokens: ?int, total_tokens: ?int}
     *
     * @throws AiGagal
     */
    public function jsonDariGambar(array $gambar, string $instruksi, array $skema): array;

    /**
     * Model yang bisa dipakai dengan key ini (untuk pilihan di halaman pengaturan).
     *
     * @return array<int, array{id: string, label: string}>
     *
     * @throws AiGagal
     */
    public function daftarModel(): array;
}
