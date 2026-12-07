<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat request yang lambat ke storage/logs/lambat-YYYY-MM-DD.log, dan
 * menambahkan URL ke setiap error di laravel.log.
 *
 * Saat server 503 (7 Des 2026) laravel.log hanya berisi "Maximum execution
 * time of 30 seconds exceeded" tanpa halaman mana yang berat. Dengan ini:
 * - setiap error (termasuk timeout) ikut mencatat method + URL;
 * - request di atas batas detik dicatat: URL, user, durasi, jumlah query,
 *   memori; request yang mati kena batas waktu juga dicatat.
 */
class CatatRequestLambat
{
    public function handle(Request $request, Closure $next): Response
    {
        $mulai   = microtime(true);
        $url     = $request->method() . ' ' . '/' . ltrim($request->path(), '/');
        $queries = 0;
        $selesai = false;

        Log::shareContext(['url' => $url]);
        DB::listen(function () use (&$queries) { $queries++; });

        // Request yang dimatikan PHP (batas waktu / memori) tidak sampai ke
        // bawah; catat lewat shutdown function.
        register_shutdown_function(function () use (&$selesai, &$queries, $mulai, $url) {
            if ($selesai) {
                return;
            }
            $error = error_get_last();
            if ($error && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                self::tulis('DIHENTIKAN', $url, $mulai, $queries, $error['message']);
            }
        });

        $response = $next($request);
        $selesai  = true;

        $batas = (float) config('logging.request_lambat_detik', 5);
        if ($batas > 0 && microtime(true) - $mulai >= $batas) {
            self::tulis('LAMBAT', $url, $mulai, $queries, 'status ' . $response->getStatusCode());
        }

        return $response;
    }

    private static function tulis(string $jenis, string $url, float $mulai, int $queries, string $ket): void
    {
        try {
            $user = null;
            foreach (['admin', 'cashier'] as $guard) {
                if (Auth::guard($guard)->check()) {
                    $user = $guard . ':' . Auth::guard($guard)->id();
                    break;
                }
            }

            Log::channel('lambat')->warning($jenis, [
                'url'     => $url,
                'user'    => $user,
                'detik'   => round(microtime(true) - $mulai, 1),
                'query'   => $queries,
                'memori'  => round(memory_get_peak_usage(true) / 1048576) . ' MB',
                'ket'     => $ket,
            ]);
        } catch (\Throwable $e) {
            // mencatat tidak boleh membuat request gagal
        }
    }
}
