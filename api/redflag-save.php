<?php
declare(strict_types=1);

/**
 * Numerologia Online / Red Flag: temporary delivery tickets for Telegram.
 * Upload this file as /api/redflag-save.php on EXISTING REG.RU hosting.
 * No database schema, webhook change, secret keys or additional services.
 * The 48-hour ticket is NOT proof of purchase or a perpetual subscription.
 * Paid answers must be generated/authorized on the server before ticket issue.
 */

const REDFLAG_ORIGIN = 'https://numerologia-online.github.io';
const REDFLAG_TTL = 172800; // 48 hours to press "Start" in Telegram
const REDFLAG_MAX_TEXT_BYTES = 14000;

function send_json(array $payload, int $status = 200, bool $cors = false): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    if ($cors) {
        header('Access-Control-Allow-Origin: ' . (string)($_SERVER['HTTP_ORIGIN'] ?? REDFLAG_ORIGIN));
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$fromWebsite = in_array($origin, [REDFLAG_ORIGIN, 'https://xn--c1adkkdfjbp1a4l.online', 'https://www.xn--c1adkkdfjbp1a4l.online', 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai', 'https://www.xn----8sbhhqijddjgdebdz2c2o.xn--p1ai'], true);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    if (!$fromWebsite) send_json(['ok' => false, 'error' => 'ORIGIN_NOT_ALLOWED'], 403);
    http_response_code(204);
    header('Access-Control-Allow-Origin: ' . (string)($_SERVER['HTTP_ORIGIN'] ?? REDFLAG_ORIGIN));
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 300');
    exit;
}
if ($method !== 'POST') send_json(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405, $fromWebsite);
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    send_json(['ok' => false, 'error' => 'INVALID_CONTENT_TYPE'], 415, $fromWebsite);
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 18000) {
    send_json(['ok' => false, 'error' => 'TOO_LARGE'], 413, $fromWebsite);
}
$raw = file_get_contents('php://input', false, null, 0, 18001);
if ($raw === false || strlen($raw) > 18000) send_json(['ok' => false, 'error' => 'TOO_LARGE'], 413, $fromWebsite);
$data = json_decode($raw, true);
if (!is_array($data) || array_key_exists(0, $data)) {
    send_json(['ok' => false, 'error' => 'BAD_JSON'], 400, $fromWebsite);
}
$action = $data['action'] ?? '';
if (!in_array($action, ['create', 'read', 'consume'], true)) {
    send_json(['ok' => false, 'error' => 'UNKNOWN_ACTION'], 400, $fromWebsite);
}
// Only the public website creates tickets. The Worker uses read/consume.
// Bearer tickets are random 192-bit capabilities. No user ID is accepted.
if ($action === 'create' && !$fromWebsite) send_json(['ok' => false, 'error' => 'ORIGIN_NOT_ALLOWED'], 403);
if ($action !== 'create' && $origin !== '') send_json(['ok' => false, 'error' => 'WORKER_ONLY'], 403, $fromWebsite);

$root = getenv('REDFLAG_TICKET_DIR');
$dir = is_string($root) && $root !== '' ? $root : dirname(__DIR__, 2) . '/.numerologia-redflag-tickets';
if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
    send_json(['ok' => false, 'error' => 'STORAGE_UNAVAILABLE'], 503, $fromWebsite);
}

function ticket_path(string $dir, string $ticket): string
{
    return $dir . '/' . hash('sha256', $ticket) . '.json';
}

if ($action === 'create') {
    $text = $data['text'] ?? null;
    if (!is_string($text) || strlen($text) < 110 || strlen($text) > REDFLAG_MAX_TEXT_BYTES
        || !str_starts_with($text, "🚩 Мужчина или Red Flag\n")
        || !str_contains($text, "\nВопрос: ")
        || !str_contains($text, "\nДата рождения мужчины: ")
        || !(str_contains($text, 'https://numerologia-online.github.io/numerologia-online/') || str_contains($text, 'https://xn--c1adkkdfjbp1a4l.online/') || str_contains($text, 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/'))
        || !str_contains($text, 'https://t.me/Numerologiaonline_bot')
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text)) {
        send_json(['ok' => false, 'error' => 'INVALID_ANSWER'], 400, true);
    }
    // Lightweight abuse guard without storing raw IPs.
    $client = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $rateFile = $dir . '/rate-' . hash('sha256', gmdate('Y-m-d') . '|' . $client) . '.txt';
    $rate = @fopen($rateFile, 'c+');
    if (!$rate) send_json(['ok' => false, 'error' => 'STORAGE_UNAVAILABLE'], 503, true);
    if (!flock($rate, LOCK_EX)) { fclose($rate); send_json(['ok' => false, 'error' => 'STORAGE_UNAVAILABLE'], 503, true); }
    $old = stream_get_contents($rate);
    $parts = explode(':', is_string($old) ? $old : '');
    $window = (int)($parts[0] ?? 0);
    $count = (int)($parts[1] ?? 0);
    if ($window > time() || time() - $window >= 3600) { $window = time(); $count = 0; }
    if ($count >= 40) {
        flock($rate, LOCK_UN);
        fclose($rate);
        send_json(['ok' => false, 'error' => 'RATE_LIMIT'], 429, true);
    }
    rewind($rate);
    ftruncate($rate, 0);
    fwrite($rate, $window . ':' . ($count + 1));
    fflush($rate);
    flock($rate, LOCK_UN);
    fclose($rate);

    $ticket = 'r_' . rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    $record = json_encode(['expires' => time() + REDFLAG_TTL, 'text' => $text],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tmp = @tempnam($dir, 'rf-');
    if ($record === false || !$tmp || @file_put_contents($tmp, $record, LOCK_EX) === false
        || !@chmod($tmp, 0600) || !@rename($tmp, ticket_path($dir, $ticket))) {
        if ($tmp) @unlink($tmp);
        send_json(['ok' => false, 'error' => 'STORAGE_UNAVAILABLE'], 503, true);
    }
    // Opportunistic expiry removal, bounded per request; no cron needed.
    if (random_int(1, 15) === 1) {
        $checked = 0;
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            if (++$checked > 60) break;
            if (@filemtime($file) < time() - REDFLAG_TTL - 3600) @unlink($file);
        }
    }
    send_json(['ok' => true, 'ticket' => $ticket, 'expires_in' => REDFLAG_TTL], 200, true);
}

$ticket = $data['ticket'] ?? null;
if (!is_string($ticket) || !preg_match('/^r_[A-Za-z0-9_-]{32}$/D', $ticket)) {
    send_json(['ok' => false, 'error' => 'INVALID_TICKET'], 400);
}
$file = ticket_path($dir, $ticket);
if (!is_file($file)) send_json(['ok' => false, 'error' => 'NOT_FOUND'], 404);
$record = json_decode((string)@file_get_contents($file), true);
if (!is_array($record) || !isset($record['expires'], $record['text'])
    || !is_int($record['expires']) || $record['expires'] < time()
    || !is_string($record['text'])) {
    @unlink($file);
    send_json(['ok' => false, 'error' => 'EXPIRED'], 410);
}
if ($action === 'consume') {
    @unlink($file);
    send_json(['ok' => true]);
}
send_json(['ok' => true, 'text' => $record['text']]);
