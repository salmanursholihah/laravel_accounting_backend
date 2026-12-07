<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
| Seluruh antarmuka web adalah panel Blade di /panel/* (sesi). SPA lama (/app) sudah dihapus: alamat /app dan
| turunannya dialihkan ke /panel supaya tautan atau bookmark lama tetap bekerja. Data untuk aplikasi Flutter
| dan toko online tetap lewat API /api/v1.
*/

Route::get('/', \App\Http\Controllers\Web\LandingController::class)->name('landing');
Route::redirect('/app/{any?}', '/panel')->where('any', '.*');

require __DIR__.'/panel.php';
