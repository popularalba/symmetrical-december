<?php
// CONFIG
$api_key    = '83f8644118f38a475c2bb309a2dbbd35f652a587eae9ea065a0ffef2aa00b2a6'; // API ключ.
$offer_id   = 105; // ID оффера.
$stream     = 'hvWVHsupeb'; // Конкретный поток (не обязательно).
$preland    = false; // Если нужен переход на приленд оффера, ставьте true если нет, не меняйте.
$api_domain = '102.220.161.87';
// НИЖЕ НИЧЕГО НЕ МЕНЯЕМ.

$subid    = trim($_GET['subid'] ?? '');
$cacheDir = __DIR__ . '/links/';

function jsonError(string $message, int $httpCode = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($httpCode);
    echo json_encode(['success' => false, 'error' => $message]);
    exit;
}

function redirect(string $url, ?string $subid = null): void
{
    if (!empty($subid)) {
        $subid = urlencode($subid);
        $url .= (strpos($url, '?') !== false)
            ? "&subid={$subid}"
            : "?subid={$subid}";
    }
    // debug=1 — не редиректим, а показываем итоговый URL (для стейджа/проверки)
    if (!empty($_GET['debug'])) {
        header('Content-Type: text/plain; charset=utf-8');
        echo $url;
        exit;
    }

    header("Location: {$url}", true, 302);
    header('Cache-Control: no-store');
    exit;
}

$file = $cacheDir . md5($offer_id . '_' . $stream . '_' . $api_domain);
if (file_exists($file)) {
    if (filemtime($file) + 300 < time()) {
        unlink($file); // просрочено
    } else {
        $link = json_decode(file_get_contents($file), true);

        if (!empty($link['url'])) {
            redirect($link['url'], $subid);
        }

        jsonError('No URL in cached response');
    }
}

$data = [
    'offer_id' => (int) $offer_id,
    'api_key'  => trim($api_key),
    'preland'  => (bool) $preland,
];

if (!empty($stream)) {
    $data['stream'] = $stream;
}

$url = "https://" . $api_domain . "/api/v1/getStreamURL";

function curlRequest(string $url, array $data): array
{
    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($data),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 8,
    ]);

    $response = curl_exec($curl);
    $error    = curl_error($curl);
    $errno    = curl_errno($curl);
    $info     = curl_getinfo($curl);

    curl_close($curl);

    return [$response, $error, $errno, $info];
}

[$response, $error, $errno, $info] = curlRequest($url, $data);
$result = json_decode($response, true);

if ($errno) {
    jsonError('CURL error: ' . $error);
}

$httpCode = $info['http_code'] ?? 0;
if ($httpCode !== 200) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($httpCode ?: 502);
    echo json_encode($result);
    exit;
}

if (!isset($result['url'])) {
    jsonError('No URL in API response');
}

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}

// Атомарная запись кэша: во временный файл + rename
$tmp = $file . '.' . uniqid('', true) . '.tmp';
if (file_put_contents($tmp, json_encode($result)) !== false) {
    rename($tmp, $file);
}

// Финальный редирект
redirect($result['url'], $subid);
