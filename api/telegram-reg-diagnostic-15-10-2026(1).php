<?php
/**
 * Temporary, read-only Telegram webhook diagnostic for Numerologia Online.
 * Place beside telegram-reg-stage-15-10-2026.php on REG.RU.
 * Protected by random one-time access key. Delete after the check.
 * This script DOES NOT call setWebhook, deleteWebhook, sendMessage, nor change DB.
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

const DIAG_KEY = '8eeca56b26bbf8b8c3786048f5171f86';
const BOT_ID = '8814989076';
const REG_STAGE = 'https://xn--c1adkkdfjbp1a4l.online/api/telegram-reg-stage-15-10-2026.php';

function done(int $code, array $data): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') done(405, ['error' => 'METHOD_NOT_ALLOWED']);
if (!isset($_GET['check']) || !is_string($_GET['check']) || !hash_equals(DIAG_KEY, $_GET['check'])) {
    done(403, ['error' => 'ACCESS_DENIED']);
}
if (!function_exists('curl_init')) done(503, ['error' => 'CURL_NOT_AVAILABLE']);

function request(string $url, ?string $body = null, array $headers = []): array {
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 11,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'NumerologiaWebhookDiagnostic/1.0',
    ]);
    if ($body !== null) {
        curl_setopt($handle, CURLOPT_POST, true);
        curl_setopt($handle, CURLOPT_HTTPHEADER, array_merge(['Content-Type: application/json'], $headers));
        curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
    }
    $start = microtime(true);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $error = curl_errno($handle) ? curl_error($handle) : null;
    curl_close($handle);
    $json = is_string($raw) ? json_decode($raw, true, 30) : null;
    return [
        'http_status' => $status,
        'elapsed_ms' => round((microtime(true)-$start)*1000),
        'curl_error' => $error !== null ? mb_safe($error, 180) : null,
        'json' => is_array($json) ? $json : null,
        'body_is_json' => is_array($json),
    ];
}
function mb_safe(string $value, int $max): string {
    $value = preg_replace('/bot[0-9]{7,15}:[A-Za-z0-9_-]{30,100}/i', 'bot[REDACTED]', $value) ?? 'ERROR';
    return function_exists('mb_substr') ? mb_substr($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
}

$configPath = dirname(__DIR__, 3) . '/private/bot-config.php';
if (!is_file($configPath)) done(503, ['error'=>'BOT_CONFIG_NOT_FOUND']);
try {
    $config = require $configPath;
    $token = is_array($config) ? ($config['token'] ?? null) : null;
    if (!is_string($token) || !preg_match('/^8814989076:[A-Za-z0-9_-]{30,100}$/D', $token)) {
        done(503, ['error'=>'BOT_CONFIG_INVALID']);
    }
} catch (Throwable $e) { done(503, ['error'=>'BOT_CONFIG_UNAVAILABLE']); }

$api = request('https://api.telegram.org/bot' . $token . '/getWebhookInfo');
$output = [
    'diagnostic' => 'REG_WEBHOOK_DIAGNOSTIC_V1',
    'time_utc' => gmdate('Y-m-d H:i:s'),
    'no_changes_made' => true,
    'telegram_api' => [
        'http_status' => $api['http_status'],
        'elapsed_ms' => $api['elapsed_ms'],
        'curl_error' => $api['curl_error'],
    ],
];

$info = $api['json']['result'] ?? null;
if ($api['http_status'] === 200 && ($api['json']['ok'] ?? false) === true && is_array($info)) {
    $url = (string)($info['url'] ?? '');
    $output['webhook'] = [
        'points_to_reg_ru' => $url === REG_STAGE,
        'handler' => $url === REG_STAGE ? 'REG_RU' : ($url === '' ? 'NOT_CONFIGURED' : 'OTHER_HOST'),
        'pending_messages' => (int) ($info['pending_update_count'] ?? -1),
        'last_error_utc' => isset($info['last_error_date']) ? gmdate('Y-m-d H:i:s', (int)$info['last_error_date']) : null,
        'last_error_message' => isset($info['last_error_message']) ? mb_safe((string)$info['last_error_message'], 320) : null,
        'last_sync_error_utc' => isset($info['last_synchronization_error_date']) ? gmdate('Y-m-d H:i:s', (int)$info['last_synchronization_error_date']) : null,
        'allowed_message_updates' => in_array('message', $info['allowed_updates'] ?? ['message'], true),
    ];
} else {
    $output['webhook'] = ['error' => 'TELEGRAM_WEBHOOK_INFO_UNAVAILABLE', 'api_error' => mb_safe((string)($api['json']['description'] ?? ''), 180)];
}

// Simulates a Telegram /catalog HTTPS POST, entirely within REG.RU.
// Telegram itself never sees this request or response; no chat message is sent.
$synthetic = json_encode([
    'update_id' => 333333333,
    'message' => [
        'message_id'=>1,
        'from'=>['id'=>987654321, 'is_bot'=>false, 'first_name'=>'Diagnostics'],
        'chat'=>['id'=>987654321, 'type'=>'private'],
        'date'=>time(),
        'text'=>'/catalog',
    ]
], JSON_UNESCAPED_SLASHES);
$secret = hash('sha256', 'numerologia-online:webhook:v1:' . $token);
$probe = request(REG_STAGE, $synthetic, ['X-Telegram-Bot-Api-Secret-Token: ' . $secret]);
$reply = $probe['json'];
$output['local_https_post_test'] = [
    'http_status' => $probe['http_status'],
    'elapsed_ms' => $probe['elapsed_ms'],
    'curl_error' => $probe['curl_error'],
    'reply_is_json' => $probe['body_is_json'],
    'reply_method' => is_array($reply) && isset($reply['method']) ? (string)$reply['method'] : null,
    'reply_has_catalogue' => is_array($reply) && isset($reply['reply_markup']['inline_keyboard']),
    'endpoint_error' => isset($reply['error']) && is_string($reply['error']) ? mb_safe($reply['error'], 90) : null,
];

// This is only the health of the diagnostic, not proof of end-to-end Telegram delivery.
done(200, $output);
