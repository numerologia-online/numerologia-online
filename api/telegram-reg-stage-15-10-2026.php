<?php
/**
 * Нумерология Онлайн — самостоятельный Telegram webhook для REG.RU.
 * STAGING: не заменяет действующий Vercel webhook при обычной загрузке файла.
 *
 * Разместить: ~/www/xn--c1adkkdfjbp1a4l.online/api/telegram-reg-stage-15-10-2026.php
 * Нужны существующие: ~/private/db.php, ~/private/bot-config.php и таблица users.
 * PHP 8.1+ и PDO MySQL. Никаких ключей и паролей в этом файле нет.
 *
 * GET ?health=1     — проверка доступности PHP и БД, примерное время ответа;
 * GET ?demo=1       — вид каталога без доступа к данным пользователя;
 * PHP CLI --selftest — автономная проверка интерфейсов;
 * PHP CLI --activate — смена webhook ТОЛЬКО после проверки и решения владельца.
 *
 * Рассылка CRON и авторизация сайта этим файлом НЕ меняются.
 */
declare(strict_types=1);

const VERSION = 'reg-php-stage-2026-10-15';
const BOT_ID = '8814989076';
const SITE_URL = 'https://numerologia-online.github.io/numerologia-online/';
const CATALOG_LABEL = '✨ Что ещё знают числа?';
const THIS_WEBHOOK_URL = 'https://xn--c1adkkdfjbp1a4l.online/api/telegram-reg-stage-15-10-2026.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function jsonReply(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function privateFile(string $name): string
{
    return dirname(__DIR__, 3) . '/private/' . $name;
}

function botToken(): string
{
    $file = privateFile('bot-config.php');
    if (!is_file($file)) throw new RuntimeException('BOT_CONFIG_MISSING');
    $config = require $file;
    $token = is_array($config) ? ($config['token'] ?? null) : null;
    if (!is_string($token) || !preg_match('/^8814989076:[A-Za-z0-9_-]{30,100}$/D', $token)) {
        throw new RuntimeException('BOT_CONFIG_INVALID');
    }
    return $token;
}

/** Derive a distinct HTTPS webhook secret from the secret bot token. Never expose it. */
function expectedWebhookSecret(string $token): string
{
    return hash('sha256', 'numerologia-online:webhook:v1:' . $token);
}

function database(): PDO
{
    $path = privateFile('db.php');
    if (!is_file($path)) throw new RuntimeException('DB_CONFIG_MISSING');
    require_once $path;
    if (!function_exists('getDB')) throw new RuntimeException('DB_CONFIG_INVALID');
    $db = getDB();
    if (!$db instanceof PDO) throw new RuntimeException('DB_UNAVAILABLE');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}

function siteButton(): array
{
    return ['text' => '🌐 Открыть сайт', 'web_app' => ['url' => SITE_URL]];
}

function keyboard(string $type): array
{
    if ($type === 'yesno') {
        return [
            'keyboard' => [
                [['text' => '✅ Да, каждый день'], ['text' => '❌ Нет, спасибо']],
                [siteButton()],
            ],
            'resize_keyboard' => true,
        ];
    }
    return [
        'keyboard' => [[siteButton(), ['text' => CATALOG_LABEL]]],
        'resize_keyboard' => true,
    ];
}

function telegramMessage(int $chatId, string $text, string $type = 'site'): array
{
    return [
        'method' => 'sendMessage',
        'chat_id' => $chatId,
        'text' => function_exists('mb_substr') ? mb_substr($text, 0, 4000, 'UTF-8') : substr($text, 0, 4000),
        'disable_web_page_preview' => true,
        'reply_markup' => keyboard($type),
    ];
}

function catalogue(): array
{
    $buttons = static fn(string $label, string $url): array =>
        ['text' => $label, 'web_app' => ['url' => SITE_URL . $url]];

    $rows = [
        [$buttons('🚩 Проверь мужчину', ''), $buttons('❤️ Совместимость', '')],
        [$buttons('💎 Код богатства и ритуалы', '#moy-kod-deneg')],
        [$buttons('🔮 Что ждёт тебя в течение года?', '#razbor-goda')],
        [$buttons('☀️ Личный расчёт дня', '#lichnyj-den')],
        [$buttons('✨ Полный разбор судьбы', 'pro/')],
        [$buttons('🎓 8 школ нумерологии', 'pro/schools/')],
        [$buttons('📚 Справочник', 'guide/'), $buttons('👤 Личный кабинет', '')],
        [$buttons('💃 Женщина или тарелочница · скоро', '')],
        [$buttons('👶 Для детей · скоро', ''), $buttons('💰 Деньги · скоро', '')],
        [$buttons('❓ Хорарная нумерология · скоро', '')],
        [$buttons('💌 Запись на расчёт · скоро', '')],
    ];
    return [
        'text' => "✨ Твои числа могут рассказать гораздо больше!\n\nЛюбовь, мужчины, деньги, прогнозы, денежные ритуалы и обучение - выбирай, что интересно именно тебе. ❤️\n\nНекоторые разделы пока в разработке и отмечены «скоро».",
        'inline_keyboard' => $rows,
    ];
}

function catalogueMessage(int $chatId): array
{
    $cat = catalogue();
    return [
        'method' => 'sendMessage',
        'chat_id' => $chatId,
        'text' => $cat['text'],
        'disable_web_page_preview' => true,
        'reply_markup' => ['inline_keyboard' => $cat['inline_keyboard']],
    ];
}

function normalizedCommand(string $input): string
{
    $part = strtolower((string) preg_split('/\s+/u', $input, 2)[0]);
    return explode('@', $part, 2)[0];
}

/**
 * Reproduce the already working storage bridge's behavior directly in PHP.
 * Called only for private Telegram messages. User IDs never come from the browser.
 */
function processText(PDO $db, int $id, string $text): array
{
    $text = trim($text);
    $lower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $command = normalizedCommand($text);

    $db->prepare('INSERT INTO users (telegram_id, chat_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE chat_id = VALUES(chat_id)')
        ->execute([(string) $id, (string) $id]);
    $stmt = $db->prepare('SELECT birth_date, daily_enabled FROM users WHERE telegram_id = ? LIMIT 1');
    $stmt->execute([(string) $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $birth = $row['birth_date'] ?? null;
    $enabled = !empty($row['daily_enabled']);

    if ($command === '/stop' || preg_match('/^(?:❌\s*)?(?:нет|нет, спасибо|отключить)$/iu', $lower)) {
        $db->prepare('UPDATE users SET daily_enabled = 0, updated_at = NOW() WHERE telegram_id = ?')
            ->execute([(string) $id]);
        return ["Ежедневные прогнозы отключены. ❤️\n\nДата рождения останется сохранённой. Чтобы включить прогноз снова, напишите /start.", 'site'];
    }

    if (preg_match('/^(?:✅\s*)?(?:да|да, каждый день|присылать)$/iu', $lower)) {
        if (!$birth) return ['Сначала напишите дату рождения в формате ДД.ММ.ГГГГ, например 09.09.1986.', 'site'];
        $db->prepare('UPDATE users SET daily_enabled = 1, updated_at = NOW() WHERE telegram_id = ?')
            ->execute([(string) $id]);
        return ["Готово! ❤️\n\nВы подписались на личный прогноз. Каждый день в 10:00 по Москве бот будет отправлять вам расчёт по вашей дате рождения.\n\nОтключить сообщения можно командой /stop.", 'site'];
    }

    if (preg_match('/^(\d{2})[.\/-](\d{2})[.\/-](\d{4})$/D', $text, $m)) {
        $day = (int) $m[1];
        $month = (int) $m[2];
        $year = (int) $m[3];
        $iso = sprintf('%04d-%02d-%02d', $year, $month, $day);
        if (!checkdate($month, $day, $year) || $year < 1900 || $iso > gmdate('Y-m-d')) {
            return ['Похоже, дата введена с ошибкой. Напишите настоящую дату рождения в формате ДД.ММ.ГГГГ.', 'site'];
        }
        $db->prepare('UPDATE users SET birth_date = ?, updated_at = NOW() WHERE telegram_id = ?')
            ->execute([$iso, (string) $id]);
        return ["Дата рождения {$m[1]}.{$m[2]}.{$m[3]} сохранена! ❤️\n\nПрисылать вам личный прогноз каждый день в 10:00 по Москве?", 'yesno'];
    }

    if (in_array($command, ['/start', '/menu', '/help'], true)) {
        if (!$birth) return ["Добро пожаловать в Нумерологию Онлайн! ❤️\n\nНапишите вашу дату рождения в формате ДД.ММ.ГГГГ, например 09.09.1986.\n\nЯ сохраню её и предложу получать ваш личный прогноз каждый день.", 'site'];
        if (!$enabled) return ["Рада снова вас видеть! ❤️\n\nВаша дата рождения уже сохранена.\n\nХотите получать личный прогноз каждый день в 10:00 по Москве?", 'yesno'];
        return ["Ваш личный кабинет готов! ❤️\n\nДата рождения сохранена, ежедневный прогноз включён.\n\nМожно изменить дату, просто отправив новую в формате ДД.ММ.ГГГГ. Для отключения рассылки напишите /stop.", 'site'];
    }

    if ($command === '/status') {
        $birthLabel = $birth ? date('d.m.Y', strtotime((string) $birth)) : 'не указана';
        $statusLabel = $enabled ? 'включены' : 'выключены';
        return ["Ваш личный кабинет ❤️\n\nДата рождения: {$birthLabel}.\nЕжедневные прогнозы: {$statusLabel}.\n\nДля изменения даты просто отправьте новую в формате ДД.ММ.ГГГГ.", $birth && !$enabled ? 'yesno' : 'site'];
    }

    if (!$birth) return ['Напишите дату рождения в формате ДД.ММ.ГГГГ. После этого предложу ежедневный личный прогноз. ❤️', 'site'];
    if (!$enabled) return ['Ваша дата уже сохранена. Присылать личный прогноз каждый день в 10:00 по Москве?', 'yesno'];
    return ['Личный прогноз подключён! ❤️ Чтобы открыть расчёты и другие разделы, нажмите «Открыть сайт».', 'site'];
}

/** CLI only. By design, uploading this file never changes the live webhook. */
function runCLI(array $args): never
{
    if (in_array('--selftest', $args, true)) {
        $checks = [
            'catalogue_contains_schools' => str_contains(catalogue()['inline_keyboard'][5][0]['text'], '8 школ'),
            'catalogue_has_sections' => count(catalogue()['inline_keyboard']) >= 10,
            'no_secrets_embedded' => !str_contains(json_encode(catalogue(), JSON_UNESCAPED_UNICODE), '8814989076:'),
            'keyboard_yesno' => count(keyboard('yesno')['keyboard']) === 2,
            'keyboard_compact' => count(keyboard('site')['keyboard']) === 1,
            'catalogue_matches' => CATALOG_LABEL === '✨ Что ещё знают числа?',
            'command_start' => normalizedCommand('/start') === '/start',
            'command_stop' => normalizedCommand('/stop@Numerologiaonline_bot') === '/stop',
        ];
        echo json_encode(['ok' => !in_array(false, $checks, true), 'checks' => $checks], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        exit(in_array(false, $checks, true) ? 1 : 0);
    }
    if (in_array('--activate', $args, true)) {
        // Only an explicit shell/CRON operation by the account owner can activate.
        // No activation route exists on the public website.
        try {
            $token = botToken();
            if (!function_exists('curl_init')) throw new RuntimeException('CURL_UNAVAILABLE');
            $payload = json_encode([
                'url' => THIS_WEBHOOK_URL,
                'secret_token' => expectedWebhookSecret($token),
                'allowed_updates' => ['message'],
                'drop_pending_updates' => false,
            ], JSON_UNESCAPED_SLASHES);
            $handle = curl_init('https://api.telegram.org/bot' . $token . '/setWebhook');
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 18,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            $result = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
            $json = is_string($result) ? json_decode($result, true) : null;
            $okay = $status === 200 && is_array($json) && ($json['ok'] ?? false) === true;
            echo json_encode(['ok' => $okay, 'code' => $okay ? 'REG_WEBHOOK_ACTIVATED' : 'ACTIVATION_FAILED'], JSON_UNESCAPED_UNICODE) . "\n";
            exit($okay ? 0 : 1);
        } catch (Throwable $e) {
            echo "{\"ok\":false,\"code\":\"ACTIVATION_UNAVAILABLE\"}\n";
            exit(1);
        }
    }
    echo "Use --selftest or --activate\n";
    exit(1);
}

if (PHP_SAPI === 'cli') runCLI($argv ?? []);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
    if (isset($_GET['demo'])) {
        $cat = catalogue();
        jsonReply(200, ['ok' => true, 'version' => VERSION, 'text' => $cat['text'], 'reply_markup' => ['inline_keyboard' => $cat['inline_keyboard']]]);
    }
    if (isset($_GET['health'])) {
        $start = microtime(true);
        $status = ['ok' => false, 'version' => VERSION, 'mode' => 'staging', 'activation' => 'CLI_ONLY'];
        try {
            botToken();
            $beforeDB = microtime(true);
            database()->query('SELECT 1');
            $status += [
                'ok' => true,
                'config' => 'READY',
                'database' => 'READY',
                'db_query_ms' => round((microtime(true) - $beforeDB) * 1000, 1),
                'total_ms' => round((microtime(true) - $start) * 1000, 1),
            ];
            jsonReply(200, $status);
        } catch (Throwable $e) {
            error_log('NUMEROLOGIA_REG_STAGE_HEALTH_UNAVAILABLE');
            $status += ['error' => 'SERVER_CHECK_FAILED', 'total_ms' => round((microtime(true) - $start) * 1000, 1)];
            jsonReply(503, $status);
        }
    }
    jsonReply(200, ['ok' => true, 'service' => 'numerologia-reg-stage', 'version' => VERSION, 'status' => 'READY', 'activation' => 'CLI_ONLY']);
}
if ($method !== 'POST') jsonReply(405, ['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);

try {
    $token = botToken();
    $header = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    if (!is_string($header) || !hash_equals(expectedWebhookSecret($token), $header)) {
        jsonReply(403, ['ok' => false, 'error' => 'FORBIDDEN']);
    }
} catch (Throwable $e) {
    error_log('NUMEROLOGIA_REG_STAGE_CONFIG_UNAVAILABLE');
    jsonReply(503, ['ok' => false, 'error' => 'SERVICE_UNAVAILABLE']);
}

$raw = file_get_contents('php://input', false, null, 0, 32769);
if (!is_string($raw) || strlen($raw) < 2 || strlen($raw) > 32768) {
    jsonReply(400, ['ok' => false, 'error' => 'INVALID_UPDATE']);
}
try {
    $update = json_decode($raw, true, 12, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    jsonReply(400, ['ok' => false, 'error' => 'INVALID_UPDATE']);
}
if (!is_array($update) || array_is_list($update)) jsonReply(400, ['ok' => false, 'error' => 'INVALID_UPDATE']);
$message = $update['message'] ?? null;
if (!is_array($message) || ($message['chat']['type'] ?? '') !== 'private') {
    jsonReply(200, ['ok' => true, 'ignored' => true]);
}
$chatId = $message['chat']['id'] ?? null;
$senderId = $message['from']['id'] ?? null;
$text = $message['text'] ?? null;
if (!is_int($chatId) || $chatId <= 0 || !is_int($senderId) || $senderId !== $chatId || !is_string($text) || strlen($text) > 512) {
    jsonReply(200, ['ok' => true, 'ignored' => true]);
}
$text = trim($text);
if ($text === CATALOG_LABEL || in_array(normalizedCommand($text), ['/catalog', '/catalogue'], true)) {
    jsonReply(200, catalogueMessage($chatId));
}
try {
    [$answer, $type] = processText(database(), $chatId, $text);
    jsonReply(200, telegramMessage($chatId, $answer, $type));
} catch (Throwable $e) {
    error_log('NUMEROLOGIA_REG_STAGE_DATABASE_UNAVAILABLE');
    // Return an error instead of falsely confirming a subscription change.
    jsonReply(503, ['ok' => false, 'error' => 'DATABASE_UNAVAILABLE']);
}
