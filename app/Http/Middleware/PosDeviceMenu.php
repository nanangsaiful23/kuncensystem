<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API Kasir HP: endpoint ini hanya untuk perangkat yang menunya dicentang admin,
 * mis. "pos.menu:kasir". Dipasang sesudah pos.device.
 *
 * Kirim transaksi (POST transactions) sengaja TIDAK memakai ini: penjualan yang
 * belum terkirim tetap diterima walaupun menu Kasir baru saja dimatikan.
 */
class PosDeviceMenu
{
    public function handle(Request $request, Closure $next, string $menu): Response
    {
        $device = $request->attributes->get('pos_device');

        if ($device === null || ! $device->punyaMenu($menu)) {
            $label = \App\Models\PosDevice::MENU[$menu] ?? $menu;

            return response()->json([
                'message' => 'Menu ' . $label . ' tidak aktif untuk perangkat ini. Minta admin mencentangnya di halaman Kasir HP.',
                'code'    => 'menu_off',
            ], 403);
        }

        return $next($request);
    }
}
