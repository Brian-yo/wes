<?php
/**
 * index.php
 * Antarmuka web untuk Prediksi Kenaikan Kelas Siswa
 * Berkomunikasi dengan api.py (Flask) yang berjalan di port 5000
 *
 * Cara pakai:
 *   1. Jalankan API dulu: python api.py
 *   2. Jalankan PHP:      php -S localhost:8000
 *   3. Buka browser:      http://localhost:8000
 */

define('API_BASE', 'http://localhost:5000');

// ─── Helper: curl ke Flask API ───────────────────────────────────────────────
function api_get(string $path): array {
    $ch = curl_init(API_BASE . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($err) return ['_error' => $err];
    return json_decode($body, true) ?? ['_error' => 'JSON parse error'];
}

function api_post(string $path, array $payload): array {
    $ch = curl_init(API_BASE . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 8,
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($err) return ['_error' => $err];
    return json_decode($body, true) ?? ['_error' => 'JSON parse error'];
}

// ─── Ambil data awal ─────────────────────────────────────────────────────────
$health     = api_get('/health');
$modelInfo  = api_get('/model/info');
$dataStats  = api_get('/data/stats');
$apiOnline  = !isset($health['_error']) && ($health['status'] ?? '') === 'ok';

// ─── Proses form prediksi ────────────────────────────────────────────────────
$predResult = null;
$predError  = null;
$formData   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'predict_single') {
        $formData = [
            'nama'          => trim($_POST['nama'] ?? ''),
            'nilai_rata2'   => $_POST['nilai_rata2']   ?? '',
            'kehadiran_pct' => $_POST['kehadiran_pct'] ?? '',
            'tugas_selesai' => $_POST['tugas_selesai'] ?? '',
            'ujian_akhir'   => $_POST['ujian_akhir']   ?? '',
        ];
        $payload = [
            'nilai_rata2'   => (float)$formData['nilai_rata2'],
            'kehadiran_pct' => (float)$formData['kehadiran_pct'],
            'tugas_selesai' => (int)$formData['tugas_selesai'],
            'ujian_akhir'   => (float)$formData['ujian_akhir'],
        ];
        $resp = api_post('/predict', $payload);
        if (isset($resp['_error'])) {
            $predError = 'Tidak dapat terhubung ke API: ' . $resp['_error'];
        } elseif (isset($resp['error'])) {
            $predError = $resp['error'] . (isset($resp['detail']) ? ': ' . implode(', ', $resp['detail']) : '');
        } else {
            $predResult = $resp;
            $predResult['nama'] = $formData['nama'] ?: 'Siswa';
        }
    }
}

// ─── Helpers tampilan ────────────────────────────────────────────────────────
function pct(float $v, int $dec = 1): string { return number_format($v * 100, $dec) . '%'; }
function fmt(float $v, int $dec = 1): string  { return number_format($v, $dec); }

$metrics = $modelInfo['metrics'] ?? [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Prediksi Kenaikan Kelas — ML System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
/* ── Reset & base ── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  --green-50:  #E1F5EE;
  --green-100: #9FE1CB;
  --green-500: #1D9E75;
  --green-700: #0F6E56;
  --green-900: #04342C;
  --red-50:    #FAECE7;
  --red-100:   #F5C4B3;
  --red-500:   #D85A30;
  --red-700:   #993C1D;
  --amber-50:  #FAEEDA;
  --amber-500: #BA7517;
  --blue-50:   #E6F1FB;
  --blue-500:  #185FA5;
  --gray-50:   #F7F6F2;
  --gray-100:  #EDEBE5;
  --gray-200:  #D3D1C7;
  --gray-400:  #888780;
  --gray-700:  #444441;
  --gray-900:  #1A1A18;
  --ff-display: 'DM Serif Display', Georgia, serif;
  --ff-body:    'DM Sans', system-ui, sans-serif;
  --radius-sm:  6px;
  --radius-md:  10px;
  --radius-lg:  16px;
  --radius-xl:  24px;
  --shadow-sm:  0 1px 3px rgba(0,0,0,.07), 0 1px 2px rgba(0,0,0,.05);
  --shadow-md:  0 4px 12px rgba(0,0,0,.08), 0 2px 4px rgba(0,0,0,.05);
  --shadow-lg:  0 12px 32px rgba(0,0,0,.10), 0 4px 8px rgba(0,0,0,.06);
}

html { scroll-behavior: smooth; }

body {
  font-family: var(--ff-body);
  background: var(--gray-50);
  color: var(--gray-900);
  min-height: 100vh;
  line-height: 1.6;
}

/* ── Layout ── */
.topbar {
  background: var(--gray-900);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 2rem;
  height: 56px;
  position: sticky;
  top: 0;
  z-index: 100;
}
.topbar-brand {
  font-family: var(--ff-display);
  font-size: 1.05rem;
  letter-spacing: .01em;
  color: #fff;
}
.topbar-brand span { color: var(--green-100); }
.status-dot {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: .78rem;
  font-weight: 500;
  color: var(--gray-200);
}
.dot {
  width: 8px; height: 8px;
  border-radius: 50%;
  background: var(--gray-400);
  flex-shrink: 0;
}
.dot.online  { background: #5DCAA5; box-shadow: 0 0 0 3px rgba(93,202,165,.25); animation: pulse 2s infinite; }
.dot.offline { background: #F09595; }
@keyframes pulse { 0%,100%{ box-shadow: 0 0 0 3px rgba(93,202,165,.25); } 50%{ box-shadow: 0 0 0 6px rgba(93,202,165,.10); } }

.hero {
  background: var(--gray-900);
  color: #fff;
  padding: 3.5rem 2rem 5rem;
  text-align: center;
  position: relative;
  overflow: hidden;
}
.hero::before {
  content: '';
  position: absolute; inset: 0;
  background: radial-gradient(ellipse 60% 80% at 50% 120%, rgba(29,158,117,.35) 0%, transparent 70%);
  pointer-events: none;
}
.hero-eyebrow {
  display: inline-block;
  font-size: .72rem;
  font-weight: 600;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: var(--green-100);
  background: rgba(255,255,255,.06);
  border: 1px solid rgba(255,255,255,.1);
  border-radius: 99px;
  padding: 4px 14px;
  margin-bottom: 1.2rem;
}
.hero h1 {
  font-family: var(--ff-display);
  font-size: clamp(2rem, 4vw, 3rem);
  line-height: 1.15;
  margin-bottom: .75rem;
  position: relative;
}
.hero h1 em { color: var(--green-100); font-style: italic; }
.hero-sub {
  font-size: 1rem;
  color: var(--gray-200);
  max-width: 480px;
  margin: 0 auto;
  position: relative;
}

.main { max-width: 1100px; margin: 0 auto; padding: 2.5rem 1.5rem 4rem; }

/* ── Metric strip ── */
.metric-strip {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 12px;
  margin: -2.5rem 0 2.5rem;
}
.metric-card {
  background: #fff;
  border-radius: var(--radius-lg);
  padding: 1.25rem 1.5rem;
  box-shadow: var(--shadow-md);
  border: 1px solid var(--gray-100);
}
.metric-card-label {
  font-size: .72rem;
  font-weight: 600;
  letter-spacing: .08em;
  text-transform: uppercase;
  color: var(--gray-400);
  margin-bottom: 6px;
}
.metric-card-value {
  font-family: var(--ff-display);
  font-size: 2rem;
  color: var(--gray-900);
  line-height: 1;
}
.metric-card-value.green { color: var(--green-500); }
.metric-card-sub { font-size: .75rem; color: var(--gray-400); margin-top: 4px; }

/* ── Grid ── */
.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
@media(max-width: 720px) { .grid-2 { grid-template-columns: 1fr; } }

/* ── Card ── */
.card {
  background: #fff;
  border-radius: var(--radius-xl);
  padding: 1.75rem;
  box-shadow: var(--shadow-sm);
  border: 1px solid var(--gray-100);
}
.card-title {
  font-family: var(--ff-display);
  font-size: 1.2rem;
  color: var(--gray-900);
  margin-bottom: 1.25rem;
}
.card-section { font-size: .75rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--gray-400); margin-bottom: .6rem; }

/* ── Form ── */
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
@media(max-width: 500px){ .form-grid { grid-template-columns: 1fr; } }

.field { display: flex; flex-direction: column; gap: 6px; }
.field label { font-size: .82rem; font-weight: 600; color: var(--gray-700); }

.field input[type=text],
.field input[type=number] {
  padding: 10px 14px;
  border: 1.5px solid var(--gray-200);
  border-radius: var(--radius-md);
  font-size: .95rem;
  font-family: var(--ff-body);
  color: var(--gray-900);
  background: var(--gray-50);
  transition: border-color .15s, box-shadow .15s;
  width: 100%;
}
.field input:focus {
  outline: none;
  border-color: var(--green-500);
  box-shadow: 0 0 0 3px rgba(29,158,117,.12);
  background: #fff;
}

.range-wrap { display: flex; flex-direction: column; gap: 4px; }
.range-header { display: flex; justify-content: space-between; align-items: baseline; }
.range-header label { font-size: .82rem; font-weight: 600; color: var(--gray-700); }
.range-val {
  font-size: .95rem;
  font-weight: 600;
  color: var(--green-500);
  min-width: 44px;
  text-align: right;
}

input[type=range] {
  -webkit-appearance: none;
  appearance: none;
  width: 100%;
  height: 6px;
  border-radius: 99px;
  background: var(--gray-100);
  outline: none;
  cursor: pointer;
}
input[type=range]::-webkit-slider-thumb {
  -webkit-appearance: none;
  width: 18px; height: 18px;
  border-radius: 50%;
  background: var(--green-500);
  border: 3px solid #fff;
  box-shadow: 0 1px 4px rgba(0,0,0,.2);
  transition: transform .1s;
}
input[type=range]::-webkit-slider-thumb:hover { transform: scale(1.15); }

.field-hint { font-size: .72rem; color: var(--gray-400); }

.submit-btn {
  width: 100%;
  margin-top: 1.25rem;
  padding: 14px;
  background: var(--green-500);
  color: #fff;
  border: none;
  border-radius: var(--radius-md);
  font-size: 1rem;
  font-weight: 600;
  font-family: var(--ff-body);
  cursor: pointer;
  transition: background .15s, transform .1s;
  letter-spacing: .01em;
}
.submit-btn:hover { background: var(--green-700); }
.submit-btn:active { transform: scale(.98); }

/* ── Result box ── */
.result-box {
  margin-top: 1.5rem;
  border-radius: var(--radius-lg);
  padding: 1.5rem;
  border: 1.5px solid;
  animation: fadeIn .35s ease;
}
@keyframes fadeIn { from{ opacity:0; transform:translateY(8px); } to{ opacity:1; transform:translateY(0); } }
.result-box.naik   { background: var(--green-50); border-color: var(--green-100); }
.result-box.tidak  { background: var(--red-50);   border-color: var(--red-100);   }

.result-header { display: flex; align-items: center; gap: 1rem; margin-bottom: 1rem; }
.result-icon {
  width: 52px; height: 52px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 1.6rem;
  flex-shrink: 0;
}
.result-icon.naik  { background: rgba(29,158,117,.15); }
.result-icon.tidak { background: rgba(216,90,48,.12); }
.result-nama  { font-size: .8rem; color: var(--gray-400); margin-bottom: 2px; }
.result-title { font-family: var(--ff-display); font-size: 1.5rem; }
.result-title.naik  { color: var(--green-700); }
.result-title.tidak { color: var(--red-700); }
.result-prob  { margin-left: auto; text-align: right; }
.result-prob-num { font-family: var(--ff-display); font-size: 2rem; }
.result-prob-num.naik  { color: var(--green-500); }
.result-prob-num.tidak { color: var(--red-500); }
.result-prob-label { font-size: .72rem; color: var(--gray-400); }

.prob-bar-track { background: rgba(0,0,0,.07); border-radius: 99px; height: 8px; overflow: hidden; margin: .75rem 0 4px; }
.prob-bar-fill  { height: 100%; border-radius: 99px; transition: width .6s ease; }
.prob-bar-fill.naik  { background: var(--green-500); }
.prob-bar-fill.tidak { background: var(--red-500); }
.prob-bar-labels { display: flex; justify-content: space-between; font-size: .7rem; color: var(--gray-400); }

.feat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 1rem; }
.feat-item { background: rgba(255,255,255,.65); border-radius: var(--radius-sm); padding: 10px 12px; }
.feat-item-label { font-size: .7rem; color: var(--gray-400); margin-bottom: 2px; }
.feat-item-val   { font-size: .9rem; font-weight: 600; }

.catatan-list { margin-top: 1rem; display: flex; flex-direction: column; gap: 6px; }
.catatan-item {
  display: flex; align-items: flex-start; gap: 8px;
  font-size: .82rem; color: var(--red-700);
  background: rgba(255,255,255,.6);
  border-radius: var(--radius-sm);
  padding: 8px 10px;
}
.catatan-item::before { content: '⚠'; flex-shrink: 0; }

.saran-list { margin-top: 8px; display: flex; flex-direction: column; gap: 6px; }
.saran-item {
  display: flex; align-items: flex-start; gap: 8px;
  font-size: .82rem; color: var(--green-700);
  background: rgba(255,255,255,.6);
  border-radius: var(--radius-sm);
  padding: 8px 10px;
}
.saran-item::before { content: '→'; flex-shrink: 0; font-weight: 700; }

/* ── Model info ── */
.coef-row { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
.coef-label { font-size: .8rem; color: var(--gray-700); width: 140px; flex-shrink: 0; }
.coef-track { flex: 1; background: var(--gray-100); border-radius: 99px; height: 7px; overflow: hidden; }
.coef-fill  { height: 100%; border-radius: 99px; background: var(--green-500); }
.coef-val   { font-size: .8rem; font-weight: 600; color: var(--gray-700); width: 46px; text-align: right; }

.cm-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.cm-cell { border-radius: var(--radius-md); padding: 1rem; text-align: center; }
.cm-num  { font-family: var(--ff-display); font-size: 1.8rem; }
.cm-lbl  { font-size: .7rem; color: var(--gray-400); margin-top: 2px; }
.cm-tp, .cm-tn { background: var(--green-50); }
.cm-fp, .cm-fn { background: var(--red-50); }
.cm-num.tp, .cm-num.tn { color: var(--green-700); }
.cm-num.fp, .cm-num.fn { color: var(--red-700); }

.stat-row { display: grid; grid-template-columns: repeat(2,1fr); gap: 8px; margin-top: 1rem; }
.stat-chip { background: var(--gray-50); border-radius: var(--radius-md); padding: 12px; border: 1px solid var(--gray-100); }
.stat-chip-label { font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--gray-400); margin-bottom: 4px; }
.stat-chip-val   { font-size: 1.3rem; font-weight: 700; color: var(--gray-900); }

/* ── Dataset table ── */
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: .85rem; }
th { text-align: left; padding: 10px 12px; font-size: .72rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--gray-400); border-bottom: 1.5px solid var(--gray-100); white-space: nowrap; }
td { padding: 10px 12px; border-bottom: 1px solid var(--gray-100); color: var(--gray-700); }
tr:last-child td { border-bottom: none; }
tr:hover td { background: var(--gray-50); }

.badge {
  display: inline-block;
  padding: 3px 10px;
  border-radius: 99px;
  font-size: .72rem;
  font-weight: 600;
}
.badge.naik  { background: var(--green-50); color: var(--green-700); }
.badge.tidak { background: var(--red-50);   color: var(--red-700); }

/* ── Alert ── */
.alert {
  padding: 12px 16px;
  border-radius: var(--radius-md);
  font-size: .9rem;
  margin-bottom: 1rem;
}
.alert-warn   { background: var(--amber-50); border: 1px solid #FAC775; color: var(--amber-500); }
.alert-danger { background: var(--red-50);   border: 1px solid var(--red-100); color: var(--red-700); }

/* ── Footer ── */
footer {
  text-align: center;
  padding: 2rem;
  font-size: .8rem;
  color: var(--gray-400);
  border-top: 1px solid var(--gray-100);
  margin-top: 3rem;
}

/* ── Offline overlay ── */
.offline-banner {
  background: var(--red-50);
  border: 1px solid var(--red-100);
  border-radius: var(--radius-md);
  padding: 14px 18px;
  margin-bottom: 1.5rem;
  color: var(--red-700);
  font-size: .88rem;
}
.offline-banner code { background: rgba(0,0,0,.06); padding: 2px 7px; border-radius: 4px; font-size: .82rem; }

/* ── Mobile & Responsive ── */
@media (max-width: 900px) {
  .metric-strip { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 600px) {
  .topbar { padding: 0 1rem; }
  .hero { padding: 2rem 1rem 3.5rem; }
  .hero h1 { font-size: 1.6rem; }
  .hero-sub { font-size: .85rem; }
  .main { padding: 1rem .85rem 3rem; }
  .metric-strip { grid-template-columns: 1fr 1fr; margin: -1.75rem 0 1.25rem; gap: 8px; }
  .metric-card { padding: .9rem 1rem; }
  .metric-card-value { font-size: 1.5rem; }
  .metric-card-sub { font-size: .68rem; }
  .grid-2 { grid-template-columns: 1fr; gap: 1rem; }
  .card { padding: 1.1rem; }
  .card-title { font-size: 1rem; }
  .form-grid { grid-template-columns: 1fr; gap: .85rem; }
  input[type=range] { height: 8px; }
  input[type=range]::-webkit-slider-thumb { width: 26px; height: 26px; }
  .submit-btn { padding: 15px; font-size: 1rem; margin-top: 1rem; }
  .result-header { flex-wrap: wrap; gap: .6rem; }
  .result-icon { width: 40px; height: 40px; font-size: 1.2rem; }
  .result-title { font-size: 1.15rem; }
  .result-prob { margin-left: auto; }
  .result-prob-num { font-size: 1.5rem; }
  .cm-num { font-size: 1.3rem; }
  .cm-cell { padding: .65rem; }
  .coef-label { width: 95px; font-size: .74rem; }
  .stat-chip-val { font-size: 1rem; }
  .table-wrap { -webkit-overflow-scrolling: touch; }
  td, th { padding: 7px 9px; font-size: .78rem; }
  footer { padding: 1.25rem 1rem; font-size: .72rem; line-height: 1.8; }
  .offline-banner { font-size: .82rem; padding: 10px 12px; }
}
</style>
</head>
<body>

<!-- ── Topbar ── -->
<header class="topbar">
  <span class="topbar-brand">EduML <span>Predict</span></span>
  <span class="status-dot">
    <span class="dot <?= $apiOnline ? 'online' : 'offline' ?>"></span>
    API <?= $apiOnline ? 'Online' : 'Offline' ?>
  </span>
</header>

<!-- ── Hero ── -->
<section class="hero">
  <div class="hero-eyebrow">Machine Learning · Logistic Regression</div>
  <h1>Prediksi <em>Kenaikan Kelas</em><br>Siswa</h1>
  <p class="hero-sub">Sistem prediksi berbasis data akademik &amp; perilaku siswa dengan akurasi tinggi.</p>
</section>

<!-- ── Main ── -->
<main class="main">

  <!-- Metric strip -->
  <div class="metric-strip">
    <div class="metric-card">
      <div class="metric-card-label">Akurasi Model</div>
      <div class="metric-card-value green">
        <?= isset($metrics['accuracy']) ? number_format($metrics['accuracy']*100,1).'%' : '—' ?>
      </div>
      <div class="metric-card-sub">Test set (20%)</div>
    </div>
    <div class="metric-card">
      <div class="metric-card-label">AUC-ROC</div>
      <div class="metric-card-value green">
        <?= isset($metrics['auc_roc']) ? number_format($metrics['auc_roc'],3) : '—' ?>
      </div>
      <div class="metric-card-sub">Area under curve</div>
    </div>
    <div class="metric-card">
      <div class="metric-card-label">Total Data</div>
      <div class="metric-card-value">
        <?= number_format($dataStats['total_siswa'] ?? 0) ?>
      </div>
      <div class="metric-card-sub">Siswa dalam dataset</div>
    </div>
    <div class="metric-card">
      <div class="metric-card-label">Naik Kelas</div>
      <div class="metric-card-value green">
        <?= isset($dataStats['distribusi_label']['pct_naik'])
              ? $dataStats['distribusi_label']['pct_naik'].'%' : '—' ?>
      </div>
      <div class="metric-card-sub">
        <?= number_format($dataStats['distribusi_label']['naik_kelas'] ?? 0) ?> siswa
      </div>
    </div>
    <div class="metric-card">
      <div class="metric-card-label">F1 Score</div>
      <div class="metric-card-value green">
        <?= isset($metrics['f1_score']) ? number_format($metrics['f1_score']*100,1).'%' : '—' ?>
      </div>
      <div class="metric-card-sub">Harmonic mean</div>
    </div>
  </div>

  <!-- Offline banner -->
  <?php if (!$apiOnline): ?>
  <div class="offline-banner">
    ⚠ API tidak dapat dijangkau. Pastikan Flask sudah berjalan:<br>
    <code>python api.py</code> &nbsp;·&nbsp; Lalu jalankan ulang halaman ini.
  </div>
  <?php endif; ?>

  <!-- Error prediksi -->
  <?php if ($predError): ?>
  <div class="alert alert-danger">❌ <?= htmlspecialchars($predError) ?></div>
  <?php endif; ?>

  <div class="grid-2">

    <!-- ── Form Prediksi ── -->
    <div>
      <div class="card">
        <div class="card-title">Input Data Siswa</div>

        <form method="POST">
          <input type="hidden" name="action" value="predict_single">

          <div class="field" style="margin-bottom:1rem">
            <label for="nama">Nama Siswa <span style="color:var(--gray-400);font-weight:400">(opsional)</span></label>
            <input type="text" id="nama" name="nama"
                   placeholder="Contoh: Andi Saputra"
                   value="<?= htmlspecialchars($formData['nama'] ?? '') ?>">
          </div>

          <div class="form-grid" style="margin-bottom:1rem">
            <div class="range-wrap">
              <div class="range-header">
                <label for="nilai_rata2">Nilai Rata-Rata</label>
                <span class="range-val" id="lbl-avg"><?= $formData['nilai_rata2'] ?? 72 ?></span>
              </div>
              <input type="range" id="nilai_rata2" name="nilai_rata2"
                     min="0" max="100" step="1"
                     value="<?= $formData['nilai_rata2'] ?? 72 ?>"
                     oninput="document.getElementById('lbl-avg').textContent=this.value">
              <div class="field-hint">Rentang 0 – 100</div>
            </div>

            <div class="range-wrap">
              <div class="range-header">
                <label for="kehadiran_pct">Kehadiran</label>
                <span class="range-val" id="lbl-att"><?= $formData['kehadiran_pct'] ?? 80 ?>%</span>
              </div>
              <input type="range" id="kehadiran_pct" name="kehadiran_pct"
                     min="0" max="100" step="1"
                     value="<?= $formData['kehadiran_pct'] ?? 80 ?>"
                     oninput="document.getElementById('lbl-att').textContent=this.value+'%'">
              <div class="field-hint">Persentase kehadiran</div>
            </div>
          </div>

          <div class="form-grid" style="margin-bottom:1.25rem">
            <div class="range-wrap">
              <div class="range-header">
                <label for="tugas_selesai">Tugas Selesai</label>
                <span class="range-val" id="lbl-task"><?= $formData['tugas_selesai'] ?? 14 ?>/20</span>
              </div>
              <input type="range" id="tugas_selesai" name="tugas_selesai"
                     min="0" max="20" step="1"
                     value="<?= $formData['tugas_selesai'] ?? 14 ?>"
                     oninput="document.getElementById('lbl-task').textContent=this.value+'/20'">
              <div class="field-hint">Dari total 20 tugas</div>
            </div>

            <div class="range-wrap">
              <div class="range-header">
                <label for="ujian_akhir">Ujian Akhir</label>
                <span class="range-val" id="lbl-exam"><?= $formData['ujian_akhir'] ?? 68 ?></span>
              </div>
              <input type="range" id="ujian_akhir" name="ujian_akhir"
                     min="0" max="100" step="1"
                     value="<?= $formData['ujian_akhir'] ?? 68 ?>"
                     oninput="document.getElementById('lbl-exam').textContent=this.value">
              <div class="field-hint">Rentang 0 – 100</div>
            </div>
          </div>

          <button type="submit" class="submit-btn" <?= !$apiOnline ? 'disabled' : '' ?>>
            Prediksi Kenaikan Kelas →
          </button>
        </form>

        <!-- ── Hasil Prediksi ── -->
        <?php if ($predResult): ?>
        <?php
          $p    = $predResult['prediksi'];
          $prob = $p['probabilitas'];
          $cls  = $p['status'] === 'Naik Kelas' ? 'naik' : 'tidak';
          $icon = $cls === 'naik' ? '🎓' : '📋';
          $inp  = $predResult['input'];
        ?>
        <div class="result-box <?= $cls ?>">
          <div class="result-header">
            <div class="result-icon <?= $cls ?>"><?= $icon ?></div>
            <div>
              <div class="result-nama"><?= htmlspecialchars($predResult['nama']) ?></div>
              <div class="result-title <?= $cls ?>"><?= htmlspecialchars($p['status']) ?></div>
              <div style="font-size:.78rem;color:var(--gray-400);margin-top:2px">
                Keyakinan: <strong><?= $p['keyakinan'] ?></strong>
              </div>
            </div>
            <div class="result-prob">
              <div class="result-prob-num <?= $cls ?>"><?= $prob ?>%</div>
              <div class="result-prob-label">Probabilitas</div>
            </div>
          </div>

          <div class="prob-bar-track">
            <div class="prob-bar-fill <?= $cls ?>" style="width:<?= $prob ?>%"></div>
          </div>
          <div class="prob-bar-labels"><span>Tidak Naik</span><span>Naik Kelas</span></div>

          <div class="feat-grid" style="margin-top:1rem">
            <div class="feat-item">
              <div class="feat-item-label">Nilai Rata-Rata</div>
              <div class="feat-item-val"><?= $inp['nilai_rata2'] ?></div>
            </div>
            <div class="feat-item">
              <div class="feat-item-label">Kehadiran</div>
              <div class="feat-item-val"><?= $inp['kehadiran_pct'] ?>%</div>
            </div>
            <div class="feat-item">
              <div class="feat-item-label">Tugas Selesai</div>
              <div class="feat-item-val"><?= $inp['tugas_selesai'] ?>/20</div>
            </div>
            <div class="feat-item">
              <div class="feat-item-label">Ujian Akhir</div>
              <div class="feat-item-val"><?= $inp['ujian_akhir'] ?></div>
            </div>
          </div>

          <?php if (!empty($p['catatan_risiko'])): ?>
          <div class="catatan-list">
            <?php foreach ($p['catatan_risiko'] as $c): ?>
            <div class="catatan-item"><?= htmlspecialchars($c) ?></div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>

          <?php if (!empty($p['rekomendasi'])): ?>
          <div style="margin-top:10px;font-size:.75rem;font-weight:600;color:var(--gray-400);text-transform:uppercase;letter-spacing:.06em;">Rekomendasi</div>
          <div class="saran-list">
            <?php foreach ($p['rekomendasi'] as $s): ?>
            <div class="saran-item"><?= htmlspecialchars($s) ?></div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ── Kolom kanan ── -->
    <div style="display:flex;flex-direction:column;gap:1.5rem">

      <!-- Evaluasi Model -->
      <div class="card">
        <div class="card-title">Evaluasi Model</div>
        <?php
          $cm = $metrics['confusion_matrix'] ?? [[0,0],[0,0]];
          [$tn,$fp] = $cm[0]; [$fn,$tp] = $cm[1];
        ?>
        <div class="card-section">Confusion Matrix</div>
        <div class="cm-grid" style="margin-bottom:1rem">
          <div class="cm-cell cm-tp"><div class="cm-num tp"><?= $tp ?></div><div class="cm-lbl">True Positive</div></div>
          <div class="cm-cell cm-fp"><div class="cm-num fp"><?= $fp ?></div><div class="cm-lbl">False Positive</div></div>
          <div class="cm-cell cm-fn"><div class="cm-num fn"><?= $fn ?></div><div class="cm-lbl">False Negative</div></div>
          <div class="cm-cell cm-tn"><div class="cm-num tn"><?= $tn ?></div><div class="cm-lbl">True Negative</div></div>
        </div>

        <div class="stat-row">
          <div class="stat-chip">
            <div class="stat-chip-label">Presisi</div>
            <div class="stat-chip-val"><?= isset($metrics['precision']) ? number_format($metrics['precision']*100,1).'%' : '—' ?></div>
          </div>
          <div class="stat-chip">
            <div class="stat-chip-label">Recall</div>
            <div class="stat-chip-val"><?= isset($metrics['recall']) ? number_format($metrics['recall']*100,1).'%' : '—' ?></div>
          </div>
          <div class="stat-chip">
            <div class="stat-chip-label">CV Mean</div>
            <div class="stat-chip-val"><?= isset($metrics['cv_mean']) ? number_format($metrics['cv_mean']*100,1).'%' : '—' ?></div>
          </div>
          <div class="stat-chip">
            <div class="stat-chip-label">Train / Test</div>
            <div class="stat-chip-val"><?= ($metrics['train_size'] ?? '—') ?>/<?= ($metrics['test_size'] ?? '—') ?></div>
          </div>
        </div>
      </div>

      <!-- Bobot Fitur -->
      <div class="card">
        <div class="card-title">Bobot Fitur</div>
        <?php
          $coefs = $modelInfo['coefficients'] ?? [];
          $labels = [
            'nilai_rata2'   => 'Nilai Rata-Rata',
            'kehadiran_pct' => 'Kehadiran (%)',
            'tugas_selesai' => 'Tugas Selesai',
            'ujian_akhir'   => 'Ujian Akhir',
          ];
          $maxC = $coefs ? max(array_map('abs', array_values($coefs))) : 1;
          arsort($coefs);
        ?>
        <?php foreach ($coefs as $key => $val): ?>
        <div class="coef-row">
          <span class="coef-label"><?= $labels[$key] ?? $key ?></span>
          <div class="coef-track">
            <div class="coef-fill" style="width:<?= round(abs($val)/$maxC*100) ?>%"></div>
          </div>
          <span class="coef-val"><?= number_format($val, 3) ?></span>
        </div>
        <?php endforeach; ?>
        <p style="font-size:.75rem;color:var(--gray-400);margin-top:.5rem">
          Semakin besar koefisien, semakin besar pengaruhnya terhadap prediksi naik kelas.
        </p>
      </div>

      <!-- Statistik Dataset -->
      <div class="card">
        <div class="card-title">Statistik Dataset</div>
        <?php $featStats = $dataStats['statistik_fitur'] ?? []; ?>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Fitur</th>
                <th>Rata-Rata</th>
                <th>Std</th>
                <th>Min</th>
                <th>Max</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($labels as $key => $lbl): ?>
              <?php $s = $featStats[$key] ?? []; ?>
              <tr>
                <td><?= $lbl ?></td>
                <td><?= isset($s['mean']) ? number_format($s['mean'],1) : '—' ?></td>
                <td><?= isset($s['std'])  ? number_format($s['std'],1)  : '—' ?></td>
                <td><?= isset($s['min'])  ? number_format($s['min'],1)  : '—' ?></td>
                <td><?= isset($s['max'])  ? number_format($s['max'],1)  : '—' ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div style="margin-top:1.25rem">
          <div class="card-section">Distribusi Naik vs Tidak Naik</div>
          <canvas id="distChart" style="max-height:190px"></canvas>
        </div>
        <div style="margin-top:1rem;display:flex;gap:1rem;flex-wrap:wrap">
          <div>
            <span class="badge naik">Naik Kelas</span>
            <span style="font-size:.82rem;color:var(--gray-700);margin-left:6px">
              <?= number_format($dataStats['distribusi_label']['naik_kelas'] ?? 0) ?> siswa
              (<?= $dataStats['distribusi_label']['pct_naik'] ?? '—' ?>%)
            </span>
          </div>
          <div>
            <span class="badge tidak">Tidak Naik</span>
            <span style="font-size:.82rem;color:var(--gray-700);margin-left:6px">
              <?= number_format($dataStats['distribusi_label']['tidak_naik'] ?? 0) ?> siswa
            </span>
          </div>
        </div>
      </div>

    </div><!-- end kolom kanan -->
  </div><!-- end grid-2 -->

</main>

<footer>
  EduML Predict &nbsp;·&nbsp; Logistic Regression &nbsp;·&nbsp;
  Dataset: <?= number_format($dataStats['total_siswa'] ?? 0) ?> siswa &nbsp;·&nbsp;
  PHP <?= PHP_VERSION ?> + Flask API
</footer>

<script>
(function(){
  var ctx = document.getElementById('distChart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: ['Naik Kelas', 'Tidak Naik'],
      datasets: [{
        data: [<?= (int)($dataStats['distribusi_label']['naik_kelas'] ?? 0) ?>, <?= (int)($dataStats['distribusi_label']['tidak_naik'] ?? 0) ?>],
        backgroundColor: ['rgba(29,158,117,.15)', 'rgba(216,90,48,.12)'],
        borderColor: ['#1D9E75', '#D85A30'],
        borderWidth: 2,
        borderRadius: 6
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      scales: {
        x: { ticks: { color: '#888780' }, grid: { color: '#EDEBE5' } },
        y: { beginAtZero: true, ticks: { color: '#888780', precision: 0 }, grid: { color: '#EDEBE5' } }
      }
    }
  });
})();
</script>
</body>
</html>
