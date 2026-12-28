<?php
require_once 'config/auth_check.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

function respond(array $data) {
    echo json_encode($data);
    exit;
}

$q = trim($_GET['q'] ?? '');

if ($q === '' || mb_strlen($q) < 3) {
    respond(['ok' => false, 'error' => 'Please type at least 3 characters.']);
}
if (mb_strlen($q) > 120) {
    respond(['ok' => false, 'error' => 'Location text is too long.']);
}

// Nominatim asks for results to be cached; 24 hours keeps this well within its usage policy.
$cacheFile = sys_get_temp_dir() . '/tcp_geo_' . md5(mb_strtolower($q)) . '.json';
if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < 86400) {
    $cached = json_decode(file_get_contents($cacheFile), true);
    if (is_array($cached)) {
        respond($cached);
    }
}

$url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
    'q' => $q,
    'format' => 'jsonv2',
    'limit' => 1,
]);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_HTTPHEADER     => [
        'User-Agent: TutorConnectPekan/1.0 (https://github.com/dangpiu/TutorConnectPekan)',
        'Accept: application/json',
    ],
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false) {
    respond(['ok' => false, 'error' => 'Could not reach the map service. Check your internet connection.']);
}
if ($httpCode === 429) {
    respond(['ok' => false, 'error' => 'The map service is busy. Please wait a moment and try again.']);
}
if ($httpCode !== 200) {
    respond(['ok' => false, 'error' => 'The map service returned an error (code ' . $httpCode . ').']);
}

$data = json_decode($response, true);
if (!is_array($data)) {
    respond(['ok' => false, 'error' => 'Could not read the map service response.']);
}

if (count($data) === 0) {
    $result = ['ok' => false, 'error' => 'No place found for that text. Try a more specific name.'];
    file_put_contents($cacheFile, json_encode($result));
    respond($result);
}

$first = $data[0];
if (!isset($first['lat'], $first['lon'])) {
    respond(['ok' => false, 'error' => 'The map service did not return coordinates.']);
}

$result = [
    'ok'    => true,
    'lat'   => (float)$first['lat'],
    'lng'   => (float)$first['lon'],
    'label' => $first['display_name'] ?? $q,
];
file_put_contents($cacheFile, json_encode($result));
respond($result);
