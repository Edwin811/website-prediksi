<?php

namespace App\Models;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * MODEL (M dalam MVC)
 *
 * Meskipun aplikasi ini tidak memakai database SQL, di konsep MVC
 * bagian Model tetap bertugas mengelola data dan komunikasi ke sumber data
 * (dalam hal ini: API Python FastAPI yang membaca models_terbaik.pkl).
 */
class ForecastModel
{
    public const DEFAULT_LAST_DATE = '2026-08-23';

    private string $baseUrl;

    private int $timeout;

    public function __construct()
    {
        // Ambil alamat & batas waktu tunggu API Python dari file config/services.php
        $this->baseUrl = rtrim((string) config('services.forecast_service.url'), '/');
        $this->timeout = (int) config('services.forecast_service.timeout', 30);
    }

    /**
     * Mengambil informasi model (tanggal data terakhir & daftar 7 target) dari FastAPI.
     */
    public function getMeta(): array
    {
        try {
            $res = Http::timeout(5)->acceptJson()->get("{$this->baseUrl}/meta");

            if ($res->successful()) {
                return $res->json() ?? [];
            }

            return [
                'end_date' => self::DEFAULT_LAST_DATE,
                'targets' => [],
                'error' => $res->json('detail') ?? 'Forecast Service mengembalikan error.',
            ];
        } catch (ConnectionException) {
            return [
                'end_date' => self::DEFAULT_LAST_DATE,
                'targets' => [],
                'error' => "Forecast Service belum aktif di {$this->baseUrl}. Jalankan Python terlebih dahulu.",
            ];
        }
    }

    /**
     * Mengirim rentang tanggal ke FastAPI untuk menghitung prediksi penjualan.
     *
     * @return array{ok: bool, status: int, data?: array, message?: string}
     */
    public function predict(string $startDate, string $endDate): array
    {
        try {
            $res = Http::timeout($this->timeout)
                ->acceptJson()
                ->post("{$this->baseUrl}/predict", [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'holidays' => [],
                ]);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'status' => 503,
                'message' => "Tidak dapat terhubung ke Forecast Service di {$this->baseUrl}.",
            ];
        }

        if ($res->failed()) {
            return [
                'ok' => false,
                'status' => $res->status(),
                'message' => $res->json('detail') ?? $res->json('message') ?? 'Gagal memproses prediksi.',
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'data' => $res->json() ?? [],
        ];
    }
}
