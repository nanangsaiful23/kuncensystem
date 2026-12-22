<?php

Route::get('/', 'MainController@index');
// Pegawai yang bekerja di beberapa toko (Pengaturan > Pegawai) memilih toko di header.
Route::post('toko-aktif', 'TokoAktifController@pilih')->name('toko-aktif');
Route::get('image/{directory}/{url}', 'MainController@getImage');
Route::post('cash-closing', 'CashClosingController@store')->name('cash-closing.store');

Route::group(['prefix' => 'good'], function () {

	Route::group(['prefix' => '{good_id}/photo'], function () {
		Route::get('/create', 'GoodPhotoController@create');
		Route::post('/store', 'GoodPhotoController@store')->name('good-photo.store');
		Route::get('/{pagination}', 'GoodPhotoController@index');
		Route::get('/{photo_id}/makeProfilePicture', 'GoodPhotoController@makeProfilePicture');
		Route::delete('/{photo_id}/delete', 'GoodPhotoController@delete')->name('good-photo.delete');
	});
	
    Route::post('/store', 'GoodController@store')->name('good.store');
    Route::get('/searchByBarcode/{barcode}', 'GoodController@searchByBarcode');
    Route::get('/searchById/{good_id}', 'GoodController@searchById');
    Route::get('/searchByGoodUnit/{good_unit_id}', 'GoodController@searchByGoodUnit');
    Route::get('/checkDiscount/{good_id}/{quantity}/{price}', 'GoodController@checkDiscount');
	Route::get('/searchByKeyword/{query}', 'GoodController@searchByKeyword');
	Route::get('/searchByKeywordGoodUnit/{query}', 'GoodController@searchByKeywordGoodUnit');
    Route::get('/{good_id}/transaction/{start_date}/{end_date}/{pagination}', 'GoodController@transaction');
    Route::get('/{good_id}/price/{start_date}/{end_date}/{pagination}', 'GoodController@price');
    Route::get('/{good_id}/detail', 'GoodController@detail');
    Route::get('/{good_id}/edit', 'GoodController@edit');
    Route::put('/{good_id}/edit', 'GoodController@update')->name('good.update');
	Route::get('/{category_id}/{type_id}/{distributor_id}/{sort}/{order}/{pagination}', 'GoodController@index');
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
});

Route::group(['prefix' => 'member'], function () {
	Route::get('/search/{member_id}', 'MemberController@search');
	Route::get('/searchByName/{name}', 'MemberController@searchByName');
	Route::get('/{member_id}/detail', 'MemberController@detail');
	Route::get('/{start_date}/{end_date}/{sort}/{order}/{pagination}', 'MemberController@index');
});

Route::group(['prefix' => 'voucher'], function () {
	Route::get('/searchByCode/{code}', 'VoucherController@searchByCode');
});

Route::group(['prefix' => 'other-payment'], function () {
	Route::get('/create', 'OtherPaymentController@create');
	Route::post('/store', 'OtherPaymentController@store')->name('other-payment.store');
	Route::get('/{other-payment_id}/detail', 'OtherPaymentController@detail');
	Route::get('/{start_date}/{end_date}/{pagination}', 'OtherPaymentController@index');
});

Route::group(['prefix' => 'other-transaction'], function () {
	Route::get('/create', 'OtherTransactionController@create');
	Route::post('/store', 'OtherTransactionController@store')->name('other-transaction.store');
	Route::get('/{other-transaction_id}/detail', 'OtherTransactionController@detail');
	Route::get('/{other_transaction_id}/print', 'OtherTransactionController@print')->middleware('toko.dokumen:journals,other_transaction_id');
	Route::get('/{start_date}/{end_date}/{pagination}', 'OtherTransactionController@index');
});

Route::group(['prefix' => 'transaction'], function () {
	Route::get('/create', 'TransactionController@create');
	Route::get('/createGpt', 'TransactionController@createGpt');
	Route::get('/createTouch', 'TransactionController@createTouch');
	Route::get('/createMobile', 'TransactionController@createMobile');
    Route::post('/store', 'TransactionController@store')->name('transaction.store');
    Route::post('/storeMoney', 'TransactionController@storeMoney')->name('transaction.storeMoney');
    Route::get('/resumeTotal/{start_date}/{end_date}', 'TransactionController@resumeTotal');
	Route::get('/{role}/{role_id}/{start_date}/{end_date}/{pagination}', 'TransactionController@index');
    Route::get('/{transaction_id}/detail', 'TransactionController@detail')->middleware('toko.dokumen:transactions,transaction_id');
    Route::get('/{transaction_id}/print', 'TransactionController@print')->middleware('toko.dokumen:transactions,transaction_id');
});

