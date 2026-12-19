<?php
/**
 * Нумерология Онлайн - REG.RU-only Telegram polling adapter.
 * Install next to telegram-reg-stage-15-10-2026.php in /api/.
 * Run ONLY as PHP CLI (through ISPmanager's scheduler).
 *
 * --selftest       Tests existing token / Telegram connectivity / existing handler.
 *                  Does NOT change webhook, user data, or subscriptions.
 * --switch-and-run Explicitly removes the unreachable webhook without dropping
 *                  queued messages, then retrieves and answers them.
 * --run            Processes queued messages, WITHOUT changing webhook.
 *
 * NEVER run --switch-and-run periodically. Schedule only --run every minute.
 * Keeps offset/lock under ~/private; doesn't touch daily forecast CRON.
 * No tokens, passwords or user IDs are stored in this source file.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const POLLER_VERSION = 'reg-php-poller-v1-2026-10-15';
const REG_WEBHOOK_HANDLER = 'https://xn--c1adkkdfjbp1a4l.online/api/telegram-reg-stage-15-10-2026.php';
const MAX_BATCHES_PER_RUN = 4;
const BATCH_SIZE = 30;

function privatePath(string $name): string
{
    return dirname(__DIR__, 3) . '/private/' . $name;
}

function output(array $data, int $exitCode = 0): never
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
    exit($exitCode);
}

function token(): string
{
    $path = privatePath('bot-config.php');
    if (!is_file($path)) throw new RuntimeException('CONFIG_NOT_FOUND');
    $config = require $path;
    $value = is_array($config) ? ($config['token'] ?? null) : null;
    if (!is_string($value) || !preg_match('/^8814989076:[a-zA-Z0-9_-]{30,100}$/D', $value)) {
        throw new RuntimeException('CONFIG_INVALID');
    }
    return $value;
}

function postJSON(string $url, array $payload, array $headers = [], int $timeout = 16): array
{
    if (!function_exists('curl_init')) throw new RuntimeException('CURL_UNAVAILABLE');
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $h = curl_init($url);
    if ($h === false) throw new RuntimeException('CURL_INIT_FAILED');
    curl_setopt_array($h, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 7,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'NumerologiaREGPoller/1.0',
    ]);
    $body = curl_exec($h);
    $http = (int)curl_getinfo($h, CURLINFO_HTTP_CODE);
    $curlErrno = curl_errno($h);
    curl_close($h);
    if ($curlErrno !== 0 || !is_string($body)) {
        throw new RuntimeException('HTTPS_REQUEST_FAILED');
    }
    $decoded = json_decode($body, true);
    if ($http !== 200 || !is_array($decoded)) {
        throw new RuntimeException('HTTP_' . $http . '_OR_BAD_JSON');
    }
    return $decoded;
}

function botAPI(string $botToken, string $method, array $params = []): array
{
    $result = postJSON('https://api.telegram.org/bot' . $botToken . '/' . $method, $params);
    if (($result['ok'] ?? null) !== true) {
        $code = (int)($result['error_code'] ?? 0);
        throw new RuntimeException('TELEGRAM_' . $method . '_ERROR_' . $code);
    }
    return $result;
}

function forwardToExistingHandler(string $botToken, array $update): array
{
    $secret = hash('sha256', 'numerologia-online:webhook:v1:' . $botToken);
    return postJSON(REG_WEBHOOK_HANDLER, $update, ['X-Telegram-Bot-Api-Secret-Token: ' . $secret], 20);
}

function sanityCheck(string $botToken): array
{
    $me = botAPI($botToken, 'getMe');
    $hook = botAPI($botToken, 'getWebhookInfo');
    $info = $hook['result'] ?? [];
    // /catalog does not access the users table or change subscriptions.
    $sample = [
        'update_id' => 123456789,
        'message' => [
            'message_id' => 1,
            'from' => ['id' => 987654321, 'is_bot' => false, 'first_name' => 'Diagnostic'],
            'chat' => ['id' => 987654321, 'type' => 'private'],
            'date' => time(),
            'text' => '/catalog',
        ],
    ];
    $reply = forwardToExistingHandler($botToken, $sample);
    $okay = ($reply['method'] ?? '') === 'sendMessage'
        && (int)($reply['chat_id'] ?? 0) === 987654321
        && isset($reply['reply_markup']['inline_keyboard']);
    return [
        'ok' => $okay,
        'version' => POLLER_VERSION,
        'telegram_get_me' => ($me['result']['is_bot'] ?? false) === true ? 'READY' : 'FAILED',
        'existing_handler' => $okay ? 'READY' : 'UNEXPECTED_REPLY',
        'webhook_active' => (string)($info['url'] ?? '') !== '',
        'pending_messages' => (int)($info['pending_update_count'] ?? 0),
        'no_changes_made' => true,
    ];
}

function sendResponse(string $botToken, array $update): void
{
    $message = $update['message'] ?? null;
    if (!is_array($message) || ($message['chat']['type'] ?? null) !== 'private') return;
    $chatId = $message['chat']['id'] ?? null;
    $fromId = $message['from']['id'] ?? null;
    $msgText = $message['text'] ?? null;
    if (!is_int($chatId) || $chatId <= 0 || !is_int($fromId) || $chatId !== $fromId || !is_string($msgText)) return;
    // Use the already-tested handler for all texts, buttons, birth date, subscription,
    // catalog and SQL logic. No logic is duplicated in this polling adapter.
    $reply = forwardToExistingHandler($botToken, $update);
    if (($reply['ok'] ?? null) === true && !isset($reply['method'])) return;
    if (($reply['method'] ?? null) !== 'sendMessage' || (int)($reply['chat_id'] ?? 0) !== $chatId) {
        throw new RuntimeException('HANDLER_UNEXPECTED_RESPONSE');
    }
    unset($reply['method']);
    botAPI($botToken, 'sendMessage', $reply);
}

function readOffset(string $path): ?int
{
    if (!is_file($path)) return null;
    $raw = trim((string)file_get_contents($path));
    if (!ctype_digit($raw) || strlen($raw) > 17) throw new RuntimeException('INVALID_SAVED_OFFSET');
    return (int)$raw;
}

function storeOffset(string $path, int $offset): void
{
    $temp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $bytes = file_put_contents($temp, (string)$offset . "\n", LOCK_EX);
    if ($bytes === false || !chmod($temp, 0600) || !rename($temp, $path)) {
        @unlink($temp);
        throw new RuntimeException('CANNOT_SAVE_OFFSET');
    }
}

function runPoller(string $botToken, bool $switch): array
{
    $lockPath = privatePath('numerologia-telegram-poller.lock');
    $offsetPath = privatePath('numerologia-telegram-poller-offset.txt');
    $lock = fopen($lockPath, 'c+');
    if ($lock === false) throw new RuntimeException('CANNOT_OPEN_LOCK');
    @chmod($lockPath, 0600);
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return ['ok' => true, 'version' => POLLER_VERSION, 'status' => 'ALREADY_RUNNING', 'processed' => 0];
    }
    try {
        if ($switch) {
            // Explicit user-requested activation only; retain Telegram's queue.
            botAPI($botToken, 'deleteWebhook', ['drop_pending_updates' => false]);
        }
        $info = botAPI($botToken, 'getWebhookInfo');
        if ((string)($info['result']['url'] ?? '') !== '') {
            throw new RuntimeException('WEBHOOK_STILL_ACTIVE');
        }
        $offset = readOffset($offsetPath);
        $processed = 0;
        $ignored = 0;
        for ($batch = 0; $batch < MAX_BATCHES_PER_RUN; ++$batch) {
            $args = ['limit' => BATCH_SIZE, 'timeout' => 0, 'allowed_updates' => ['message']];
            if ($offset !== null) $args['offset'] = $offset;
            $result = botAPI($botToken, 'getUpdates', $args);
            $items = $result['result'] ?? null;
            if (!is_array($items)) throw new RuntimeException('INVALID_GETUPDATES_RESPONSE');
            if (!$items) break;
            foreach ($items as $entry) {
                if (!is_array($entry) || !isset($entry['update_id']) || !is_int($entry['update_id'])) {
                    throw new RuntimeException('INVALID_UPDATE_ID');
                }
                $newOffset = $entry['update_id'] + 1;
                if ($offset !== null && $newOffset <= $offset) continue;
                // On failure, do NOT acknowledge this update. It will be retried.
                sendResponse($botToken, $entry);
                if (!isset($entry['message']['text'])) ++$ignored;
                storeOffset($offsetPath, $newOffset);
                $offset = $newOffset;
                ++$processed;
            }
            if (count($items) < BATCH_SIZE) break;
        }
        // Confirm last processed update on Telegram side. The next run will
        // process any newly returned messages, using persisted offset.
        if ($offset !== null) botAPI($botToken, 'getUpdates', ['offset' => $offset, 'limit' => 1, 'timeout' => 0, 'allowed_updates' => ['message']]);
        return [
            'ok' => true,
            'version' => POLLER_VERSION,
            'mode' => 'POLLING',
            'processed' => $processed,
            'non_text_or_ignored' => $ignored,
            'offset_saved' => $offset !== null,
        ];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

$arg = $argv[1] ?? '';
if (!in_array($arg, ['--selftest', '--run', '--switch-and-run'], true) || count($argv) !== 2) {
    output(['ok' => false, 'error' => 'USAGE: --selftest | --run | --switch-and-run'], 1);
}
try {
    $botToken = token();
    if ($arg === '--selftest') output(sanityCheck($botToken));
    output(runPoller($botToken, $arg === '--switch-and-run'));
} catch (Throwable $e) {
    // Never print Telegram tokens, message contents or secret file paths.
    $code = $e->getMessage();
    if (!preg_match('/^[A-Z0-9_]+$/D', $code)) $code = 'UNEXPECTED_ERROR';
    output(['ok' => false, 'version' => POLLER_VERSION, 'error' => $code], 1);
}
