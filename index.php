<?php
// ================================================
// Jadwal Sholat & Imsak
// Sumber: api.myquran.com (data resmi Kemenag RI / BMKG)
// Kab. Semarang & Kota Salatiga, Jawa Tengah
// ================================================

define('CITIES', [
    '1423' => ['name' => 'Kab. Semarang',  'prov' => 'Jawa Tengah'],
    '1432' => ['name' => 'Kota Salatiga',  'prov' => 'Jawa Tengah'],
]);

$selectedCity = $_GET['kota'] ?? '1423';
if (!array_key_exists($selectedCity, CITIES)) $selectedCity = '1423';
$cityInfo = CITIES[$selectedCity];

// Navigator bulan
$navBulan = (int)($_GET['bulan'] ?? date('m'));
$navTahun = (int)($_GET['tahun'] ?? date('Y'));
if ($navBulan < 1)  { $navBulan = 12; $navTahun--; }
if ($navBulan > 12) { $navBulan = 1;  $navTahun++; }

$todayDate  = date('Y-m-d');
$todayY     = date('Y');
$todayM     = date('m');
$todayD     = date('d');

// ─── Data Lokal dari XLS Kemenag ─────────────────────────────────────────────
function loadLocalImsakiyah(string $cityId): array {
    $file = __DIR__ . "/data/imsakiyah-{$cityId}.json";
    if (!file_exists($file)) return [];
    $j = json_decode(file_get_contents($file), true);
    if (!$j || !isset($j['jadwal'])) return [];
    // Index by date
    $indexed = [];
    foreach ($j['jadwal'] as $row) {
        if (!empty($row['date'])) $indexed[$row['date']] = $row;
    }
    return $indexed;
}

// ─── HTTP Fetch Helper ────────────────────────────────────────────────────────
function apiFetch(string $url): ?array {
    $ctx = stream_context_create([
        'http' => [
            'timeout'       => 8,
            'method'        => 'GET',
            'header'        => "User-Agent: ImsyakBot/1.0\r\n",
            'ignore_errors' => true,
        ],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if (!$raw) return null;
    return json_decode($raw, true) ?: null;
}

// ─── Jadwal Hari Ini ─────────────────────────────────────────────────────────
// Prioritas: local JSON → API myquran
function fetchHarian(string $cityId, string $date, array $localData): ?array {
    // 1. Cari di data lokal
    if (!empty($localData[$date])) {
        $r = $localData[$date];
        return [
            'imsak'   => $r['imsak']   ?? null,
            'subuh'   => $r['subuh']   ?? null,
            'terbit'  => $r['terbit']  ?? null,
            'dhuha'   => $r['dhuha']   ?? null,
            'dzuhur'  => $r['dzuhur']  ?? null,
            'ashar'   => $r['ashar']   ?? null,
            'maghrib' => $r['maghrib'] ?? null,
            'isya'    => $r['isya']    ?? null,
            '_source' => 'local',
            '_hijriah'=> $r['hijriah'] ?? '',
        ];
    }
    // 2. Fallback ke API
    $parts = explode('-', $date);
    $url   = "https://api.myquran.com/v2/sholat/jadwal/{$cityId}/{$parts[0]}/{$parts[1]}/{$parts[2]}";
    $j = apiFetch($url);
    if ($j && isset($j['status']) && $j['status'] && isset($j['data']['jadwal'])) {
        $d = $j['data']['jadwal'];
        $d['_source'] = 'api';
        return $d;
    }
    return null;
}

// ─── Jadwal Bulanan ───────────────────────────────────────────────────────────
// Prioritas: API untuk struktur bulan, timpa dengan data lokal jika ada
function fetchBulanan(string $cityId, int $year, int $month, array $localData): array {
    // Ambil dari API
    $url = sprintf('https://api.myquran.com/v2/sholat/jadwal/%s/%d/%02d', $cityId, $year, $month);
    $j   = apiFetch($url);
    $rows = [];
    if ($j && isset($j['status']) && $j['status'] && isset($j['data']['jadwal'])) {
        $rows = $j['data']['jadwal'];
    }
    // Timpa column imsak/subuh/dll dengan data lokal jika ada (lebih akurat dari Kemenag XLS)
    foreach ($rows as &$row) {
        $d = $row['date'] ?? '';
        if (!empty($localData[$d])) {
            $l = $localData[$d];
            $row['imsak']    = $l['imsak']   ?? $row['imsak'];
            $row['subuh']    = $l['subuh']   ?? $row['subuh'];
            $row['terbit']   = $l['terbit']  ?? $row['terbit'];
            $row['dhuha']    = $l['dhuha']   ?? $row['dhuha'];
            $row['dzuhur']   = $l['dzuhur']  ?? $row['dzuhur'];
            $row['ashar']    = $l['ashar']   ?? $row['ashar'];
            $row['maghrib']  = $l['maghrib'] ?? $row['maghrib'];
            $row['isya']     = $l['isya']    ?? $row['isya'];
            $row['_hijriah'] = $l['hijriah'] ?? '';
            $row['_local']   = true;
        }
    }
    // Jika API gagal, bangun dari data lokal saja
    if (empty($rows) && !empty($localData)) {
        foreach ($localData as $date => $l) {
            if (substr($date, 0, 7) !== "$year-" . sprintf('%02d', $month)) continue;
            $rows[] = [
                'date'     => $date,
                'tanggal'  => $l['tanggal'] ?? '',
                'imsak'    => $l['imsak'],
                'subuh'    => $l['subuh'],
                'terbit'   => $l['terbit'],
                'dhuha'    => $l['dhuha'],
                'dzuhur'   => $l['dzuhur'],
                'ashar'    => $l['ashar'],
                'maghrib'  => $l['maghrib'],
                'isya'     => $l['isya'],
                '_hijriah' => $l['hijriah'] ?? '',
                '_local'   => true,
            ];
        }
        usort($rows, fn($a,$b) => strcmp($a['date'], $b['date']));
    }
    return $rows;
}

// ─── Load data ────────────────────────────────────────────────────────────────
$localData = loadLocalImsakiyah($selectedCity);
$jadwal    = fetchHarian($selectedCity, $todayDate, $localData);
$bulanan   = fetchBulanan($selectedCity, $navTahun, $navBulan, $localData);

// ─── Nama Bulan & Hari Indonesia ─────────────────────────────────────────────
$BULAN_ID = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$HARI_MAP  = ['Sunday'=>'Ahad','Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu'];

$hariIni  = $HARI_MAP[date('l')] ?? date('l');
$tglLabel = $todayD . ' ' . $BULAN_ID[$todayM] . ' ' . $todayY;

// Hijriah hari ini (jika ada di data lokal)
$hijriahHariIni = $jadwal['_hijriah'] ?? '';

// ─── Tentukan waktu sholat berikutnya ────────────────────────────────────────
$SHOLAT_KEYS = ['subuh','dzuhur','ashar','maghrib','isya'];
$nowMin = (int)date('H') * 60 + (int)date('i');
function toMinutes(?string $t): int {
    if (!$t || !preg_match('/^(\d{2}):(\d{2})$/', $t, $m)) return PHP_INT_MAX;
    return (int)$m[1] * 60 + (int)$m[2];
}
$nextSholat = null;
if ($jadwal) {
    foreach ($SHOLAT_KEYS as $k) {
        if (toMinutes($jadwal[$k] ?? null) > $nowMin) { $nextSholat = $k; break; }
    }
}

// ─── Waktu yang ditampilkan di kartu ─────────────────────────────────────────
$WAKTU_TAMPIL = [
    'imsak'   => ['Imsak',   '🌙'],
    'subuh'   => ['Subuh',   '🌅'],
    'terbit'  => ['Terbit',  '☀️'],
    'dhuha'   => ['Dhuha',   '🌤'],
    'dzuhur'  => ['Dzuhur',  '🕛'],
    'ashar'   => ['Ashar',   '🕓'],
    'maghrib' => ['Maghrib', '🌇'],
    'isya'    => ['Isya',    '🌃'],
];

// Link navigasi bulan
$prevBulan = $navBulan - 1; $prevTahun = $navTahun;
if ($prevBulan < 1) { $prevBulan = 12; $prevTahun--; }
$nextBulan = $navBulan + 1; $nextTahun = $navTahun;
if ($nextBulan > 12) { $nextBulan = 1; $nextTahun++; }

function navURL($kota, $b, $t) {
    return '?kota=' . urlencode($kota) . '&bulan=' . $b . '&tahun=' . $t;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jadwal Sholat & Imsak — <?= htmlspecialchars($cityInfo['name']) ?></title>
<meta name="description" content="Jadwal sholat, imsak dan subuh <?= htmlspecialchars($cityInfo['name']) ?> berdasarkan data resmi Kementerian Agama RI">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Inter', sans-serif; background: #f1f5f9; color: #1e293b; min-height: 100vh; }

/* ── HEADER ── */
.header {
    background: linear-gradient(135deg, #14532d 0%, #166534 40%, #15803d 100%);
    color: #fff; padding-bottom: 0;
}
.header-inner { max-width: 1080px; margin: 0 auto; padding: 20px 24px 0; }
.brand { display: flex; align-items: center; gap: 14px; margin-bottom: 22px; }
.brand-logo {
    width: 50px; height: 50px; border-radius: 12px;
    background: rgba(255,255,255,.18); display: flex;
    align-items: center; justify-content: center; font-size: 26px;
}
.brand-name  { font-size: 20px; font-weight: 800; letter-spacing: -.3px; }
.brand-sub   { font-size: 12px; opacity: .7; margin-top: 2px; }

.header-bottom {
    background: rgba(0,0,0,.18);
    display: flex; align-items: center;
    justify-content: space-between;
    flex-wrap: wrap; gap: 12px;
    padding: 16px 24px;
}
.today-date { font-size: 26px; font-weight: 800; }
.today-loc  { font-size: 13px; opacity: .75; margin-top: 3px; }

.city-tabs { display: flex; gap: 6px; }
.city-tab {
    padding: 7px 18px; border-radius: 999px; border: 2px solid rgba(255,255,255,.4);
    background: transparent; color: #fff; font-size: 13px; font-weight: 600;
    cursor: pointer; text-decoration: none; transition: all .15s;
    display: inline-flex; align-items: center; gap: 5px;
}
.city-tab:hover  { background: rgba(255,255,255,.15); border-color: rgba(255,255,255,.7); }
.city-tab.active { background: #fff; color: #15803d; border-color: #fff; }

/* ── MAIN ── */
.main { max-width: 1080px; margin: 0 auto; padding: 24px 24px 56px; }

/* ── CARD ── */
.card { background: #fff; border-radius: 16px; overflow: hidden; box-shadow: 0 1px 6px rgba(0,0,0,.07); margin-bottom: 24px; }
.card-head {
    background: linear-gradient(90deg, #14532d, #166534);
    color: #fff; padding: 13px 20px;
    display: flex; align-items: center; justify-content: space-between;
}
.card-head h2 { font-size: 14px; font-weight: 700; }
.card-head .sub { font-size: 12px; opacity: .7; }

/* ── HARIAN GRID ── */
.prayer-grid {
    display: grid;
    grid-template-columns: repeat(8, 1fr);
    border-top: 1px solid #f1f5f9;
}
.prayer-cell {
    padding: 18px 8px 16px;
    text-align: center;
    border-right: 1px solid #f1f5f9;
    position: relative;
    transition: background .15s;
}
.prayer-cell:last-child { border-right: none; }

.prayer-cell.next {
    background: linear-gradient(180deg, #f0fdf4 0%, #dcfce7 100%);
}
.prayer-cell.next::after {
    content: 'Berikutnya';
    position: absolute; top: 5px; left: 50%; transform: translateX(-50%);
    font-size: 8.5px; font-weight: 700; color: #15803d;
    background: #bbf7d0; padding: 2px 7px; border-radius: 999px; white-space: nowrap;
}
.prayer-cell.imsak-bg { background: #fefce8; }
.prayer-cell.lewat .p-time { color: #cbd5e1; }

.p-icon  { font-size: 22px; margin-bottom: 5px; display: block; }
.p-label { font-size: 10.5px; font-weight: 600; color: #64748b;
           text-transform: uppercase; letter-spacing: .5px; }
.p-time  { font-size: 19px; font-weight: 800; color: #1e293b; margin-top: 3px; }
.prayer-cell.next .p-label { color: #15803d; }
.prayer-cell.next .p-time  { color: #059669; }

/* ── TABEL BULANAN ── */
.tbl-nav {
    display: flex; align-items: center; gap: 10px;
}
.tbl-nav a {
    padding: 4px 12px; border-radius: 8px; font-size: 13px; font-weight: 600;
    background: rgba(255,255,255,.15); color: #fff; text-decoration: none; transition: background .15s;
}
.tbl-nav a:hover { background: rgba(255,255,255,.3); }
.tbl-nav span { font-size: 14px; font-weight: 700; }

.prayer-table { width: 100%; border-collapse: collapse; }
.prayer-table thead th {
    background: #f8fafc; font-size: 11px; font-weight: 700;
    text-transform: uppercase; letter-spacing: .5px; color: #64748b;
    padding: 10px 12px; text-align: center; border-bottom: 2px solid #e2e8f0;
    white-space: nowrap;
}
.prayer-table thead th.th-imsak { color: #7c3aed; }
.prayer-table thead th.th-subuh { color: #1d4ed8; }
.prayer-table thead th:first-child { text-align: left; min-width: 140px; }

.prayer-table tbody td {
    padding: 10px 12px; font-size: 13px; text-align: center;
    border-bottom: 1px solid #f1f5f9; color: #475569;
    white-space: nowrap;
}
.prayer-table tbody td:first-child { text-align: left; font-weight: 500; color: #1e293b; }
.prayer-table tbody tr:hover td { background: #f8fafc; }

/* Baris hari ini — highlight hijau tebal */
.prayer-table tbody tr.row-today td {
    background: #f0fdf4;
    color: #15803d;
    font-weight: 700;
    border-top: 2px solid #22c55e;
    border-bottom: 2px solid #22c55e;
}
.prayer-table tbody tr.row-today td:first-child {
    border-left: 4px solid #16a34a;
    padding-left: 10px;
}
.prayer-table tbody tr.row-today td:first-child::after {
    content: ' ← Hari ini';
    font-size: 10px; color: #16a34a; font-weight: 800;
    margin-left: 2px;
}

/* override warna imsak/subuh di baris hari ini agar tetap hijau */
.td-imsak { color: #6d28d9 !important; font-weight: 700 !important; }
.td-subuh  { color: #1d4ed8 !important; font-weight: 700 !important; }
.row-today .td-imsak { color: #15803d !important; }
.row-today .td-subuh  { color: #15803d !important; }

/* ── INFO BAR ── */
.info-bar {
    background: #fff; border-radius: 12px; padding: 12px 18px;
    margin-top: 16px; border: 1px solid #e2e8f0;
    display: flex; align-items: flex-start; gap: 10px;
    font-size: 12px; color: #64748b; line-height: 1.6;
    box-shadow: 0 1px 3px rgba(0,0,0,.04);
}
.info-bar strong { color: #334155; }

/* ── SOURCE BADGE ── */
.source-tag {
    display: inline-flex; align-items: center; gap: 5px;
    background: #f0fdf4; border: 1px solid #bbf7d0;
    color: #15803d; font-size: 11px; font-weight: 600;
    padding: 3px 10px; border-radius: 999px;
}

/* Baris Ramadan dari XLS Kemenag */
.prayer-table tbody tr.row-ramadan td:nth-child(2) {
    background: #fff7ed;
}

.no-data { text-align: center; padding: 48px 24px; color: #94a3b8; font-size: 14px; }

/* ── RESPONSIVE ── */
@media (max-width: 800px) {
    .prayer-grid { grid-template-columns: repeat(4,1fr); }
    .prayer-cell { border-bottom: 1px solid #f1f5f9; }
    .today-date  { font-size: 18px; }
    .header-bottom { flex-direction: column; align-items: flex-start; }
    .prayer-table { font-size: 12px; }
    .prayer-table thead th, .prayer-table tbody td { padding: 8px 8px; }
    .main { padding: 16px 14px 40px; }
}
</style>
</head>
<body>

<!-- ═══════════ HEADER ═══════════ -->
<div class="header">
  <div class="header-inner">
    <div class="brand">
      <div class="brand-logo">🕌</div>
      <div>
        <div class="brand-name">Jadwal Sholat & Imsakiyah</div>
        <div class="brand-sub">Kementerian Agama RI — Bimas Islam · Jawa Tengah</div>
      </div>
    </div>
  </div>
  <div class="header-bottom" style="max-width:1080px;margin:0 auto;width:100%;">
    <div>
      <div class="today-date"><?= $hariIni ?>, <?= $tglLabel ?></div>
      <div class="today-loc">📍 <?= htmlspecialchars($cityInfo['name']) ?>, <?= htmlspecialchars($cityInfo['prov']) ?></div>
    </div>
    <div class="city-tabs">
      <?php foreach (CITIES as $id => $info): ?>
        <a href="?kota=<?= $id ?>&bulan=<?= $navBulan ?>&tahun=<?= $navTahun ?>"
           class="city-tab <?= $selectedCity===$id ? 'active' : '' ?>">
          📍 <?= htmlspecialchars($info['name']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- ═══════════ MAIN ═══════════ -->
<div class="main">

  <!-- ─── 1. JADWAL HARI INI ─── -->
  <div class="card">
    <div class="card-head">
      <h2>🕌 Jadwal Sholat Hari Ini</h2>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <span class="source-tag">✓ Data Kemenag RI</span>
        <?php if ($hijriahHariIni): ?>
        <span style="background:rgba(255,255,255,.15);border-radius:999px;padding:3px 10px;font-size:12px;">🌙 <?= htmlspecialchars($hijriahHariIni) ?></span>
        <?php endif; ?>
        <span class="sub"><?= $hariIni ?>, <?= $tglLabel ?></span>
      </div>
    </div>

    <?php if ($jadwal): ?>
    <div class="prayer-grid">
      <?php foreach ($WAKTU_TAMPIL as $key => [$label, $icon]):
        $isNext   = ($key === $nextSholat);
        $isImsak  = ($key === 'imsak');
        $isSholat = in_array($key, $SHOLAT_KEYS);
        $isPassed = $isSholat && !$isNext && toMinutes($jadwal[$key] ?? null) < $nowMin;
        $cls = 'prayer-cell'
             . ($isNext  ? ' next'      : '')
             . ($isImsak ? ' imsak-bg'  : '')
             . ($isPassed? ' lewat'     : '');
      ?>
      <div class="<?= $cls ?>">
        <span class="p-icon"><?= $icon ?></span>
        <div class="p-label"><?= $label ?></div>
        <div class="p-time"><?= htmlspecialchars($jadwal[$key] ?? '--:--') ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="no-data">⚠️ Gagal memuat jadwal sholat. Periksa koneksi internet.</div>
    <?php endif; ?>
  </div>

  <!-- ─── 2. TABEL IMSAK & JADWAL BULANAN ─── -->
  <div class="card">
    <div class="card-head">
      <div>
        <h2>🌙 Jadwal Imsak, Subuh & Sholat — <?= htmlspecialchars($cityInfo['name']) ?></h2>
        <div class="sub" style="margin-top:3px;">Seluruh jadwal <?= $BULAN_ID[$navBulan] . ' ' . $navTahun ?></div>
      </div>
      <div class="tbl-nav">
        <a href="<?= navURL($selectedCity, $prevBulan, $prevTahun) ?>">‹ Prev</a>
        <span><?= $BULAN_ID[$navBulan] ?> <?= $navTahun ?></span>
        <a href="<?= navURL($selectedCity, $nextBulan, $nextTahun) ?>">Next ›</a>
      </div>
    </div>

    <?php if (!empty($bulanan)): ?>
    <div style="overflow-x:auto;">
      <table class="prayer-table">
        <thead>
          <tr>
            <th>Hari / Tanggal</th>
            <th class="th-imsak">🌙 Imsak</th>
            <th class="th-subuh">🌅 Subuh</th>
            <th>☀️ Terbit</th>
            <th>🌤 Dhuha</th>
            <th>🕛 Dzuhur</th>
            <th>🕓 Ashar</th>
            <th>🌇 Maghrib</th>
            <th>🌃 Isya</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($bulanan as $row):
          $rDate   = $row['date'] ?? '';
          $isToday = ($rDate === $todayDate);
          $isPast  = ($rDate < $todayDate);

          // Lewati tanggal yang sudah lewat
          if ($isPast) continue;

          // Format tanggal tampilan
          $ts      = $rDate ? strtotime($rDate) : null;
          $hariStr = $ts ? ($HARI_MAP[date('l', $ts)] ?? date('l', $ts)) : '';
          $tglStr  = $ts ? date('d/m', $ts) : '';

          $rowCls  = $isToday ? 'row-today' : '';
        ?>
          <?php $hijri = $row['_hijriah'] ?? ''; ?>
          <tr class="<?= $rowCls ?><?= $hijri ? ' row-ramadan' : '' ?>">
            <td><?= htmlspecialchars("$hariStr, $tglStr") ?></td>
            <td class="td-imsak"><?= htmlspecialchars($row['imsak']   ?? '-') ?></td>
            <td class="td-subuh"><?= htmlspecialchars($row['subuh']   ?? '-') ?></td>
            <td><?= htmlspecialchars($row['terbit']  ?? '-') ?></td>
            <td><?= htmlspecialchars($row['dhuha']   ?? '-') ?></td>
            <td><?= htmlspecialchars($row['dzuhur']  ?? '-') ?></td>
            <td><?= htmlspecialchars($row['ashar']   ?? '-') ?></td>
            <td><?= htmlspecialchars($row['maghrib'] ?? '-') ?></td>
            <td><?= htmlspecialchars($row['isya']    ?? '-') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="no-data">⚠️ Gagal memuat jadwal bulanan.</div>
    <?php endif; ?>
  </div>

  <!-- ─── INFO BAR ─── -->
  <div class="info-bar">
    <span style="font-size:20px;flex-shrink:0;">ℹ️</span>
    <div>
      Data jadwal sholat dan imsakiyah bersumber dari
      <strong>api.myquran.com</strong> yang merupakan mirror resmi data
      <strong>Bimas Islam Kementerian Agama RI</strong> berdasarkan perhitungan
      <strong>BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)</strong>.
      Waktu menggunakan zona <strong>WIB (UTC+7)</strong>.
      Kolom <span style="color:#6d28d9;font-weight:700;">Imsak</span> menandai batas akhir sahur,
      kolom <span style="color:#1d4ed8;font-weight:700;">Subuh</span> menandai mulai waktu sholat Subuh.
      Baris <span style="background:#f0fdf4;color:#15803d;font-weight:700;padding:1px 6px;border-radius:4px;">hijau</span>
      = hari ini.
    </div>
  </div>

</div><!-- /main -->

<script>
// Auto-refresh tiap 60 detik agar jam bergerak akurat
setTimeout(() => location.reload(), 60000);
</script>
</body>
</html>
