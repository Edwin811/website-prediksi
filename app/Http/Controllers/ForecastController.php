<?php

namespace App\Http\Controllers;

use App\Models\ForecastModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * CONTROLLER (C dalam MVC)
 *
 * Tugas Controller hanya sebagai pengatur alur:
 * 1. Menerima permintaan dari browser/user.
 * 2. Memvalidasi input tanggal.
 * 3. Meminta data ke Model (ForecastModel).
 * 4. Mengirim hasilnya ke View (halaman Blade) atau sebagai JSON.
 */
class ForecastController extends Controller
{
    public function __construct(private ForecastModel $forecastModel)
    {
    }

    /**
     * Menampilkan halaman utama website prediksi (GET /).
     */
    public function index(): View
    {
        // Minta info model ke Model
        $meta = $this->forecastModel->getMeta();
        $lastDate = $meta['end_date'] ?? ForecastModel::DEFAULT_LAST_DATE;

        // Kirim data ke View (resources/views/forecast/index.blade.php)
        return view('forecast.index', [
            'meta' => $meta,
            'lastDate' => $lastDate,
            'defaultStart' => Carbon::parse($lastDate)->addDay()->toDateString(),
            'defaultEnd' => Carbon::parse($lastDate)->addDays(30)->toDateString(),
            'serviceError' => $meta['error'] ?? null,
            'result' => null,
        ]);
    }

    /**
     * Memproses form prediksi dari user (POST /predict).
     */
    public function predict(Request $request): JsonResponse|View
    {
        $meta = $this->forecastModel->getMeta();
        $lastDate = $meta['end_date'] ?? ForecastModel::DEFAULT_LAST_DATE;

        // 1. Validasi tanggal yang diisi user
        $validated = $request->validate([
            'start_date' => ['required', 'date', 'after:'.$lastDate],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ], [
            'start_date.after' => "Tanggal mulai harus setelah {$lastDate}.",
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);

        // 2. Panggil Model untuk menghitung prediksi ke API Python
        $response = $this->forecastModel->predict(
            $validated['start_date'],
            $validated['end_date']
        );

        // 3. Jika gagal, tampilkan pesan error
        if (! $response['ok']) {
            return $request->expectsJson()
                ? response()->json(['message' => $response['message']], $response['status'])
                : view('forecast.index', [
                    'meta' => $meta,
                    'lastDate' => $lastDate,
                    'defaultStart' => $validated['start_date'],
                    'defaultEnd' => $validated['end_date'],
                    'serviceError' => $response['message'],
                    'result' => null,
                ]);
        }

        // 4. Jika berhasil, kirim hasil ke browser (JSON untuk AJAX, atau View untuk form biasa)
        return $request->expectsJson()
            ? response()->json($response['data'])
            : view('forecast.index', [
                'meta' => $meta,
                'lastDate' => $lastDate,
                'defaultStart' => $validated['start_date'],
                'defaultEnd' => $validated['end_date'],
                'serviceError' => null,
                'result' => $response['data'],
            ]);
    }
}
