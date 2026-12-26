<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
function yearDownloadDir(): string {
    $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/numi-year-pdf-' . substr(hash('sha256', __FILE__), 0, 20);
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) throw new RuntimeException('TEMP_UNAVAILABLE');
    if (is_link($path) || !is_writable($path)) throw new RuntimeException('TEMP_UNAVAILABLE');
    return $path;
}
function yearDownloadCleanup(string $dir): void {
    foreach (glob($dir . '/*.pdf') ?: [] as $file) {
        $mtime = @filemtime($file);
        if ($mtime !== false && $mtime < time() - 600) @unlink($file);
    }
}
// An explicit button sends the exact prepared PDF only to the verified Telegram user.
if (isset($_GET['send_bot'])) {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_YEAR_BOT'] ?? '') !== '1') {
        http_response_code(403); echo '{"ok":false,"error":"ACCESS"}'; exit;
    }
    $path = null;
    try {
        $signed = (string)($_SERVER['HTTP_X_TELEGRAM_INIT_DATA'] ?? '');
        if (strlen($signed) < 60 || strlen($signed) > 4096) {
            http_response_code(401); echo '{"ok":false,"error":"TELEGRAM"}'; exit;
        }
        $telegram = naTelegramUser($signed);
        if (!$telegram || empty($telegram['id']) || !preg_match('/\A[0-9]{1,20}\z/', (string)$telegram['id'])) {
            http_response_code(401); echo '{"ok":false,"error":"TELEGRAM"}'; exit;
        }
        $max = 40 * 1024 * 1024;
        $declared = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($declared > $max) throw new RuntimeException('SIZE');
        $data = file_get_contents('php://input', false, null, 0, $max + 1);
        if ($data === false || strlen($data) < 8 || strlen($data) > $max || ($declared > 0 && strlen($data) !== $declared) || substr($data, 0, 5) !== '%PDF-') throw new RuntimeException('PDF');
        $dir = yearDownloadDir();
        $lock = fopen($dir . '/.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('LOCK');
        try {
            yearDownloadCleanup($dir);
            $total = 0;
            foreach (glob($dir . '/*.pdf') ?: [] as $entry) $total += (int)filesize($entry);
            if ($total + strlen($data) > 256 * 1024 * 1024) throw new RuntimeException('CAPACITY');
            $path = $dir . '/' . bin2hex(random_bytes(32)) . '.pdf';
            $out = fopen($path, 'x');
            if (!$out) throw new RuntimeException('CREATE');
            chmod($path, 0600);
            $written = fwrite($out, $data); fclose($out);
            if ($written !== strlen($data)) throw new RuntimeException('WRITE');
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        $token = numiBotToken(numiConfig());
        if (!is_string($token) || !preg_match('/\A[0-9]{5,15}:[A-Za-z0-9_-]{30,100}\z/', $token)) throw new RuntimeException('BOT');
        $encodedName = (string)($_SERVER['HTTP_X_YEAR_FILENAME'] ?? '');
        $requestedName = strlen($encodedName) <= 600 ? rawurldecode($encodedName) : '';
        $filename = strlen($requestedName) <= 200 && preg_match('/\\A[\\p{L}\\p{N} ._()\\-]+\\.pdf\\z/ui', $requestedName) ? $requestedName : 'razbor-goda.pdf';
        $request = curl_init('https://api.telegram.org/bot' . $token . '/sendDocument');
        if (!$request) throw new RuntimeException('BOT');
        curl_setopt_array($request, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'chat_id' => (string)$telegram['id'],
                'document' => new CURLFile($path, 'application/pdf', $filename),
                'caption' => (($_SERVER['HTTP_X_PDF_PRODUCT'] ?? '') === 'wealth' ? 'Ваш код богатства в PDF.' : (($_SERVER['HTTP_X_PDF_PRODUCT'] ?? '') === 'life' ? 'Ваш полный разбор жизни в PDF.' : (($_SERVER['HTTP_X_PDF_PRODUCT'] ?? '') === 'compatibility' ? 'Ваш разбор совместимости в PDF.' : (($_SERVER['HTTP_X_PDF_PRODUCT'] ?? '') === 'child' ? 'Ваш полный разбор ребёнка в PDF.' : 'Ваш разбор года в PDF.')))),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
        ]);
        $response = curl_exec($request);
        $status = (int)curl_getinfo($request, CURLINFO_HTTP_CODE);
        curl_close($request);
        $result = is_string($response) ? json_decode($response, true) : null;
        if ($status !== 200 || !is_array($result) || ($result['ok'] ?? false) !== true) throw new RuntimeException('BOT');
        echo '{"ok":true}';
    } catch (Throwable $e) {
        http_response_code(503); echo '{"ok":false,"error":"DELIVERY"}';
    } finally { if ($path !== null) @unlink($path); }
    exit;
}
if (isset($_GET['file'])) {
    $id = (string)$_GET['file'];
    if (!preg_match('/\A[a-f0-9]{64}\z/', $id) || !in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) { http_response_code(404); exit; }
    try {
        $path = yearDownloadDir() . '/' . $id . '.pdf';
        clearstatcache(true, $path);
        if (!is_file($path) || filemtime($path) < time() - 600) { @unlink($path); http_response_code(404); exit; }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="razbor-goda.pdf"');
        header('Access-Control-Allow-Origin: https://web.telegram.org');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('Content-Length: ' . filesize($path));
        if ($_SERVER['REQUEST_METHOD'] === 'GET') readfile($path);
    } catch (Throwable $e) { http_response_code(503); }
    exit;
}
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_YEAR_DOWNLOAD'] ?? '') !== '1') {
    http_response_code(403); echo '{"ok":false}'; exit;
}
try {
    $signed = (string)($_SERVER['HTTP_X_TELEGRAM_INIT_DATA'] ?? '');
    $allowed = false;
    if ($signed !== '' && strlen($signed) <= 4096) {
        try {
            $user = naTelegramUser($signed);
            $allowed = is_array($user) && !empty($user['id']);
        } catch (Throwable $e) { $allowed = false; }
    }
    if (!$allowed) {
        $account = naCurrent(naDB());
        $allowed = is_array($account) && !empty($account['id']);
    }
    if (!$allowed) { http_response_code(403); echo '{"ok":false}'; exit; }
    $max = 20 * 1024 * 1024;
    $declared = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($declared > $max) throw new RuntimeException('SIZE');
    $data = file_get_contents('php://input', false, null, 0, $max + 1);
    if ($data === false || strlen($data) < 8 || strlen($data) > $max || ($declared > 0 && strlen($data) !== $declared) || substr($data, 0, 5) !== '%PDF-') throw new RuntimeException('PDF');
    $dir = yearDownloadDir();
    $lock = fopen($dir . '/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('LOCK');
    try {
        yearDownloadCleanup($dir);
        $total = 0;
        foreach (glob($dir . '/*.pdf') ?: [] as $entry) $total += (int)filesize($entry);
        if ($total + strlen($data) > 256 * 1024 * 1024) throw new RuntimeException('CAPACITY');
        $id = bin2hex(random_bytes(32));
        $path = $dir . '/' . $id . '.pdf';
        $out = fopen($path, 'x');
        if (!$out) throw new RuntimeException('CREATE');
        chmod($path, 0600);
        $written = fwrite($out, $data);
        fclose($out);
        if ($written !== strlen($data)) { @unlink($path); throw new RuntimeException('WRITE'); }
    } finally { flock($lock, LOCK_UN); fclose($lock); }
    echo json_encode(['ok' => true, 'id' => $id]);
} catch (Throwable $e) { http_response_code(503); echo '{"ok":false}'; }





