"""
generate_data.py
Membuat dataset simulasi 1000 siswa secara random dan menyimpan ke data/siswa.csv
"""

import pandas as pd
import numpy as np

np.random.seed(42)
N = 1000

nama_depan = [
    "Andi","Budi","Citra","Dian","Eko","Fitri","Gilang","Hani","Irfan","Joko",
    "Kartika","Lutfi","Maya","Nanda","Oka","Putri","Qori","Rizki","Sari","Taufik",
    "Umi","Vino","Wanda","Xander","Yuni","Zahra","Agus","Bella","Chandra","Dewi",
    "Fahmi","Gita","Hendra","Indah","Jefri","Karina","Lendra","Mira","Novan","Okta",
    "Pandu","Rina","Surya","Tari","Udin","Vera","Wahyu","Xenia","Yoga","Zara",
    "Aditya","Bagas","Clara","Dafa","Elsa","Fauzan","Grace","Hafiz","Intan","Jihan"
]
nama_belakang = [
    "Saputra","Santoso","Dewi","Purnama","Prasetyo","Handayani","Ramadhan","Kusuma",
    "Maulana","Widodo","Sari","Ardianto","Indah","Putra","Wijaya","Rahayu","Nasution",
    "Ananda","Wulandari","Hidayat","Kalsum","Pratama","Permata","Pratama","Astuti",
    "Fatimah","Hermawan","Safitri","Yoga","Lestari","Nugroho","Cahyani","Setiawan",
    "Kartini","Darmawan","Utami","Susilo","Anggraini","Kurniawan","Maharani"
]

def generate_nama():
    return f"{np.random.choice(nama_depan)} {np.random.choice(nama_belakang)}"

# Generate fitur dengan distribusi realistis
nilai_rata2  = np.clip(np.random.normal(70, 15, N), 0, 100).round(1)
kehadiran    = np.clip(np.random.normal(78, 14, N), 0, 100).round(1)
tugas_selesai = np.clip(np.random.normal(13, 4, N).round().astype(int), 0, 20)
ujian_akhir  = np.clip(nilai_rata2 + np.random.normal(0, 8, N), 0, 100).round(1)

# Tentukan label berdasarkan skor gabungan (logika realistis)
skor = (
    0.30 * nilai_rata2 +
    0.25 * kehadiran +
    0.20 * (tugas_selesai / 20 * 100) +
    0.25 * ujian_akhir
)
threshold = np.percentile(skor, 38)   # ~38% tidak naik
noise = np.random.normal(0, 3, N)
status = ((skor + noise) >= threshold).astype(int)

nama_list = [generate_nama() for _ in range(N)]
id_list = [f"S{str(i+1).zfill(4)}" for i in range(N)]

df = pd.DataFrame({
    "id_siswa"      : id_list,
    "nama"          : nama_list,
    "nilai_rata2"   : nilai_rata2,
    "kehadiran_pct" : kehadiran,
    "tugas_selesai" : tugas_selesai,
    "ujian_akhir"   : ujian_akhir,
    "status"        : status            # 1 = Naik Kelas, 0 = Tidak Naik
})

df.to_csv("data/siswa.csv", index=False)
print(f"✅ Dataset berhasil dibuat: data/siswa.csv")
print(f"   Total siswa  : {len(df)}")
print(f"   Naik Kelas   : {df['status'].sum()} ({df['status'].mean()*100:.1f}%)")
print(f"   Tidak Naik   : {(df['status']==0).sum()} ({(df['status']==0).mean()*100:.1f}%)")
print(f"\nPreview 5 baris pertama:")
print(df.head().to_string(index=False))
