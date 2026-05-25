

import os
import pickle
import json
import numpy as np
import pandas as pd
from flask import Flask, request, jsonify

app     = Flask(__name__)
MODEL   = None
SCALER  = None
META    = None
FEATURES = ["nilai_rata2", "kehadiran_pct", "tugas_selesai", "ujian_akhir"]

# ──────────────────────────────────────────────
# Load model saat startup
# ──────────────────────────────────────────────
def load_model():
    global MODEL, SCALER, META
    model_path = "model/model.pkl"
    meta_path  = "model/metadata.json"

    if not os.path.exists(model_path):
        print("⚠  model/model.pkl tidak ditemukan. Jalankan train_model.py terlebih dahulu.")
        return False

    with open(model_path, "rb") as f:
        bundle  = pickle.load(f)
        MODEL   = bundle["model"]
        SCALER  = bundle["scaler"]

    if os.path.exists(meta_path):
        with open(meta_path) as f:
            META = json.load(f)

    print("✅ Model berhasil dimuat.")
    return True

# ──────────────────────────────────────────────
# Helper
# ──────────────────────────────────────────────
def validate_input(data: dict):
    """Validasi dan ekstrak fitur dari JSON input."""
    errors = []
    values = []

    rules = {
        "nilai_rata2"   : (0, 100,  "Nilai rata-rata (0–100)"),
        "kehadiran_pct" : (0, 100,  "Kehadiran dalam persen (0–100)"),
        "tugas_selesai" : (0, 20,   "Jumlah tugas selesai (0–20)"),
        "ujian_akhir"   : (0, 100,  "Nilai ujian akhir (0–100)"),
    }

    for key, (lo, hi, desc) in rules.items():
        if key not in data:
            errors.append(f"Field '{key}' wajib diisi ({desc})")
            continue
        try:
            v = float(data[key])
        except (TypeError, ValueError):
            errors.append(f"Field '{key}' harus berupa angka")
            continue
        if not (lo <= v <= hi):
            errors.append(f"Field '{key}' harus dalam rentang {lo}–{hi}, diterima: {v}")
            continue
        values.append(v)

    return errors, values

def predict_single(values: list):
    avg, att, task, exam = values

    # =========================
    # 🏫 SKL WAJIB (filter utama)
    # =========================
    if avg < 70 or exam < 70 or att < 75 or task < 14:
        return 0.0, 0

    # =========================
    # 🤖 ML MODEL
    # =========================
    X  = np.array(values).reshape(1, -1)
    Xs = SCALER.transform(X)

    prob = float(MODEL.predict_proba(Xs)[0][1])
    label = int(MODEL.predict(Xs)[0])

    # =========================
    # ⚖️ SOFT PENALTY (halus, bukan blok total)
    # =========================
    penalty = 0.0

    if avg < 75:
        penalty += 0.20
    if att < 85:
        penalty += 0.25
    if task < 18:
        penalty += 0.20
    if exam < 75:
        penalty += 0.15

    prob = max(0.0, prob - penalty)

    # update label final
    label = 1 if prob >= 0.5 else 0

    return prob, label

def interpret(prob, label, values):
    """Buat pesan & detail kontribusi fitur."""
    status = "Naik Kelas" if label == 1 else "Tidak Naik Kelas"
    catatan = []

    avg, att, task, exam = values
    if avg < 60:   catatan.append("Nilai rata-rata di bawah KKM (60)")
    if att < 75:   catatan.append("Kehadiran kurang dari 75%")
    if task < 10:  catatan.append("Tugas selesai sangat sedikit (<10)")
    if exam < 60:  catatan.append("Nilai ujian akhir di bawah KKM (60)")

    saran = []
    if label == 0:
        if avg < 70:  saran.append("Tingkatkan nilai rata-rata minimal ke 70")
        if att < 80:  saran.append("Usahakan kehadiran minimal 80%")
        if task < 14: saran.append("Selesaikan lebih banyak tugas (target ≥14)")
        if exam < 70: saran.append("Fokus persiapan ujian akhir")

    return {
        "status"         : status,
        "probabilitas"   : round(prob * 100, 2),
        "keyakinan"      : "Tinggi" if abs(prob - 0.5) > 0.3 else "Sedang" if abs(prob - 0.5) > 0.15 else "Rendah",
        "catatan_risiko" : catatan,
        "rekomendasi"    : saran,
    }

# ──────────────────────────────────────────────
# Routes
# ──────────────────────────────────────────────
@app.route("/", methods=["GET"])
def index():
    return jsonify({
        "nama_api"  : "Prediksi Kenaikan Kelas Siswa — ML API",
        "versi"     : "1.0.0",
        "endpoints" : {
            "GET  /health"          : "Status server dan model",
            "POST /predict"         : "Prediksi satu siswa",
            "POST /predict/batch"   : "Prediksi banyak siswa (array)",
            "GET  /model/info"      : "Metadata dan metrik model",
            "GET  /data/stats"      : "Statistik dataset",
        },
        "input_fields": {
            "nilai_rata2"   : "float, 0–100",
            "kehadiran_pct" : "float, 0–100",
            "tugas_selesai" : "int,   0–20",
            "ujian_akhir"   : "float, 0–100",
        }
    })

@app.route("/health", methods=["GET"])
def health():
    return jsonify({
        "status" : "ok" if MODEL is not None else "model_not_loaded",
        "model"  : "LogisticRegression",
        "ready"  : MODEL is not None,
    })

@app.route("/predict", methods=["POST"])
def predict():
    if MODEL is None:
        return jsonify({"error": "Model belum dimuat. Jalankan train_model.py"}), 503

    data = request.get_json(silent=True)
    if not data:
        return jsonify({"error": "Body JSON diperlukan"}), 400

    errors, values = validate_input(data)
    if errors:
        return jsonify({"error": "Input tidak valid", "detail": errors}), 422

    prob, label = predict_single(values)
    result      = interpret(prob, label, values)

    return jsonify({
        "input"  : {
            "nilai_rata2"   : values[0],
            "kehadiran_pct" : values[1],
            "tugas_selesai" : values[2],
            "ujian_akhir"   : values[3],
        },
        "prediksi": result,
    })

@app.route("/predict/batch", methods=["POST"])
def predict_batch():
    if MODEL is None:
        return jsonify({"error": "Model belum dimuat"}), 503

    data = request.get_json(silent=True)
    if not data or not isinstance(data, list):
        return jsonify({"error": "Kirim array JSON: [{...}, {...}]"}), 400
    if len(data) > 500:
        return jsonify({"error": "Maksimal 500 siswa per request"}), 400

    results = []
    for i, item in enumerate(data):
        errors, values = validate_input(item)
        if errors:
            results.append({"index": i, "error": errors})
            continue
        prob, label = predict_single(values)
        r = interpret(prob, label, values)
        results.append({
            "index"   : i,
            "nama"    : item.get("nama", f"Siswa-{i+1}"),
            "input"   : dict(zip(FEATURES, values)),
            "prediksi": r,
        })

    naik   = sum(1 for r in results if "prediksi" in r and r["prediksi"]["status"] == "Naik Kelas")
    tidak  = sum(1 for r in results if "prediksi" in r and r["prediksi"]["status"] == "Tidak Naik Kelas")

    return jsonify({
        "total"  : len(data),
        "ringkasan": {"naik_kelas": naik, "tidak_naik": tidak},
        "hasil"  : results,
    })

@app.route("/model/info", methods=["GET"])
def model_info():
    if META is None:
        return jsonify({"error": "Metadata model tidak ditemukan"}), 404
    return jsonify(META)

@app.route("/data/stats", methods=["GET"])
def data_stats():
    try:
        df = pd.read_csv("siswa.csv")
    except FileNotFoundError:
        return jsonify({"error": "data/siswa.csv tidak ditemukan"}), 404

    total     = len(df)
    naik      = int(df["status"].sum())
    tidak     = total - naik
    desc      = df[FEATURES].describe().round(2).to_dict()

    return jsonify({
        "total_siswa"       : total,
        "distribusi_label"  : {
            "naik_kelas" : naik,
            "tidak_naik" : tidak,
            "pct_naik"   : round(naik/total*100, 1),
        },
        "statistik_fitur"   : desc,
    })

# ──────────────────────────────────────────────
# Main
# ──────────────────────────────────────────────
if __name__ == "__main__":
    print("=" * 50)
    print("  ML API — Prediksi Kenaikan Kelas Siswa")
    print("=" * 50)
    load_model()
    print("\n🌐 API berjalan di http://localhost:5000\n")
    app.run(debug=True, host="0.0.0.0", port=5000)
