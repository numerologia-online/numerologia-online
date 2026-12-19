<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Diagnostic only: reports status, never secrets or copyrighted content.
$home = dirname(__DIR__, 3);
$configPath = $home . '/private/numi-secure-access/config.local.php';
if (!is_file($configPath)) {
    http_response_code(503);
    exit('CONFIG_NOT_FOUND');
}
$config = require $configPath;
if (!is_array($config)) {
    http_response_code(503);
    exit('CONFIG_INVALID');
}
$token = $config['github_token'] ?? '';
if (!is_string($token) || $token === '') {
    http_response_code(503);
    exit('GITHUB_TOKEN_NOT_CONFIGURED');
}
if (!function_exists('curl_init')) {
    http_response_code(503);
    exit('CURL_UNAVAILABLE');
}
$url = 'https://api.github.com/repos/numerologia-online/numi-numi-on-private/contents/data/day/general/general-day-01.json';
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $token,
        'Accept: application/vnd.github+json',
        'User-Agent: Numi-Regru-Connectivity-Check',
        'X-GitHub-Api-Version: 2022-11-28'
    ],
]);
$response = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$errorNumber = curl_errno($ch);
curl_close($ch);
if ($response === false) {
    http_response_code(502);
    exit('NETWORK_ERROR_' . $errorNumber);
}
$payload = json_decode($response, true);
if ($status === 200 && is_array($payload) && ($payload['encoding'] ?? null) === 'base64' && isset($payload['content'])) {
    $content = base64_decode((string) $payload['content'], true);
    $data = is_string($content) ? json_decode($content, true) : null;
    if (is_array($data) && isset($data['entries']['1']['text'])) {
        exit('SUCCESS: REG.RU RECEIVED PRIVATE GITHUB TEXT');
    }
    http_response_code(502);
    exit('PRIVATE_FILE_INVALID');
}
http_response_code(502);
exit('GITHUB_HTTP_' . $status);
