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
