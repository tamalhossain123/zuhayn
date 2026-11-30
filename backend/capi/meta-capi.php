<?php
// Meta Conversions API endpoint for zuhayn.com.
// Receives events from the site's own pages (same-site only), hashes any
// email/phone, and forwards the event to the Meta Graph API. The access
// token lives in a config file ABOVE the document root, never in web code.
//
// Server layout: this file is /home/lpl123/zuhayn.com/capi/meta-capi.php
// and the config is /home/lpl123/meta-capi-config.php.
declare(strict_types=1);

const DATASET_ID = '1125688620303323';
const GRAPH_URL = 'https://graph.facebook.com/v21.0/' . DATASET_ID . '/events';

header('Content-Type: application/json');

function capi_fail(int $status, string $error, array $extra = []): void
{
    http_response_code($status);
    echo json_encode(['error' => $error] + $extra);
    exit;
}

// Same-site only: the request must come from a zuhayn.com page.
$origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
if (!preg_match('#^https://(www\.)?zuhayn\.com(/|$)#', $origin)) {
    capi_fail(403, 'Forbidden');
}

$raw = file_get_contents('php://input');
$body = json_decode($raw ?: '', true);
if (!is_array($body)) {
    capi_fail(400, 'Invalid JSON');
}

$allowed = ['PageView', 'ViewContent', 'Lead', 'Contact'];
$eventName = (string)($body['event_name'] ?? '');
$eventId = (string)($body['event_id'] ?? '');
if (!in_array($eventName, $allowed, true) || $eventId === '') {
    capi_fail(400, 'Missing or unsupported event');
}

$configFile = dirname(__DIR__, 2) . '/meta-capi-config.php';
$config = file_exists($configFile) ? require $configFile : [];
$token = (string)($config['access_token'] ?? '');
if ($token === '' || $token === 'PASTE_TOKEN_HERE') {
    capi_fail(500, 'CAPI token not set');
}

$hash = static function (?string $v): ?string {
    $v = strtolower(trim((string)$v));
    return $v === '' ? null : hash('sha256', $v);
};
$phoneHash = static function (?string $v): ?string {
    $digits = preg_replace('/\D+/', '', (string)$v);
    return $digits === '' ? null : hash('sha256', $digits);
};

$userDataIn = $body['user_data'] ?? [];
if (!is_array($userDataIn)) $userDataIn = [];
$userData = array_filter([
    'em' => isset($userDataIn['email']) ? [$hash($userDataIn['email'])] : null,
    'ph' => isset($userDataIn['phone']) ? [$phoneHash($userDataIn['phone'])] : null,
    'fbp' => $_COOKIE['_fbp'] ?? null,
    'fbc' => $_COOKIE['_fbc'] ?? null,
    'client_ip_address' => trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''))[0]) ?: null,
    'client_user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
], static fn($v) => $v !== null && $v !== '' && $v !== [null]);

$payload = [
    'data' => [[
        'event_name' => $eventName,
        'event_time' => time(),
        'event_id' => $eventId,
        'action_source' => 'website',
        'event_source_url' => (string)($body['event_source_url'] ?? 'https://zuhayn.com/'),
        'user_data' => $userData,
        'custom_data' => $body['custom_data'] ?? new stdClass(),
    ]],
];
if (!empty($config['test_event_code'])) {
    $payload['test_event_code'] = (string)$config['test_event_code'];
}

if (!function_exists('curl_init')) {
    capi_fail(500, 'PHP curl extension is not available on this hosting');
}
$ch = curl_init(GRAPH_URL . '?access_token=' . urlencode($token));
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
]);
$response = curl_exec($ch);
$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
// No curl_close(): it has been a no-op since PHP 8.0 and is deprecated in 8.5.

if ($response === false || $status < 200 || $status >= 300) {
    capi_fail(502, 'Meta rejected the event', ['meta' => json_decode((string)$response, true)]);
}

echo json_encode(['ok' => true]);
