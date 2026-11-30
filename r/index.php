<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$code = $_GET['c'] ?? '';
if (!is_string($code) || !preg_match('/^[A-Za-z0-9_-]{16}$/D', $code)) {
    http_response_code(404);
    exit;
}
$raw = base64_decode(strtr($code, '-_', '+/'), true);
if ($raw === false || strlen($raw) !== 12) {
    http_response_code(404);
    exit;
}
header('Location: /?ref='.bin2hex($raw).'&account=1', true, 302);
exit;
