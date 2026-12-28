<?php

use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/




use App\Http\Controllers\Api\ChatbotController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});
// Chatbot tanpa login. Toko dipilih lewat alamat (lihat App\Http\Middleware\ChatbotToko):
//   /api/chatbot/...                 toko 1 (NTN), atau ?toko=<id/kode>
//   /api/chatbot/toko/{toko}/...     toko lain, mis. /api/chatbot/toko/JG/search?q=gula
$chatbot = function () {

    // Pencarian barang
    Route::get('search',      [ChatbotController::class, 'search']);

    // Detail 1 produk (by id atau kode)
    Route::get('detail/{id}', [ChatbotController::class, 'detail']);

    // Cek stok
    Route::get('stock',       [ChatbotController::class, 'stock']);

    // Tanya harga
    Route::get('price',       [ChatbotController::class, 'price']);

    // Browsing per kategori
    Route::get('category',    [ChatbotController::class, 'category']);

    // Rekomendasi terlaris
    Route::get('bestsellers', [ChatbotController::class, 'bestsellers']);

    // Filter range harga
    Route::get('filter',      [ChatbotController::class, 'filterPrice']);

    // Daftar semua kategori
    Route::get('categories',  [ChatbotController::class, 'categories']);

};
Route::prefix('chatbot')->middleware(\App\Http\Middleware\ChatbotToko::class)->group($chatbot);
Route::prefix('chatbot/toko/{toko}')->middleware(\App\Http\Middleware\ChatbotToko::class)->group($chatbot);

// Widget Android: ringkasan hari ini tanpa login (isi hanya angka yang aman dilihat orang lain).
// Toko bawaan toko 1, atau ?toko=<id/kode> seperti chatbot.
Route::get('widget/hari-ini', [\App\Http\Controllers\Api\WidgetController::class, 'hariIni'])
    ->middleware(\App\Http\Middleware\ChatbotToko::class);

// Widget / HP: pesan harga harian untuk grup WA (Barang > Broadcast Harga WA), tanpa login.
Route::get('widget/harga-wa', [\App\Http\Controllers\HargaWaController::class, 'json'])
    ->middleware(\App\Http\Middleware\ChatbotToko::class);

/*
| Kasir HP (APK Android), lihat docs/rancangan-kasir-hp-tahap1.md.
| Semua endpoint kecuali /pair butuh header "Authorization: Bearer <token perangkat>".
*/
use App\Http\Controllers\Api\Pos\AttendanceController as PosAttendanceController;
use App\Http\Controllers\Api\Pos\CatalogController as PosCatalogController;
use App\Http\Controllers\Api\Pos\DeviceController as PosDeviceController;
use App\Http\Controllers\Api\Pos\StockCheckController as PosStockCheckController;
use App\Http\Controllers\Api\Pos\TransactionSyncController as PosTransactionSyncController;

Route::prefix('pos/v1')->group(function () {
    Route::post('pair', [PosDeviceController::class, 'pair'])->middleware('throttle:10,1');

    Route::middleware('pos.device')->group(function () {
        Route::get('ping', [PosDeviceController::class, 'ping']);
        // Login kasir & data barang hanya untuk perangkat bermenu Kasir (HP pribadi absen tidak mengunduh katalog).
        Route::post('login', [PosDeviceController::class, 'login'])->middleware(['pos.menu:kasir', 'throttle:10,1']);
        Route::get('catalog', [PosCatalogController::class, 'catalog'])->middleware('pos.menu:kasir');
        Route::get('members', [PosCatalogController::class, 'members'])->middleware('pos.menu:kasir');
        Route::post('transactions', [PosTransactionSyncController::class, 'store']);
        Route::get('transactions/cancelled', [PosTransactionSyncController::class, 'cancelled']);
        Route::get('transactions/changed', [PosTransactionSyncController::class, 'changed']);

        // Absen pegawai dari HP pribadi (menu Absen; pegawai = pemilik HP).
        Route::post('attendance', [PosAttendanceController::class, 'store'])->middleware(['pos.menu:absen', 'throttle:30,1']);
        Route::get('attendance/today', [PosAttendanceController::class, 'today'])->middleware('pos.menu:absen');

        // Tugas cek stok rutin (menu Cek Stok). Tanpa pos.menu: pengecek tidak harus kasir, izinnya
        // dari pegawai yang dicentang admin (StockCheckController::jadwalDanIzin).
        Route::get('stock-check/tasks', [PosStockCheckController::class, 'tasks']);
        Route::get('stock-check/today', [PosStockCheckController::class, 'today']);
        Route::post('stock-check/{id}/count', [PosStockCheckController::class, 'count'])->whereNumber('id')->middleware('throttle:120,1');
        Route::post('stock-check/{id}/finish', [PosStockCheckController::class, 'finish'])->whereNumber('id');
    });
});
