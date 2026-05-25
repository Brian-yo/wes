
import os
import pickle
import json
import pandas as pd
import numpy as np
from sklearn.model_selection import train_test_split, cross_val_score
from sklearn.preprocessing import StandardScaler
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (
    accuracy_score, precision_score, recall_score, f1_score,
    confusion_matrix, classification_report, roc_auc_score
)

FEATURES  = ["nilai_rata2", "kehadiran_pct", "tugas_selesai", "ujian_akhir"]
TARGET    = "status"
DATA_PATH = "siswa.csv"
MODEL_DIR = "model"

def load_data():
    print("📂 Memuat dataset...")
    df = pd.read_csv(DATA_PATH)
    print(f"   Baris: {len(df)} | Kolom: {list(df.columns)}")
    print(f"   Distribusi label — Naik: {df[TARGET].sum()} | Tidak: {(df[TARGET]==0).sum()}")
    return df

def preprocess(df):
    print("\n🔧 Preprocessing...")
    # Cek missing values
    missing = df[FEATURES + [TARGET]].isnull().sum()
    if missing.any():
        print(f"   ⚠ Missing values ditemukan:\n{missing[missing>0]}")
        df = df.dropna(subset=FEATURES + [TARGET])
        print(f"   → Setelah drop NA: {len(df)} baris")
    else:
        print("   ✓ Tidak ada missing values")

    X = df[FEATURES].values
    y = df[TARGET].values
    return X, y, df

def train(X, y):
    print("\n🏋️  Melatih model...")
    # Split data: 80% train, 20% test
    X_train, X_test, y_train, y_test = train_test_split(
        X, y, test_size=0.2, random_state=42, stratify=y
    )
    print(f"   Train: {len(X_train)} | Test: {len(X_test)}")

    # Normalisasi fitur
    scaler = StandardScaler()
    X_train_sc = scaler.fit_transform(X_train)
    X_test_sc  = scaler.transform(X_test)

    # Latih model
    model = LogisticRegression(max_iter=1000, random_state=42)
    model.fit(X_train_sc, y_train)

    # Evaluasi pada test set
    y_pred     = model.predict(X_test_sc)
    y_prob     = model.predict_proba(X_test_sc)[:, 1]

    acc   = accuracy_score(y_test, y_pred)
    prec  = precision_score(y_test, y_pred)
    rec   = recall_score(y_test, y_pred)
    f1    = f1_score(y_test, y_pred)
    auc   = roc_auc_score(y_test, y_prob)
    cm    = confusion_matrix(y_test, y_pred).tolist()

    # Cross-validation (5-fold)
    X_sc_all = scaler.transform(X)
    cv_scores = cross_val_score(model, X_sc_all, y, cv=5, scoring='accuracy')

    print(f"\n📊 Hasil Evaluasi:")
    print(f"   Akurasi      : {acc*100:.2f}%")
    print(f"   Presisi      : {prec*100:.2f}%")
    print(f"   Recall       : {rec*100:.2f}%")
    print(f"   F1 Score     : {f1*100:.2f}%")
    print(f"   AUC-ROC      : {auc:.4f}")
    print(f"   CV (5-fold)  : {cv_scores.mean()*100:.2f}% ± {cv_scores.std()*100:.2f}%")
    print(f"\n   Confusion Matrix:")
    print(f"   [[TN={cm[0][0]}  FP={cm[0][1]}]")
    print(f"    [FN={cm[1][0]}  TP={cm[1][1]}]]")
    print(f"\n{classification_report(y_test, y_pred, target_names=['Tidak Naik','Naik Kelas'])}")

    # Koefisien fitur
    coef = dict(zip(FEATURES, model.coef_[0].round(4).tolist()))
    print("   Koefisien fitur:")
    for k, v in sorted(coef.items(), key=lambda x: abs(x[1]), reverse=True):
        bar = "█" * int(abs(v) * 10)
        print(f"   {k:20s}: {v:+.4f}  {bar}")

    return {
        "model"  : model,
        "scaler" : scaler,
        "metrics": {
            "accuracy" : round(acc, 4),
            "precision": round(prec, 4),
            "recall"   : round(rec, 4),
            "f1_score" : round(f1, 4),
            "auc_roc"  : round(auc, 4),
            "cv_mean"  : round(float(cv_scores.mean()), 4),
            "cv_std"   : round(float(cv_scores.std()), 4),
            "confusion_matrix": cm,
            "train_size": int(len(X_train)),
            "test_size" : int(len(X_test)),
        },
        "coefficients": coef,
        "intercept"   : round(float(model.intercept_[0]), 4),
        "features"    : FEATURES,
    }

def save_model(result):
    os.makedirs(MODEL_DIR, exist_ok=True)

    # Simpan model + scaler dalam satu file pickle
    with open(f"{MODEL_DIR}/model.pkl", "wb") as f:
        pickle.dump({"model": result["model"], "scaler": result["scaler"]}, f)

    # Simpan metadata evaluasi sebagai JSON
    meta = {k: v for k, v in result.items() if k not in ("model", "scaler")}
    with open(f"{MODEL_DIR}/metadata.json", "w") as f:
        json.dump(meta, f, indent=2)

    print(f"\n💾 Model tersimpan:")
    print(f"   model/model.pkl      — model + scaler")
    print(f"   model/metadata.json  — metrik evaluasi & koefisien")

def main():
    print("=" * 55)
    print("  TRAIN MODEL — Prediksi Kenaikan Kelas Siswa")
    print("=" * 55)
    df        = load_data()
    X, y, _  = preprocess(df)
    result    = train(X, y)
    save_model(result)
    print("\n✅ Training selesai!")

if __name__ == "__main__":
    main()
