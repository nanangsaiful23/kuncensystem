<?php

Route::get('/', 'MainController@index');
Route::post('toko-aktif', 'TokoAktifController@pilih')->name('toko-aktif');
Route::get('image/{directory}/{url}', 'MainController@getImage');
Route::get('salesGraph/{type}/{start_date}/{end_date}', 'MainController@salesGraph');
Route::get('getSalesGraph/{type}/{start_date}/{end_date}', 'MainController@getSalesGraph');
Route::get('scale/{start_date}/{end_date}', 'MainController@scale');
Route::get('scaleLedger/{start_date}/{end_date}', 'MainController@scaleLedger');
Route::get('/scaleLedger/{start_date}/{end_date}/{pagination}', 'MainController@scaleLedger');
Route::get('/getScaleLedger/{start_date}/{end_date}/{param}', 'MainController@getScaleLedger');
Route::post('/scaleLedger/{start_date}/{end_date}', 'MainController@storeScaleLedger')->name('storeScaleLedger');
Route::get('/scaleLedger/detail/{account_id}/{start_date}/{end_date}', 'MainController@scaleLedgerAccountDetail')->name('scaleLedger.detail');
Route::get('cashFlow/{start_date}/{end_date}/{pagination}', 'MainController@cashFlow');
Route::post('cash-closing', 'CashClosingController@store')->name('cash-closing.store');
Route::post('cash-closing/{id}/cancel', 'CashClosingController@cancel')->name('cash-closing.cancel')->whereNumber('id');
Route::post('cash-closing/move-drawer', 'CashClosingController@moveDrawer')->name('cash-closing.move-drawer');
Route::post('cash-closing/move-drawer/{id}/cancel', 'CashClosingController@cancelMoveDrawer')->name('cash-closing.move-drawer.cancel')->whereNumber('id');
Route::post('reconciliation/{id}/mark', 'ReconciliationController@mark')->name('reconciliation.mark')->whereNumber('id');
Route::post('reconciliation/{id}/recheck', 'ReconciliationController@recheck')->name('reconciliation.recheck')->whereNumber('id');
Route::post('reconciliation/{id}/sync-stock', 'ReconciliationController@syncStock')->name('reconciliation.sync-stock')->whereNumber('id');
Route::get('/reports/sales', 'SalesReportController@index')->name('reports.sales');
Route::get('/reports/owner', 'OwnerSummaryController@index')->name('reports.owner');
Route::get('/reports/perbandingan-toko', 'PerbandinganTokoController@index')->name('reports.perbandingan-toko');

// Laporan Keuangan > Mutasi Bank
Route::get('mutasi-bank', 'MutasiBankController@index')->name('mutasi-bank');
Route::post('mutasi-bank/baca', 'MutasiBankController@baca')->name('mutasi-bank.baca');
Route::get('mutasi-bank/pratinjau', 'MutasiBankController@pratinjau')->name('mutasi-bank.pratinjau');
Route::post('mutasi-bank/simpan', 'MutasiBankController@simpan')->name('mutasi-bank.simpan');
Route::post('mutasi-bank/cocokkan', 'MutasiBankController@cocokkan')->name('mutasi-bank.cocokkan');
Route::post('mutasi-bank/proses', 'MutasiBankController@proses')->name('mutasi-bank.proses');
Route::post('mutasi-bank/selisih', 'MutasiBankController@selisih')->name('mutasi-bank.selisih');
Route::post('mutasi-bank/{id}/batal', 'MutasiBankController@batal')->name('mutasi-bank.batal')->whereNumber('id');
Route::post('mutasi-bank/aturan/{id}/hapus', 'MutasiBankController@hapusAturan')->name('mutasi-bank.aturan.hapus')->whereNumber('id');
// Transaksi > Biaya Tambahan (pilihan cepat kantong plastik, jasa kado, ...)
Route::get('biaya-tambahan', 'BiayaTambahanController@index')->name('biaya-tambahan');
Route::post('biaya-tambahan', 'BiayaTambahanController@simpan')->name('biaya-tambahan.simpan');
// Barang > Harga Beli Antarsatuan Tidak Cocok (laporan)
Route::get('harga-beli-tidak-cocok', 'HargaBeliTidakCocokController@index')->name('harga-beli-tidak-cocok');
// Barang > Ubah Harga Massal
Route::get('ubah-harga-massal', 'UbahHargaMassalController@index')->name('ubah-harga-massal');
Route::get('ubah-harga-massal/cari', 'UbahHargaMassalController@cari')->name('ubah-harga-massal.cari');
Route::get('ubah-harga-massal/barang', 'UbahHargaMassalController@barang')->name('ubah-harga-massal.barang');
Route::post('ubah-harga-massal', 'UbahHargaMassalController@simpan')->name('ubah-harga-massal.simpan');
Route::post('ubah-harga-massal/pengaturan', 'UbahHargaMassalController@pengaturan')->name('ubah-harga-massal.pengaturan');
Route::post('ubah-harga-massal/{id}/kembalikan', 'UbahHargaMassalController@kembalikan')->name('ubah-harga-massal.kembalikan')->whereNumber('id');
// Barang > Broadcast Harga WA
Route::get('broadcast-harga', 'BroadcastHargaController@index')->name('broadcast-harga');
Route::post('broadcast-harga', 'BroadcastHargaController@simpan')->name('broadcast-harga.simpan');
Route::get('broadcast-harga/cari', 'BroadcastHargaController@cari')->name('broadcast-harga.cari');
Route::get('/reports/movement', 'GoodMovementController@index')->name('reports.movement');
Route::get('/reports/reorder', 'ReorderController@index')->name('reports.reorder');
Route::get('/reports/reorder/export', 'ReorderController@export')->name('reports.reorder.export');
Route::get('/reports/lost-goods', 'LostGoodsController@index')->name('reports.lost-goods');
Route::get('/reports/purchase-efficiency', 'PurchaseEfficiencyController@index')->name('reports.purchase-efficiency');
Route::post('/reports/purchase-efficiency/catat', 'PurchaseEfficiencyController@catat')->name('reports.purchase-efficiency.catat');
Route::post('/reports/purchase-efficiency/hitung-ulang', 'PurchaseEfficiencyController@hitungUlang')->name('reports.purchase-efficiency.hitung-ulang');

 
// Route::get('/reports/movement','GoodMovementController@index')->name('admin.reports.movement');
 Route::get('reports/financial', 'FinancialReportController@index')->name('reports.financial');
Route::post('reports/financial/close-year', 'FinancialReportController@closeYear')->name('reports.financial.close-year');
Route::post('reports/movement/{id}/discontinue','GoodMovementController@discontinue')->name('reports.movement.discontinue');
Route::post('reports/movement/bulk-discontinue','GoodMovementController@bulkDiscontinue')->name('reports.movement.bulk-discontinue');
// Tambahkan baris ini di bagian rute admin

Route::post('reports/movement/{id}/restore','GoodMovementController@restore')->name('reports.movement.restore');
// Obral & musim (hak aksesnya ikut menu Perputaran Barang: reports/movement/*)
Route::post('reports/movement/obral', 'GoodMovementController@clearance')->name('reports.movement.clearance');
Route::get('reports/movement/obral/barang', 'GoodMovementController@clearanceGoods')->name('reports.movement.clearance-goods');
Route::post('reports/movement/obral/label', 'GoodMovementController@clearanceLabel')->name('reports.movement.clearance-label');
Route::post('reports/movement/{id}/batal-obral', 'GoodMovementController@cancelClearance')->name('reports.movement.cancel-clearance')->whereNumber('id');
Route::post('reports/movement/{id}/musim', 'GoodMovementController@setSeason')->name('reports.movement.season')->whereNumber('id');
Route::get('reports/movement/musim', 'SeasonController@index')->name('seasons.index');
Route::post('reports/movement/musim', 'SeasonController@store')->name('seasons.store');
Route::get('reports/movement/musim/{id}', 'SeasonController@edit')->name('seasons.edit')->whereNumber('id');
Route::post('reports/movement/musim/{id}', 'SeasonController@update')->name('seasons.update')->whereNumber('id');
Route::post('reports/movement/musim/{id}/hapus', 'SeasonController@destroy')->name('seasons.destroy')->whereNumber('id');
Route::post('reports/movement/musim/{id}/periode', 'SeasonController@addPeriod')->name('seasons.period.add')->whereNumber('id');
Route::post('reports/movement/musim/periode/{pid}/hapus', 'SeasonController@deletePeriod')->name('seasons.period.delete')->whereNumber('pid');
Route::post('reports/movement/musim/barang/{goodId}/ikut-jenis', 'SeasonController@resetGood')->name('seasons.good.reset')->whereNumber('goodId');
Route::group(['prefix' => 'account'], function () {
	Route::get('/create', 'AccountController@create');
	Route::post('/store', 'AccountController@store')->name('account.store');
	Route::get('/{account_id}/detail', 'AccountController@detail');
	Route::get('/{account_id}/edit', 'AccountController@edit');
	Route::put('/{account_id}/edit', 'AccountController@update')->name('account.update');
	Route::delete('/{account_id}/delete', 'AccountController@delete')->name('account.delete');
	Route::get('/{pagination}', 'AccountController@index');
});

Route::group(['prefix' => 'brand'], function () {
	Route::get('/create', 'BrandController@create');
	Route::post('/store', 'BrandController@store')->name('brand.store');
	Route::get('/{brand_id}/detail', 'BrandController@detail');
	Route::get('/{brand_id}/good', 'BrandController@good');
	Route::get('/{brand_id}/edit', 'BrandController@edit');
	Route::put('/{brand_id}/edit', 'BrandController@update')->name('brand.update');
	Route::delete('/{brand_id}/delete', 'BrandController@delete')->name('brand.delete');
	Route::get('/{pagination}', 'BrandController@index');
});

Route::group(['prefix' => 'category'], function () {
	Route::get('/rangkuman', 'CategoryController@summary');
	Route::get('/create', 'CategoryController@create');
	Route::post('/store', 'CategoryController@store')->name('category.store');
	Route::get('/{category_id}/detail', 'CategoryController@detail');
	Route::get('/{category_id}/edit', 'CategoryController@edit');
	Route::put('/{category_id}/edit', 'CategoryController@update')->name('category.update');
	Route::delete('/{category_id}/delete', 'CategoryController@delete')->name('category.delete');
	Route::get('/{pagination}', 'CategoryController@index');
});

Route::group(['prefix' => 'color'], function () {
	Route::get('/create', 'ColorController@create');
	Route::post('/store', 'ColorController@store')->name('color.store');
	Route::get('/{color_id}/detail', 'ColorController@detail');
	Route::get('/{color_id}/edit', 'ColorController@edit');
	Route::put('/{color_id}/edit', 'ColorController@update')->name('color.update');
	Route::delete('/{color_id}/delete', 'ColorController@delete')->name('color.delete');
	Route::get('/{pagination}', 'ColorController@index');
});

Route::group(['prefix' => 'distributor'], function () {
	Route::get('/create', 'DistributorController@create');
	Route::post('/store', 'DistributorController@store')->name('distributor.store');
	Route::get('/search/{keyword}', 'DistributorController@search');
	Route::get('/{distributor_id}/detail/{type}', 'DistributorController@detail');
	Route::get('/{distributor_id}/edit', 'DistributorController@edit');
	Route::put('/{distributor_id}/edit', 'DistributorController@update')->name('distributor.update');
	Route::get('/{distributor_id}/creditPayment', 'DistributorController@creditPayment');
	Route::delete('/{distributor_id}/delete', 'DistributorController@delete')->name('distributor.delete');
	Route::post('/{distributor_id}/storeLedger', 'DistributorController@storeLedger')->name('distributor.storeLedger');
	Route::get('/{distributor_id}/ledger/{type}/{start_date}/{end_date}', 'DistributorController@ledger');
	Route::get('/{order}/{sort}/{pagination}', 'DistributorController@index');
});

Route::group(['prefix' => 'good'], function () {

	Route::group(['prefix' => '{good_id}/photo'], function () {
		Route::get('/create', 'GoodPhotoController@create');
		Route::post('/store', 'GoodPhotoController@store')->name('good-photo.store');
		Route::get('/{pagination}', 'GoodPhotoController@index');
		Route::get('/{photo_id}/makeProfilePicture', 'GoodPhotoController@makeProfilePicture');
		Route::delete('/{photo_id}/delete', 'GoodPhotoController@delete')->name('good-photo.delete');
	});

    Route::get('/checkDiscount/{good_id}/{quantity}/{price}', 'GoodController@checkDiscount');
    Route::get('/getPriceUnit/{good_id}/{unit_id}', 'GoodController@getPriceUnit');
	Route::get('/printDisplay', 'GoodController@choosePrintDisplay');
	Route::post('/printDisplay', 'GoodController@printDisplay')->name('print-display');
	Route::get('/labelTest', 'GoodController@labelTest');
	Route::get('/printBarcode', 'GoodController@choosePrintBarcode');
	Route::post('/printBarcode', 'GoodController@printBarcode')->name('print-barcode');
	Route::get('/printBarcode/loadings', 'GoodController@barcodeLoadings');
	Route::get('/printBarcode/loading/{good_loading_id}', 'GoodController@barcodeLoadingItems')->whereNumber('good_loading_id')->middleware('toko.dokumen:good_loadings,good_loading_id');
    Route::get('/searchByBarcode/{barcode}', 'GoodController@searchByBarcode');
    Route::get('/searchById/{good_id}', 'GoodController@searchById');
    Route::get('/searchByGoodUnit/{good_unit_id}', 'GoodController@searchByGoodUnit');
	Route::get('/searchByKeyword/{query}', 'GoodController@searchByKeyword');
	Route::get('/searchForLoading/{query}', 'GoodController@searchForLoading');
	Route::get('/searchByKeywordGoodUnit/{query}', 'GoodController@searchByKeywordGoodUnit');
	Route::get('/wholesalePrice', 'GoodController@wholesalePrice');
	// Fitur "Transfer Barang" lama (tidak pernah jalan) diganti Transfer Stok (multi-toko tahap 4).
	Route::redirect('/transfer', '/admin/transfer-stok');
	Route::get('/changeNameImport', 'GoodController@changeName');
	Route::post('/changeNameImport', 'GoodController@changeNameImport')->name('good.changeNameImport');
	Route::get('/zeroStock/{main_category_id}/{category_id}/{location}/{distributor_id}/{stock}', 'GoodController@zeroStock');
	Route::post('/zeroStock/export', 'GoodController@stockExport')->name('zeroStock.export');
	Route::delete('/zeroStock/delete', 'GoodController@deleteExport')->name('zeroStock.delete');
	Route::get('/exp', 'GoodController@exp');
    Route::post('/store', 'GoodController@store')->name('good.store');
    Route::get('/{good_id}/loading/{start_date}/{end_date}/{pagination}', 'GoodController@loading');
    Route::get('/{good_id}/transaction/{start_date}/{end_date}/{pagination}', 'GoodController@transaction');
    Route::get('/{good_id}/price/{start_date}/{end_date}/{pagination}', 'GoodController@price');
    Route::get('/{good_id}/detail', 'GoodController@detail');
    Route::get('/{good_id}/edit', 'GoodController@edit');
    Route::put('/{good_id}/edit', 'GoodController@update')->name('good.update');
	Route::get('/{good_id}/createPrice', 'GoodController@createPrice');
	Route::post('/{good_id}/storePrice', 'GoodController@storePrice')->name('good.store-price');
    Route::get('/{good_id}/editPrice', 'GoodController@editPrice');
    Route::put('/{good_id}/editPrice', 'GoodController@updatePrice')->name('good.update-price');
    Route::delete('/{good_id}/delete', 'GoodController@delete')->name('good.delete');
    Route::delete('/{good_id}/deletePrice/{unit_id}', 'GoodController@deletePrice')->name('good.delete-price');
    Route::post('/{good_id}/changeDist', 'GoodController@changeDist')->name('good.changeDist');
	Route::get('/{category_id}/{type_id}/{distributor_id}/{sort}/{order}/{pagination}', 'GoodController@index');
});

Route::group(['prefix' => 'good-loading'], function () {
	Route::get('/{type}/create', 'GoodLoadingController@create');
	Route::get('/{type}/createnew', 'GoodLoadingController@createnew');
    
    Route::post('/{type}/store', 'GoodLoadingController@store')->name('good-loading.store');
	Route::get('/excel', 'GoodLoadingController@excel');
    Route::post('/storeExcel', 'GoodLoadingController@storeExcel')->name('good-loading.storeExcel');
	Route::get('/{start_date}/{end_date}/{distributor_id}/{pagination}', 'GoodLoadingController@index');
    Route::get('/{good_loading_id}/detail', 'GoodLoadingController@detail')->middleware('toko.dokumen:good_loadings,good_loading_id');
    Route::get('/{good_loading_id}/print', 'GoodLoadingController@print')->middleware('toko.dokumen:good_loadings,good_loading_id');
    Route::get('/{good_loading_id}/edit', 'GoodLoadingController@edit')->middleware('toko.dokumen:good_loadings,good_loading_id');
    Route::put('/{good_loading_id}/edit', 'GoodLoadingController@update')->name('good-loading.update')->middleware('toko.dokumen:good_loadings,good_loading_id');
    Route::delete('/{good_loading_id}/delete', 'GoodLoadingController@delete')->name('good-loading.delete')->middleware('toko.dokumen:good_loadings,good_loading_id');
});

Route::group(['prefix' => 'good-price'], function () {
	Route::get('/{price_id}/checked', 'GoodPriceController@checked');
});

Route::group(['prefix' => 'internal-transaction'], function () {
	Route::get('/create', 'InternalTransactionController@create');
    Route::post('/store', 'InternalTransactionController@store')->name('internal-transaction.store');
	Route::get('/{role}/{role_id}/{start_date}/{end_date}/{pagination}', 'InternalTransactionController@index');
    Route::get('/{transaction_id}/detail', 'InternalTransactionController@detail')->middleware('toko.dokumen:transactions,transaction_id');
    Route::get('/{transaction_id}/print', 'InternalTransactionController@print')->middleware('toko.dokumen:transactions,transaction_id');
    Route::get('/{transaction_id}/edit', 'InternalTransactionController@edit')->middleware('toko.dokumen:transactions,transaction_id');
    Route::put('/{transaction_id}/edit', 'InternalTransactionController@update')->name('internal-transaction.update')->middleware('toko.dokumen:transactions,transaction_id');
    Route::delete('/{transaction_id}/delete', 'InternalTransactionController@delete')->name('internal-transaction.delete')->middleware('toko.dokumen:transactions,transaction_id');
});

Route::group(['prefix' => 'journal'], function () {
	Route::get('/create', 'JournalController@create');
    Route::post('/store', 'JournalController@store')->name('journal.store');
	Route::get('/{journal_id}/edit', 'JournalController@edit')->middleware('toko.dokumen:journals,journal_id');
	Route::put('/{journal_id}/edit', 'JournalController@update')->name('journal.update')->middleware('toko.dokumen:journals,journal_id');
	Route::get('/{code}/{type}/{start_date}/{end_date}/{sort}/{order}/{pagination}', 'JournalController@index');
});

Route::group(['prefix' => 'member'], function () {
	Route::get('/create', 'MemberController@create');
	Route::get('/umur-piutang', 'MemberController@umurPiutang');
	Route::post('/store', 'MemberController@store')->name('member.store');
	Route::get('/search/{member_id}', 'MemberController@search');
	Route::get('/searchByName/{name}', 'MemberController@searchByName');
	Route::get('/{member_id}/detail', 'MemberController@detail');
	Route::get('/{member_id}/showQrCode', 'MemberController@showQrCode');
	Route::get('/{member_id}/downloadQrCode', 'MemberController@downloadQrCode');
	Route::get('/{member_id}/transaction/{start_date}/{end_date}/{pagination}', 'MemberController@transaction');
	Route::get('/{member_id}/payment/{start_date}/{end_date}/{pagination}', 'MemberController@payment');
	Route::get('/{member_id}/edit', 'MemberController@edit');
	Route::put('/{member_id}/edit', 'MemberController@update')->name('member.update');
	Route::delete('/{member_id}/delete', 'MemberController@delete')->name('member.delete');
	Route::get('/{start_date}/{end_date}/{sort}/{order}/{pagination}', 'MemberController@index');
});

Route::group(['prefix' => 'delivery-fee'], function () {
	Route::get('/create', 'DeliveryFeeController@create');
	Route::post('/store', 'DeliveryFeeController@store')->name('delivery-fee.store');
	Route::get('/search/{keyword}', 'DeliveryFeeController@search');
	Route::get('/{ongkir_id}/detail', 'DeliveryFeeController@detail');
	Route::get('/{ongkir_id}/edit', 'DeliveryFeeController@edit');
	Route::put('/{ongkir_id}/edit', 'DeliveryFeeController@update')->name('delivery-fee.update');
	Route::delete('/{ongkir_id}/delete', 'DeliveryFeeController@delete')->name('delivery-fee.delete');
	Route::get('/{pagination}', 'DeliveryFeeController@index');
});

Route::group(['prefix' => 'other-payment'], function () {
	Route::get('/create', 'OtherPaymentController@create');
	Route::post('/store', 'OtherPaymentController@store')->name('other-payment.store');
	Route::get('/{other-payment_id}/detail', 'OtherPaymentController@detail');
	Route::get('/{other-payment_id}/edit', 'OtherPaymentController@edit');
	Route::put('/{other-payment_id}/edit', 'OtherPaymentController@update')->name('other-payment.update');
	Route::delete('/{other-payment_id}/delete', 'OtherPaymentController@delete')->name('other-payment.delete');
	Route::get('/{start_date}/{end_date}/{pagination}', 'OtherPaymentController@index');
});

Route::group(['prefix' => 'other-transaction'], function () {
	Route::get('/create', 'OtherTransactionController@create');
	Route::post('/store', 'OtherTransactionController@store')->name('other-transaction.store');
	Route::get('/{other_transaction_id}/print', 'OtherTransactionController@print')->middleware('toko.dokumen:journals,other_transaction_id');
	Route::get('/{other-transaction_id}/detail', 'OtherTransactionController@detail');
	Route::get('/{other-transaction_id}/edit', 'OtherTransactionController@edit');
	Route::put('/{other-transaction_id}/edit', 'OtherTransactionController@update')->name('other-transaction.update');
	Route::delete('/{other-transaction_id}/delete', 'OtherTransactionController@delete')->name('other-transaction.delete');
	Route::get('/{start_date}/{end_date}/{pagination}', 'OtherTransactionController@index');
});

// Loading dari foto nota: cocokkan nama nota → barang (hanya baca) dan alias per distributor
Route::get('api/loading-match', 'LoadingAliasController@match')->name('api.loading-match');
Route::post('api/loading-read-nota', 'BacaNotaController@read')->name('api.loading-read-nota');
Route::get('loading-alias', 'LoadingAliasController@index')->name('loading-alias.index');
Route::put('loading-alias/{id}', 'LoadingAliasController@update')->name('loading-alias.update')->whereNumber('id');

Route::group(['prefix' => 'retur'], function () {
	Route::get('/create', 'ReturController@create');
	Route::post('/store', 'ReturController@store')->name('retur.store');
	Route::get('{distributor_id}/{status}/{pagination}', 'ReturController@index');
	Route::put('{item_id}', 'ReturController@returItem');
	Route::put('{item_id}/kas', 'ReturController@ubahKas');
});

Route::group(['prefix' => 'stock-opname'], function () {
	Route::get('/create', 'StockOpnameController@create');
    Route::get('/minus-goods', 'StockOpnameController@minusGoods');
    Route::post('/store', 'StockOpnameController@store')->name('stock-opname.store');
    Route::get('/{stock_opname_id}/detail', 'StockOpnameController@detail')->middleware('toko.dokumen:stock_opnames,stock_opname_id');
	Route::get('/{start_date}/{end_date}/{pagination}', 'StockOpnameController@index');
});

// Sidak stok toko (supervisor, lewat HP) — hanya mencatat selisih, stok tidak diubah
Route::group(['prefix' => 'penataan-kategori'], function () {
	Route::get('/', 'PenataanKategoriController@index')->name('penataan-kategori.index');
	Route::get('/pemetaan.csv', 'PenataanKategoriController@unduhPemetaan')->name('penataan-kategori.pemetaan');
	Route::get('/tidak-terpetakan.csv', 'PenataanKategoriController@unduhTidakTerpetakan')->name('penataan-kategori.tidak-terpetakan');
	// Tanpa AtomicRequest: penerapan membuat tabel backup (CREATE TABLE meng-commit
	// transaksi yang terbuka), lalu mengatur transaksinya sendiri.
	Route::post('/terapkan', 'PenataanKategoriController@terapkan')->name('penataan-kategori.terapkan')
		->withoutMiddleware(\App\Http\Middleware\AtomicRequest::class);
	Route::post('/pulihkan', 'PenataanKategoriController@pulihkan')->name('penataan-kategori.pulihkan');
	// Kategori barang ikut kategori induk jenisnya (backup harian dibuat dulu)
	Route::post('/samakan-kategori', 'PenataanKategoriController@samakanKategori')->name('penataan-kategori.samakan-kategori')
		->withoutMiddleware(\App\Http\Middleware\AtomicRequest::class);
	// Petakan jenis dengan klik (tanpa CSV); backup harian dibuat otomatis
	Route::get('/klik', 'PenataanKategoriController@klik')->name('penataan-kategori.klik');
	Route::post('/klik', 'PenataanKategoriController@simpanKlik')->name('penataan-kategori.klik.simpan')
		->withoutMiddleware(\App\Http\Middleware\AtomicRequest::class);
});

Route::get('hak-akses', 'MenuAksesController@index')->name('menu-akses.index');
Route::post('hak-akses', 'MenuAksesController@update')->name('menu-akses.update');
Route::get('hak-akses/lihat-sebagai/{role}', 'MenuAksesController@lihatSebagai')->name('menu-akses.lihat-sebagai');

// Kasir HP (superadmin): perangkat & transaksi HP yang ditolak.
Route::get('pengaturan-ai', 'AiSettingController@index')->name('pengaturan-ai.index');
Route::post('pengaturan-ai', 'AiSettingController@update')->name('pengaturan-ai.update');
Route::post('pengaturan-ai/model', 'AiSettingController@models')->name('pengaturan-ai.models');
Route::get('kasir-hp', 'KasirHpController@index')->name('kasir-hp.index');
Route::post('kasir-hp', 'KasirHpController@store')->name('kasir-hp.store');
Route::post('kasir-hp/{device}/kode-pasang', 'KasirHpController@pairCode')->name('kasir-hp.pair');
Route::post('kasir-hp/{device}/aktif', 'KasirHpController@toggle')->name('kasir-hp.toggle');
Route::post('kasir-hp/ditolak/{reject}', 'KasirHpController@resolve')->name('kasir-hp.resolve');
Route::post('kasir-hp/{device}/ubah', 'KasirHpController@update')->name('kasir-hp.update');
// Tugas cek stok rutin (menu Cek Stok di Kasir HP): jadwal per toko & pegawai yang boleh.
Route::get('kasir-hp/cek-stok', 'CekStokRutinController@index')->name('cek-stok-rutin.index');
Route::post('kasir-hp/cek-stok', 'CekStokRutinController@update')->name('cek-stok-rutin.update');
Route::post('kasir-hp/cek-stok/{id}/bagi', 'CekStokRutinController@bagi')->name('cek-stok-rutin.bagi')->whereNumber('id');
Route::post('kasir-hp/cek-stok/{id}/hapus', 'CekStokRutinController@destroy')->name('cek-stok-rutin.hapus')->whereNumber('id');
Route::get('kasir-hp/cek-stok/cari-barang', 'CekStokRutinController@cariBarang')->name('cek-stok-rutin.cari');

// Pegawai (superadmin): kasir & non-kasir (non-kasir hanya untuk absensi).
Route::get('pegawai', 'PegawaiController@index')->name('pegawai.index');
Route::post('pegawai', 'PegawaiController@store')->name('pegawai.store');
Route::post('pegawai/{pegawai}/ubah', 'PegawaiController@update')->name('pegawai.update');
Route::post('pegawai/{pegawai}/aktif', 'PegawaiController@toggle')->name('pegawai.toggle');

// Akun Admin (superadmin): buat & ubah akun admin, toko tiap akun (kosong = semua toko).
Route::get('akun-admin', 'AkunAdminController@index')->name('akun-admin.index');
Route::post('akun-admin', 'AkunAdminController@store')->name('akun-admin.store');
Route::post('akun-admin/{admin}/ubah', 'AkunAdminController@ubah')->name('akun-admin.ubah');
Route::post('akun-admin/{admin}/aktif', 'AkunAdminController@toggle')->name('akun-admin.toggle');
Route::post('akun-admin/{admin}/toko', 'AkunAdminController@update')->name('akun-admin.update');

// Stok Toko (superadmin): isi awal baris stok (good_stocks) per toko.
Route::get('stok-toko', 'StokTokoController@index')->name('stok-toko.index');
Route::post('stok-toko/isi', 'StokTokoController@isi')->name('stok-toko.isi');

// Harga Toko (superadmin): salin harga NTN (toko 1) ke toko lain.
Route::get('harga-toko', 'HargaTokoController@index')->name('harga-toko.index');
Route::post('harga-toko/salin', 'HargaTokoController@salin')->name('harga-toko.salin');

// Warna & Logo Toko (superadmin): warna dashboard dan logo per toko, supaya toko tidak tertukar.
Route::get('warna-toko', 'WarnaTokoController@index')->name('warna-toko.index');
Route::post('warna-toko/tambah', 'WarnaTokoController@tambah')->name('warna-toko.tambah');
Route::post('warna-toko/{store}/data', 'WarnaTokoController@identitas')->name('warna-toko.identitas')->whereNumber('store');
Route::post('warna-toko/{store}', 'WarnaTokoController@update')->name('warna-toko.update')->whereNumber('store');
Route::post('warna-toko/{store}/logo', 'WarnaTokoController@logo')->name('warna-toko.logo')->whereNumber('store');
Route::post('warna-toko/{store}/logo/hapus', 'WarnaTokoController@hapusLogo')->name('warna-toko.logo.hapus')->whereNumber('store');

// Pencocokan Barang (superadmin, multi-toko tahap 5): barang Jadigrosir lama -> barang NTN.
Route::get('pencocokan-barang', 'PencocokanBarangController@index')->name('pencocokan-barang.index');
Route::get('pencocokan-barang/unduh', 'PencocokanBarangController@unduh')->name('pencocokan-barang.unduh');
Route::post('pencocokan-barang/jalankan', 'PencocokanBarangController@jalankan')->name('pencocokan-barang.jalankan');
Route::post('pencocokan-barang/massal', 'PencocokanBarangController@massal')->name('pencocokan-barang.massal');
Route::post('pencocokan-barang/{id}/setuju', 'PencocokanBarangController@setuju')->name('pencocokan-barang.setuju')->whereNumber('id');
Route::post('pencocokan-barang/{id}/tolak', 'PencocokanBarangController@tolak')->name('pencocokan-barang.tolak')->whereNumber('id');
Route::post('pencocokan-barang/{id}/batal', 'PencocokanBarangController@batal')->name('pencocokan-barang.batal')->whereNumber('id');

// Pemindahan Toko (superadmin, multi-toko tahap 6): stok awal toko tujuan dari hasil pencocokan.
Route::get('pemindahan-toko', 'PemindahanTokoController@index')->name('pemindahan-toko.index');
Route::get('pemindahan-toko/unduh', 'PemindahanTokoController@unduh')->name('pemindahan-toko.unduh');
Route::post('pemindahan-toko/jalankan', 'PemindahanTokoController@jalankan')->name('pemindahan-toko.jalankan');
Route::post('pemindahan-toko/hapus', 'PemindahanTokoController@hapus')->name('pemindahan-toko.hapus');

// Transfer Stok antar toko (multi-toko tahap 4): kirim dari toko asal, terima di toko tujuan.
Route::get('transfer-stok', 'TransferStokController@index')->name('transfer-stok.index');
Route::get('transfer-stok/kirim', 'TransferStokController@create')->name('transfer-stok.create');
Route::post('transfer-stok/kirim', 'TransferStokController@store')->name('transfer-stok.store');
Route::post('transfer-stok/wakil', 'TransferStokController@wakil')->name('transfer-stok.wakil');
Route::get('transfer-stok/{id}', 'TransferStokController@show')->name('transfer-stok.show')->whereNumber('id');
Route::post('transfer-stok/{id}/terima', 'TransferStokController@terima')->name('transfer-stok.terima')->whereNumber('id');
Route::post('transfer-stok/{id}/batal', 'TransferStokController@batal')->name('transfer-stok.batal')->whereNumber('id');
// Absensi pegawai (superadmin): rekap kerja & istirahat, koreksi, lokasi toko.
Route::get('absensi', 'AbsensiController@index')->name('absensi.index');
Route::post('absensi/catatan', 'AbsensiController@storeLog')->name('absensi.log.store');
Route::post('absensi/catatan/{log}/hapus', 'AbsensiController@destroyLog')->name('absensi.log.destroy');
Route::post('absensi/perjalanan', 'AbsensiController@storePerjalanan')->name('absensi.perjalanan.store');
Route::post('absensi/lokasi', 'AbsensiController@storePlace')->name('absensi.place.store');
Route::post('absensi/lokasi/{place}/hapus', 'AbsensiController@destroyPlace')->name('absensi.place.destroy');

Route::group(['prefix' => 'sidak-stok'], function () {
	Route::get('/', 'StockInspectionController@index')->name('sidak.index');
	Route::post('/', 'StockInspectionController@store')->name('sidak.store');
	Route::post('/dead-stock', 'StockInspectionController@storeDeadStock')->name('sidak.dead-stock');
	Route::get('/{id}', 'StockInspectionController@show')->name('sidak.show')->whereNumber('id')->middleware('toko.dokumen:stock_inspections,id');
	Route::get('/{id}/barcode', 'StockInspectionController@findByCode')->whereNumber('id')->middleware('toko.dokumen:stock_inspections,id');
	Route::get('/{id}/acak', 'StockInspectionController@random')->whereNumber('id')->middleware('toko.dokumen:stock_inspections,id');
	Route::get('/{id}/cari', 'StockInspectionController@search')->whereNumber('id')->middleware('toko.dokumen:stock_inspections,id');
	Route::get('/{id}/barang/{good_id}', 'StockInspectionController@item')->whereNumber(['id', 'good_id'])->middleware('toko.dokumen:stock_inspections,id');
	Route::post('/{id}/cek', 'StockInspectionController@check')->whereNumber('id')->middleware('toko.dokumen:stock_inspections,id');
	Route::delete('/{id}/cek/{detail_id}', 'StockInspectionController@removeDetail')->whereNumber(['id', 'detail_id'])->middleware('toko.dokumen:stock_inspections,id');
	Route::post('/{id}/selesai', 'StockInspectionController@finish')->name('sidak.finish')->whereNumber('id')->middleware('toko.dokumen:stock_inspections,id');
	Route::post('/{id}/buka-lagi', 'StockInspectionController@reopen')->name('sidak.buka-lagi')->whereNumber('id')->middleware('toko.dokumen:stock_inspections,id');
	Route::post('/{id}/stock-opname', 'StockInspectionController@toStockOpname')->name('sidak.opname')->whereNumber('id')->middleware('toko.dokumen:stock_inspections,id');
});

Route::group(['prefix' => 'transaction'], function () {
	Route::get('/create', 'TransactionController@create');
	Route::get('/createTouch', 'TransactionController@createTouch');
	Route::get('/createMobile', 'TransactionController@createMobile');
	Route::get('/createGpt', 'TransactionController@createGpt');
    Route::post('/store', 'TransactionController@store')->name('transaction.store');
    Route::post('/storeMoney', 'TransactionController@storeMoney')->name('transaction.storeMoney');
    Route::get('/resume/{type}/{category_id}/{distributor_id}/{start_date}/{end_date}/{pagination}', 'TransactionController@resume');
    Route::get('/resumeTotal/{start_date}/{end_date}', 'TransactionController@resumeTotal');
	Route::get('/{role}/{role_id}/{start_date}/{end_date}/{pagination}', 'TransactionController@index');
    Route::get('/{transaction_id}/detail', 'TransactionController@detail')->middleware('toko.dokumen:transactions,transaction_id');
    Route::get('/{transaction_id}/print', 'TransactionController@print')->middleware('toko.dokumen:transactions,transaction_id');
    Route::put('/{transaction_id}/reverse', 'TransactionController@reverse')->name('transaction.reverse')->middleware('toko.dokumen:transactions,transaction_id');
    Route::get('/{transaction_id}/edit', 'TransactionController@edit')->middleware('toko.dokumen:transactions,transaction_id');
    Route::put('/{transaction_id}/edit', 'TransactionController@update')->name('transaction.update')->middleware('toko.dokumen:transactions,transaction_id');
    Route::delete('/{transaction_id}/delete', 'TransactionController@delete')->name('transaction.delete')->middleware('toko.dokumen:transactions,transaction_id');
});

Route::group(['prefix' => 'type'], function () {
	Route::get('/create', 'TypeController@create');
	Route::post('/store', 'TypeController@store')->name('type.store');
	Route::get('/search/{keyword}', 'TypeController@search');
	Route::get('/{type_id}/detail', 'TypeController@detail');
	Route::get('/{type_id}/edit', 'TypeController@edit');
	Route::put('/{type_id}/edit', 'TypeController@update')->name('type.update');
	Route::delete('/{type_id}/delete', 'TypeController@delete')->name('type.delete');
	Route::get('/{sort}/{order}/{pagination}', 'TypeController@index');
});

Route::group(['prefix' => 'unit'], function () {
	Route::get('/create', 'UnitController@create');
	Route::post('/store', 'UnitController@store')->name('unit.store');
	Route::get('/{unit_id}/detail', 'UnitController@detail');
	Route::get('/{unit_id}/edit', 'UnitController@edit');
	Route::put('/{unit_id}/edit', 'UnitController@update')->name('unit.update');
	Route::delete('/{unit_id}/delete', 'UnitController@delete')->name('unit.delete');
	Route::get('/{pagination}', 'UnitController@index');
});

Route::group(['prefix' => 'voucher'], function () {
	Route::get('/create', 'VoucherController@create');
	Route::post('/store', 'VoucherController@store')->name('voucher.store');
	Route::get('/searchByCode/{code}', 'VoucherController@searchByCode');
	Route::get('/{voucher_id}/detail', 'VoucherController@detail');
	Route::get('/{voucher_id}/good', 'VoucherController@good');
	Route::get('/{voucher_id}/edit', 'VoucherController@edit');
	Route::put('/{voucher_id}/edit', 'VoucherController@update')->name('voucher.update');
	Route::delete('/{voucher_id}/delete', 'VoucherController@delete')->name('voucher.delete');
	Route::get('/{pagination}', 'VoucherController@index');
});