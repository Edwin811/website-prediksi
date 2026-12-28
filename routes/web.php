<?php

use App\Http\Controllers\ForecastController;
use Illuminate\Support\Facades\Route;

// Halaman utama: menampilkan form prediksi dan grafik
Route::get('/', [ForecastController::class, 'index'])->name('forecast.index');

// Endpoint untuk memproses permintaan prediksi dari form
Route::post('/predict', [ForecastController::class, 'predict'])->name('forecast.predict');
