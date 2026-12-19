<?php
/**
 * Numerologia Online - daily personal forecasts to Telegram.
 * ONE-OFF CRON DELIVERY TEST: 15 minutes after the first scheduler run, once on 2026-10-16.
 * PHP 8.1+ CLI ONLY. Place inside ~/www/DOMAIN/api/; private configs remain in ~/private/.
 * Does not change webhook, BotFather, Manybot, website or existing database users.
 * Depends on users(telegram_id, chat_id, birth_date, daily_enabled), and on publicly
 * accessible JSON forecast banks (see $bankOrigins below).
 * Usage: php ~/www/DOMAIN/api/numerologia-once-15min-16-10-2026.php --run
 * Cron: every minute, disable the job after the test. Guard sends only after arming + 15 minutes.
 * Test uses the same forecast generation as the standard daily script; never updates the main delivery log.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const EXPECTED_BOT_ID = '8814989076';
const HTTP_TIMEOUT_SECONDS = 12;
const DB_LOG_TABLE = 'daily_forecast_once_20261016';

$zone = new DateTimeZone('Europe/Moscow');
$now = new DateTimeImmutable('now', $zone);
$dayISO = $now->format('Y-m-d');
$mode = $argv[1] ?? '--run';
if (!in_array($mode, ['--run','--check'], true)) {
    fwrite(STDERR, "Usage: php numerologia-daily-10-msk-15-10-2026.php [--check|--run]\n");
    exit(2);
}
function out(string $event, array $data = []): void {
    fwrite(STDOUT, json_encode(['event' => $event] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
}
function cleanError(Throwable $e): string {
    return $e instanceof RuntimeException ? 'RUNTIME_ERROR' : 'SETUP_OR_NETWORK_ERROR';
}

// Remote text banks. Use actual live site if different: update only these URLs.
// No secret tokens or personal data are sent to these public URLs.
$bankOrigins = [
    'https://atelier-8k2m7q.vercel.app/',
    'https://numerologia-online.github.io/numerologia-online/',
];

function httpGetJson(string $url): ?array {
    if (!function_exists('curl_init')) return null;
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => HTTP_TIMEOUT_SECONDS,
        CURLOPT_USERAGENT => 'NumerologiaOnline-Daily/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if (!is_string($body) || $status !== 200 || strlen($body) > 1024 * 1024) return null;
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}
function getBank(string $relative, array $origins): ?array {
    static $cache = [];
    if (array_key_exists($relative, $cache)) return $cache[$relative];
    foreach ($origins as $origin) {
        $url = rtrim($origin, '/') . '/' . $relative;
        $bank = httpGetJson($url);
        if (is_array($bank) && isset($bank['entries']) && is_array($bank['entries'])) {
            return $cache[$relative] = $bank;
        }
    }
    return $cache[$relative] = null;
}
function numDigits(int $n): int {
    return array_sum(array_map('intval', str_split((string) abs($n))));
}
function reduceNine(int $n): int {
    $n = abs($n);
    while ($n > 9) $n = numDigits($n);
    return $n ?: 9;
}
function reduceTwentyTwoBySubtraction(int $n): int {
    $n = abs($n);
    while ($n > 22) $n -= 22;
    return $n ?: 22;
}
function reduceThirtyOneBySubtraction(int $n): int {
    $n = abs($n);
    while ($n > 31) $n -= 31;
    return $n ?: 31;
}
function personalKeys(string $birthISO, DateTimeImmutable $date): ?array {
    $birth = DateTimeImmutable::createFromFormat('!Y-m-d', $birthISO, new DateTimeZone('UTC'));
    if (!$birth || $birth->format('Y-m-d') !== $birthISO || $birth > $date) return null;
    $day = (int)$birth->format('j');
    $month = (int)$birth->format('n');
    $year = (int)$birth->format('Y');
    if ($year < 1900) return null;
    $today = (int)$date->format('j');
    $currentMonth = (int)$date->format('n');
    $currentYear = (int)$date->format('Y');
    // EXACTLY matches personal-day-feature.js - do not change independently.
    $personalYear = reduceNine($day + $month + numDigits($currentYear));
    $personalMonth = reduceNine($personalYear + $currentMonth);
    $personalDay = reduceNine($personalMonth + $today);
    $universalDay = reduceNine($today + $currentMonth + numDigits($currentYear));
    $lifePath = numDigits($day) + numDigits($month) + numDigits($year);
    while ($lifePath > 9 && !in_array($lifePath, [11,22,33], true)) $lifePath = numDigits($lifePath);
    $energy = reduceTwentyTwoBySubtraction($personalDay + $personalMonth + $universalDay + $day + $currentMonth);
    $personalNumber = reduceThirtyOneBySubtraction($lifePath + $day + $today + numDigits($year));
    return [$energy, $personalNumber];
}
function findEntry(array $bank, int $energy, int $number): ?array {
    $value = $bank['entries'][(string)$number] ?? $bank['entries'][$energy . '-' . $number] ?? null;
    return is_array($value) ? $value : null;
}
function buildForecast(string $birthISO, DateTimeImmutable $date, array $origins): ?string {
    $keys = personalKeys($birthISO, $date);
    if (!$keys) return null;
    [$energy, $number] = $keys;
    $filename = sprintf('%02d', $energy);
    $general = getBank('data/day/general/general-day-' . $filename . '.json', $origins);
    if (!$general) return null;
    $main = findEntry($general, $energy, $number);
    if (!is_string($main['text'] ?? null) || trim($main['text']) === '') return null;
    $format = new IntlDateFormatter('ru_RU', IntlDateFormatter::LONG, IntlDateFormatter::NONE, $date->getTimezone());
    $displayDate = $format ? $format->format($date) : $date->format('d.m.Y');
    $message = "🔮 Ваш личный прогноз на {$displayDate}\n\n" . trim($main['text']);
    $practical = getBank('data/day/practical/practical-day-' . $filename . '.json', $origins);
    if ($practical) {
        $advice = findEntry($practical, $energy, $number);
        foreach ([['todayNeed','✅ Сегодня нужно'], ['todayAvoid','⛔ Сегодня нельзя']] as [$key, $heading]) {
            $items = $advice[$key] ?? null;
            if (!is_array($items) || !$items) continue;
            $parts = array_filter(array_map('trim', array_filter($items, 'is_string')));
            if ($parts) $message .= "\n\n{$heading}:\n• " . implode("\n• ", $parts);
        }
    }
    return mb_substr($message, 0, 4000, 'UTF-8');
}
function db(): PDO {
    $path = dirname(__DIR__, 3) . '/private/db.php';
    if (!is_file($path)) throw new RuntimeException('NO_PRIVATE_DB_CONFIG');
    require_once $path;
    if (!function_exists('getDB')) throw new RuntimeException('NO_GETDB');
    $db = getDB();
    if (!$db instanceof PDO) throw new RuntimeException('NO_DATABASE');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}
function configToken(): string {
    $path = dirname(__DIR__, 3) . '/private/bot-config.php';
    if (!is_file($path)) throw new RuntimeException('NO_BOT_CONFIG');
    $config = require $path;
    $token = is_array($config) ? ($config['token'] ?? null) : null;
    if (!is_string($token) || !preg_match('/^([0-9]{5,15}):[A-Za-z0-9_-]{30,100}$/D', $token, $matches)
        || $matches[1] !== EXPECTED_BOT_ID) {
        throw new RuntimeException('BOT_TOKEN_INVALID');
    }
    return $token;
}
function telegramSend(string $token, string $chat, string $text): bool {
    if (!function_exists('curl_init')) throw new RuntimeException('CURL_UNAVAILABLE');
    $handle = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['chat_id'=>$chat, 'text'=>$text, 'disable_web_page_preview'=>'true']),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 7,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $response = curl_exec($handle);
    $http = curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);
    $json = is_string($response) ? json_decode($response, true) : null;
    return $http === 200 && is_array($json) && ($json['ok'] ?? false) === true;
}

try {
    if (!function_exists('mb_substr') || !class_exists('IntlDateFormatter')) throw new RuntimeException('MISSING_PHP_EXTENSIONS');
    $db = db();
    $token = configToken();
    if ($mode === '--check') {
        $count = (int)$db->query('SELECT COUNT(*) FROM users WHERE daily_enabled = 1 AND birth_date IS NOT NULL')->fetchColumn();
        $bank = getBank('data/day/general/general-day-01.json', $bankOrigins);
        // getMe is read-only: checks token + outgoing connection without sending messages.
        $bot = httpGetJson('https://api.telegram.org/bot' . $token . '/getMe');
        out('CHECK', [
            'moscow_date' => $dayISO,
            'database' => 'READY',
            'subscribers_with_birth_date' => $count,
            'forecast_bank' => $bank ? 'READY' : 'UNAVAILABLE',
            'telegram' => ($bot['ok'] ?? false) ? 'READY' : 'UNAVAILABLE',
        ]);
        exit(($bank && ($bot['ok'] ?? false)) ? 0 : 3);
    }
    // The first AUTOMATIC cron invocation arms a 15-minute one-time timer.
    // Both state and database claims make the task idempotent.
    if ($dayISO !== '2026-10-16') {
        out('EXPIRED', ['moscow_date'=>$dayISO]);
        exit(0);
    }
    $statePath = dirname(__DIR__, 3) . '/private/numerologia-once-20261016.state.json';
    $currentUnix = time();
    if (!is_file($statePath)) {
        $armed = @file_put_contents($statePath, json_encode(['due'=>$currentUnix + 900]), LOCK_EX);
        if ($armed === false) throw new RuntimeException('STATE_WRITE_FAILED');
        out('ARMED', ['delay_minutes'=>15]);
        exit(0);
    }
    $state = json_decode((string)@file_get_contents($statePath), true);
    if (!is_array($state) || !isset($state['due']) || !is_int($state['due'])) {
        throw new RuntimeException('BAD_TIMER_STATE');
    }
    if (isset($state['finished_at'])) {
        exit(0);
    }
    if ($currentUnix < $state['due']) {
        out('WAITING', ['seconds_left'=>($state['due'] - $currentUnix)]);
        exit(0);
    }
    if ($currentUnix > $state['due'] + 3600) {
        out('EXPIRED_WINDOW');
        exit(0);
    }
    // MySQL acts as delivery idempotency barrier. A claim is retained even on
    // uncertain network errors to avoid accidentally sending duplicate messages.
    $db->exec('CREATE TABLE IF NOT EXISTS `' . DB_LOG_TABLE . '` (' .
        '`telegram_id` BIGINT UNSIGNED NOT NULL, `forecast_date` DATE NOT NULL,' .
        '`status` VARCHAR(16) NOT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,' .
        '`updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,' .
        'PRIMARY KEY (`telegram_id`,`forecast_date`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $rows = $db->query('SELECT telegram_id, chat_id, birth_date FROM users WHERE daily_enabled = 1 AND birth_date IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC);
    $claim = $db->prepare('INSERT IGNORE INTO `' . DB_LOG_TABLE . '` (telegram_id,forecast_date,status) VALUES (?,?,?)');
    $sent = $db->prepare('UPDATE `' . DB_LOG_TABLE . '` SET status = ? WHERE telegram_id = ? AND forecast_date = ?');
    $totals = ['sent'=>0,'skipped'=>0,'failed'=>0];
    foreach ($rows as $user) {
        $telegramId = (string)($user['telegram_id'] ?? '');
        $chatId = trim((string)($user['chat_id'] ?: $telegramId));
        $birth = (string)($user['birth_date'] ?? '');
        if (!preg_match('/^[1-9][0-9]{0,15}$/D', $telegramId) || !preg_match('/^[1-9][0-9]{0,15}$/D', $chatId)) {
            $totals['skipped']++; continue;
        }
        $forecast = buildForecast($birth, $now, $bankOrigins);
        if (!$forecast) {
            $totals['failed']++; continue; // Do not claim a user until their text was found.
        }
        $claim->execute([$telegramId,$dayISO,'PENDING']);
        if ($claim->rowCount() === 0) { $totals['skipped']++; continue; }
        if (telegramSend($token, $chatId, $forecast)) {
            $sent->execute(['SENT',$telegramId,$dayISO]);
            $totals['sent']++;
        } else {
            $sent->execute(['UNCERTAIN',$telegramId,$dayISO]);
            $totals['failed']++;
        }
        usleep(350000); // Stay well below Telegram's ordinary message rate limits.
    }
    out('DONE', ['date'=>$dayISO] + $totals);
    // A successful send ends this single-purpose job. Failed text generation is
    // left retryable for up to an hour, without risking duplicate sends.
    if ($totals['sent'] > 0 || ($totals['failed'] === 0)) {
        @file_put_contents($statePath, json_encode(['due'=>$state['due'], 'finished_at'=>time()]), LOCK_EX);
    }
} catch (Throwable $e) {
    // Do not leak exception message, token, database, or personal data to cron logs.
    out('FAILED', ['code'=>cleanError($e)]);
    exit(1);
}
