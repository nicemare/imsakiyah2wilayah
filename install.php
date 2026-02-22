<?php
/**
 * Imsyak Bot - Setup Installer
 * Jalankan file ini pertama kali setelah upload ke hosting
 * Hapus file ini setelah instalasi selesai!
 */

define('INSTALL_TOKEN', 'imsyak2026'); // Ganti token ini sebelum upload!

$token = $_GET['token'] ?? $_POST['token'] ?? '';
if ($token !== INSTALL_TOKEN) {
    http_response_code(403);
    die(json_encode(['error' => 'Access denied. Tambahkan ?token=imsyak2026 di URL']));
}

$step = (int)($_GET['step'] ?? 1);
$errors = [];
$warnings = [];
$success = [];

// ============================================================
// CHECK FUNCTIONS
// ============================================================

function checkPHP() {
    return [
        'ok' => version_compare(PHP_VERSION, '7.4', '>='),
        'value' => PHP_VERSION,
        'required' => '>= 7.4'
    ];
}

function checkCurl() {
    return [
        'ok' => extension_loaded('curl'),
        'value' => extension_loaded('curl') ? curl_version()['version'] : 'Not installed',
        'required' => 'Extension curl'
    ];
}

function checkJson() {
    return [
        'ok' => extension_loaded('json'),
        'value' => extension_loaded('json') ? 'Installed' : 'Not installed',
        'required' => 'Extension json'
    ];
}

function checkOpenSSL() {
    return [
        'ok' => extension_loaded('openssl'),
        'value' => extension_loaded('openssl') ? OPENSSL_VERSION_TEXT : 'Not installed',
        'required' => 'Extension openssl (opsional)'
    ];
}

function checkDataDir() {
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $writable = is_writable($dir);
    return [
        'ok' => $writable,
        'value' => $writable ? 'Writable ✓' : 'NOT Writable ✗',
        'required' => 'Directory data/ harus writable'
    ];
}

function checkHtaccess() {
    return [
        'ok' => function_exists('apache_get_modules') ? in_array('mod_rewrite', apache_get_modules()) : true,
        'value' => file_exists(__DIR__ . '/.htaccess') ? 'Ada ✓' : 'Tidak ada',
        'required' => '.htaccess + mod_rewrite'
    ];
}

function checkNodeJS() {
    $output = shell_exec('node -v 2>&1') ?? shell_exec('node --version 2>&1') ?? '';
    $hasNode = preg_match('/v\d+\.\d+/', trim($output));
    return [
        'ok' => $hasNode,
        'value' => $hasNode ? trim($output) : 'Tidak tersedia',
        'required' => '>= 18.x (untuk bot)'
    ];
}

function checkAPIConnection() {
    $ch = curl_init('https://api.myquran.com/v2/sholat/jadwal/1423/' . date('Y/m/d'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $result = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = json_decode($result, true);
    return [
        'ok' => $code === 200 && isset($data['status']) && $data['status'],
        'value' => $code === 200 ? 'Terhubung ✓' : "HTTP $code",
        'required' => 'API Kemenag (jadwal sholat)'
    ];
}

// ============================================================
// SETUP ACTIONS
// ============================================================

function setupDirectories() {
    $dirs = [
        __DIR__ . '/data',
        __DIR__ . '/data/auth',
        __DIR__ . '/data/logs',
    ];
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
    return true;
}

function setupDefaultFiles() {
    $defaults = [
        'data/config.json' => [
            'prefix' => '!',
            'ownerNumber' => '',
            'autoReply' => true,
            'broadcastDaily' => false,
            'broadcastTime' => '04:00',
            'defaultCity' => '1423',
            'botName' => 'Imsyak Bot'
        ],
        'data/status.json' => ['status' => 'offline', 'timestamp' => null],
        'data/logs.json' => [],
        'data/groups.json' => [],
        'data/schedules.json' => [],
    ];

    foreach ($defaults as $path => $content) {
        $fullPath = __DIR__ . '/' . $path;
        if (!file_exists($fullPath)) {
            file_put_contents($fullPath, json_encode($content, JSON_PRETTY_PRINT));
        }
    }
    return true;
}

function setupDataHtaccess() {
    $htaccess = "Order Allow,Deny\nDeny from all\n";
    $path = __DIR__ . '/data/.htaccess';
    if (!file_exists($path)) {
        file_put_contents($path, $htaccess);
    }
    return true;
}

function saveInstallConfig($data) {
    $config = [
        'prefix' => $data['prefix'] ?? '!',
        'ownerNumber' => preg_replace('/[^0-9]/', '', $data['ownerNumber'] ?? ''),
        'autoReply' => true,
        'broadcastDaily' => isset($data['broadcastDaily']),
        'broadcastTime' => $data['broadcastTime'] ?? '04:00',
        'defaultCity' => preg_replace('/[^0-9]/', '', $data['defaultCity'] ?? '1423'),
        'botName' => htmlspecialchars($data['botName'] ?? 'Imsyak Bot'),
    ];
    file_put_contents(__DIR__ . '/data/config.json', json_encode($config, JSON_PRETTY_PRINT));
    return true;
}

// PROSES STEP 2 - Setup Files
if ($step === 2 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    setupDirectories();
    setupDefaultFiles();
    setupDataHtaccess();
    saveInstallConfig($_POST);
    header("Location: install.php?token=$token&step=3");
    exit;
}

// Jalankan checks
$checks = [
    'PHP Version' => checkPHP(),
    'cURL Extension' => checkCurl(),
    'JSON Extension' => checkJson(),
    'OpenSSL Extension' => checkOpenSSL(),
    'Directory data/' => checkDataDir(),
    '.htaccess' => checkHtaccess(),
    'Node.js (Bot)' => checkNodeJS(),
    'API Kemenag' => checkAPIConnection(),
];

$allCriticalOk = $checks['PHP Version']['ok'] 
    && $checks['cURL Extension']['ok'] 
    && $checks['JSON Extension']['ok']
    && $checks['Directory data/']['ok'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Imsyak Bot - Setup Installer</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; }
        body { background: linear-gradient(135deg, #0a1628 0%, #0d2137 50%, #082016 100%); }
        .glass { background: rgba(255,255,255,0.05); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.1); }
    </style>
</head>
<body class="min-h-screen text-white flex items-center justify-center p-4">
<div class="w-full max-w-2xl">

    <!-- Header -->
    <div class="text-center mb-8">
        <div class="text-5xl mb-3">🕌</div>
        <h1 class="text-3xl font-bold bg-gradient-to-r from-emerald-400 to-emerald-600 bg-clip-text text-transparent">
            Imsyak Bot Installer
        </h1>
        <p class="text-gray-400 text-sm mt-1">Setup wizard untuk konfigurasi awal</p>
    </div>

    <!-- Steps Indicator -->
    <div class="flex items-center justify-center gap-2 mb-8">
        <?php foreach ([1=>'Cek Sistem', 2=>'Konfigurasi', 3=>'Selesai'] as $s => $label): ?>
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-full flex items-center justify-center text-sm font-bold
                    <?= $step === $s ? 'bg-emerald-500 text-white' : ($step > $s ? 'bg-emerald-700 text-emerald-300' : 'bg-white/10 text-gray-500') ?>">
                    <?= $step > $s ? '✓' : $s ?>
                </div>
                <span class="text-xs <?= $step === $s ? 'text-emerald-400 font-medium' : 'text-gray-500' ?>"><?= $label ?></span>
            </div>
            <?php if ($s < 3): ?><div class="w-8 h-px bg-white/10"></div><?php endif; ?>
        <?php endforeach; ?>
    </div>

    <!-- Content -->
    <?php if ($step === 1): ?>
    <!-- STEP 1: System Check -->
    <div class="glass rounded-2xl p-6 space-y-3">
        <h2 class="font-semibold text-lg mb-4">📋 Pemeriksaan Sistem</h2>

        <?php foreach ($checks as $name => $check): ?>
        <div class="flex items-center justify-between p-3 rounded-xl <?= $check['ok'] ? 'bg-emerald-500/10 border border-emerald-500/20' : 'bg-red-500/10 border border-red-500/20' ?>">
            <div class="flex items-center gap-3">
                <span><?= $check['ok'] ? '✅' : '❌' ?></span>
                <div>
                    <p class="text-sm font-medium"><?= $name ?></p>
                    <p class="text-xs text-gray-400"><?= $check['required'] ?></p>
                </div>
            </div>
            <span class="text-xs font-mono <?= $check['ok'] ? 'text-emerald-400' : 'text-red-400' ?>">
                <?= htmlspecialchars($check['value']) ?>
            </span>
        </div>
        <?php endforeach; ?>

        <div class="pt-4 flex gap-3">
            <?php if ($allCriticalOk): ?>
                <a href="install.php?token=<?= $token ?>&step=2"
                   class="flex-1 py-3 text-center bg-gradient-to-r from-emerald-600 to-emerald-500 hover:from-emerald-500 hover:to-emerald-400 rounded-xl font-medium transition-all">
                    Lanjut → Konfigurasi
                </a>
            <?php else: ?>
                <div class="flex-1 py-3 text-center bg-red-500/20 border border-red-500/30 rounded-xl text-red-400 text-sm">
                    ❌ Perbaiki requirement yang gagal dulu
                </div>
            <?php endif; ?>
            <a href="install.php?token=<?= $token ?>&step=1"
               class="px-4 py-3 text-center glass rounded-xl text-sm text-gray-400 hover:text-white transition-all">
                🔄 Refresh
            </a>
        </div>
    </div>

    <?php elseif ($step === 2): ?>
    <!-- STEP 2: Config -->
    <div class="glass rounded-2xl p-6">
        <h2 class="font-semibold text-lg mb-4">⚙️ Konfigurasi Bot</h2>
        <form method="POST" action="install.php?token=<?= $token ?>&step=2" class="space-y-4">

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs text-gray-400 mb-1.5">Nama Bot</label>
                    <input type="text" name="botName" value="Imsyak Bot" required
                           class="w-full bg-white/10 border border-white/20 rounded-xl px-4 py-2.5 text-sm text-white focus:outline-none focus:border-emerald-500">
                </div>
                <div>
                    <label class="block text-xs text-gray-400 mb-1.5">Prefix Perintah</label>
                    <input type="text" name="prefix" value="!" maxlength="2" required
                           class="w-full bg-white/10 border border-white/20 rounded-xl px-4 py-2.5 text-sm text-white focus:outline-none focus:border-emerald-500">
                </div>
            </div>

            <div>
                <label class="block text-xs text-gray-400 mb-1.5">Nomor Owner WhatsApp</label>
                <input type="text" name="ownerNumber" placeholder="628123456789 (tanpa + dan spasi)"
                       class="w-full bg-white/10 border border-white/20 rounded-xl px-4 py-2.5 text-sm text-white placeholder-gray-600 focus:outline-none focus:border-emerald-500">
                <p class="text-xs text-gray-600 mt-1">Format: 628xxx (kode negara tanpa +)</p>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs text-gray-400 mb-1.5">Kota Default (ID)</label>
                    <select name="defaultCity" class="w-full bg-gray-900 border border-white/20 rounded-xl px-4 py-2.5 text-sm text-white focus:outline-none focus:border-emerald-500">
                        <option value="1423" selected>1423 - Kab. Semarang (Default)</option>
                        <option value="1432">1432 - Kota Salatiga</option>
                        <option value="1433">1433 - Kota Semarang</option>
                        <option value="1301">1301 - Jakarta</option>
                        <option value="1638">1638 - Surabaya</option>
                        <option value="1219">1219 - Bandung</option>
                        <option value="1505">1505 - Yogyakarta</option>
                        <option value="1634">1634 - Malang</option>
                        <option value="2622">2622 - Makassar</option>
                        <option value="1709">1709 - Denpasar</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-gray-400 mb-1.5">Waktu Broadcast Harian</label>
                    <input type="time" name="broadcastTime" value="04:00"
                           class="w-full bg-white/10 border border-white/20 rounded-xl px-4 py-2.5 text-sm text-white focus:outline-none focus:border-emerald-500">
                </div>
            </div>

            <div class="p-3 rounded-xl bg-white/5 border border-white/10">
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="broadcastDaily" value="1"
                           class="w-4 h-4 accent-emerald-500">
                    <div>
                        <p class="text-sm">Aktifkan Broadcast Harian</p>
                        <p class="text-xs text-gray-500">Bot akan mengirim jadwal sholat otomatis ke grup terjadwal</p>
                    </div>
                </label>
            </div>

            <button type="submit"
                    class="w-full py-3 bg-gradient-to-r from-emerald-600 to-emerald-500 hover:from-emerald-500 hover:to-emerald-400 rounded-xl font-medium transition-all shadow-lg shadow-emerald-500/20">
                💾 Simpan & Lanjutkan →
            </button>
        </form>
    </div>

    <?php elseif ($step === 3): ?>
    <!-- STEP 3: Finish -->
    <?php
    setupDirectories();
    setupDefaultFiles();
    setupDataHtaccess();
    $hasNode = checkNodeJS()['ok'];
    ?>
    <div class="glass rounded-2xl p-8 text-center">
        <div class="text-5xl mb-4">🎉</div>
        <h2 class="text-2xl font-bold text-emerald-400 mb-2">Instalasi Selesai!</h2>
        <p class="text-gray-400 text-sm mb-6">Semua file sudah dikonfigurasi dengan benar</p>

        <div class="text-left space-y-3 mb-6">
            <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20">
                <p class="font-medium text-sm text-emerald-400 mb-1">🖥️ Langkah Selanjutnya:</p>
                <?php if ($hasNode): ?>
                <ol class="text-xs text-gray-300 space-y-1.5 list-decimal list-inside">
                    <li>Jalankan bot: <code class="bg-black/30 px-1.5 py-0.5 rounded text-emerald-300">node bot/index.js</code></li>
                    <li>Atau gunakan PM2: <code class="bg-black/30 px-1.5 py-0.5 rounded text-emerald-300">pm2 start ecosystem.config.js</code></li>
                    <li>Buka dashboard dan scan QR Code WhatsApp</li>
                    <li><strong class="text-red-400">Hapus file install.php setelah ini!</strong></li>
                </ol>
                <?php else: ?>
                <ol class="text-xs text-gray-300 space-y-1.5 list-decimal list-inside">
                    <li>Install Node.js di server (min. v18)</li>
                    <li>Jalankan: <code class="bg-black/30 px-1.5 py-0.5 rounded text-emerald-300">cd bot && npm install</code></li>
                    <li>Jalankan: <code class="bg-black/30 px-1.5 py-0.5 rounded text-emerald-300">pm2 start ecosystem.config.js</code></li>
                    <li>Scan QR Code via dashboard</li>
                    <li><strong class="text-red-400">Hapus file install.php setelah ini!</strong></li>
                </ol>
                <?php endif; ?>
            </div>

            <div class="p-3 rounded-xl bg-red-500/10 border border-red-500/20">
                <p class="text-xs text-red-400">
                    ⚠️ <strong>PENTING:</strong> Hapus file <code>install.php</code> dari server setelah selesai untuk keamanan!
                </p>
            </div>
        </div>

        <div class="flex gap-3">
            <a href="index.php"
               class="flex-1 py-3 bg-gradient-to-r from-emerald-600 to-emerald-500 hover:from-emerald-500 hover:to-emerald-400 rounded-xl font-medium transition-all text-center">
                🚀 Buka Dashboard
            </a>
            <a href="index.php?page=qrcode"
               class="flex-1 py-3 glass rounded-xl text-sm text-gray-300 hover:text-white transition-all text-center">
                📱 Scan QR Code
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Footer -->
    <p class="text-center text-xs text-gray-700 mt-6">
        Imsyak Bot v1.0.0 — Powered by Baileys + Kemenag API
    </p>
</div>
</body>
</html>
