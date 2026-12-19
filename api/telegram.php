<?php
/**
 * Numerologia Online — private Telegram-bot webhook, REG.RU / PHP 8.1+.
 * Deployment: /www/xn--c1adkkdfjbp1a4l.online/api/telegram.php
 * Private config: /private/bot-config.php, never publish this file.
 * Not activated until Telegram setWebhook is completed separately.
 * No payments, subscriptions or scheduled sends.
 * Reply to webhook directly: avoids outgoing Telegram API calls from REG.RU.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

const SITE_URL = 'https://numerologia-online.github.io/numerologia-online/';
const CONFIG_FILE = __DIR__ . '/../../../private/bot-config.php';
const DB_FILE = __DIR__ . '/../../../private/db.php';
const MAX_BODY_BYTES = 262144;

function apiResponse(int $status, array $value): never {
    http_response_code($status);
    echo json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function botConfig(): ?array {
    if (!is_file(CONFIG_FILE)) return null;
    $loaded = require CONFIG_FILE;
    if (!is_array($loaded)) return null;
    $token = $loaded['token'] ?? null;
    if (!is_string($token) || !preg_match('/^[0-9]{5,15}:[A-Za-z0-9_-]{30,100}$/D', $token)) return null;
    // This webhook must NEVER be connected to an unrelated bot.
    if (explode(':', $token, 2)[0] !== '8814989076') return null;
    return ['token' => $token];
}

function openDatabase(): PDO {
    if (!is_file(DB_FILE)) throw new RuntimeException('DB_NOT_CONFIGURED');
    require_once DB_FILE;
    if (!function_exists('getDB')) throw new RuntimeException('DB_NOT_CONFIGURED');
    $connection = getDB();
    if (!($connection instanceof PDO)) throw new RuntimeException('DB_NOT_CONFIGURED');
    $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $connection;
}

/**
 * Telegram Bot API supports invoking sendMessage inside the HTTPS webhook response.
 * No separate outgoing cURL connection to api.telegram.org is required.
 * Telegram processes this request itself; the API result is not returned to us.
 */
function answerTelegramWebhook(string $chatId, string $message): never {
    $reply = [
        'method' => 'sendMessage',
        'chat_id' => $chatId,
        'text' => $message,
        'disable_web_page_preview' => true,
        'reply_markup' => [
            'inline_keyboard' => [
                [[ 'text' => '🌐 Открыть сайт', 'web_app' => ['url' => SITE_URL] ]],
            ],
        ],
    ];
    apiResponse(200, $reply);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
    // No passwords, user records or Telegram ID leaks in health response.
    apiResponse(200, ['ok' => true, 'handler' => 'numerologia-telegram-webhook']);
}
if ($method !== 'POST') {
    header('Allow: GET, POST');
    apiResponse(405, ['ok' => false, 'error' => 'METHOD']);
}

$config = botConfig();
if ($config === null) apiResponse(503, ['ok' => false, 'error' => 'BOT_NOT_CONFIGURED']);
$token = $config['token'];
$expectedSecret = hash('sha256', 'numerologia-online:webhook:v1:' . $token);
$receivedSecret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!is_string($receivedSecret) || !hash_equals($expectedSecret, $receivedSecret)) {
    apiResponse(403, ['ok' => false, 'error' => 'FORBIDDEN']);
}

$rawBody = file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
if (!is_string($rawBody) || strlen($rawBody) < 2 || strlen($rawBody) > MAX_BODY_BYTES) {
    apiResponse(400, ['ok' => false, 'error' => 'INVALID_BODY']);
}
try {
    $update = json_decode($rawBody, true, 20, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    apiResponse(400, ['ok' => false, 'error' => 'INVALID_JSON']);
}
if (!is_array($update)) apiResponse(400, ['ok' => false, 'error' => 'INVALID_JSON']);
$message = $update['message'] ?? null;
if (!is_array($message) || ($message['chat']['type'] ?? '') !== 'private') {
    apiResponse(200, ['ok' => true, 'ignored' => true]);
}

$sender = $message['from']['id'] ?? null;
$chat = $message['chat']['id'] ?? null;
if (!is_int($sender) || $sender <= 0 || !is_int($chat) || $chat <= 0 || $sender !== $chat) {
    apiResponse(200, ['ok' => true, 'ignored' => true]);
}
$commandText = $message['text'] ?? null;
if (!is_string($commandText)) apiResponse(200, ['ok' => true, 'ignored' => true]);
$command = strtolower(explode('@', preg_split('/\s+/u', trim($commandText))[0], 2)[0]);
if (!in_array($command, ['/start', '/help', '/menu', '/status', '/stop'], true)) {
    apiResponse(200, ['ok' => true, 'ignored' => true]);
}

// Basic greeting and navigation must work even when MySQL is unavailable.
// The Telegram webhook signature above is still required for every POST.
if (in_array($command, ['/start', '/help', '/menu'], true)) {
    if ($command === '/start') {
        $text = "Добро пожаловать в Нумерологию Онлайн! ❤️\n\nЗдесь можно узнать свой денежный код, посмотреть совместимость, получить личный прогноз и пройти обучение.\n\nОткройте сайт прямо в Telegram. Личный кабинет узнает вас автоматически - без пароля и отдельной регистрации.\n\nНапишите /status, чтобы проверить данные кабинета.";
    } else {
        $text = "Ваши расчёты и личный кабинет ждут вас по кнопке ниже. ❤️\n\n/start - открыть знакомство\n/status - состояние личного кабинета\n/stop - отключить ежедневные сообщения";
    }

    // Give Telegram an immediate, officially supported reply on /start, /help, /menu.
    // Profile actions on profile.php create user rows on save; /status still registers users.
    answerTelegramWebhook((string) $chat, $text);
}

// Profile-related commands need MySQL. Never falsely confirm /stop if DB fails.
try {
    $db = openDatabase();
    $register = $db->prepare('INSERT INTO users (telegram_id, chat_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE chat_id = VALUES(chat_id)');
    $register->execute([(string) $sender, (string) $chat]);
    if ($command === '/stop') {
        $stop = $db->prepare('UPDATE users SET daily_enabled = 0 WHERE telegram_id = ?');
        $stop->execute([(string) $sender]);
        $text = "Ежедневные сообщения отключены. ❤️\n\nВернуться к расчётам можно по кнопке ниже.";
    } else { // /status
        $status = $db->prepare('SELECT birth_date, daily_enabled FROM users WHERE telegram_id = ?');
        $status->execute([(string) $sender]);
        $profile = $status->fetch(PDO::FETCH_ASSOC) ?: [];
        $birthLabel = empty($profile['birth_date']) ? 'ещё не указана' : 'сохранена в личном кабинете';
        $text = "Ваш личный кабинет ❤️\n\nДата рождения: {$birthLabel}.\nЕжедневные рассылки пока не включены.\n\nОткройте сайт, чтобы проверить или изменить дату.";
    }
    answerTelegramWebhook((string) $chat, $text);
} catch (Throwable $e) {
    error_log('NUMEROLOGIA_BOT: profile database unavailable');
    apiResponse(503, ['ok' => false, 'error' => 'BOT_REQUEST_FAILED']);
}
