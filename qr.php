<?php
/**
 * QR Code Image Server
 * Membaca qr.txt dari Baileys dan menghasilkan gambar QR via external API
 */

$qrFile = __DIR__ . '/data/qr.txt';

if (!file_exists($qrFile)) {
    http_response_code(404);
    // Return 1x1 transparent pixel
    header('Content-Type: image/gif');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}

$qrData = trim(file_get_contents($qrFile));

if (empty($qrData)) {
    http_response_code(404);
    header('Content-Type: image/gif');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}

// Generate via api.qrserver.com
$size = $_GET['size'] ?? '300x300';
$apiUrl = 'https://api.qrserver.com/v1/create-qr-code/'
    . '?size=' . $size
    . '&margin=10'
    . '&ecc=M'
    . '&data=' . urlencode($qrData);

$ctx = stream_context_create([
    'http' => [
        'timeout' => 10,
        'method' => 'GET',
        'header' => 'User-Agent: ImsyakBot/1.0'
    ],
    'ssl' => [
        'verify_peer' => false,
        'verify_peer_name' => false,
    ]
]);

$imageData = @file_get_contents($apiUrl, false, $ctx);

if ($imageData === false || strlen($imageData) < 100) {
    // Fallback: coba google charts
    $chartUrl = 'https://chart.googleapis.com/chart?chs=300x300&cht=qr&chl=' . urlencode($qrData) . '&choe=UTF-8';
    $imageData = @file_get_contents($chartUrl, false, $ctx);
}

if ($imageData && strlen($imageData) > 100) {
    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo $imageData;
} else {
    // Fallback: tampilkan teks QR data sebagai SVG
    header('Content-Type: image/svg+xml');
    header('Cache-Control: no-cache');
    echo '<?xml version="1.0" encoding="UTF-8"?>';
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300">';
    echo '<rect width="300" height="300" fill="white"/>';
    echo '<text x="150" y="140" text-anchor="middle" font-size="14" fill="red">QR API Error</text>';
    echo '<text x="150" y="165" text-anchor="middle" font-size="10" fill="gray">Periksa koneksi server</text>';
    echo '</svg>';
}
