<?php
/**
 * Numerologia Online: private storage bridge for existing @Numerologiaonline_bot.
 * Upload only to /www/xn--c1adkkdfjbp1a4l.online/api/telegram-bridge.php
 * Existing ~/private/db.php and ~/private/bot-config.php remain unchanged.
 * Vercel handles all incoming Telegram webhooks and instant Telegram replies.
 * This file only saves/reads user data in the existing REG.RU MySQL database.
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

const BRIDGE_KEY = 'G6TJaXgHsxwNxGgVUQ7mKX870wRiTwOvHjVofIOCPFy-coAyv-NJYthdg8Qsv_CK';
const SETUP_KEY = '5dyWJx70xzdpYx5vijTDKQBFscIo6EhQLdTjLw';
const EXPECTED_BOT_ID = '8814989076';
const VERCEL_CONNECT_URL = 'https://numerologia-telegram-bot.vercel.app/api/connect';

function finish(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function privateConfig(string $filename): string {
    return dirname(__DIR__, 3) . '/private/' . $filename;
}
function connectDB(): PDO {
    $path = privateConfig('db.php');
    if (!is_file($path)) throw new RuntimeException('DB_CONFIG_MISSING');
    require_once $path;
    if (!function_exists('getDB')) throw new RuntimeException('DB_CONFIG_MISSING');
    $db = getDB();
    if (!$db instanceof PDO) throw new RuntimeException('DB_UNAVAILABLE');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}

// One-time activation. The bot token stays in REG.RU private config; users never
// have to copy it to a chat, and the browser never receives it.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!isset($_GET['activate'])) finish(200, ['ok' => true, 'service' => 'numerologia-storage-bridge', 'status' => 'READY']);
    if (!is_string($_GET['activate']) || !hash_equals(SETUP_KEY, $_GET['activate'])) {
        finish(403, ['ok' => false, 'error' => 'FORBIDDEN']);
    }
    try {
        $configPath = privateConfig('bot-config.php');
        if (!is_file($configPath)) throw new RuntimeException('BOT_CONFIG_MISSING');
        $config = require $configPath;
        $token = is_array($config) ? ($config['token'] ?? null) : null;
        if (!is_string($token) || !preg_match('/^8814989076:[A-Za-z0-9_-]{30,100}$/D', $token)) {
            throw new RuntimeException('BOT_CONFIG_INVALID');
        }
        if (!function_exists('curl_init')) throw new RuntimeException('CURL_NOT_AVAILABLE');
        $ch = curl_init(VERCEL_CONNECT_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Numerologia-Bridge-Secret: ' . BRIDGE_KEY],
            CURLOPT_POSTFIELDS => json_encode(['token' => $token], JSON_UNESCAPED_SLASHES),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $parsed = is_string($response) ? json_decode($response, true) : null;
        if ($code !== 200 || !is_array($parsed) || ($parsed['ok'] ?? false) !== true) {
            finish(503, ['ok' => false, 'error' => 'WEBHOOK_ACTIVATION_FAILED', 'code' => $code]);
        }
        finish(200, ['ok' => true, 'code' => 'WEBHOOK_CONNECTED', 'handler' => 'VERCEL']);
    } catch (Throwable $err) {
        finish(503, ['ok' => false, 'error' => 'ACTIVATION_UNAVAILABLE']);
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') finish(405, ['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);

$raw = file_get_contents('php://input', false, null, 0, 8193);
if (!is_string($raw) || strlen($raw) > 8192 || strlen($raw) < 2) finish(400, ['ok' => false, 'error' => 'INVALID_BODY']);
$signature = $_SERVER['HTTP_X_NUMEROLOGIA_SIGNATURE'] ?? '';
if (!is_string($signature) || !hash_equals('sha256=' . hash_hmac('sha256', $raw, BRIDGE_KEY), $signature)) {
    finish(403, ['ok' => false, 'error' => 'FORBIDDEN']);
}
try { $payload = json_decode($raw, true, 12, JSON_THROW_ON_ERROR); }
catch (Throwable $err) { finish(400, ['ok' => false, 'error' => 'INVALID_JSON']); }
if (!is_array($payload) || array_is_list($payload)) finish(400, ['ok' => false, 'error' => 'INVALID_JSON']);
$id = $payload['telegram_id'] ?? null;
$chat = $payload['chat_id'] ?? null;
$input = $payload['text'] ?? null;
if (!is_int($id) || $id <= 0 || !is_int($chat) || $chat !== $id || !is_string($input) || strlen($input) > 512) {
    finish(400, ['ok' => false, 'error' => 'INVALID_MESSAGE']);
}
$input = trim($input);
$normalized = function_exists('mb_strtolower') ? mb_strtolower($input, 'UTF-8') : strtolower($input);
$command = strtolower((string) preg_split('/\s+/', $input, 2)[0]);
$command = explode('@', $command, 2)[0];

try {
    $db = connectDB();
    $register = $db->prepare('INSERT INTO users (telegram_id, chat_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE chat_id = VALUES(chat_id)');
    $register->execute([(string)$id, (string)$chat]);

    $stmt = $db->prepare('SELECT birth_date, daily_enabled FROM users WHERE telegram_id = ? LIMIT 1');
    $stmt->execute([(string)$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $birth = $row['birth_date'] ?? null;
    $enabled = !empty($row['daily_enabled']);

    if ($command === '/stop' || preg_match('/^(?:❌\s*)?(?:нет|нет, спасибо|отключить)$/u', $normalized)) {
        $db->prepare('UPDATE users SET daily_enabled = 0, updated_at = NOW() WHERE telegram_id = ?')->execute([(string)$id]);
        finish(200, ['ok' => true, 'text' => "Ежедневные прогнозы отключены. ❤️\n\nДата рождения останется сохранённой. Чтобы включить прогноз снова, напишите /start.", 'keyboard' => 'site']);
    }

    if (preg_match('/^(?:✅\s*)?(?:да|да, каждый день|присылать)$/u', $normalized)) {
        if (!$birth) finish(200, ['ok' => true, 'text' => 'Сначала напишите дату рождения в формате ДД.ММ.ГГГГ, например 09.09.1986.', 'keyboard' => 'site']);
        $db->prepare('UPDATE users SET daily_enabled = 1, updated_at = NOW() WHERE telegram_id = ?')->execute([(string)$id]);
        finish(200, ['ok' => true, 'text' => "Готово! ❤️\n\nВы подписались на личный прогноз. Каждый день в 10:00 по Москве бот будет отправлять вам расчёт по вашей дате рождения.\n\nОтключить сообщения можно командой /stop.", 'keyboard' => 'site']);
    }

    if (preg_match('/^(\d{2})[.\/-](\d{2})[.\/-](\d{4})$/D', $input, $match)) {
        $day = (int)$match[1];
        $month = (int)$match[2];
        $year = (int)$match[3];
        $dateISO = sprintf('%04d-%02d-%02d', $year, $month, $day);
        if (!checkdate($month, $day, $year) || $year < 1900 || $dateISO > gmdate('Y-m-d')) {
            finish(200, ['ok' => true, 'text' => 'Похоже, дата введена с ошибкой. Напишите настоящую дату рождения в формате ДД.ММ.ГГГГ.', 'keyboard' => 'site']);
        }
        $db->prepare('UPDATE users SET birth_date = ?, updated_at = NOW() WHERE telegram_id = ?')->execute([$dateISO, (string)$id]);
        finish(200, ['ok' => true, 'text' => "Дата рождения {$match[1]}.{$match[2]}.{$match[3]} сохранена! ❤️\n\nПрисылать вам личный прогноз каждый день в 10:00 по Москве?", 'keyboard' => 'yesno']);
    }

    if ($command === '/start' || $command === '/menu' || $command === '/help') {
        if (!$birth) {
            finish(200, ['ok' => true, 'text' => "Добро пожаловать в Нумерологию Онлайн! ❤️\n\nНапишите вашу дату рождения в формате ДД.ММ.ГГГГ, например 09.09.1986.\n\nЯ сохраню её и предложу получать ваш личный прогноз каждый день.", 'keyboard' => 'site']);
        }
        if (!$enabled) {
            finish(200, ['ok' => true, 'text' => "Рада снова вас видеть! ❤️\n\nВаша дата рождения уже сохранена.\n\nХотите получать личный прогноз каждый день в 10:00 по Москве?", 'keyboard' => 'yesno']);
        }
        finish(200, ['ok' => true, 'text' => "Ваш личный кабинет готов! ❤️\n\nДата рождения сохранена, ежедневный прогноз включён.\n\nМожно изменить дату, просто отправив новую в формате ДД.ММ.ГГГГ. Для отключения рассылки напишите /stop.", 'keyboard' => 'site']);
    }
    if ($command === '/status') {
        $birthLabel = $birth ? date('d.m.Y', strtotime((string)$birth)) : 'не указана';
        $statusLabel = $enabled ? 'включены' : 'выключены';
        finish(200, ['ok' => true, 'text' => "Ваш личный кабинет ❤️\n\nДата рождения: {$birthLabel}.\nЕжедневные прогнозы: {$statusLabel}.\n\nДля изменения даты просто отправьте новую в формате ДД.ММ.ГГГГ.", 'keyboard' => $birth && !$enabled ? 'yesno' : 'site']);
    }

    if (!$birth) finish(200, ['ok' => true, 'text' => 'Напишите дату рождения в формате ДД.ММ.ГГГГ. После этого предложу ежедневный личный прогноз. ❤️', 'keyboard' => 'site']);
    if (!$enabled) finish(200, ['ok' => true, 'text' => 'Ваша дата уже сохранена. Присылать личный прогноз каждый день в 10:00 по Москве?', 'keyboard' => 'yesno']);
    finish(200, ['ok' => true, 'text' => 'Личный прогноз подключён! ❤️ Чтобы открыть расчёты и другие разделы, нажмите «Открыть сайт».', 'keyboard' => 'site']);
} catch (Throwable $err) {
    error_log('NUMEROLOGIA_STORAGE_BRIDGE: database request failed');
    finish(503, ['ok' => false, 'error' => 'DATABASE_UNAVAILABLE']);
}
