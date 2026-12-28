from contextlib import asynccontextmanager
from datetime import date, timedelta
from pathlib import Path
import pickle

from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
import numpy as np
from pydantic import BaseModel, Field
import uvicorn

# Lokasi file model hasil training dari Colab
MODEL_PATH = Path(__file__).resolve().parent / "models" / "models_terbaik.pkl"

# Daftar 7 target penjualan yang diprediksi
TARGETS = ["total_order", "quantity", "top-1", "top-2", "top-3", "top-4", "top-5"]

# Variabel global untuk menyimpan model di memori agar tidak perlu load ulang setiap request
bundle = None
last_date: date | None = None
load_error: str | None = None


def load_models() -> None:
    """Membaca file .pkl sekali saat server Python pertama kali dijalankan."""
    global bundle, last_date, load_error
    try:
        with MODEL_PATH.open("rb") as f:
            bundle = pickle.load(f)
        last_date = date.fromisoformat(str(bundle[TARGETS[0]]["end_date"]))
        load_error = None
    except ModuleNotFoundError as e:
        # Pesan error yang jelas jika NumPy di komputer lokal masih versi 1.x (model butuh NumPy 2.x)
        load_error = f"Versi NumPy tidak cocok ({np.__version__}): {e}. Gunakan NumPy 2.x."
    except Exception as e:
        load_error = f"Gagal memuat {MODEL_PATH.name}: {type(e).__name__}: {e}"


@asynccontextmanager
async def lifespan(_: FastAPI):
    # Otomatis load model saat aplikasi FastAPI menyala
    load_models()
    yield


app = FastAPI(title="Toko Edwinsantosoo Forecast API", lifespan=lifespan)

# Izinkan akses dari browser/Laravel lokal
app.add_middleware(CORSMiddleware, allow_origins=["*"], allow_methods=["*"], allow_headers=["*"])


class PredictRequest(BaseModel):
    """Format data JSON yang diterima oleh endpoint POST /predict."""
    start_date: date
    end_date: date
    holidays: list[str] = Field(default_factory=list)


def get_bundle():
    """Memastikan model sudah berhasil dimuat sebelum dipakai prediksi."""
    if load_error or bundle is None or last_date is None:
        raise HTTPException(status_code=503, detail=load_error or "Model belum dimuat.")
    return bundle, last_date


@app.get("/health")
def health():
    """Cek apakah server Python hidup dan model sudah siap."""
    return {
        "status": "error" if load_error else "ok",
        "model_loaded": bundle is not None,
        "last_date": str(last_date),
        "error": load_error,
    }


@app.get("/meta")
def meta():
    """Mengembalikan informasi tanggal terakhir model dan daftar 7 target."""
    b, ld = get_bundle()
    return {
        "end_date": ld.isoformat(),
        "targets": [{k: v for k, v in b[key].items() if k != "model"} | {"key": key} for key in TARGETS],
    }


@app.post("/predict")
def predict(req: PredictRequest):
    """Menghitung prediksi harian dari tanggal terakhir model sampai tanggal akhir pilihan user."""
    b, ld = get_bundle()

    # Validasi urutan tanggal
    if req.end_date < req.start_date:
        raise HTTPException(status_code=422, detail="end_date harus >= start_date.")
    if req.start_date <= ld or req.end_date <= ld:
        raise HTTPException(status_code=422, detail=f"Tanggal prediksi harus setelah {ld.isoformat()}.")

    # Hitung berapa hari ke depan yang harus diprediksi (recursive bridge dari last_date + 1)
    steps = (req.end_date - ld).days
    dates = [ld + timedelta(days=i) for i in range(1, steps + 1)]
    holidays = set(req.holidays)

    # Jalankan prediksi untuk masing-masing dari 7 target
    preds = {}
    for key in TARGETS:
        model = b[key]["model"]
        k_exog = getattr(getattr(model, "model", None), "k_exog", 0) or 0

        if k_exog > 0:
            # Target ARIMAX butuh fitur tambahan (exog) sesuai jumlah hari yang diprediksi
            if key == "total_order":
                # Tanggal kembar aktif jika tanggal == bulan dan bulan <= 8 (contoh: 8/8)
                exog = np.array([[1.0 if (d.day == d.month and d.month <= 8) else 0.0] for d in dates])
            elif key == "top-2":
                # Hari libur bernilai 1 jika tanggal ada di daftar holidays, selain itu 0
                exog = np.array([[1.0 if d.isoformat() in holidays else 0.0] for d in dates])
            else:
                exog = np.zeros((steps, k_exog))
            y = model.forecast(steps=steps, exog=exog)
        else:
            # Target ARIMA / SARIMA biasa tanpa fitur tambahan
            y = model.forecast(steps=steps)

        # Pastikan tidak ada angka prediksi negatif (minimal 0)
        preds[key] = np.clip(np.asarray(y, dtype=float), 0.0, None)

    # Ambil hanya tanggal yang diminta user [start_date, end_date] lalu jumlahkan totalnya
    daily = []
    summary = {key: 0.0 for key in TARGETS}
    for i, d in enumerate(dates):
        if req.start_date <= d <= req.end_date:
            row = {"date": d.isoformat()}
            for key in TARGETS:
                val = float(preds[key][i])
                row[key] = val
                summary[key] += val
            daily.append(row)

    return {
        "meta": {
            "last_date": ld.isoformat(),
            "start_date": req.start_date.isoformat(),
            "end_date": req.end_date.isoformat(),
            "gap_days": (req.start_date - ld).days - 1,
        },
        "summary": summary,
        "daily": daily,
    }


if __name__ == "__main__":
    # Jalankan langsung dengan: forecast_service/.venv/bin/python forecast_service/main.py
    uvicorn.run(app, host="127.0.0.1", port=8001)
