<?php
/**
 * Numerologia Online - Telegram Mini App profile API for REG.RU / PHP 8.1+.
 * Upload to: ~/www/xn--c1adkkdfjbp1a4l.online/api/profile.php
 * Depends on: ~/private/db.php exposing getDB(): PDO.
 * Do NOT put database credentials or Telegram bot token in this file.
 * No production frontend is switched to this API until separately tested.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

const TELEGRAM_BOT_ID = '8814989076';
const TELEGRAM_PRODUCTION_PUBLIC_KEY = 'e7bf03a2fa4602af4580703d88dda5bb59f32ed8b02a56c187fe7d34caed242d';
const TELEGRAM_DATA_MAX_AGE_SECONDS = 86400; // 24 h
const ALLOWED_ORIGINS = [
    'https://numerologia-online.github.io',
    'https://xn--c1adkkdfjbp1a4l.online',
    'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai',
    'https://www.xn----8sbhhqijddjgdebdz2c2o.xn--p1ai',
];

function reply(int $code, array $payload): never
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    if (!in_array($origin, ALLOWED_ORIGINS, true)) {
        reply(403, ['ok' => false, 'error' => 'ORIGIN_NOT_ALLOWED']);
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Max-Age: 600');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function database(): PDO
{
    // From ~/www/domain/api -> ~/private/db.php (verified earlier by db-test.php).
    $file = dirname(__DIR__, 3) . '/private/db.php';
    if (!is_file($file)) {
        throw new RuntimeException('DB_CONFIGURATION_UNAVAILABLE');
    }
    require_once $file;
    if (!function_exists('getDB')) {
        throw new RuntimeException('DB_CONFIGURATION_UNAVAILABLE');
    }
    $pdo = getDB();
    if (!$pdo instanceof PDO) {
        throw new RuntimeException('DB_CONFIGURATION_UNAVAILABLE');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $pdo;
}

// Public probe reveals no credentials, table content, Telegram IDs or names.
// For deployment smoke test before linking the working website.
if ($method === 'GET') {
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        reply(503, ['ok' => false, 'code' => 'SODIUM_MISSING']);
    }
    try {
        database()->query('SELECT birth_date FROM users LIMIT 0');
        reply(200, ['ok' => true, 'code' => 'PROFILE_API_READY']);
    } catch (Throwable $e) {
        reply(503, ['ok' => false, 'code' => 'DB_NOT_READY']);
    }
}

if ($method !== 'POST') {
    header('Allow: GET, POST, OPTIONS');
    reply(405, ['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
}

if (!function_exists('sodium_crypto_sign_verify_detached')) {
    reply(503, ['ok' => false, 'error' => 'SODIUM_MISSING']);
}

$bodyRaw = file_get_contents('php://input', false, null, 0, 32769);
if (!is_string($bodyRaw) || strlen($bodyRaw) > 32768 || strlen($bodyRaw) < 2) {
    reply(400, ['ok' => false, 'error' => 'INVALID_BODY']);
}
try {
    $body = json_decode($bodyRaw, true, 10, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    reply(400, ['ok' => false, 'error' => 'INVALID_JSON']);
}
if (!is_array($body) || array_is_list($body)) {
    reply(400, ['ok' => false, 'error' => 'INVALID_JSON']);
}
$action = $body['action'] ?? null;
if (!in_array($action, ['get', 'save', 'clear'], true)) {
    reply(400, ['ok' => false, 'error' => 'INVALID_ACTION']);
}

/** Validate Telegram third-party Ed25519 initData signature without bot secret. */
function telegramIdentity(string $raw): array
{
    if ($raw === '' || strlen($raw) > 16384) {
        throw new DomainException('AUTH_INVALID');
    }
    $fields = [];
    foreach (explode('&', $raw) as $pair) {
        if ($pair === '') {
            throw new DomainException('AUTH_INVALID');
        }
        $parts = explode('=', $pair, 2);
        $key = urldecode($parts[0]);
        $value = urldecode($parts[1] ?? '');
        if (!preg_match('/^[a-z_]+$/D', $key) || array_key_exists($key, $fields)) {
            throw new DomainException('AUTH_INVALID');
        }
        $fields[$key] = $value;
    }

    $authDate = $fields['auth_date'] ?? '';
    if (!preg_match('/^[1-9][0-9]{8,11}$/D', $authDate)) {
        throw new DomainException('AUTH_EXPIRED');
    }
    $age = time() - (int) $authDate;
    if ($age < -180 || $age > TELEGRAM_DATA_MAX_AGE_SECONDS) {
        throw new DomainException('AUTH_EXPIRED');
    }

    $signature = $fields['signature'] ?? '';
    if (!preg_match('/^[A-Za-z0-9_-]{80,100}={0,2}$/D', $signature)) {
        throw new DomainException('AUTH_INVALID');
    }
    $decodedSignature = base64_decode(strtr($signature, '-_', '+/') . str_repeat('=', (4 - strlen($signature) % 4) % 4), true);
    if ($decodedSignature === false || strlen($decodedSignature) !== SODIUM_CRYPTO_SIGN_BYTES) {
        throw new DomainException('AUTH_INVALID');
    }

    unset($fields['signature'], $fields['hash']);
    ksort($fields, SORT_STRING);
    $parts = [];
    foreach ($fields as $key => $value) {
        $parts[] = $key . '=' . $value;
    }
    $message = TELEGRAM_BOT_ID . ':WebAppData' . "\n" . implode("\n", $parts);
    $publicKey = hex2bin(TELEGRAM_PRODUCTION_PUBLIC_KEY);
    if (!sodium_crypto_sign_verify_detached($decodedSignature, $message, $publicKey)) {
        throw new DomainException('AUTH_INVALID');
    }

    $user = json_decode($fields['user'] ?? '', true);
    if (!is_array($user) || !isset($user['id']) ||
        !preg_match('/^[1-9][0-9]{0,15}$/D', (string) $user['id'])) {
        throw new DomainException('AUTH_INVALID');
    }
    $first = trim((string) ($user['first_name'] ?? ''));
    $last = trim((string) ($user['last_name'] ?? ''));
    $name = trim($first . ' ' . $last) ?: 'Пользователь';
    return ['id' => (string) $user['id'], 'name' => function_exists('mb_substr')
        ? mb_substr($name, 0, 80, 'UTF-8')
        : substr($name, 0, 320)];
}

try {
    if (!is_string($body['init_data'] ?? null)) {
        throw new DomainException('AUTH_INVALID');
    }
    $user = telegramIdentity($body['init_data']);
} catch (DomainException $e) {
    reply(401, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    reply(401, ['ok' => false, 'error' => 'AUTH_INVALID']);
}

function validBirthdate(mixed $value): ?string
{
    if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $match)) {
        return null;
    }
    $year = (int) $match[1];
    $month = (int) $match[2];
    $day = (int) $match[3];
    if ($year < 1900 || !checkdate($month, $day, $year) || $value > gmdate('Y-m-d')) {
        return null;
    }
    return $value;
}

try {
    $db = database();
    if ($action === 'get') {
        $statement = $db->prepare('SELECT birth_date FROM users WHERE telegram_id = ? LIMIT 1');
        $statement->execute([$user['id']]);
        $result = $statement->fetch(PDO::FETCH_ASSOC);
        reply(200, [
            'ok' => true,
            'user' => $user,
            'birth_date' => $result ? ($result['birth_date'] ?: null) : null,
        ]);
    }
    if ($action === 'save') {
        $birth = validBirthdate($body['birth_date'] ?? null);
        if ($birth === null) {
            reply(422, ['ok' => false, 'error' => 'INVALID_BIRTH_DATE']);
        }
        // Never accept telegram_id or chat_id from the browser: identity is signed.
        // Does not touch bot messaging status or paid subscriptions.
        $statement = $db->prepare(
            'INSERT INTO users (telegram_id, birth_date, created_at, updated_at) VALUES (?, ?, NOW(), NOW()) ' .
            'ON DUPLICATE KEY UPDATE birth_date = VALUES(birth_date), updated_at = NOW()'
        );
        $statement->execute([$user['id'], $birth]);
        reply(200, ['ok' => true, 'birth_date' => $birth]);
    }
    // clear: clearing the date does not delete subscriptions or Telegram account.
    $statement = $db->prepare('UPDATE users SET birth_date = NULL, updated_at = NOW() WHERE telegram_id = ?');
    $statement->execute([$user['id']]);
    reply(200, ['ok' => true, 'birth_date' => null]);
} catch (Throwable $e) {
    // Do not reveal query, DB username, password, internal SQL errors or paths.
    reply(503, ['ok' => false, 'error' => 'DATABASE_REQUEST_FAILED']);
}
