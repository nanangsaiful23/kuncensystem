<?php

Route::get('/search/{query}', 'MainController@search');
Route::get('/searchGuzzle/{query}', 'MainController@searchGuzzle');
Route::get('image/{directory}/{url}', 'MainController@getImage');

// Pesan harga harian untuk grup WA, tanpa login (Barang > Broadcast Harga WA).
Route::get('/harga-wa', 'HargaWaController@halaman')->middleware(\App\Http\Middleware\ChatbotToko::class);

Route::group(['prefix' => 'admin'], function () {
  Route::get('/login', 'Admin\Auth\LoginController@showLoginForm')->name('admin.login');
  Route::post('/login', 'Admin\Auth\LoginController@login');
  Route::post('/logout', 'Admin\Auth\LoginController@logout')->name('admin.logout');

  // Tidak ada pendaftaran mandiri: akun admin dibuat oleh pengelola, bukan lewat halaman publik.

  Route::post('/password/email', 'Admin\Auth\ForgotPasswordController@sendResetLinkEmail')->name('admin.password.request');
  Route::post('/password/reset', 'Admin\Auth\ResetPasswordController@reset')->name('admin.password.email');
  Route::get('/password/reset', 'Admin\Auth\ForgotPasswordController@showLinkRequestForm')->name('admin.password.reset');
  Route::get('/password/reset/{token}', 'Admin\Auth\ResetPasswordController@showResetForm');
});

Route::group(['prefix' => 'cashier'], function () {
  Route::get('/login', 'Cashier\Auth\LoginController@showLoginForm')->name('cashier.login');
  Route::post('/login', 'Cashier\Auth\LoginController@login');
  Route::post('/logout', 'Cashier\Auth\LoginController@logout')->name('cashier.logout');

  // Tidak ada pendaftaran mandiri: akun kasir dibuat oleh pengelola, bukan lewat halaman publik.

  Route::post('/password/email', 'Cashier\Auth\ForgotPasswordController@sendResetLinkEmail')->name('cashier.password.request');
  Route::post('/password/reset', 'Cashier\Auth\ResetPasswordController@reset')->name('cashier.password.email');
  Route::get('/password/reset', 'Cashier\Auth\ForgotPasswordController@showLinkRequestForm')->name('cashier.password.reset');
  Route::get('/password/reset/{token}', 'Cashier\Auth\ResetPasswordController@showResetForm');
});
