<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Services\TokoAktif;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API chatbot tidak memakai login, jadi tokonya dipilih lewat alamat:
 *
 *   /api/chatbot/toko/{toko}/search?q=...   (cukup ganti alamat dasar bot)
 *   /api/chatbot/search?q=...&toko={toko}
 *
 * {toko} boleh id atau kode toko (huruf besar/kecil sama), mis. "2" atau "JG".
 * Tanpa toko: toko 1 (NTN), seperti sebelum multi-toko. Stok, harga, dan
 * terlaris yang dikirim chatbot milik toko itu.
 */
class ChatbotToko
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $pilih = $route?->parameter('toko') ?? $request->query('toko');

        // Parameter alamat {toko} jangan ikut diteruskan ke method controller
        // (mis. detail($idOrCode) menerima parameter menurut urutan).
        $route?->forgetParameter('toko');

        if ($pilih === null || $pilih === '') {
            return $next($request);
        }

        $pilih = trim((string) $pilih);
        $toko  = Store::where('is_active', true)
            ->where(fn ($q) => ctype_digit($pilih)
                ? $q->where('id', (int) $pilih)
                : $q->whereRaw('LOWER(code) = ?', [mb_strtolower($pilih)]))
            ->first();

        if (! $toko) {
            return response()->json(['error' => 'Toko tidak ditemukan'], 404);
        }

        return TokoAktif::pakai((int) $toko->id, fn () => $next($request));
    }
}
