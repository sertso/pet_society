<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Public legal pages: the Privacy Policy URL for Google Play and AdMob, and the web page
// where players can ask for their account to be deleted (Play data deletion policy).
// Static pages: no session, cookies or CSRF, so visiting them sets no cookie.
Route::withoutMiddleware('web')->group(function () {
    Route::view('/privacy', 'legal.privacy')->name('privacy');
    Route::view('/delete-account', 'legal.delete-account')->name('delete-account');

    // Short link for testers' phones: opening it downloads the newest APK straight away.
    Route::get('/download', fn () => redirect()->away(config('porchlings.download.apk_url')))->name('download');
});
