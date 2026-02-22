<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$dataDir = __DIR__ . '/data';
if (!is_dir($dataDir)) mkdir($dataDir, 0755, true);

$configFile = $dataDir . '/config.json';
$schedulesFile = $dataDir . '/schedules.json';
$logsFile = $dataDir . '/logs.json';
$authDir = $dataDir . '/auth';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

function curlGet($url) {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; ImsyakBot/1.0)',
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($httpCode === 200 && $result) {
        return json_decode($result, true);
    }
    return null;
}

function loadConfig() {
    global $configFile;
    if (file_exists($configFile)) {
        return json_decode(file_get_contents($configFile), true);
    }
    return [
        'prefix' => '!',
        'ownerNumber' => '',
        'autoReply' => true,
        'broadcastDaily' => false,
        'broadcastTime' => '04:00',
        'defaultCity' => '1301',
        'botName' => 'Imsyak Bot'
    ];
}

function saveConfig($config) {
    global $configFile;
    file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT));
}

function loadSchedules() {
    global $schedulesFile;
    if (file_exists($schedulesFile)) {
        return json_decode(file_get_contents($schedulesFile), true) ?? [];
    }
    return [];
}

function saveSchedules($schedules) {
    global $schedulesFile;
    file_put_contents($schedulesFile, json_encode($schedules, JSON_PRETTY_PRINT));
}

switch ($action) {
    
    case 'prayer':
        $cityId = $_GET['city'] ?? '1301';
        $date = $_GET['date'] ?? null;
        
        if ($date) {
            $parts = explode('-', $date);
            if (count($parts) === 3) {
                $url = "https://api.myquran.com/v2/sholat/jadwal/{$cityId}/{$parts[0]}/{$parts[1]}/{$parts[2]}";
            } else {
                $url = "https://api.myquran.com/v2/sholat/jadwal/{$cityId}/" . date('Y/m/d');
            }
        } else {
            $url = "https://api.myquran.com/v2/sholat/jadwal/{$cityId}/" . date('Y/m/d');
        }
        
        $data = curlGet($url);
        
        if ($data && isset($data['data'])) {
            $d = $data['data'];
            echo json_encode([
                'success' => true,
                'lokasi' => $d['lokasi'] ?? '',
                'tanggal' => $d['jadwal']['tanggal'] ?? date('d F Y'),
                'jadwal' => $d['jadwal'] ?? null,
                'daerah' => $d['daerah'] ?? ''
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal mengambil data jadwal sholat']);
        }
        break;
    
    case 'imsak':
        $cityId = $_GET['city'] ?? '1301';
        $month = $_GET['month'] ?? date('m');
        $year = $_GET['year'] ?? date('Y');
        
        $url = "https://api.myquran.com/v2/sholat/jadwal/{$cityId}/{$year}/{$month}";
        $data = curlGet($url);
        
        if ($data && isset($data['data'])) {
            $d = $data['data'];
            echo json_encode([
                'success' => true,
                'lokasi' => $d['lokasi'] ?? '',
                'schedules' => $d['jadwal'] ?? []
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal mengambil jadwal imsak']);
        }
        break;
    
    case 'cities':
        // Hanya 2 kota yang didukung
        echo json_encode([
            'success' => true,
            'cities' => [
                ['id' => '1423', 'lokasi' => 'KAB. SEMARANG'],
                ['id' => '1432', 'lokasi' => 'KOTA SALATIGA'],
            ]
        ]);
        break;
    
    case 'save_config':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $config = loadConfig();
            $config['botName'] = htmlspecialchars($_POST['botName'] ?? 'Imsyak Bot');
            $config['prefix'] = filter_input(INPUT_POST, 'prefix', FILTER_SANITIZE_SPECIAL_CHARS) ?: '!';
            $config['ownerNumber'] = preg_replace('/[^0-9]/', '', $_POST['ownerNumber'] ?? '');
            $config['defaultCity'] = preg_replace('/[^0-9]/', '', $_POST['defaultCity'] ?? '1301');
            $config['autoReply'] = isset($_POST['autoReply']);
            $config['broadcastDaily'] = isset($_POST['broadcastDaily']);
            $config['broadcastTime'] = preg_match('/^\d{2}:\d{2}$/', $_POST['broadcastTime'] ?? '') ? $_POST['broadcastTime'] : '04:00';
            
            saveConfig($config);
            header('Location: index.php?page=settings&saved=1');
            exit;
        }
        break;
    
    case 'add_schedule':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $schedules = loadSchedules();
            $groupId = filter_input(INPUT_POST, 'group_id', FILTER_SANITIZE_SPECIAL_CHARS);
            $cityId = preg_replace('/[^0-9]/', '', $_POST['city_id'] ?? '1301');
            $name = htmlspecialchars($_POST['schedule_name'] ?? 'Broadcast');
            $msgType = filter_input(INPUT_POST, 'message_type', FILTER_SANITIZE_SPECIAL_CHARS);
            
            // Load group name
            $groups = [];
            $groupsFile = $dataDir . '/groups.json';
            if (file_exists($groupsFile)) {
                $groups = json_decode(file_get_contents($groupsFile), true) ?? [];
            }
            $groupName = '';
            foreach ($groups as $g) {
                if ($g['id'] === $groupId) {
                    $groupName = $g['name'];
                    break;
                }
            }
            
            $schedules[] = [
                'id' => uniqid(),
                'name' => $name,
                'groupId' => $groupId,
                'groupName' => $groupName,
                'cityId' => $cityId,
                'messageType' => $msgType,
                'enabled' => true,
                'createdAt' => date('c')
            ];
            
            saveSchedules($schedules);
            header('Location: index.php?page=broadcast&added=1');
            exit;
        }
        break;
    
    case 'delete_schedule':
        $idx = (int)($_GET['id'] ?? -1);
        $schedules = loadSchedules();
        if ($idx >= 0 && isset($schedules[$idx])) {
            array_splice($schedules, $idx, 1);
            saveSchedules($schedules);
        }
        header('Location: index.php?page=broadcast');
        exit;
    
    case 'toggle_schedule':
        $idx = (int)($_GET['id'] ?? -1);
        $schedules = loadSchedules();
        if ($idx >= 0 && isset($schedules[$idx])) {
            $schedules[$idx]['enabled'] = !$schedules[$idx]['enabled'];
            saveSchedules($schedules);
        }
        echo json_encode(['success' => true]);
        break;
    
    case 'clear_logs':
        file_put_contents($logsFile, '[]');
        header('Location: index.php?page=logs');
        exit;
    
    case 'logout':
        // Remove auth files
        if (is_dir($authDir)) {
            array_map('unlink', glob($authDir . '/*'));
            rmdir($authDir);
        }
        // Remove QR
        $qrFile = $dataDir . '/qr.txt';
        if (file_exists($qrFile)) unlink($qrFile);
        // Reset status
        $statusFile = $dataDir . '/status.json';
        if (file_exists($statusFile)) {
            $statusData = json_decode(file_get_contents($statusFile), true);
            $statusData['status'] = 'disconnected';
            file_put_contents($statusFile, json_encode($statusData));
        }
        header('Location: index.php?page=qrcode');
        exit;
    
    case 'status':
        $statusFile = $dataDir . '/status.json';
        if (file_exists($statusFile)) {
            echo file_get_contents($statusFile);
        } else {
            echo json_encode(['status' => 'offline']);
        }
        break;
    
    case 'test_send':
        // Test endpoint to verify bot is working
        echo json_encode([
            'success' => true,
            'message' => 'API endpoint aktif',
            'time' => date('c')
        ]);
        break;
    
    default:
        echo json_encode([
            'success' => false,
            'message' => 'Action tidak dikenal: ' . htmlspecialchars($action)
        ]);
}
