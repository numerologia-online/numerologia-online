<?php
declare(strict_types=1);
// Protected Red Flag preview. No database writes, no payments, no public raw files.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function done(int $code, string $error): void { http_response_code($code); echo json_encode(['ok'=>false,'error'=>$error]); exit; }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['https://нумерология.online', 'https://xn--c1adkkdfjbp1a4l.online', 'https://numerologia-online.github.io'];
if ($origin !== '') {
    if (!in_array($origin, $allowed, true)) done(403, 'ORIGIN_DENIED');
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') done(405, 'METHOD_NOT_ALLOWED');
$raw = file_get_contents('php://input');
if (!is_string($raw) || strlen($raw) > 8192) done(400, 'INVALID_REQUEST');
$input = json_decode($raw, true);
if (!is_array($input)) done(400, 'INVALID_JSON');
$initData = $input['init_data'] ?? null;
$path = $input['path'] ?? null;
if (!is_string($initData) || strlen($initData) > 4096 || !is_string($path)) done(403, 'AUTH_REQUIRED');
// Only author-approved Red Flag answer files, not arbitrary GitHub paths.
if (!preg_match('~^\./data/redflag/(?:love/published/[0-9]{1,2}-[0-9]{1,2}|[a-z0-9-]+/[a-z0-9-]+)\.json$~D', $path)) done(400, 'PATH_DENIED');
$configPath = dirname(__DIR__, 3) . '/private/numi-secure-access/config.local.php';
if (!is_file($configPath)) done(503, 'CONFIG_NOT_FOUND');
$config = require $configPath;
if (!is_array($config)) done(503, 'CONFIG_INVALID');
$githubToken = $config['github_token'] ?? '';
$botToken = getenv('NUMI_TELEGRAM_BOT_TOKEN') ?: ($config['telegram_bot_token'] ?? '');
$ownerId = getenv('NUMI_OWNER_TELEGRAM_ID') ?: ($config['owner_telegram_id'] ?? '');
if (!is_string($githubToken) || $githubToken === '' || !is_string($botToken) || $botToken === '' || (string)$ownerId === '') done(503, 'AUTH_CONFIG_NOT_READY');
parse_str($initData, $parts);
$providedHash = $parts['hash'] ?? '';
if (!is_string($providedHash) || !preg_match('/^[a-f0-9]{64}$/', $providedHash)) done(403, 'INVALID_TELEGRAM_AUTH');
unset($parts['hash']);
$check = [];
foreach ($parts as $key => $value) { if (!is_string($value)) done(403, 'INVALID_TELEGRAM_AUTH'); $check[] = $key . '=' . $value; }
sort($check, SORT_STRING);
$secret = hash_hmac('sha256', $botToken, 'WebAppData', true);
$expected = hash_hmac('sha256', implode("\n", $check), $secret);
if (!hash_equals($expected, $providedHash)) done(403, 'INVALID_TELEGRAM_AUTH');
$authDate = isset($parts['auth_date']) ? (int)$parts['auth_date'] : 0;
if ($authDate <= 0 || abs(time() - $authDate) > 86400) done(403, 'EXPIRED_TELEGRAM_AUTH');
$user = json_decode($parts['user'] ?? '', true);
if (!is_array($user) || (string)($user['id'] ?? '') !== (string)$ownerId) done(403, 'OWNER_ONLY_PREVIEW');
if (!function_exists('curl_init')) done(503, 'CURL_UNAVAILABLE');
$file = substr($path, 2);
$url = 'https://api.github.com/repos/numerologia-online/numi-numi-on-private/contents/' . $file;
$ch = curl_init($url);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>15,
  CURLOPT_HTTPHEADER=>['Authorization: Bearer ' . $githubToken,'Accept: application/vnd.github+json','User-Agent: Numi-Redflag-Private-Reader','X-GitHub-Api-Version: 2022-11-28']]);
$response = curl_exec($ch);
$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if (!is_string($response) || $status !== 200) done(502, 'PRIVATE_GITHUB_UNAVAILABLE');
$payload = json_decode($response, true);
if (!is_array($payload) || ($payload['encoding'] ?? '') !== 'base64' || !is_string($payload['content'] ?? null)) done(502, 'INVALID_GITHUB_RESPONSE');
$content = base64_decode($payload['content'], true);
$result = is_string($content) ? json_decode($content, true) : null;
if (!is_array($result)) done(502, 'INVALID_PRIVATE_JSON');
header('X-Numi-Content-Source: private-github');
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
