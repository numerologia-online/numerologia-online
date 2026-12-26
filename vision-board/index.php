<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
// Short-lived download bridge for the finished PNG. Data stays outside the web root.
function visionTempDir(): string {
    $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/numi-board-' . substr(hash('sha256', __FILE__), 0, 20);
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) throw new RuntimeException('TEMP_UNAVAILABLE');
    if (is_link($path) || !is_writable($path)) throw new RuntimeException('TEMP_UNAVAILABLE');
    return $path;
}
function visionTempCleanup(string $dir): void {
    foreach (glob($dir . '/*.png') ?: [] as $file) {
        $mtime = @filemtime($file);
        if ($mtime !== false && $mtime < time() - 600) @unlink($file);
    }
}
if (isset($_GET['board_file'])) {
    $id = (string)$_GET['board_file'];
    if (!preg_match('/\\A[a-f0-9]{64}\\z/', $id)) { http_response_code(404); exit; }
    try {
        $dir = visionTempDir();
        $path = $dir . '/' . $id . '.png';
        clearstatcache(true, $path);
        if (!is_file($path) || filemtime($path) < time() - 600) {
            @unlink($path); http_response_code(404); exit;
        }
        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="karta-zhelaniy-2027.png"');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('Content-Length: ' . filesize($path));
        if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') readfile($path);
    } catch (Throwable $e) { http_response_code(503); }
    exit;
}
if (isset($_GET['board_cleanup'])) {
    try { visionTempCleanup(visionTempDir()); http_response_code(204); }
    catch (Throwable $e) { http_response_code(503); }
    exit;
}
// Vision board access
function visionBoardAllowed($db, $account): bool {
    if ($account === null) return false;
    if (naTestOwner($account)) return true;
    if (!naCatalogHasAccess($db, $account, 'club_month', 'club')) return false;
    $providerOnly = naLiveWalletModeSelected()
        ? " AND o.provider IN ('real_wallet','real_subscription','referral_bonus','club_question_gift')" : "";
    $stmt = $db->prepare("SELECT 1 FROM numi_entitlements e JOIN numi_orders o ON o.id=e.order_id
        WHERE e.account_id=? AND e.product_code='club_month' AND e.resource_id='club'
        AND e.status='active' AND e.expires_at>UTC_TIMESTAMP()
        AND o.status='paid' AND o.verified_at IS NOT NULL
        AND o.amount_kopeks IN (49000,99000) $providerOnly LIMIT 1");
    $stmt->execute([$account['id']]);
    return (bool)$stmt->fetchColumn();
}
$allowed = false;
$accessError = false;
try {
    $db = naDB();
    $allowed = visionBoardAllowed($db, naCurrent($db));
} catch (Throwable $e) {
    $accessError = true;
}
// Send the finished map only to the Telegram user whose signed session was verified.
if (isset($_GET['board_bot'])) {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$allowed || ($_SERVER['HTTP_X_BOARD_BOT'] ?? '') !== '1') {
        http_response_code($accessError ? 503 : 403); echo '{"ok":false,"error":"ACCESS"}'; exit;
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
        $maxBytes = 10 * 1024 * 1024;
        $declared = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($declared > $maxBytes) throw new RuntimeException('SIZE');
        $image = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($image === false || strlen($image) < 8 || strlen($image) > $maxBytes || ($declared > 0 && strlen($image) !== $declared)) throw new RuntimeException('SIZE');
        $info = @getimagesizefromstring($image);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || $info[0] < 1 || $info[1] < 1 || $info[0] + $info[1] > 10000 || max($info[0], $info[1]) > 20 * min($info[0], $info[1])) throw new RuntimeException('IMAGE');
        $mime = $info[2] === IMAGETYPE_PNG ? 'image/png' : 'image/jpeg';
        $filename = $mime === 'image/png' ? 'karta-zhelaniy.png' : 'karta-zhelaniy.jpg';
        $dir = visionTempDir();
        $lock = fopen($dir . '/.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('STORAGE');
        try {
            visionTempCleanup($dir);
            $total = 0;
            foreach (glob($dir . '/*.png') ?: [] as $entry) $total += (int)filesize($entry);
            if ($total + strlen($image) > 256 * 1024 * 1024) throw new RuntimeException('STORAGE');
            // Same private directory and cleanup policy as the existing PNG transfer.
            $path = $dir . '/' . bin2hex(random_bytes(32)) . '.png';
            $out = fopen($path, 'x');
            if (!$out) throw new RuntimeException('STORAGE');
            chmod($path, 0600);
            $written = fwrite($out, $image); fclose($out);
            if ($written !== strlen($image)) throw new RuntimeException('STORAGE');
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        $token = numiBotToken(numiConfig());
        if (!is_string($token) || !preg_match('/\A[0-9]{5,15}:[A-Za-z0-9_-]{30,100}\z/', $token)) throw new RuntimeException('BOT');
        $request = curl_init('https://api.telegram.org/bot' . $token . '/sendPhoto');
        if (!$request) throw new RuntimeException('BOT');
        curl_setopt_array($request, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'chat_id' => (string)$telegram['id'],
                'photo' => new CURLFile($path, $mime, $filename),
                'caption' => 'Ваша карта желаний. Откройте фотографию и сохраните её в галерею.',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 45,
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
if (isset($_GET['board_upload'])) {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$allowed || ($_SERVER['HTTP_X_BOARD_UPLOAD'] ?? '') !== '1') {
        http_response_code($accessError ? 503 : 403); echo '{"ok":false}'; exit;
    }
    try {
        $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length < 8 || $length > 20 * 1024 * 1024) throw new RuntimeException('SIZE');
        $data = file_get_contents('php://input', false, null, 0, 20 * 1024 * 1024 + 1);
        if ($data === false || strlen($data) !== $length || substr($data, 0, 8) !== "\x89PNG\r\n\x1a\n") throw new RuntimeException('PNG');
        $dir = visionTempDir();
        $lock = fopen($dir . '/.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('LOCK');
        try {
            visionTempCleanup($dir);
            $total = 0;
            foreach (glob($dir . '/*.png') ?: [] as $entry) $total += (int)filesize($entry);
            if ($total + $length > 256 * 1024 * 1024) throw new RuntimeException('CAPACITY');
            $id = bin2hex(random_bytes(32));
            $path = $dir . '/' . $id . '.png';
            $out = fopen($path, 'x');
            if (!$out) throw new RuntimeException('CREATE');
            chmod($path, 0600);
            $written = fwrite($out, $data);
            fclose($out);
            if ($written !== $length) { @unlink($path); throw new RuntimeException('WRITE'); }
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        echo json_encode(['ok' => true, 'id' => $id]);
    } catch (Throwable $e) { http_response_code(503); echo '{"ok":false}'; }
    exit;
}
if (isset($_GET['access_check'])) {
    http_response_code($allowed ? 200 : ($accessError ? 503 : 403));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['allowed' => $allowed]);
    exit;
}
if ($accessError) {
    http_response_code($accessError ? 503 : 403);
    header('Content-Type: text/html; charset=utf-8');
    echo <<<'HTML'
<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>Карта желаний</title>
<style>
*{box-sizing:border-box}html{background:#fff5ef}body{margin:0;min-height:100svh;display:grid;place-items:center;padding:clamp(10px,4vw,24px);color:#322526;font:15px/1.3 system-ui,-apple-system,sans-serif;background:radial-gradient(ellipse at top left,#ffd9d8,transparent 55%),#fff6ee}
main{width:min(100%,370px);margin:auto;padding:clamp(12px,4vw,22px);border:1px solid #efc8b9;border-radius:22px;background:#fffaf6;box-shadow:0 6px 24px #a7422812;display:grid;gap:clamp(8px,1.5vh,14px)}
h1,h2,p{margin:0}h1{font:500 clamp(29px,8vw,40px)/1.05 Georgia,serif;letter-spacing:-1px}h2{font-size:clamp(16px,4.4vw,20px);line-height:1.2}.sub{color:#694945;font-size:clamp(13px,3.8vw,16px);margin-top:4px}
.plans{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.plan{min-width:0;border:1px solid #edb5aa;border-radius:15px;padding:clamp(9px,2.8vw,15px);background:linear-gradient(145deg,#ffe1dd,#fff3ea)}.premium{background:linear-gradient(145deg,#ffe8b9,#fff4df);border-color:#e4b46d}
.name{font-weight:700;font-size:clamp(13px,3.7vw,17px)}.price{font:700 clamp(24px,6.8vw,34px)/1.12 Georgia,serif;margin:3px 0}.period{font-size:12px;color:#684844}.bonus{display:block;background:linear-gradient(110deg,#c50c42,#e43d50);color:white;border-radius:9px;padding:6px 4px;margin-top:8px;font-size:clamp(13px,4vw,19px);font-weight:800;text-align:center;white-space:nowrap}.premium .bonus{background:linear-gradient(110deg,#d31b38,#eb493a)}.note{font-size:11px;color:#714d46;text-align:center;margin-top:4px}
.benefits{background:#ffe9e5;border-radius:15px;padding:clamp(9px,2.5vw,14px)}.benefits h2{color:#8e2141;margin-bottom:6px}.benefit{display:flex;align-items:center;gap:8px;font-size:clamp(13px,3.7vw,16px);font-weight:550;margin:5px 0}.icon{flex:none;display:grid;place-items:center;width:22px;height:22px;border-radius:7px;background:#ffd0c9;color:#b9153d;font-weight:800}
.prices{display:grid;gap:5px}.row{display:flex;align-items:center;justify-content:space-between;gap:5px;border:1px solid #efc7b9;background:#fff0e8;padding:7px 9px;border-radius:11px;font-size:clamp(12px,3.4vw,15px);font-weight:650}.numbers{white-space:nowrap}del{color:#765d57;font-weight:400}.new{color:#bc103e;font-size:1.13em;font-weight:800}.action{display:block;text-align:center;background:linear-gradient(105deg,#be1043,#e7334b);color:white;padding:12px 8px;border-radius:13px;text-decoration:none;font-size:17px;font-weight:750;box-shadow:0 4px 10px #c31b4030}.action:focus-visible,.back:focus-visible{outline:2px solid #8e2141;outline-offset:3px}.back{display:block;text-align:center;color:#8e2141;font-size:13px}
.discount{background:#ffe0dc;border-color:#ef9c9b}.percent{display:inline-block;background:#c20b41;color:#fff;border-radius:7px;padding:3px 6px;font-size:1.15em;margin-right:3px}.discount .new{color:#ae0036}.note{font-weight:600}
@media(max-height:720px){body{padding:7px}main{padding:11px;gap:7px;border-radius:17px}.plan{padding:8px}.benefits{padding:8px 10px}.benefit{margin:3px 0}.bonus{margin-top:5px}.row{padding:5px 8px}.action{padding:9px 6px}}
@media(max-width:320px){main{padding:9px}.row{flex-wrap:wrap}.name{font-size:12px}}
</style></head><body><main>
<div><h1>Карта желаний</h1><p class="sub">Создавайте карты желаний бесплатно с Клубом</p></div>
<div class="plans">
<div class="plan"><div class="name">Клуб</div><div class="price">490 ₽</div><div class="period">в месяц</div><span class="bonus">490 бонусов</span><p class="note">Сразу на бонусный счёт после оплаты</p></div>
<div class="plan premium"><div class="name">Клуб Премиум</div><div class="price">990 ₽</div><div class="period">в месяц</div><span class="bonus">2 000 бонусов</span><p class="note">1 000 ₽ в подарок бонусами, сразу после оплаты</p></div>
</div>
<section class="benefits"><h2>Преимущества Клуба</h2>
<div class="benefit"><span class="icon" aria-hidden="true">✓</span>Карты желаний без ограничений</div>
<div class="benefit"><span class="icon" aria-hidden="true">✓</span>Безлимитные ответы «Да или нет?»</div>
<div class="benefit"><span class="icon" aria-hidden="true">%</span>Скидки на вопросы и большие разборы</div>
<div class="benefit"><span class="icon" aria-hidden="true">✓</span>Календарь важных чисел без ограничений</div>
</section>
<div class="prices">
<div class="row"><span>300 вопросов</span><span class="numbers"><del>100 ₽</del> → <span class="new">49 ₽</span></span></div>
<div class="row discount"><span><b class="percent">−50%</b> Большие разборы</span><span class="numbers"><del>990 ₽</del> → <span class="new">490 ₽</span></span></div>
</div>
<a class="action" href="/?account=1&amp;club_plans=1">Подключить подписку</a>
<a class="back" href="/?account=1&amp;club_plans=1">Войти в кабинет</a>
</main></body></html>
HTML;
    exit;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><title>Карта желаний 2027 — Нумерология онлайн</title>
<style>
*{box-sizing:border-box}[hidden]{display:none!important}body{margin:0;background:#f6f1e8;color:#292e28;font:15px/1.5 system-ui,-apple-system,sans-serif}main{max-width:1100px;margin:auto;padding:18px 16px 48px}header{display:flex;justify-content:space-between;align-items:center;font-size:10px;letter-spacing:1.6px;text-transform:uppercase;border-bottom:1px solid #d5cec2;padding:0 0 14px}a{color:inherit}h1,h2,h3{font-family:Georgia,serif;font-weight:400;line-height:1.12;margin:12px 0}h1{font-size:clamp(44px,7vw,80px);letter-spacing:-2px}h2{font-size:34px}h3{font-size:24px}.hero{display:grid;grid-template-columns:1.1fr 1fr;gap:20px;align-items:center;margin:20px 0 26px}.hero p{color:#626559}.eyebrow,.step{font-size:11px;text-transform:uppercase;letter-spacing:2px;color:#8a704e}.hero-photo{height:210px;display:grid;grid-template-columns:repeat(3,1fr);gap:5px;transform:rotate(-1deg);padding:8px;background:#fffdf9;box-shadow:0 8px 20px #39312318}.hero-photo img{width:100%;height:100%;min-height:0;object-fit:cover}.layout{display:grid;grid-template-columns:minmax(0,.82fr) minmax(0,1.18fr);gap:24px;align-items:start}.paper{background:#fffdf9;border:1px solid #e3dace;border-radius:20px;padding:20px;box-shadow:0 8px 26px #4937260a}.preview-panel{position:sticky;top:12px}.preview{max-width:310px;margin:12px auto}.board{display:block;width:100%;height:auto;border-radius:5px;background:#fff;box-shadow:0 4px 20px #39312315;cursor:pointer}.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:5px;margin:12px 0}.tile{min-height:40px;border:1px solid transparent;border-radius:7px;font-size:11px;line-height:1.15;padding:6px;cursor:pointer;background:var(--tone);color:#29332b}.tile[aria-current=true]{outline:2px solid #243b31;outline-offset:1px}.tile.done:after{content:' ✓';font-weight:bold}button,input,textarea,select{font:inherit}button{cursor:pointer;min-height:44px;border:1px solid #d5cec2;border-radius:10px;background:#fffdf9;padding:9px 13px;color:inherit}button:disabled{opacity:.5;cursor:default}.primary{background:#263e34;color:white;border-color:#263e34}.wide{width:100%}.controls{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0}.controls>*{flex:1}.small{font-size:12px;color:#68685e}.progress{height:4px;border-radius:6px;background:#ece6dc;overflow:hidden;margin:12px 0 18px}.progress span{display:block;height:100%;background:#687b64}.swatches{display:flex;gap:8px;margin:10px 0}.swatch{width:32px;height:32px;border-radius:50%;border:1px solid #91877555;padding:0;min-height:0}.swatch[aria-pressed=true]{outline:2px solid #293e34;outline-offset:2px}label{display:block;font-weight:600;margin:13px 0 5px}textarea,input[type=text]{width:100%;border:1px solid #d5cec2;border-radius:10px;background:white;padding:11px;color:#292d28;font-size:16px}textarea{resize:vertical;min-height:70px}input[type=range]{width:100%;accent-color:#263e34}.photo-control{border:1px dashed #c3b9a7;border-radius:12px;padding:13px;margin:14px 0}.photo-control input[type=file]{width:100%;font-size:13px}.note{background:#eee9df;padding:12px;border-radius:9px;font-size:13px}.examples{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 12px}.examples button{font-size:12px;min-height:32px;padding:7px 10px;text-align:left;max-width:100%;width:auto;flex:0 1 auto}.wish-hint{margin:2px 0 8px;text-align:center}.code-link{display:block;text-align:center;background:#28513f;color:#fff;text-decoration:none;padding:12px 14px;border-radius:12px;font-weight:600;margin:10px 0 15px}#wish{min-height:65px;height:65px;padding:10px 12px;resize:vertical}label[for=wish]{margin-bottom:3px}.footer{border-top:1px solid #d5cec2;margin-top:22px;padding-top:12px}.status{min-height:1.5em;font-size:13px;color:#52644f}.formats{display:flex;gap:6px}.formats button[aria-pressed=true]{background:#263e34;color:white}.formats button{flex:1;font-size:12px}.gallery,.selected{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.gallery button,.selected button{padding:0;overflow:hidden;text-align:left;background:#f6f1e8;border-radius:7px}.gallery img,.selected img{width:100%;aspect-ratio:3/4;object-fit:cover;display:block}.gallery span,.selected span{font-size:11px;padding:6px;display:block;line-height:1.2}.selected button[aria-pressed=true]{outline:2px solid #263e34;outline-offset:2px}.where{font-size:13px;color:#705b42;border-left:3px solid #bca880;padding-left:9px}.export-image{display:block;width:100%;max-width:330px;margin:12px auto;object-fit:contain}.muted{color:#68685e}.draft{font-size:12px}.draft button{font-size:12px;min-height:34px}.switch{display:flex;gap:8px;align-items:center;font-size:13px}.switch input{accent-color:#263e34}.topnav{display:flex;justify-content:space-between;align-items:center}.topnav button{font-size:12px;min-height:34px}.preview-panel details summary{cursor:pointer;font-size:13px}.mini-map{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;width:100%;max-width:480px;margin:18px auto 24px;padding:12px;border:1px solid #e6d9c2;border-radius:22px;background:linear-gradient(145deg,#fffdf8,#f4eee3);box-shadow:0 10px 25px #263e3410}.mini-map button{min-height:96px;padding:10px 4px;border:1px solid #e5dfd3;border-radius:13px;background:#f4efe6;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;text-align:center;font-size:12px;line-height:1.25;color:#5e6256;font-family:Georgia,serif}.mini-map button .sector-num{font:11px system-ui,sans-serif;opacity:.65}.mini-map button.active{background:linear-gradient(145deg,#315a48,#1d4235);border-color:#315a48;color:#fffaf0;font-size:16px;font-weight:700;box-shadow:0 6px 15px #1d42352b}.mini-map button.active .sector-num{color:#e8c99a;opacity:1}.editor-anchor{scroll-margin-top:12px}.editor-anchor{scroll-margin-top:12px}#export{scroll-margin-top:12px} @media(max-width:670px){main{padding:14px 12px 38px}.hero{grid-template-columns:1fr;gap:10px;margin:14px 0}.hero-photo{height:115px;transform:none}.hero h1{margin:6px 0;font-size:49px}.hero p{margin:8px 0}.layout{grid-template-columns:1fr;gap:15px}.paper{padding:14px}.preview-panel{position:static}.preview{max-width:205px}.grid{margin:10px 0}.tile{min-height:38px}h2{font-size:31px}}

/* Editorial introduction; deliberately independent of the collage renderer. */
.brand-header{justify-content:center;text-align:center;padding:7px 0 16px;letter-spacing:2.2px;font-size:11px}
.page-navigation{margin:18px auto 0;max-width:680px}
.back-home{display:flex;align-items:center;justify-content:center;gap:12px;width:100%;min-height:54px;padding:14px 20px;background:#263e34;border:1px solid #263e34;border-radius:12px;color:#fffdf9;text-decoration:none;font-size:15px;font-weight:600;letter-spacing:.15px;box-shadow:0 4px 12px #263e3412}
.back-home:hover{background:#324e42}.back-home:focus-visible{outline:2px solid #a48a61;outline-offset:3px}
.hero{display:flex;flex-direction:column;align-items:center;text-align:center;gap:25px;margin:32px auto 30px;max-width:850px}
.hero-copy{width:100%;max-width:680px}
.hero .eyebrow{letter-spacing:2.5px;font-size:11px;margin:0 0 13px}
.hero h1{font-size:clamp(39px,6.4vw,70px);letter-spacing:-1.9px;line-height:1.04;margin:0 auto 17px;max-width:680px;text-wrap:balance}
.hero p{font-size:16px;line-height:1.65;margin:0 auto;max-width:510px;text-wrap:pretty}
.hero-photo{width:100%;height:clamp(125px,25vw,220px);transform:none;padding:7px;gap:6px;border:1px solid #e3dace;border-radius:12px;overflow:hidden;box-shadow:0 8px 26px #4937260a}
.hero-photo img{border-radius:5px}
@media(max-width:670px){.brand-header{padding:5px 0 13px;font-size:10px}.page-navigation{margin-top:14px}.back-home{min-height:52px}.hero{margin:27px auto 24px;gap:20px}.hero h1{font-size:clamp(38px,10.8vw,54px);letter-spacing:-1.4px;margin:0 auto 14px;max-width:340px}.hero .eyebrow{font-size:10px;margin-bottom:12px}.hero p{font-size:15px;line-height:1.6;margin:0 auto;max-width:340px}.hero-photo{height:clamp(112px,28vw,170px);padding:6px;gap:5px}}


/* Integrated nine-step masterclass and editorial collage styles */
.masterclass-intro{max-width:850px;margin:0 auto 25px;padding:27px clamp(18px,4vw,36px);background:#fffdf9;border:1px solid #e3dace;border-radius:22px;box-shadow:0 12px 35px #4937260a}.masterclass-intro .eyebrow{display:block;margin-bottom:10px}.masterclass-intro h2{font-size:clamp(29px,5vw,43px);margin:0 0 16px}.masterclass-intro p{font-size:15px;line-height:1.75;color:#4b544d}.masterclass-intro .intro-details{border-top:1px solid #e8dfd1;margin-top:16px;padding-top:12px}.masterclass-intro summary{cursor:pointer;color:#274638;font-weight:650;font-size:14px}.masterclass-intro .start-masterclass{margin-top:14px;min-width:210px}.design-picker{margin:12px 0 15px}.design-picker .eyebrow{margin-bottom:8px}.design-options{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px}.design-options button{padding:10px 4px;min-height:45px;font-size:12px;border-radius:10px}.design-options button[data-design="7"]{background:linear-gradient(135deg,#501327,#782b43);color:#fff1d2;border-color:#b88b68}.design-options button[data-design="8"]{background:linear-gradient(135deg,#b8a4d3,#ded0ee);color:#49365e;border-color:#9678b3}.design-options button[data-design="9"]{background:linear-gradient(135deg,#203b9b,#385bc1);color:#fff5df;border-color:#d9b976}.design-options button[data-design="10"]{background:linear-gradient(135deg,#80d4ce,#b8e9e3);color:#174e4b;border-color:#438e88}.design-options button[aria-pressed=true]{background:#263e34;color:white;border-color:#263e34}.masterclass-step-lead{font-size:14px;line-height:1.65;color:#46584c;background:#f4efe5;padding:13px;border-radius:12px;margin:12px 0}.paper-tip{margin-top:12px;font-size:13px;line-height:1.6;color:#625b50}@media(max-width:670px){.masterclass-intro{margin:0 0 18px;padding:19px}.masterclass-intro p{font-size:14px}.design-options button{font-size:11px}}

/* Compact image-led masterclass: consistent with the site's pastel cards. */
body{background:#fbf8f2}main{max-width:980px}.brand-header{color:#235443}.masterclass-intro{max-width:740px;text-align:center;padding:clamp(18px,4vw,32px);border:1px solid #e8d6b7;border-radius:28px;background:linear-gradient(145deg,#fffdf8,#f7f5eb 45%,#fff5ee);box-shadow:0 12px 30px #8e6e3d12}.masterclass-intro .eyebrow{font-size:11px;color:#987340;letter-spacing:2px}.masterclass-intro h2{color:#174a37;font-size:clamp(31px,7vw,50px);line-height:1.13;margin:9px auto 12px;max-width:540px}.masterclass-intro>p{max-width:480px;margin:0 auto 15px;font-size:15px;line-height:1.55;color:#526357}.intro-mosaic{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;max-width:530px;margin:16px auto 20px;aspect-ratio:3.2/1}.intro-mosaic img{width:100%;height:100%;min-height:0;object-fit:cover;border-radius:11px;box-shadow:0 3px 12px #7760471c}.masterclass-intro .start-masterclass{display:block;width:100%;max-width:360px;margin:12px auto 0;background:#19543d;border-color:#19543d;min-height:52px;font-weight:650;font-size:15px}.masterclass-intro .intro-details{max-width:540px;margin:16px auto 0;text-align:left}.masterclass-intro .intro-details summary{font-weight:500;color:#55715f;text-align:center}.masterclass-intro .intro-details p{font-size:13px;line-height:1.6}.paper{border-color:#e8ddcc;box-shadow:0 8px 26px #8e6e3d0c}.masterclass-step-lead{font-size:13px;line-height:1.55;background:#f6f0e5;color:#46584c}.page-navigation{margin-bottom:20px}@media(max-width:670px){.masterclass-intro{padding:18px 15px 20px;border-radius:22px}.masterclass-intro h2{font-size:35px}.masterclass-intro>p{font-size:14px}.intro-mosaic{gap:5px;margin:14px auto 18px}.intro-mosaic img{border-radius:8px}.masterclass-intro .start-masterclass{min-height:50px}}

/* Actual guided masterclass, compact lessons, no duplicate visual layers */
.lesson{background:linear-gradient(145deg,#fffaf0,#f6f0e8 65%,#f0f5ee);border:1px solid #e6d6bc;border-radius:20px;padding:20px;margin:17px 0}.lesson-top{display:flex;align-items:center;justify-content:space-between;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:#9a774e}.lesson-top span:last-child{font-size:29px;color:#ba9763}.lesson h3{font-size:clamp(25px,5vw,33px);color:#214b3a;margin:5px 0 12px}.lesson>p{font-size:15px;line-height:1.72;color:#40584b;margin:0 0 18px}.lesson-action{background:#fffdf8;border-left:3px solid #c7a46d;border-radius:8px;padding:13px 15px}.lesson-action strong{font-size:12px;color:#86663c;text-transform:uppercase;letter-spacing:1px}.lesson-action p{margin:5px 0 0;line-height:1.6}.lesson-choices{display:flex;flex-wrap:wrap;gap:8px;margin-top:15px}.lesson-choices button{min-height:37px;font-size:12px;border-radius:999px;background:#fffdf9;color:#315b44;border-color:#d6c5a6}.feng-detail{border:1px solid #e8dfd3;border-radius:12px;padding:12px 14px;margin:12px 0}.feng-detail summary{font-size:13px;color:#55715f;cursor:pointer}.feng-detail p{font-size:13px;line-height:1.6}.editor-anchor h2{color:#214b3a}.preview-panel{position:static}.gallery button img{object-fit:cover}@media(max-width:670px){.layout{display:flex;flex-direction:column-reverse;gap:14px}.editor-anchor,.preview-panel{width:100%}.lesson{padding:16px}.lesson>p{font-size:14px}.lesson-choices button{font-size:11px}.preview-panel .preview{max-width:210px}.preview-panel .grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
/* Compact, centered masterclass lesson and prominent image picker */
.editor-anchor{padding-top:14px}
.editor-anchor .step{text-align:center}
.editor-anchor .progress{margin:8px 0 12px}
.editor-anchor>h2{text-align:center;margin:8px 0}
.editor-anchor .where{text-align:center;border-left:0;padding:0;margin:6px 0 10px}
.editor-anchor .mini-map{margin:12px auto 10px}
.editor-anchor .lesson{margin:10px 0 12px;padding:15px}
.editor-anchor .lesson-top{margin-bottom:3px}
.editor-anchor .lesson h3{text-align:center;margin:4px 0 9px}
.editor-anchor .lesson>p{text-align:center;line-height:1.5;margin:0 0 12px}
.editor-anchor .lesson-action{padding:10px 12px}
.editor-anchor .lesson-action p{line-height:1.45}
.editor-anchor .lesson-choices{justify-content:center;margin-top:10px}
.editor-anchor .lesson-choices button{min-height:36px}
.editor-anchor #galleryTitle{text-align:center;margin:14px 0 5px}
.editor-anchor #galleryHint{text-align:center;margin:4px 0 10px}
.editor-anchor #gallery{scroll-margin-top:90px}
@media(max-width:670px){.editor-anchor .mini-map button{min-height:73px;padding:6px 2px;font-size:11px}.editor-anchor .mini-map button.active{font-size:14px}.editor-anchor .lesson{padding:12px}.editor-anchor .lesson>p{font-size:14px}}
.photo-library{scroll-margin-top:24px;border:1px solid #d9c6a8;border-radius:20px;padding:15px;margin:16px 0;background:#fffaf0}.photo-library .gallery{grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.photo-library .gallery button{border:2px solid #e6d6bc;border-radius:12px;overflow:hidden;background:white}.photo-library .gallery img{aspect-ratio:1/1;object-fit:cover}.photo-library .gallery span{text-align:center;font-size:12px}.photo-library .gallery button{min-width:0}.photo-library .gallery span{font-size:11px;padding:5px 2px;min-height:37px}.photo-library .gallery .photo-placeholder{aspect-ratio:1/1;display:grid;place-items:center;background:linear-gradient(135deg,#f3e8d6,#e9efe5);color:#967e58;font-size:27px}.photo-library .gallery button[aria-pressed=true]{border-color:#28513f;box-shadow:0 0 0 1px #28513f}.photo-library .gallery{gap:6px}.photo-library .photo-control{margin:12px 0;border:1px dashed #c3b9a7}.photo-library #selected{margin:12px 0 16px}.photo-library #photoOptions{clear:both;margin-top:12px}.photo-library #remove{display:block;position:static;max-width:100%;margin:12px 0 0;white-space:normal}.photo-library #selected button{min-width:0}.photo-library .photo-control>label:first-child{display:block;text-align:center;padding:12px;border-radius:12px;background:#28513f;color:white;font-size:16px;cursor:pointer}.photo-library #upload{display:block;margin:10px 0}.photo-library h3{text-align:center;margin:3px 0 8px}
#lesson[hidden]{display:none!important}.sector-intro{max-width:510px;margin:6px auto 12px;text-align:center;color:#45604f;font-size:15px;line-height:1.5}#lesson[hidden]{display:none!important}.editor-anchor .mini-map{margin-bottom:10px}.editor-anchor .photo-library{margin-top:8px;padding:12px}.editor-anchor .photo-library h3{font-size:clamp(23px,5vw,32px);line-height:1.15;margin:0 0 6px;white-space:nowrap}.editor-anchor .photo-library #galleryHint{font-size:14px;line-height:1.35;margin:0 0 12px}.editor-anchor #swatches{margin-bottom:6px}.editor-anchor #photoLibrary{scroll-margin-top:12px}.page-navigation{display:flex;justify-content:flex-start;max-width:680px;margin:6px auto 14px}.page-navigation .back-home{width:50%;min-height:44px;padding:9px 10px;font-size:clamp(11px,2.8vw,14px);gap:7px;border-radius:12px;white-space:nowrap}.page-navigation .back-home svg{width:18px;height:18px;flex-shrink:0}@media(max-width:390px){.page-navigation .back-home{font-size:11px;padding:8px 6px;gap:4px}}.mini-map button{cursor:pointer;width:100%;min-width:0;box-sizing:border-box;white-space:normal;overflow-wrap:anywhere}.mini-map button strong{display:block;font:inherit;max-width:100%}.mini-map button:focus-visible{outline:3px solid #a87d45;outline-offset:2px}.design-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.design-options button{min-width:0;white-space:normal;line-height:1.2;padding:15px 7px;font-size:13px;border-radius:12px;min-height:62px;box-shadow:inset 0 1px 3px #ffffff55,0 2px 6px #0000000b}.design-options button[data-design="0"]{background:linear-gradient(135deg,#0d4233,#26725b);color:#f9e8bd;border-color:#c5a263}.design-options button[data-design="1"]{background:linear-gradient(135deg,#fff,#e6e6e6);color:#222;border-color:#999}.design-options button[data-design="2"]{background:linear-gradient(135deg,#28476e,#5278a4);color:#fff;border-color:#6885ab}.design-options button[data-design="3"]{background:linear-gradient(135deg,#f8ede0,#dfcbb5);color:#5d4c3b;border-color:#cdb99d}.design-options button[data-design="4"]{background:linear-gradient(135deg,#fae8ef,#efc4d4);color:#684458;border-color:#dbafc1}.design-options button[data-design="5"]{background:linear-gradient(135deg,#5b3e31,#97725b);color:#fff6e8;border-color:#aa8265}.design-options button[data-design="6"]{background:linear-gradient(135deg,#e6f4fd,#b8d9ef);color:#315673;border-color:#9bbbd0}.design-options button[aria-pressed=true]{outline:3px solid #2a503f;outline-offset:2px;box-shadow:0 0 0 2px white inset}.preview-panel[hidden],#export[hidden]{display:none!important}.design-options{grid-template-columns:repeat(3,minmax(0,1fr));gap:6px}.design-options button{min-height:36px!important;padding:6px 4px!important;font-size:11px!important;line-height:1.15!important;border-radius:8px!important;box-shadow:none!important}.design-options button[aria-pressed=true]{outline:2px solid #28513f;outline-offset:1px}@media(max-width:420px){.design-options button{font-size:10px!important;min-height:34px!important}}.examples{display:flex!important;flex-wrap:wrap!important;gap:6px!important;margin:8px 0 12px!important}.examples button{display:inline-flex!important;flex:0 0 auto!important;width:auto!important;max-width:100%!important;min-width:0!important;min-height:32px!important;padding:6px 9px!important;font-size:12px!important;line-height:1.25!important;text-align:center!important;white-space:normal!important;overflow-wrap:normal!important;word-break:normal!important;border-radius:8px!important}.sector-color-row{display:flex;align-items:center;gap:12px;flex-wrap:nowrap;margin:12px 0;font-size:13px;font-weight:600}.sector-color-row .swatches{display:flex;gap:5px;margin:0;padding:4px;border-radius:12px;background:#eee8dc;box-shadow:inset 0 1px 3px #00000018}.sector-color-row .swatch{width:36px!important;height:25px!important;min-height:25px!important;padding:0!important;border-radius:7px!important;box-shadow:inset 0 2px 3px #ffffff66,0 2px 3px #00000022}.sector-color-row .swatch[aria-pressed=true]{outline:2px solid #28513f;outline-offset:1px}.masterclass-intro{padding:16px 14px!important;margin:10px 0 14px!important}.masterclass-intro>.eyebrow{display:inline-block;font-size:11px!important;letter-spacing:1px!important;font-weight:800;color:#936421;background:#f4e4bc;border-radius:6px;padding:5px 9px;margin:0 0 7px!important}.masterclass-intro>h2{font-size:clamp(25px,7vw,42px)!important;line-height:1.12!important;margin:0 0 4px!important;letter-spacing:-.5px!important}.masterclass-intro>p{font-size:14px!important;line-height:1.4!important;margin:6px auto!important}.masterclass-intro>.bagua-subtitle{font-size:12px!important;color:#806b4e!important;margin:0 0 8px!important}.masterclass-intro .intro-details{margin-top:10px!important;padding-top:9px!important}.masterclass-intro .intro-details summary{font-size:13px!important;line-height:1.35!important}.page-navigation{margin:8px 0!important}.page-navigation .back-home{padding:8px 13px!important;min-height:36px!important;font-size:12px!important}#examples{display:flex!important;flex-direction:row!important;flex-wrap:wrap!important;justify-content:flex-start!important;align-items:center!important;gap:4px!important;margin:6px 0 9px!important}#examples button{display:inline-flex!important;flex:0 0 auto!important;width:auto!important;min-width:0!important;max-width:100%!important;min-height:24px!important;padding:4px 6px!important;font-size:10px!important;line-height:1.2!important;margin:0!important;border-radius:6px!important;white-space:normal!important;text-align:left!important}.sector-color-row{display:none!important}#editor .sector-intro{font-size:12px!important;line-height:1.4!important;margin:5px auto 10px!important}#editor #heading{font-size:clamp(25px,6.5vw,36px)!important;margin:8px 0 4px!important}#editor .where{font-size:12px!important;margin:4px 0!important}#editor #examples.examples{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:4px!important;align-items:stretch!important;margin:6px 0 9px!important}#editor #examples.examples>button{display:flex!important;justify-content:center!important;align-items:center!important;width:100%!important;min-width:0!important;max-width:none!important;min-height:26px!important;padding:4px 5px!important;font-size:10px!important;line-height:1.2!important;text-align:center!important;white-space:normal!important;margin:0!important;overflow-wrap:break-word!important;box-sizing:border-box!important}</style></head><body><main>

<nav class="page-navigation" aria-label="Навигация"><a class="back-home" href="/"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5m7-7-7 7 7 7"/></svg><span>Назад на главную</span></a></nav>

<section class="masterclass-intro" id="masterclassIntro"><h2>Карта желаний 2027</h2><p class="bagua-subtitle" style="font-family:Georgia,serif;font-style:italic;color:#98743d;font-size:clamp(16px,4.2vw,22px);line-height:1.35;margin:8px 0 16px">По древней китайской системе Багуа</p><p>Создай свою карту желаний за 9 шагов и сохрани её как красивую заставку на телефон.</p><details class="intro-details"><summary>Почему одни карты желаний не работают, а другие меняют жизнь? <span style="display:inline-block;color:#a52d48;font-weight:800">Обязательно прочитай!</span></summary><?php if ($allowed): ?>
<p>А ты уже устала. От одиночества, от долгов, от бесконечных проблем. От того, что всё приходится тянуть на себе, быть сильной, принимать решения, искать выход даже тогда, когда кажется, что выхода просто нет. И вот однажды, тихим зимним вечером, когда за окном мерцают новогодние огоньки, тебе приходит в голову мысль: а может, снова сделать карту желаний? Ты представляешь красивый дом, счастливые отношения, путешествия, деньги, спокойную жизнь, в которой наконец-то можно выдохнуть.</p>
<p>Но потом вспоминаешь свои предыдущие карты. Одни желания так и остались красивыми картинками. Другие исполнились, но совсем не так, как ты мечтала. А некоторые сбылись настолько странным образом, что ты уже и не знала, радоваться или плакать. И ты думаешь: «Зачем мне ещё одна карта желаний, если предыдущие не сработали?» Закрываешь фотографии, откладываешь эту идею и возвращаешься к привычной жизни, в которой опять нужно всё решать самой.</p>
<p><strong>Но что, если всё это время ты просто неправильно составляла свои карты желаний?</strong> Что, если недостаточно собрать красивые фотографии и загадать желания? Что, если у каждого желания должно быть своё место? Именно на этом основана древняя китайская традиция фэншуй и система Багуа, которая помогает разделить нашу жизнь на девять важных сфер. В этой системе нет случайного расположения. Богатство, любовь, семья, здоровье, признание, таланты, знания, карьера и путешествия занимают свои места, образуя единую картину жизни.</p>
<p><strong>И ещё один важный момент связан с психологией.</strong> Наш мозг постоянно обрабатывает огромное количество информации. Когда в жизни возникают сложности, всё наше внимание может сосредоточиться на одной проблеме. Если не хватает денег, мы думаем только о том, как заработать. Если переживаем из-за одиночества, все мысли могут быть заняты отношениями. Пока мы пытаемся наладить одну сферу жизни, остальные незаметно отходят на второй план. Мы забываем о здоровье, любимых занятиях, отдыхе и собственных мечтах. От этого жизнь может становиться ещё тяжелее.</p>
<p>Карта желаний, составленная по девяти секторам Багуа, помогает увидеть свою жизнь целиком. Она напоминает, что ты можешь не только решать проблемы, но и строить отношения, развиваться, заботиться о себе, путешествовать и заниматься любимым делом. Когда перед глазами регулярно появляются образы желаемого будущего, становится легче возвращать внимание к своим целям, замечать возможности и делать шаги в разных сферах жизни.</p>
<p>Представь, что твоя карта желаний становится заставкой телефона. Ты видишь её утром, когда просыпаешься, днём, когда проверяешь сообщения, и вечером, перед сном. Тебе даже не обязательно каждый раз специально рассматривать картинки. Знакомые образы могут напоминать о важных для тебя вещах. И однажды ты замечаешь, что уже не просто мечтаешь о новой работе, а изучаешь вакансии; не просто представляешь путешествие, а начинаешь откладывать деньги; не просто ждёшь любви, а находишь время для новых знакомств. Маленькие решения постепенно превращаются в действия, а действия меняют жизнь.</p>
<p><strong>И на этот раз ты не останешься один на один с пустым листом и сотней красивых фотографий.</strong> Я проведу тебя через девять шагов. Мы разберём каждую сферу жизни, подберём изображения и слова, которые действительно отражают твои мечты. А в конце ты создашь красивую карту желаний, сохранишь её как заставку на телефон и сможешь каждый день возвращаться к тому будущему, которое выбрала для себя.</p>
<p>И кто знает? Возможно, в следующее Рождество ты будешь смотреть на эту карту уже совсем другими глазами. Потому что многое из того, о чём ты сегодня только мечтаешь, станет частью твоей жизни. ✨</p><?php endif; ?></details></section>
<div class="layout"><section class="paper preview-panel" id="finalBoard" hidden><div class="topnav"><div class="eyebrow">Ваша карта</div><button id="editJump">К текущему шагу ↓</button></div><div class="design-picker"><div class="eyebrow">Стиль твоей карты</div><div class="design-options" id="designOptions"><button type="button" data-design="0" aria-pressed="true">Изумруд</button><button type="button" data-design="1" aria-pressed="false">Чёрно-белый</button><button type="button" data-design="2" aria-pressed="false">Синий бархат</button><button type="button" data-design="3" aria-pressed="false">Бежевый</button><button type="button" data-design="4" aria-pressed="false">Розовый</button><button type="button" data-design="5" aria-pressed="false">Коричневый</button><button type="button" data-design="6" aria-pressed="false">Голубой</button><button type="button" data-design="7" aria-pressed="false">Бургундия</button><button type="button" data-design="8" aria-pressed="false">Лавандовый</button><button type="button" data-design="9" aria-pressed="false">Кобальтовый</button><button type="button" data-design="10" aria-pressed="false">Аквамариновый</button></div><div class="eyebrow" style="margin-top:12px">Шаблон композиции</div><div class="design-options" id="layoutOptions"><button type="button" data-layout="0" aria-pressed="true">Классика</button><button type="button" data-layout="1">Polaroid</button><button type="button" data-layout="2">Мягкие формы</button><button type="button" data-layout="3">Бумажные мечты</button><button type="button" data-layout="4">Журнал моей жизни</button><button type="button" data-layout="5">Версаль</button><button type="button" data-layout="6">Мягкий полноэкранный коллаж</button><button type="button" data-layout="7">Фотоколлаж со смещением</button></div></div><div class="preview"><canvas class="board" id="board" width="1080" height="1920" aria-label="Предварительный вид карты желаний"></canvas></div><div class="grid" id="grid" aria-label="Выбор сектора" hidden style="display:none!important"></div><div id="collageOptions"><label class="switch"><input id="titles" type="checkbox" checked> Показывать названия секторов</label><label class="switch"><input id="showWishes" type="checkbox" checked> Показывать текст желаний</label><label for="photoGap" style="display:block;margin:12px 0 4px">Расстояние между фотографиями</label><input id="photoGap" type="range" min="0" max="40" value="20" style="width:100%;accent-color:#28513f"><div style="display:flex;justify-content:space-between;font-size:12px;color:#526357"><span>Ближе</span><span>Дальше</span></div></div><div class="controls"><button id="save" class="primary">Готовая карта</button></div><p class="draft" id="draftStatus">Черновик сохраняется только на этом устройстве.</p><details><summary>Управление черновиком</summary><p class="small">Фото не отправляются на сервер. Если очистить данные браузера, черновик исчезнет.</p><button id="reset">Начать заново</button></details></section>
<section class="paper editor-anchor" id="editor"><div class="step" id="step"></div><div class="progress"><span id="bar"></span></div><h2 id="heading"></h2><p id="where" class="where"></p><p id="sectorIntro" class="sector-intro"></p><div id="miniMap" class="mini-map" aria-label="Расположение сектора"></div><div class="lesson" id="lesson" hidden aria-hidden="true"><div class="lesson-top"><span id="lessonNumber">Урок 1 из 9</span><span id="lessonSymbol" aria-hidden="true">✦</span></div><h3 id="lessonQuestion"></h3><p id="lessonStory"></p><div class="lesson-action"><strong>Твоё задание</strong><p id="lessonTask"></p></div><div class="lesson-choices" id="lessonChoices" aria-label="Подсказки для выбора мечты"></div></div><div hidden aria-hidden="true"><p id="why"></p><p id="masterclassLead"></p><p id="colorNote"></p></div><div class="sector-color-row" hidden aria-hidden="true"><span>Цвет сектора</span><div id="swatches" class="swatches"></div></div><div hidden aria-hidden="true"><p id="ideas"></p><p id="tip"></p></div><section id="photoLibrary" class="photo-library" aria-label="Библиотека фотографий"><h3 id="galleryTitle">Библиотека фотографий</h3><p class="small" id="galleryHint">Выбери фото из библиотеки или загрузи своё.</p><div id="gallery" class="gallery"></div><div class="photo-control"><label for="upload">+ Загрузить своё фото</label><input id="upload" type="file" accept="image/*"><p class="small">Можно загрузить фотографии из галереи телефона или заранее созданные изображения. JPG, PNG, WebP; HEIC зависит от браузера.</p><div id="selected" class="selected"></div><div id="photoOptions" hidden><div hidden aria-hidden="true"><input id="zoom" type="range" min="1" max="3" step=".05"><input id="panX" type="range" min="-1" max="1" step=".05"><input id="panY" type="range" min="-1" max="1" step=".05"></div><button id="remove" type="button">Убрать выбранное фото</button></div></div></section><label for="wish">Подпиши своё желание</label><p class="small wish-hint">Напиши коротко, от первого лица, или выбери готовую фразу.</p><textarea id="wish" maxlength="75" placeholder="Напиши своё желание"></textarea><div class="examples" id="examples" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:8px 0 12px"></div><div id="money" hidden><label for="code">Ваш код богатства</label><input type="text" id="code" maxlength="4" inputmode="numeric" placeholder="Четыре цифры"><p class="small">Если не знаешь свой код, рассчитай его на главной странице. Карта желаний сохранится здесь, и ты сможешь вернуться к ней.</p><a href="/" id="codeLink" class="code-link" role="button">Рассчитать свой код богатства</a></div><div class="controls"><button id="prev">← Назад</button><button id="next" class="primary">Готово, дальше →</button></div><div id="status" class="status" role="status"></div></section></div>
<section id="export" class="paper" hidden style="margin-top:20px"><h2>Ваша готовая карта</h2><p class="small">Для заставки оставлено место под часы. Сохраните картинку, затем выберите её в настройках обоев телефона.</p><img id="output" class="export-image" alt="Готовая карта желаний"><div class="controls"><a id="download" download="karta-zhelaniy-2027.png" class="primary" style="text-align:center;padding:11px;border-radius:10px;text-decoration:none">Скачать PNG</a><button id="share" hidden>Поделиться / сохранить фото</button><button id="saveBot" type="button">Сохранить в бот</button></div><div id="exportStatus" class="status" role="status"></div><p class="small">Если не получается сохранить карту в галерею, попробуйте скачать PNG или нажмите «Сохранить в бот», а затем сохраните фотографию из чата.</p><p class="small">Также можно открыть <a href="https://нумерология-онлайн.рф/vision-board/" target="_blank" rel="noopener noreferrer" onclick="if(window.Telegram?.WebApp?.initData &amp;&amp; typeof window.Telegram.WebApp.openLink === 'function'){event.preventDefault();window.Telegram.WebApp.openLink(this.href)}">наш сайт</a> в Яндекс Браузере или Google Chrome и сохранить карту там. Черновик может не перенестись в другой браузер.</p>
</section>
<div class="footer small">Нумерология онлайн • 2027</div></main>
<script src="/assets/telegram-web-app-20261102.js"></script>
<script>
'use strict';
const boardAccess = <?= $allowed ? 'true' : 'false' ?>;
if (!boardAccess) {
  const style=document.createElement('style');
  style.textContent=`
    #clubOffer{position:fixed;inset:0;margin:auto;border:0;padding:0;background:transparent;color:#391b29;width:min(94vw,440px);max-width:94vw;height:fit-content;max-height:92svh;overflow:auto;box-sizing:border-box;scrollbar-width:thin}
    #clubOffer::backdrop{background:#30212799}
    #clubOffer .club-sheet{position:relative;background:radial-gradient(ellipse at 100% 20%,#fff0c8 0,transparent 38%),linear-gradient(145deg,#f9dfdc,#fff8f1 55%,#fff0e4);border:2px solid #e6b694;border-radius:24px;padding:clamp(12px,4vw,20px);box-shadow:0 12px 42px #41202b50,inset 0 0 0 2px #fff3dc;display:grid;gap:10px;font:15px/1.3 system-ui,-apple-system,sans-serif}
    #clubOffer h2{font:700 clamp(27px,7vw,36px)/1.08 Georgia,serif;margin:0 32px 0 0;color:#44172a;letter-spacing:-.7px;display:flex;align-items:center;gap:6px}
    #clubOffer p{font-size:15px;line-height:1.3;margin:0;color:#553b40}
    #clubOffer .offer-crown{width:26px;height:26px;flex:none;color:#b87912}
    #clubOffer .offer-plans{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-top:3px}
    #clubOffer .offer-plan{background:linear-gradient(150deg,#f8d2cb,#ffece3);border:1.5px solid #eaa197;border-radius:16px;padding:11px 9px;min-width:0}
    #clubOffer .offer-plan.premium{position:relative;background:linear-gradient(145deg,#ffe4a0,#fff3d4 60%,#ffdfa1);border:2px solid #d5a33d;box-shadow:0 0 12px #e8b94466}
    #clubOffer .offer-ribbon{position:absolute;top:-9px;right:5px;display:inline-block;background:linear-gradient(100deg,#a90038,#e52b50);color:white;border-radius:20px;padding:3px 8px;font-size:11px;font-weight:800;margin-bottom:5px}
    #clubOffer .offer-name{font-weight:800;font-size:clamp(13px,3.8vw,17px);color:#44172a}
    #clubOffer .offer-price{font:700 clamp(27px,8vw,39px)/1.08 Georgia,serif;margin:5px 0 2px;color:#44172a}
    #clubOffer .offer-period{font-size:13px}
    #clubOffer .offer-bonus{display:block;background:linear-gradient(110deg,#b60043,#e60847);color:white;border:1px solid #d70041;border-radius:10px;padding:6px 2px;font-size:clamp(13px,4vw,19px);font-weight:850;text-align:center;white-space:nowrap;margin:8px 0 5px}
    #clubOffer .offer-plans .offer-plan{padding-top:17px}
    #clubOffer .premium .offer-note{background:#ffdf91;border-radius:8px;padding:4px;color:#762035;font-weight:750}
    #clubOffer .premium .offer-note::before{content:'🎁';margin-right:3px}
    #clubOffer .offer-note{font-size:12px;text-align:center;line-height:1.25}
    #clubOffer .offer-benefits{background:#f9deda;border-radius:14px;padding:10px 11px;display:grid;gap:5px;color:#392a2d}
    #clubOffer .offer-benefits strong{color:#861c3c;font:700 19px/1.2 Georgia,serif}
    #clubOffer .offer-benefits span::before{content:'✓';color:#c50043;font-weight:900;margin-right:7px}
    #clubOffer .offer-saving{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:4px;background:#ffe4df;border:1px solid #eaa6a1;border-radius:11px;padding:7px 8px;font-size:13px;font-weight:750;color:#44172a}
    #clubOffer .offer-saving b{background:#c20b41;color:white;border-radius:7px;padding:3px 6px}
    #clubOffer .offer-action{display:flex;align-items:center;justify-content:center;gap:8px;text-align:center;background:linear-gradient(105deg,#a9003f,#e81749);color:white;border:2px solid #d9aa48;border-radius:16px;padding:12px 7px;text-decoration:none;font-size:clamp(15px,4.5vw,20px);font-weight:800;box-shadow:0 3px 0 #ad7924,0 5px 14px #b0004030}
    #clubOffer .offer-close{position:absolute;right:9px;top:9px;padding:4px 10px;min-height:32px;border:1px solid #e6baa9;background:#fff2e9;color:#782641;border-radius:50%}
  `;
  document.head.append(style);
  const dlg=document.createElement('dialog');dlg.id='clubOffer';dlg.setAttribute('aria-labelledby','clubOfferTitle');
  dlg.innerHTML="<div class=\"club-sheet\"><button type=\"button\" class=\"offer-close\" aria-label=\"Закрыть\">×</button><h2 id=\"clubOfferTitle\">Карта желаний <svg class=\"offer-crown\" viewBox=\"0 0 28 28\" aria-hidden=\"true\"><path d=\"M3 9l5 4 6-8 6 8 5-4-3 13H6z\" fill=\"#f3c45f\" stroke=\"#ad731b\" stroke-width=\"1.5\" stroke-linejoin=\"round\"/><path d=\"M7 25h14\" stroke=\"#ad731b\" stroke-width=\"2\" stroke-linecap=\"round\"/></svg></h2><p>Создавайте карты желаний бесплатно и без ограничений с Клубом.</p><div class=\"offer-plans\"><div class=\"offer-plan\"><div class=\"offer-name\">Клуб</div><div class=\"offer-price\">490 ₽</div><p class=\"offer-period\">в месяц</p><span class=\"offer-bonus\">490 бонусов</span><p class=\"offer-note\">Сразу на ваш бонусный счёт после оплаты</p></div><div class=\"offer-plan premium\"><span class=\"offer-ribbon\">Выгоднее</span><div class=\"offer-name\">Клуб Премиум</div><div class=\"offer-price\">990 ₽</div><p class=\"offer-period\">в месяц</p><span class=\"offer-bonus\">2 000 бонусов</span><p class=\"offer-note\">На 1 510 бонусов больше</p></div></div><div class=\"offer-benefits\"><strong>Преимущества Клуба</strong><span>Карты желаний без ограничений</span><span>Безлимитные ответы «Да или нет?»</span><span>Скидки на вопросы и большие разборы</span><span>Календарь важных чисел без ограничений</span></div><div class=\"offer-saving\"><span><b>−50%</b> Большие разборы</span><span>990 ₽ → <b>490 ₽</b></span></div><div class=\"offer-saving\"><span>300 вопросов</span><span>100 ₽ → <b>49 ₽</b></span></div><a class=\"offer-action\" href=\"/?account=1&amp;club_plans=1\"><svg class=\"offer-crown\" viewBox=\"0 0 28 28\" aria-hidden=\"true\"><path d=\"M3 9l5 4 6-8 6 8 5-4-3 13H6z\" fill=\"#f3c45f\" stroke=\"#ad731b\" stroke-width=\"1.5\" stroke-linejoin=\"round\"/><path d=\"M7 25h14\" stroke=\"#ad731b\" stroke-width=\"2\" stroke-linecap=\"round\"/></svg>Подключить подписку</a></div>";
  document.body.append(dlg);
  const offer=()=>{if(!dlg.open)dlg.showModal()};
  dlg.querySelector('button').onclick=()=>dlg.close();
  dlg.addEventListener('click',e=>{if(e.target===dlg)dlg.close()});
  document.addEventListener('click',e=>{
    const t=e.target;if(!(t instanceof Element)||dlg.contains(t))return;
    if(t.closest('.intro-details summary, #gallery button, .photo-control label, #upload, #lessonChoices button, #examples button, #save, #reset, #remove, #share, #saveBot, #download, #wish, #code, #codeLink, #photoOptions button')){
      e.preventDefault();e.stopImmediatePropagation();offer();return;
    }
    if(t.closest('#next')){
      e.preventDefault();e.stopImmediatePropagation();
      if(step<8)goto(order[step+1]);else offer();
    }
  },true);
  document.addEventListener('beforeinput',e=>{if(e.target instanceof Element&&e.target.matches('#wish,#code')){e.preventDefault();offer()}},true);
}

const data=[
['Богатство','Верхний левый угол · юго-восток','В традиционной схеме Багуа юго-восток связывают с достатком и стихией Дерева.','Зелёные оттенки напоминают о росте; золотистый можно добавить как декоративный акцент.',['#d5e0cd','#72836a','#c0a16c'],'Доход, накопления, покупки, дом мечты, финансовые цели.',['Я живу в доме мечты','У меня есть накопления','У меня автомобиль мечты','Я закрыла все долги','Я финансово свободна','Мой бизнес процветает','У меня высокий доход','Меня повысили на работе','Я сделала ремонт мечты']],
['Признание','Верхний центральный сектор · юг','Юг в Багуа связан с известностью, репутацией и стихией Огня.','Красный и тёплые оттенки символизируют яркость и видимость.',['#efd6ce','#9f5146','#c57e65'],'Выступления, награды, публикации, успешные проекты.',['Меня знают и уважают','Я выступаю на большой сцене','Меня признают профессионалом','Я получила заслуженную награду','Я популярна и востребована','Мой товар пользуется большим спросом']],
['Любовь','Верхний правый угол · юго-запад','Юго-запад традиционно связывают с партнёрством и стихией Земли.','Пудровые, песочные и тёплые розовые оттенки подходят для этой зоны.',['#f0d8d9','#b47880','#d9bd9e'],'Совместные прогулки, объятия, свидания, отношения, которые вам подходят.',['Я встретила свою любовь','Я люблю и любима','В моих отношениях есть страсть','У меня крепкие и счастливые отношения','Рядом со мной любящий и верный партнёр','У меня красивая свадьба']],
['Семья','Средний левый сектор · восток','Восток в Багуа связан с семьёй, корнями и стихией Дерева.','Зелёный и природные оттенки символизируют развитие.',['#dce4d1','#72866c','#b3a184'],'Семейные встречи, уютный дом, общие традиции и поддержка.',['У меня любящий и заботливый муж','У меня родился долгожданный ребёнок','У меня большая и счастливая семья','Все мои близкие рядом','Я восстановила отношения с родными','Мои дети счастливы']],
['Я и здоровье','Центр','Центральную область Багуа связывают с целостностью, равновесием и стихией Земли. ','Песочный, кремовый и тёплый жёлтый создают ощущение устойчивости.',['#eee0ba','#c9ab71','#fff6e2'],'Ваша любимая фотография, прогулки, отдых, активность и забота о себе.',['Я забочусь о себе','Я чувствую себя хорошо']],
['Таланты','Средний правый сектор · запад','Запад в Багуа связывают с творчеством, детьми и стихией Металла.','Белый, серебристый и мягкие нейтральные оттенки.',['#e8e5df','#a9a8a0','#fffaf4'],'Повседневные способности, любимые занятия, творчество и свобода самовыражения.',['Я вкусно готовлю','Я свободно выражаю свои мысли','Я создаю красоту своими руками','Я раскрываю новые таланты','У меня есть любимое занятие','Я не боюсь проявляться']],
['Знания','Нижний левый угол · северо-восток','Северо-восток связывают с обучением, самопознанием и стихией Земли.','Песочный, охра, терракотовый и молочный.',['#e8d9c5','#a37d58','#f4e5cf'],'Книги, курсы, дипломы, языки и навыки.',['Я успешно получаю образование и диплом','Я осваиваю профессию своей мечты','Я свободно говорю на иностранном языке','Я успешно сдаю экзамен и получаю права','Я успешно прохожу выбранное обучение','Я читаю и расширяю кругозор']],
['Карьера','Нижний центральный сектор · север','Север в Багуа связывают с жизненным путём, карьерой и стихией Воды.','Синий, глубокий графитовый и голубой.',['#d3e2e8','#527487','#303f4b'],'Работа мечты, новое дело, офис, профессиональные цели.',['Я занимаюсь любимым делом','Я получила повышение','Моё дело невероятно успешно','Моё хобби приносит доход','Я сама управляю своим временем','У меня надёжная работа']],
['Путешествия','Нижний правый угол · северо-запад','Северо-запад связывают с помощниками, наставниками, путешествиями и стихией Металла.','Белый, серый и серебристые оттенки.',['#e4e6e2','#a5aba9','#fbf9f4'],'Места мечты, поездки, новые знакомства и поддержка.',['Я открываю мир','Я отдыхаю на красивейших пляжах мира','Я путешествую по городам мира','Я наслаждаюсь отдыхом в лучших отелях','Я наслаждаюсь отдыхом на природе','Я открываю новые страны']]
];

const photos=[[[20270001,"Дом мечты"],[20270002,"Накопления"],[20270003,"Новый автомобиль"],[20270004,"Закрыть долги"],[20270005,"Финансовая свобода"],[20270006,"Свой бизнес"],[20270007,"Высокий доход"],[20270008,"Повышение на работе"],[20270009,"Ремонт"]],[[20270101,"Общественное признание"],[20270102,"Большая сцена"],[20270103,"Профессиональный успех"],[20270104,"Награда за достижения"],[20270105,"Популярность"],[20270106,"Большие продажи"]],[[20270201,"Долгожданная встреча"],[20270202,"Взаимная любовь"],[20270203,"Романтика и страсть"],[20270204,"Крепкие отношения"],[20270205,"Любящий и верный партнёр"],[20270206,"Свадьба"]],[[20270301,"Любящий муж"],[20270302,"Рождение ребёнка"],[20270303,"Большая семья"],[20270304,"Воссоединение семьи"],[20270305,"Примирение с родными"],[20270306,"Счастливые дети"]],[[6697344,"Движение"],[6697377,"Спокойствие"],[32832428,"Время для себя"]],[[20270701,"Вкусно готовить"],[20270702,"Красиво и уверенно говорить"],[20270703,"Создавать красоту своими руками"],[20270704,"Раскрыть свои способности"],[20270705,"Найти любимое увлечение"],[20270706,"Не бояться проявлять себя"]],[[20270601,"Получить диплом"],[20270602,"Освоить новую профессию"],[20270603,"Выучить иностранный язык"],[20270604,"Получить водительские права"],[20270605,"Пройти обучение"],[20270606,"Читать больше книг"]],[[20270501,"Работа мечты"],[20270502,"Повышение в должности"],[20270503,"Процветающий бизнес"],[20270504,"Доход от хобби"],[20270505,"Свободный график"],[20270506,"Стабильная работа"]],[[20270401,"Сафари и дикая природа"],[20270402,"Райские пляжи"],[20270403,"Города и мегаполисы"],[20270404,"Роскошный отдых"],[20270405,"Отдых на природе"],[20270406,"Путешествия по миру"]]];
const tips=['В верхнем левом углу поместите конкретный образ достатка: например, дом, сумму накоплений или вещь, которую планируете купить. Под фото напишите измеримую цель; ниже можно вписать свой код богатства.','В верхней середине разместите образ признания: свою публикацию, диплом, выступление или благодарность клиентов. Это зона видимости, а не только денег.','В верхнем правом углу выберите картинку, которая отражает желаемые взаимные отношения. Не обязательно приклеивать конкретного человека; можно показать атмосферу совместной жизни.','В средней левой части разместите фото близких, уютного дома или совместного события. Важно, чтобы это был образ вашей семьи и поддержки.','В центре лучше поставить собственное фото, которое вам нравится. Дополните его образом самочувствия, отдыха или движения. Не нужно подгонять себя под чужую внешность.','В средней правой части разместите образ способности, которую хочется развить, любимого занятия или свободного самовыражения. Это могут быть и простые повседневные таланты.','В нижнем левом углу покажите, чему хотите научиться: книгу, диплом, курс, инструмент или новую профессию.','В нижней середине разместите образ желаемой работы, дела или проекта. Напишите, что хотите делать и какого результата достичь.','В нижнем правом углу разместите конкретное место мечты или образ полезного знакомства. Можно выбрать путешествие, наставника или поддержку.'];
const lessons=[
['Сначала — ты сама','Представь себя в жизни, которую хочешь создать. Не идеальную чужую версию, а настоящую себя: спокойную, любимую, здоровую и свободную. Именно поэтому центр карты принадлежит тебе.','Выбери собственное фото, которое тебе нравится. Не картинку незнакомой модели. Затем напиши, как ты хочешь себя чувствовать.',['Мне спокойно и хорошо','Я забочусь о себе','Я живу в своём ритме']],
['Что для тебя значит достаток?','Для одной женщины богатство означает собственный дом, для другой возможность свободно путешествовать, а для третьей наконец-то рассчитаться со всеми кредитами.','Выбери один конкретный образ достатка. Что ты хочешь иметь, получать или позволять себе?',['Мой уютный дом','Моя финансовая подушка','Я зарабатываю любимым делом']],
['Тебя замечают','Представь момент, когда твой труд оценили: тебя пригласили выступить, поблагодарили, опубликовали твою работу. Признание — не обязательно сцена и тысячи подписчиков.','Найди изображение того, как выглядит именно твой успех.',['Меня рекомендуют','Мои работы публикуют','Я смело проявляюсь']],
['Какая любовь тебе нужна?','Не выбирай красивую фотографию пары только потому, что она похожа на рекламу. Вспомни ощущение, которое хочешь проживать рядом с человеком: тепло, безопасность, интерес, взаимность.','Добавь изображение желаемых отношений, а не случайного лица.',['Мы выбираем друг друга','В отношениях мне спокойно','Мы строим общие планы']],
['Где твоё место силы?','Дом — не всегда про квадратные метры. Иногда это воскресный завтрак, разговор с близкими или ощущение, что тебя ждут. Представь одну сцену из своей семейной жизни.','Выбери фотографию этой сцены и подпиши, что в ней для тебя важно.',['В нашем доме тепло','Мы проводим время вместе','У меня есть близкие люди']],
['Что ты хочешь создать?','Здесь живут идеи, которые пока не получили форму: книга, мастерская, рисунок, собственный проект. И мечты о детях, если они действительно твои.','Выбери образ того, что появится в твоей жизни благодаря тебе.',['Я создаю своё дело','Я занимаюсь творчеством','Я воплощаю идеи']],
['Чему ты научишься?','Представь не абстрактное «стать умнее», а тот день, когда ты уже умеешь то, что сейчас кажется сложным: говоришь на новом языке, держишь диплом или уверенно используешь новый навык.','Выбери один навык и образ результата обучения.',['Я свободно говорю на языке','Я освоила профессию','Я закончила обучение']],
['Как выглядит твой рабочий день?','Не обязательно мечтать о кабинете с панорамными окнами. Возможно, тебе нужна работа из дома, спокойный график или своё дело. Представь обычный вторник в этой будущей жизни.','Подбери фотографию работы или проекта, который хочешь видеть в своей реальности.',['Я работаю в своём ритме','Моё дело развивается','Я люблю свою работу']],
['Куда ведёт тебя мечта?','Есть места, которые хочется увидеть своими глазами. И люди, встреча с которыми способна открыть новые возможности. В этой части карты могут жить и путешествия, и наставники.','Выбери конкретное место или образ нужной поддержки.',['Я путешествую к морю','Я посещаю страну мечты','Я встречаю своих людей']]
];
const order=[0,1,2,3,4,5,6,7,8], blank=()=>data.map(d=>({pics:[],wish:'',tone:d[4][0],active:0}));const labelTypes={
  serif:{family:'Georgia, serif',prefix:''},
  sans:{family:'system-ui, sans-serif',prefix:''},
  italic:{family:'Georgia, serif',prefix:'italic '},
  editorial:{family:'"Times New Roman", Georgia, serif',prefix:'700 '},
  modern:{family:'"Trebuchet MS", Arial, sans-serif',prefix:'700 '},
  typewriter:{family:'"Courier New", monospace',prefix:''}
};
const photoFilters={
  original:{name:'Оригинал',css:'none'},
  mono:{name:'Чёрно-белый',css:'grayscale(1)'},
  sepia:{name:'Сепия',css:'sepia(1)'},
  warm:{name:'Тёплый',css:'sepia(0.35) saturate(1.15) brightness(1.04)'},
  cool:{name:'Холодный',css:'grayscale(0.25) sepia(0.2) hue-rotate(155deg) saturate(0.8)'},
  faded:{name:'Мягкая плёнка',css:'saturate(0.7) contrast(0.85) brightness(1.08)'},
  muted:{name:'Приглушённый',custom:true},
  redAccent:{name:'Красный акцент',custom:true},
  blueAccent:{name:'Синий акцент',custom:true},
  greenAccent:{name:'Зелёный акцент',custom:true},
  ocean:{name:'Морская волна',custom:true},
  turquoise:{name:'Бирюза',custom:true},
  rose:{name:'Пыльная роза',custom:true},
  cinema:{name:'Кино',custom:true}
};
const filteredPhotos=new WeakMap();
function creativePixels(v,id){
  for(let i=0;i<v.length;i+=4){
    const r=v[i],g=v[i+1],b=v[i+2],l=.2126*r+.7152*g+.0722*b;
    if(id==='muted'){
      v[i]=l+(r-l)*.18;v[i+1]=l+(g-l)*.18;v[i+2]=l+(b-l)*.18;
    }else if(id==='redAccent'||id==='blueAccent'||id==='greenAccent'){
      const hi=Math.max(r,g,b),lo=Math.min(r,g,b),d=hi-lo;
      let hue=0;
      if(d>0){
        hue=hi===r?60*((g-b)/d%6):hi===g?60*((b-r)/d+2):60*((r-g)/d+4);
        if(hue<0)hue+=360;
      }
      const center=id==='redAccent'?0:id==='blueAccent'?215:120;
      const distance=Math.abs(((hue-center+540)%360)-180);
      const weight=d===0?0:Math.max(0,Math.min(1,(55-distance)/25))*Math.min(1,d/35);
      v[i]=l+(r-l)*weight;v[i+1]=l+(g-l)*weight;v[i+2]=l+(b-l)*weight;
    }else if(id==='ocean'){
      v[i]=l*.80+(r-l)*.48;v[i+1]=l*1.04+7+(g-l)*.65;v[i+2]=l*1.10+10+(b-l)*.72;
    }else if(id==='turquoise'){
      v[i]=l*.74+5+(r-l)*.38;v[i+1]=l*1.08+12+(g-l)*.58;v[i+2]=l*1.03+12+(b-l)*.55;
    }else if(id==='rose'){
      v[i]=l*1.06+13+(r-l)*.55;v[i+1]=l*.96+3+(g-l)*.50;v[i+2]=l*.98+8+(b-l)*.52;
    }else if(id==='cinema'){
      const shadow=1-l/255,light=l/255;
      v[i]=r-11*shadow+13*light;v[i+1]=g+7*shadow+3*light;v[i+2]=b+12*shadow-10*light;
    }
  }
}
function filteredPhoto(img,id){
  const cached=filteredPhotos.get(img);if(cached&&cached.id===id)return cached.canvas;
  const c=document.createElement('canvas'),scale=Math.min(1,1600/Math.max(img.width,img.height));
  c.width=Math.max(1,Math.round(img.width*scale));c.height=Math.max(1,Math.round(img.height*scale));
  const g=c.getContext('2d',{willReadFrequently:true});g.drawImage(img,0,0,c.width,c.height);
  try{
    const pixels=g.getImageData(0,0,c.width,c.height),v=pixels.data;
    if(photoFilters[id]&&photoFilters[id].custom){creativePixels(v,id);g.putImageData(pixels,0,0);filteredPhotos.set(img,{id,canvas:c});return c}
    const clamp=n=>Math.max(0,Math.min(255,n));
    for(let i=0;i<v.length;i+=4){
      const r=v[i],b=v[i+2],h=v[i+1],l=.2126*r+.7152*h+.0722*b;
      if(id==='mono'){v[i]=v[i+1]=v[i+2]=l}
      else if(id==='sepia'){v[i]=clamp(.393*r+.769*h+.189*b);v[i+1]=clamp(.349*r+.686*h+.168*b);v[i+2]=clamp(.272*r+.534*h+.131*b)}
      else if(id==='warm'){v[i]=clamp((r*1.07+5)*1.04);v[i+1]=clamp((h*1.01+2)*1.04);v[i+2]=clamp(b*.91*1.04)}
      else if(id==='cool'){v[i]=clamp(r*.9+9);v[i+1]=clamp(h*.97+5);v[i+2]=clamp(b*1.07+8)}
      else if(id==='faded'){v[i]=clamp(((r*.7+l*.3-128)*.85+128)*1.08);v[i+1]=clamp(((h*.7+l*.3-128)*.85+128)*1.08);v[i+2]=clamp(((b*.7+l*.3-128)*.85+128)*1.08)}
    }
    g.putImageData(pixels,0,0);
  }catch(e){return img}
  filteredPhotos.set(img,{id,canvas:c});return c;
}
function drawFilteredPhoto(target,img,x,y,w,h){
  const f=photoFilters[photoFilter];
  if(!f||photoFilter==='original'){target.drawImage(img,x,y,w,h);return}
  if(f.custom){target.drawImage(filteredPhoto(img,photoFilter),x,y,w,h);return}
  if(typeof target.filter==='string'){
    target.save();target.filter=f.css;target.drawImage(img,x,y,w,h);target.restore();
  }else target.drawImage(filteredPhoto(img,photoFilter),x,y,w,h);
}
let photoFilter='original';let labelEnabled=false,labelText='2027 год',labelFont='serif',labelTone='light',labelShade=35;let state=blank(),step=0,format='phone',design=0,layoutStyle=0,moneyCode='',titles=true,showWishes=true,photoGap=20,boardFinished=false,busy=false,exportURL=null,exportFile=null,saveTimer=null,version=0;const key='numi-vision-2027-v2';const $=id=>document.getElementById(id),canvas=$('board'),ctx=canvas.getContext('2d');const current=()=>order[step];const font=(size,bold=false)=>(bold?'600 ':'')+size+'px system-ui, sans-serif';
function message(t){$('status').textContent=t}
function decode(src){return new Promise((ok,bad)=>{const a=new Image();if(/^https?:\/\//.test(src))a.crossOrigin='anonymous';a.onload=()=>ok(a);a.onerror=bad;a.src=src})}
function schedule(){if(!boardAccess)return;clearTimeout(saveTimer);saveTimer=setTimeout(persist,250)}
function persist(){if(!boardAccess)return;try{const payload={state:state.map(a=>({...a,pics:a.pics.slice(0,1).map(({img,...p})=>p)})),step,format,design,layoutStyle,moneyCode,titles,showWishes,photoGap,boardFinished,labelEnabled,labelText,labelFont,labelTone,labelShade,photoFilter};localStorage.setItem(key,JSON.stringify(payload));$('draftStatus').textContent='Черновик сохранён на этом устройстве.'}catch(e){$('draftStatus').textContent='Не удалось сохранить черновик. Скачайте готовую карту перед выходом.'}}
function clearExport(){version++;$('export').hidden=true;if(exportURL)URL.revokeObjectURL(exportURL);exportURL=null;exportFile=null;$('output').removeAttribute('src');$('download').removeAttribute('href')}
function changed(){clearExport();render();schedule()}
function originalBounds(i){if(layoutStyle===5)return versaillesBounds(i);if(layoutStyle===4)return magazineBounds(i);const phone=format==='phone',m=32,g=9,w=(1080-2*m-2*g)/3,h=phone?438:285,t=phone?380:128;return [m+i%3*(w+g),t+Math.floor(i/3)*(h+g),w,h]}
function bounds(i){const [x,y,w,h]=originalBounds(i);if(!showWishes&&photoGap===0)return collageBounds(i);const d=(20-photoGap)/2;return [x-d,y-d,w+2*d,h+2*d]}
function collageBounds(i){const x=32,y=380,w=1016/3,h=1323/3;return [x+i%3*w,y+Math.floor(i/3)*h,w,h]}
function wrap(text,x,y,w,line,maxLines){let lines=[],s='';for(let word of text.trim().split(/\s+/)){while(ctx.measureText(word).width>w&&word.length>1){let n=1;while(n<word.length&&ctx.measureText(word.slice(0,n+1)).width<=w)n++;if(s){lines.push(s);s=''}lines.push(word.slice(0,n));word=word.slice(n)}const t=s?s+' '+word:word;if(ctx.measureText(t).width>w&&s){lines.push(s);s=word}else s=t}if(s)lines.push(s);if(lines.length>maxLines){lines=lines.slice(0,maxLines);let q=lines[maxLines-1];while(q&&ctx.measureText(q+'…').width>w)q=q.slice(0,-1);lines[maxLines-1]=q+'…'}lines.forEach((v,i)=>ctx.fillText(v,x,y+i*line));return lines.length}
function torn(x,y,w,h){ctx.beginPath();ctx.moveTo(x,y);for(let k=1;k<=12;k++)ctx.lineTo(x+w*k/12,y+(k%2?5:0));for(let k=1;k<=12;k++)ctx.lineTo(x+w-(k%2?5:0),y+h*k/12);for(let k=1;k<=12;k++)ctx.lineTo(x+w-w*k/12,y+h-(k%2?5:0));for(let k=1;k<=12;k++)ctx.lineTo(x+(k%2?5:0),y+h-h*k/12);ctx.closePath()}
function sectorFrame(i,x,y,w,h,shape='rect',radius=0){
  if(!data[i]||w<12||h<12)return;
  const path=(a,b,c,d,r)=>{ctx.beginPath();if(shape==='round')ctx.roundRect(a,b,c,d,Math.max(0,Math.min(r,c/2,d/2)));else if(shape==='torn')torn(a,b,c,d);else ctx.rect(a,b,c,d)};
  const color=data[i][4][1],inset=4;
  ctx.save();path(x,y,w,h,radius);ctx.clip();
  ctx.globalAlpha=.78;ctx.strokeStyle=color;ctx.lineWidth=7;ctx.shadowColor=color;ctx.shadowBlur=9;
  path(x+inset,y+inset,w-2*inset,h-2*inset,radius-inset);ctx.stroke();ctx.restore();
}
function imageIn(p,x,y,w,h,i,shape='rect',radius=0){if(!p.img)return;ctx.save();ctx.beginPath();ctx.rect(x,y,w,h);ctx.clip();const sc=Math.max(w/p.img.width,h/p.img.height)*(p.zoom||1),dw=p.img.width*sc,dh=p.img.height*sc;drawFilteredPhoto(ctx,p.img,x+(w-dw)*(1+p.x)/2,y+(h-dh)*(1+p.y)/2,dw,dh);ctx.restore();sectorFrame(i,x,y,w,h,shape,radius)}
function drawMoneyCode(x,y,w,baseline){ctx.save();const left=ctx.textAlign==='left';ctx.textAlign=left?'left':'center';ctx.textBaseline='alphabetic';ctx.font='700 30px system-ui';ctx.fillText(moneyCode,left?x:x+w/2,baseline,w-20);ctx.restore()}
function renderBase(){if(layoutStyle===8){canvas.height=1920;return drawRectMosaic(ctx,canvas.width,canvas.height)}if(layoutStyle===6||layoutStyle===7){canvas.height=1920;return drawSoftCollage(ctx,canvas.width,canvas.height,layoutStyle===7)}if(!showWishes&&photoGap!==0){const oldTitles=titles,oldCode=moneyCode,oldWishes=state.map(a=>a.wish),oldFill=ctx.fillText;try{titles=false;moneyCode='';state.forEach(a=>a.wish='');ctx.fillText=function(t,...args){if(t==='+')oldFill.call(ctx,t,...args)};renderStyled();drawPhotoMotto(oldFill)}finally{titles=oldTitles;moneyCode=oldCode;state.forEach((a,i)=>a.wish=oldWishes[i]);ctx.fillText=oldFill}}return renderStyled()}

function drawCenterLabel(target,width,height){
  const value=labelText.trim();
  if(!labelEnabled||!value)return;
  const scale=width/1080, type=labelTypes[labelFont]||labelTypes.serif, family=type.family;
  const prefix=type.prefix;
  target.save();target.textAlign='center';target.textBaseline='middle';
  let size=(value.length<=9?112:78)*scale,lines=[],maxWidth=width*.84;
  const paragraphs=value.split(/\r?\n/);
  function splitLabel(){
    const result=[];
    for(const paragraph of paragraphs){
      let line='';
      if(!paragraph.trim()){result.push('');continue}
      for(const word of paragraph.trim().split(/\s+/)){
        let part='';
        for(const ch of word){
          if(part&&target.measureText(part+ch).width>maxWidth){
            if(line){result.push(line);line=''}
            result.push(part);part='';
          }
          part+=ch;
        }
        const next=line?line+' '+part:part;
        if(line&&target.measureText(next).width>maxWidth){result.push(line);line=part}else line=next;
      }
      result.push(line);
    }
    return result;
  }
  for(let n=0;n<60;n++){
    target.font=prefix+size+'px '+family;lines=splitLabel();
    if(lines.length<=Math.max(3,paragraphs.length)&&lines.length*size*1.18<=height*.65)break;
    size*=.9;
  }
  const lineHeight=size*1.18,boxWidth=Math.min(width*.94,Math.max(...lines.map(t=>target.measureText(t).width))+size*.7),boxHeight=lines.length*lineHeight+size*.35;
  const x=(width-boxWidth)/2,y=(height-boxHeight)/2,light=labelTone==='light';
  if(labelShade>0){
    target.fillStyle=light?'rgba(0,0,0,'+(labelShade/100*.72)+')':'rgba(255,255,255,'+(labelShade/100*.82)+')';
    target.beginPath();target.roundRect(x,y,boxWidth,boxHeight,Math.min(size*.18,boxHeight/2));target.fill();
  }
  target.fillStyle=light?'#fffdf7':'#211b19';target.shadowColor=light?'rgba(0,0,0,.4)':'rgba(255,255,255,.35)';target.shadowBlur=5*scale;
  lines.forEach((line,i)=>target.fillText(line,width/2,height/2+(i-(lines.length-1)/2)*lineHeight));
  target.restore();
}
function syncCenterControls(){
  if(!$('centerLabelControls'))return;
  const filterSelect=$('photoFilterSelect');if(filterSelect)filterSelect.value=photoFilter;
  $('centerEnabled').checked=labelEnabled;
  if($('centerText').value!==labelText)$('centerText').value=labelText;
  $('centerFont').value=labelFont;$('centerTone').value=labelTone;$('centerShade').value=labelShade;
  $('centerShadeValue').textContent=labelShade+'%';
  document.querySelectorAll('[data-center-preset]').forEach(b=>b.setAttribute('aria-pressed',String(labelEnabled&&b.dataset.centerPreset===labelText)));
}
function mountCenterControls(){
  const layouts=$('layoutOptions');
  if(layouts)for(const [id,title] of [[6,'Мягкий полноэкранный коллаж'],[7,'Фотоколлаж со смещением'],[8,'Прямоугольная мозаика']]){
    if(!layouts.querySelector('[data-layout="'+id+'"]')){
      const button=document.createElement('button');button.type='button';button.dataset.layout=String(id);button.textContent=title;layouts.append(button);
    }
  }
  if(layouts&&$('finalBoard')&&!$('finalBoard').contains(layouts)){
    const picker=$('finalBoard').querySelector('.design-picker');
    if(picker){const title=document.createElement('div');title.className='eyebrow';title.textContent='Шаблон композиции';picker.append(title,layouts)}
  }
  const style=document.createElement('style');
  style.textContent=`
    html,body{max-width:100%!important;min-width:0!important;overflow-x:hidden!important;overscroll-behavior-x:none!important;touch-action:pan-y pinch-zoom!important}
    @supports (overflow:clip){html,body{overflow-x:clip!important}}
    main,.layout,.layout>*,.paper,.design-picker,.design-options,.preview,.controls,.gallery,.grid{min-width:0;max-width:100%;box-sizing:border-box}
    img,canvas,video,svg{max-width:100%}
    input,select,textarea,button{box-sizing:border-box;max-width:100%}
    #finalBoard #layoutOptions{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:5px;margin:6px 0 8px}
    #finalBoard #layoutOptions button{min-height:32px;padding:5px 6px;font-size:12px;line-height:1.2;border-radius:8px;white-space:normal;overflow-wrap:anywhere}
    @media(max-width:560px){#finalBoard #layoutOptions{grid-template-columns:repeat(3,minmax(0,1fr))}}
    #photoFilterControls{display:flex;align-items:center;gap:8px;margin:5px 0;padding:4px 8px;border:1px solid #d5c7b4;border-radius:8px;background:#fffaf3;color:#392d25}
    #photoFilterControls label{font-size:13px;font-weight:600;white-space:nowrap}
    #photoFilterSelect{flex:1;min-width:0;width:auto;min-height:34px;padding:3px 6px;border:1px solid #c9b9a5;border-radius:6px;background:white;color:#392d25;font-size:16px}
    #centerLabelControls{margin:5px 0;padding:5px 8px;border:1px solid #d5c7b4;border-radius:8px;background:#fffaf3;color:#392d25}
    #centerLabelControls summary{cursor:pointer;font-size:14px;font-weight:600;line-height:24px}
    #centerLabelControls .center-row{display:flex;flex-wrap:wrap;gap:5px;align-items:center;margin:5px 0}
    #centerLabelControls label{display:block;font-size:14px;font-weight:600;margin:5px 0}
    #centerLabelControls textarea,#centerLabelControls select{width:100%;box-sizing:border-box;padding:5px 7px;border:1px solid #c9b9a5;border-radius:6px;background:white;color:#392d25;font-size:16px}
    #centerLabelControls textarea{resize:vertical;min-height:64px;line-height:1.35}
    #centerLabelControls input[type=range]{width:100%}
    #centerLabelControls button{border:1px solid #c9b9a5;border-radius:14px;padding:4px 8px;font-size:13px;background:white;color:#392d25;cursor:pointer}
    #centerLabelControls button[aria-pressed=true]{background:#594536;color:white}
    #centerLabelControls .center-check{display:flex;gap:6px;align-items:center}
  `;
  document.head.append(style);
  const el=document.createElement('details');el.id='centerLabelControls';
  el.innerHTML=`
    <summary>Добавить надпись по центру</summary>
    <label class="center-check"><input id="centerEnabled" type="checkbox"> Показать надпись</label>
    <label for="centerText">Свой текст</label><textarea id="centerText" rows="3" maxlength="240" placeholder="Напиши фразу в несколько строк"></textarea>
    <div class="center-row">
      <button type="button" data-center-preset="2027 год">2027 год</button>
      <button type="button" data-center-preset="Всё получится">Всё получится</button>
      <button type="button" data-center-preset="Мечтай, действуй">Мечтай, действуй</button>
      <button type="button" data-center-preset="Мечтай">Мечтай</button>
    </div>
    <label for="centerFont">Шрифт</label>
    <select id="centerFont"><option value="serif" style="font-family:Georgia,serif">Классический</option><option value="sans" style="font-family:system-ui,sans-serif">Современный</option><option value="italic" style="font-family:Georgia,serif;font-style:italic">Курсив</option><option value="editorial" style="font-family:Times New Roman,serif;font-weight:700">Журнальный</option><option value="modern" style="font-family:Trebuchet MS,sans-serif;font-weight:700">Современный жирный</option><option value="typewriter" style="font-family:Courier New,monospace">Печатная машинка</option></select>
    <label for="centerTone">Цвет надписи</label>
    <select id="centerTone"><option value="light">Светлый</option><option value="dark">Тёмный</option></select>
    <label for="centerShade">Выделение под текстом <span id="centerShadeValue"></span></label>
    <input id="centerShade" type="range" min="0" max="100" step="5">
  `;
  const filterPanel=document.createElement('section');filterPanel.id='photoFilterControls';
  filterPanel.innerHTML='<label for="photoFilterSelect">Фильтр</label><select id="photoFilterSelect"></select>';
  const filterSelect=filterPanel.querySelector('select');
  for(const [id,f] of Object.entries(photoFilters)){
    const option=document.createElement('option');option.value=id;option.textContent=f.name;filterSelect.append(option);
  }
  filterSelect.onchange=()=>{photoFilter=filterSelect.value;syncCenterControls();changed()};
  const preview=canvas.closest('.preview');preview.before(filterPanel);preview.after(el);
  $('centerEnabled').onchange=e=>{labelEnabled=e.target.checked;syncCenterControls();changed()};
  $('centerText').oninput=e=>{labelText=e.target.value;labelEnabled=true;syncCenterControls();changed()};
  $('centerFont').onchange=e=>{labelFont=e.target.value;changed()};
  $('centerTone').onchange=e=>{labelTone=e.target.value;changed()};
  $('centerShade').oninput=e=>{labelShade=Number(e.target.value);syncCenterControls();changed()};
  el.querySelectorAll('[data-center-preset]').forEach(b=>b.onclick=()=>{labelText=b.dataset.centerPreset;labelEnabled=true;syncCenterControls();changed()});
  syncCenterControls();
}

// Captions for the sample photos in full-bleed guest layouts.
function drawGuestCaptions(){
  if(boardAccess||!showWishes||![6,7,8].includes(layoutStyle))return;
  const W=canvas.width,H=canvas.height;
  for(let i=0;i<9;i++){
    let x,y,w,h;
    if(layoutStyle===8){[x,y,w,h]=rectMosaicBounds(i,W,H)}
    else if(layoutStyle===7){
      const col=i%3,row=Math.floor(i/3),u=.5;
      const bottom=ribbonCut(col,row+1,u)*H;
      const left=ribbonBoundary(col,bottom/H)*W,right=ribbonBoundary(col+1,bottom/H)*W;
      x=left;w=right-left;y=bottom-H*.12;h=H*.12;
    }else{x=(i%3)*W/3;y=Math.floor(i/3)*H/3;w=W/3;h=H/3}
    const pad=7,band=100,bottom=y+h-pad,top=bottom-band;
    ctx.save();ctx.fillStyle='rgba(255,250,242,.94)';ctx.fillRect(x+pad,top,w-2*pad,band);
    ctx.textAlign='center';ctx.textBaseline='alphabetic';ctx.fillStyle='#293d34';
    let line=top+24;
    if(titles){ctx.font='600 25px Georgia';ctx.fillText(data[i][0],x+w/2,line,w-24);line+=25}
    ctx.font=font(20);wrap(state[i].wish,x+w/2,line,w-28,22,titles?2:3);
    ctx.restore();
  }
}
function render(){renderBase();drawGuestCaptions();drawCenterLabel(ctx,canvas.width,canvas.height)}
function renderStyled(){if(!showWishes&&photoGap===0)return renderJoinedPhotos();if(layoutStyle)return renderArt();const phone=true,H=1920;if(canvas.height!==H)canvas.height=H;
const theme=boardTheme();
const bgGrad=ctx.createLinearGradient(0,0,1080,H);bgGrad.addColorStop(0,theme.bg);bgGrad.addColorStop(1,theme.surface);ctx.fillStyle=bgGrad;ctx.fillRect(0,0,1080,H);ctx.textAlign='center';ctx.fillStyle=theme.accent;ctx.fillRect(80,phone?206:30,920,2);ctx.fillStyle=theme.ink;ctx.font=(phone?65:52)+'px Georgia';ctx.fillText('Моя карта желаний',540,phone?280:84);ctx.font=font(46,true);ctx.fillText('2027',540,phone?342:118);
const saved=ctx.save.bind(ctx),restored=ctx.restore.bind(ctx);data.forEach((d,i)=>{const a=state[i],[bx,by,bw,bh]=bounds(i),code=i===0&&moneyCode,hasText=titles||state.some(v=>v.wish),band=hasText||moneyCode?(titles?112:82):0;
const inset=photoGap/2,x=bx+inset,y=by+inset,w=bw-inset*2,h=bh-inset*2,ph=h-band;
saved();ctx.shadowColor='rgba(0,0,0,0.24)';ctx.shadowBlur=17;ctx.shadowOffsetY=8;ctx.shadowOffsetX=3;ctx.fillStyle='#ffffff';ctx.beginPath();ctx.roundRect(x,y,w,h,20);ctx.fill();ctx.shadowColor='transparent';ctx.shadowOffsetY=0;ctx.shadowOffsetX=0;ctx.beginPath();ctx.roundRect(x+5,y+5,w-10,h-10,17);ctx.clip();
const p=a.pics,g=5;if(p.length===1)imageIn(p[0],x+5,y+5,w-10,ph-5,i);if(p.length===2){imageIn(p[0],x+5,y+5,w-10,(ph-g)/2,i);imageIn(p[1],x+5,y+(ph+g)/2,w-10,(ph-g)/2-5,i)}if(p.length===3){imageIn(p[0],x+5,y+5,w-10,(ph-g)*.57,i);imageIn(p[1],x+5,y+(ph-g)*.57+g,(w-g)/2-5,(ph-g)*.43-5,i);imageIn(p[2],x+(w+g)/2,y+(ph-g)*.57+g,(w-g)/2-5,(ph-g)*.43-5,i)}
if(!p.length){const px=x+w/2,py=y+ph/2;ctx.fillStyle=design===1?'#f4e3bf':'#fffdf9';ctx.strokeStyle=theme.accent;ctx.lineWidth=3;ctx.beginPath();ctx.arc(px,py,53,0,Math.PI*2);ctx.fill();ctx.stroke();ctx.fillStyle='#284337';ctx.font=('76')+'px system-ui';ctx.fillText('+',px,py+(25));ctx.font='600 19px system-ui';ctx.fillText('Добавить фото',px,py+83,w-22)}
ctx.fillStyle=design===1?'#fff5df':'#293d34';if(p.length&&band){ctx.fillStyle='#ffffff';ctx.fillRect(x,y+ph,w,h-ph)}ctx.fillStyle='#293d34';let yy=y+ph+21;if(titles){ctx.font='600 25px Georgia';ctx.fillText(d[0],x+w/2,yy,w-18);yy+=25}if(a.wish){ctx.font=font(19);yy+=wrap(a.wish,x+w/2,yy,w-20,20,code?2:3)*20}if(code)drawMoneyCode(x,y,w,yy+5);restored();});
ctx.fillStyle=theme.ink;ctx.font='italic 25px Georgia';ctx.fillText('Мечтай. Выбирай. Действуй.',540,H-80);ctx.font=font(17);ctx.fillText('НУМЕРОЛОГИЯ ОНЛАЙН',540,H-42)}
// The shifted layout uses independent seams in each column.
const ribbonCuts=[
  [[0,0],[.30,.34],[.67,.70],[1,1]],
  [[0,0],[.20,.24],[.73,.69],[1,1]],
  [[0,0],[.39,.35],[.59,.63],[1,1]]
];
function ribbonBoundary(col,y){
  if(col===0)return 0;if(col===3)return 1;
  return col===1?1/3+.027*Math.sin(2*Math.PI*y)*Math.sin(Math.PI*y):
    2/3-.030*Math.sin(2*Math.PI*y+.65)*Math.sin(Math.PI*y);
}
function ribbonPoint(col,u,y){
  const l=ribbonBoundary(col,y),r=ribbonBoundary(col+1,y);
  return [l+(r-l)*u,y];
}
function ribbonCut(col,row,u){
  const [l,r]=ribbonCuts[col][row];return l+(r-l)*u;
}
function ribbonCellPath(col,row,width,height){
  const points=[],n=24;
  for(let k=0;k<=n;k++){const u=k/n;points.push(ribbonPoint(col,u,ribbonCut(col,row,u)))}
  for(let k=1;k<=n;k++){const y=ribbonCut(col,row,1)+(ribbonCut(col,row+1,1)-ribbonCut(col,row,1))*k/n;points.push(ribbonPoint(col,1,y))}
  for(let k=n-1;k>=0;k--){const u=k/n;points.push(ribbonPoint(col,u,ribbonCut(col,row+1,u)))}
  for(let k=n-1;k>=1;k--){const y=ribbonCut(col,row,0)+(ribbonCut(col,row+1,0)-ribbonCut(col,row,0))*k/n;points.push(ribbonPoint(col,0,y))}
  return points.map(([x,y])=>[x*width,y*height]);
}
function ribbonCellAt(x,y,width,height){
  const nx=Math.max(0,Math.min(1,x/width)),ny=Math.max(0,Math.min(1,y/height));
  let col=0;while(col<2&&nx>ribbonBoundary(col+1,ny))col++;
  const l=ribbonBoundary(col,ny),r=ribbonBoundary(col+1,ny),u=(nx-l)/(r-l);
  let row=0;while(row<2&&ny>ribbonCut(col,row+1,u))row++;
  return row*3+col;
}
function drawRibbonCollage(target,width,height){
  const scale=width/1080;
  target.save();target.fillStyle='#eee8df';target.fillRect(0,0,width,height);
  for(let i=0;i<9;i++){
    const col=i%3,row=Math.floor(i/3),points=ribbonCellPath(col,row,width,height);
    const xs=points.map(p=>p[0]),ys=points.map(p=>p[1]),x=Math.min(...xs),y=Math.min(...ys),w=Math.max(...xs)-x,h=Math.max(...ys)-y;
    const path=()=>{target.beginPath();target.moveTo(...points[0]);for(const p of points.slice(1))target.lineTo(...p);target.closePath()};
    target.save();path();target.clip();target.fillStyle='#e7e1d8';target.fillRect(x,y,w,h);
    const p=state[i].pics[0];
    if(p&&p.img){
      const sc=Math.max(w/p.img.width,h/p.img.height)*(p.zoom||1),dw=p.img.width*sc,dh=p.img.height*sc;
      drawFilteredPhoto(target,p.img,x+(w-dw)*(1+p.x)/2,y+(h-dh)*(1+p.y)/2,dw,dh);
    }
    if(photoGap>0){path();target.strokeStyle='#eee8df';target.lineWidth=photoGap*scale;target.stroke()}
    path();target.globalAlpha=.72;target.strokeStyle=data[i][4][1];target.lineWidth=5*scale;target.stroke();
    target.restore();
  }
  target.restore();
}
// Straight rectangular tiles with independent horizontal joins.
const mosaicX=[0,.31,.67,1];
const mosaicY=[[0,.32,.70,1],[0,.24,.66,1],[0,.39,.75,1]];
function rectMosaicBounds(i,width,height){
  const col=i%3,row=Math.floor(i/3);
  return [mosaicX[col]*width,mosaicY[col][row]*height,
    (mosaicX[col+1]-mosaicX[col])*width,(mosaicY[col][row+1]-mosaicY[col][row])*height];
}
function rectMosaicCellAt(x,y,width,height){
  for(let i=0;i<9;i++){
    const [l,t,w,h]=rectMosaicBounds(i,width,height);
    if(x>=l&&x<=l+w&&y>=t&&y<=t+h)return i;
  }
  return -1;
}
function drawRectMosaic(target,width,height){
  const scale=width/1080,gap=photoGap*scale;
  target.save();target.fillStyle='#eee8df';target.fillRect(0,0,width,height);
  for(let i=0;i<9;i++){
    const [l,t,cw,ch]=rectMosaicBounds(i,width,height);
    const x=l+(l?gap/2:0),y=t+(t?gap/2:0);
    const w=cw-(l?gap/2:0)-(l+cw<width-.01?gap/2:0);
    const h=ch-(t?gap/2:0)-(t+ch<height-.01?gap/2:0);
    target.save();target.beginPath();target.rect(x,y,w,h);target.clip();
    target.fillStyle='#e7e1d8';target.fillRect(x,y,w,h);
    const p=state[i].pics[0];
    if(p&&p.img){
      const sc=Math.max(w/p.img.width,h/p.img.height)*(p.zoom||1),dw=p.img.width*sc,dh=p.img.height*sc;
      drawFilteredPhoto(target,p.img,x+(w-dw)*(1+p.x)/2,y+(h-dh)*(1+p.y)/2,dw,dh);
    }
    target.strokeStyle=data[i][4][1];target.globalAlpha=.72;target.lineWidth=7*scale;
    target.strokeRect(x,y,w,h);target.restore();
  }
  target.restore();
}
function drawSoftCollage(target,width,height,staggered=false){
  if(staggered)return drawRibbonCollage(target,width,height);
  const scale=width/1080,cellW=width/3,cellH=height/3,seam=photoGap*scale;
  target.save();target.fillStyle='#eee8df';target.fillRect(0,0,width,height);
  for(let i=0;i<9;i++){
    const col=i%3,row=Math.floor(i/3),a=state[i];
    // Offset the middle column's joins while keeping one photo per Bagua sector.
    const cuts=staggered&&col===1?[0,.25,.75,1]:[0,1/3,2/3,1];
    const x=col*cellW+(col?seam/2:0),y=cuts[row]*height+(row?seam/2:0);
    const w=cellW-(col?seam/2:0)-(col<2?seam/2:0),h=(cuts[row+1]-cuts[row])*height-(row?seam/2:0)-(row<2?seam/2:0);
    const radii=[row&&col?10*scale:0,row&&col<2?10*scale:0,row<2&&col<2?10*scale:0,row<2&&col?10*scale:0];
    target.save();target.beginPath();target.roundRect(x,y,w,h,radii);target.clip();
    target.fillStyle='#e7e1d8';target.fillRect(x,y,w,h);
    const p=a.pics[0];
    if(p&&p.img){
      const sc=Math.max(w/p.img.width,h/p.img.height)*(p.zoom||1),dw=p.img.width*sc,dh=p.img.height*sc;
      drawFilteredPhoto(target,p.img,x+(w-dw)*(1+p.x)/2,y+(h-dh)*(1+p.y)/2,dw,dh);
    }
    const color=data[i][4][1],inset=4*scale;
    target.globalAlpha=.72;target.strokeStyle=color;target.shadowColor=color;target.shadowBlur=8*scale;target.lineWidth=7*scale;
    target.beginPath();target.roundRect(x+inset,y+inset,w-2*inset,h-2*inset,Math.max(0,10*scale-inset));target.stroke();target.restore();
  }
  target.restore();
}
function renderJoinedPhotos(){canvas.height=1920;const theme=boardTheme();paintBoardBackground(theme);for(let i=0;i<9;i++){const [x,y,w,h]=collageBounds(i),a=state[i];ctx.fillStyle=a.tone;ctx.fillRect(x,y,w,h);if(a.pics[0])imageIn(a.pics[0],x,y,w+.5,h+.5,i);else{ctx.fillStyle=theme.ink;ctx.textAlign='center';ctx.font='48px Georgia';ctx.fillText('+',x+w/2,y+h/2)}}drawPhotoMotto(ctx.fillText)}
function drawPhotoMotto(fill){ctx.save();ctx.fillStyle=layoutStyle===5?'#594020':boardTheme().ink;ctx.textAlign='center';ctx.textBaseline='alphabetic';ctx.font='italic 58px Georgia';fill.call(ctx,'Мечтай. Выбирай. Действуй.',540,310,960);ctx.restore()}
function boardTheme(){const schemes=[{bg:'#125744',ink:'#fff5df',accent:'#d9b976',surface:'#245b4d'},{bg:'#f8f8f6',ink:'#202226',accent:'#777b80',surface:'#ededeb'},{bg:'#345a86',ink:'#fffaf3',accent:'#c5d5e8',surface:'#476b93'},{bg:'#f1e5d7',ink:'#574839',accent:'#c2a181',surface:'#e6d6c3'},{bg:'#f5dbe5',ink:'#654557',accent:'#c88ca5',surface:'#eed0dc'},{bg:'#74513d',ink:'#fff5e7',accent:'#dfbd94',surface:'#896550'},{bg:'#d8ebf7',ink:'#315674',accent:'#92b6d2',surface:'#c9e2f1'},{bg:'#501327',ink:'#fff1d2',accent:'#d9b976',surface:'#782b43'},{bg:'#b8a4d3',ink:'#49365e',accent:'#9678b3',surface:'#ded0ee'},{bg:'#203b9b',ink:'#fff5df',accent:'#d9b976',surface:'#385bc1'},{bg:'#80d4ce',ink:'#174e4b',accent:'#438e88',surface:'#b8e9e3'}];return schemes[design]||schemes[0]}
function paintBoardBackground(theme){const g=ctx.createLinearGradient(0,0,1080,1920);g.addColorStop(0,theme.bg);g.addColorStop(1,theme.surface);ctx.fillStyle=g;ctx.fillRect(0,0,1080,1920)}
function renderArt(){if(layoutStyle===5)return renderVersailles();if(layoutStyle===4)return renderMagazine();
const H=1920;canvas.height=H;const theme=boardTheme();paintBoardBackground(theme);ctx.textAlign='center';ctx.fillStyle=theme.ink;ctx.font='italic 64px Georgia';ctx.fillText('Моя карта желаний',540,280);ctx.font='bold 46px Georgia';ctx.fillText('2027',540,342);
data.forEach((d,i)=>{const a=state[i],[bx,by,bw,bh]=bounds(i),x=bx+photoGap/2,y=by+photoGap/2,w=bw-photoGap,h=bh-photoGap,code=i===0&&moneyCode,band=moneyCode?140:(titles||state.some(v=>v.wish))?105:12,ph=h-band;ctx.save();
if(layoutStyle===1||layoutStyle===3){ctx.translate(x+w/2,y+h/2);ctx.rotate(([-2,1.5,-1,1,-1,2,-1.5,1,-2][i])*Math.PI/180);ctx.translate(-x-w/2,-y-h/2)}
ctx.shadowColor='#59452d30';ctx.shadowBlur=12;ctx.shadowOffsetY=5;ctx.fillStyle=layoutStyle===3?'#fffaf0':'#fffefa';if(layoutStyle===1){ctx.fillRect(x,y,w,h)}else if(layoutStyle===3){torn(x,y,w,h);ctx.fill()}ctx.shadowColor='transparent';
const pad=layoutStyle===1?12:5,ix=x+pad,iy=y+pad,iw=w-pad*2,ih=ph-pad;
ctx.save();ctx.beginPath();if(layoutStyle===2){ctx.roundRect(ix,iy,iw,ih,i===4?Math.min(iw,ih)/2:[80,30,95,35,100,65,90,35,80][i])}else if(layoutStyle===3){torn(ix,iy,iw,ih)}else{ctx.rect(ix,iy,iw,ih)}ctx.clip();ctx.fillStyle=a.tone;ctx.fillRect(ix,iy,iw,ih);if(a.pics[0])imageIn(a.pics[0],ix,iy,iw,ih,i,layoutStyle===2?'round':layoutStyle===3?'torn':'rect',i===4?Math.min(iw,ih)/2:[80,30,95,35,100,65,90,35,80][i]);else{ctx.fillStyle='#51483d';ctx.font='48px Georgia';ctx.fillText('+',ix+iw/2,iy+ih/2)}ctx.restore();
if(layoutStyle===3&&band>12){ctx.fillStyle='#f9efd9';torn(x+8,y+ph-8,w-16,band+5);ctx.fill()}
if(layoutStyle===4){ctx.strokeStyle='#a9957d';ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(x+5,y+ph+6);ctx.lineTo(x+w-5,y+ph+6);ctx.stroke()}
ctx.fillStyle=layoutStyle===2?theme.ink:'#493e34';let yy=y+ph+25;if(titles){ctx.font='600 23px Georgia';ctx.fillText(d[0],x+w/2,yy,w-22);yy+=25}if(a.wish){ctx.font=(layoutStyle===1||layoutStyle===3?'italic ':'')+'22px Georgia';yy+=wrap(a.wish,x+w/2,yy,w-24,24,code?2:titles?2:3)*24}if(code)drawMoneyCode(x,y,w,yy+7);ctx.restore()});
ctx.fillStyle=theme.ink;ctx.font='italic 25px Georgia';ctx.fillText('Мечтай. Выбирай. Действуй.',540,H-80);ctx.font='17px Georgia';ctx.fillText('НУМЕРОЛОГИЯ ОНЛАЙН',540,H-42)}
function versaillesBounds(i){return [91+(i%3)*302,365+Math.floor(i/3)*451,294,439]}
function renderVersailles(){canvas.height=1920;const H=1920;ctx.textAlign='center';const bg=ctx.createRadialGradient(540,950,100,540,950,1100);bg.addColorStop(0,'#fffaf0');bg.addColorStop(1,'#e5d4b8');ctx.fillStyle=bg;ctx.fillRect(0,0,1080,H);
const gold=ctx.createLinearGradient(0,0,1080,1800);['#80501c','#f9e3a1','#b17b32','#fff0b7','#986125','#e8c67a','#75451b'].forEach((c,i)=>gold.addColorStop(i/6,c));
function frame(x,y,w,h,r,l){ctx.beginPath();ctx.roundRect(x,y,w,h,r);ctx.lineWidth=l;ctx.strokeStyle=gold;ctx.stroke()}
frame(25,25,1030,1870,70,19);frame(43,43,994,1834,55,5);frame(56,56,968,1808,45,2);
function flourish(x,y,sx,sy){ctx.save();ctx.translate(x,y);ctx.scale(sx,sy);ctx.lineCap='round';for(const mirror of [1,-1]){ctx.save();ctx.scale(mirror,1);ctx.beginPath();ctx.moveTo(0,0);ctx.bezierCurveTo(25,-55,90,-70,135,-30);ctx.bezierCurveTo(175,10,110,48,90,8);ctx.bezierCurveTo(75,-20,110,-32,122,-12);ctx.lineWidth=9;ctx.strokeStyle=gold;ctx.stroke();ctx.beginPath();ctx.moveTo(15,0);ctx.bezierCurveTo(70,35,135,60,195,5);ctx.lineWidth=4;ctx.stroke();for(let j=0;j<5;j++){ctx.save();ctx.translate(35+j*26,15+j*3);ctx.rotate(-.65+j*.12);ctx.beginPath();ctx.ellipse(0,0,17,5,0,0,Math.PI*2);ctx.fillStyle=gold;ctx.fill();ctx.restore()}ctx.restore()}ctx.restore()}
flourish(540,95,1.35,1);flourish(540,1825,1.35,-1);flourish(85,180,.55,.7);flourish(995,180,.55,.7);flourish(85,1740,.55,-.7);flourish(995,1740,.55,-.7);
ctx.fillStyle='#594020';ctx.font='italic 64px Georgia';ctx.fillText('Моя карта желаний',540,253);ctx.fillStyle='#80501c';ctx.font='bold 52px Georgia';ctx.fillText('2027',540,311);flourish(540,342,.42,.22);
data.forEach((d,i)=>{const a=state[i],[x,y,w,h]=bounds(i),code=i===0&&moneyCode,band=moneyCode?140:(titles||state.some(v=>v.wish))?105:0;ctx.save();ctx.shadowColor='#6e4b263d';ctx.shadowBlur=10;ctx.shadowOffsetY=5;ctx.fillStyle='#fff5df';ctx.beginPath();ctx.roundRect(x,y,w,h,24);ctx.fill();ctx.shadowColor='transparent';ctx.clip();if(a.pics[0])imageIn(a.pics[0],x+5,y+5,w-10,h-band-5,i);else{ctx.fillStyle=a.tone;ctx.fillRect(x+5,y+5,w-10,h-band-5);ctx.fillStyle='#795728';ctx.font='48px Georgia';ctx.fillText('+',x+w/2,y+(h-band)/2)}if(band){const g=ctx.createLinearGradient(0,y+h-band,0,y+h);g.addColorStop(0,'#fff8e9');g.addColorStop(1,'#ead5aa');ctx.fillStyle=g;ctx.fillRect(x,y+h-band,w,band);ctx.fillStyle='#51381c';let yy=y+h-band+30;if(titles){ctx.font='600 25px Georgia';ctx.fillText(d[0],x+w/2,yy,w-16);yy+=28}if(a.wish){ctx.font='21px Georgia';yy+=wrap(a.wish,x+w/2,yy,w-18,23,code?2:titles?2:3)*23}if(code)drawMoneyCode(x,y,w,yy+7)};ctx.restore();frame(x+7,y+7,w-14,h-14,18,1.5)});
ctx.fillStyle='#594020';ctx.font='italic 25px Georgia';ctx.fillText('Мечтай. Выбирай. Действуй.',540,1750);ctx.font='17px Georgia';ctx.fillText('НУМЕРОЛОГИЯ ОНЛАЙН',540,1780)}
function magazineBounds(i){return [[40,360,340,438],[390,360,280,438],[680,360,360,438],[40,810,270,480],[320,810,440,480],[770,810,270,480],[40,1302,300,455],[350,1302,380,455],[740,1302,300,455]][i]}
function renderMagazine(){canvas.height=1920;const theme=boardTheme();paintBoardBackground(theme);ctx.fillStyle=theme.ink;ctx.textAlign='left';ctx.font='500 27px system-ui';ctx.fillText('Мечтаю, выбираю, действую',40,235);ctx.textAlign='right';ctx.font='bold 52px Georgia';ctx.fillText('2027',1040,235);ctx.textAlign='left';ctx.font='bold 69px Georgia';ctx.fillText('Карта желаний',40,310);ctx.fillRect(40,332,1000,3);
data.forEach((d,i)=>{const a=state[i],[x,y,w,h]=bounds(i),code=i===0&&moneyCode,band=moneyCode?150:(titles||state.some(v=>v.wish))?120:0,ph=h-band;ctx.save();ctx.fillStyle=a.tone;ctx.fillRect(x,y,w,ph);if(a.pics[0])imageIn(a.pics[0],x,y,w,ph,i);else{ctx.fillStyle='#51483d';ctx.font='48px system-ui';ctx.textAlign='center';ctx.fillText('+',x+w/2,y+ph/2)}ctx.fillStyle=theme.ink;ctx.textAlign='left';let yy=y+ph+30;if(titles){ctx.font='600 25px system-ui';ctx.fillText(d[0],x,yy,w);yy+=30}if(a.wish){ctx.font='24px system-ui';yy+=wrap(a.wish,x,yy,w-5,28,code?2:titles?2:3)*28}if(code)drawMoneyCode(x,y,w,yy+7);ctx.restore()});ctx.textAlign='left';ctx.fillStyle=theme.ink;}
function goto(i,scroll=true){step=order.indexOf(i);show();schedule();if(scroll)$('editor').scrollIntoView({block:'start',behavior:'smooth'})}
function updateGrid(){$('grid').replaceChildren(...data.map((d,i)=>{const b=document.createElement('button');b.className='tile'+(state[i].pics.length||state[i].wish?' done':'');b.style.setProperty('--tone',d[4][0]);b.setAttribute('aria-current',String(i===current()));b.textContent=d[0];b.onclick=()=>goto(i);return b}))}
function show(){syncCenterControls();const collageOptions=$('collageOptions');if(collageOptions)collageOptions.hidden=false;$('designOptions').style.display=[5,6,7,8].includes(layoutStyle)?'none':'';$('designOptions').previousElementSibling.style.display=[5,6,7,8].includes(layoutStyle)?'none':'';$('designOptions').closest('.design-picker').style.display='';document.querySelectorAll('[data-layout]').forEach(b=>b.setAttribute('aria-pressed',String(+b.dataset.layout===layoutStyle)));$('finalBoard').hidden=!boardFinished && boardAccess;const i=current(),d=data[i],a=state[i],lesson=lessons[step];if(a.pics.length>1){a.pics=a.pics.slice(0,1);a.active=0;}$('lessonNumber').textContent='Урок '+(step+1)+' из 9';$('lessonSymbol').textContent=['✧','✦','★','♡','⌂','✿','✎','◈','✈'][step];$('lessonQuestion').textContent=lesson[0];$('lessonStory').textContent=lesson[1];$('lessonTask').textContent=lesson[2];$('lessonChoices').replaceChildren(...lesson[3].map(v=>{const b=document.createElement('button');b.type='button';b.textContent=v;b.onclick=()=>{$('wish').value=v;a.wish=v;changed();show();message('Фраза добавлена. Теперь выбери подходящую фотографию ниже или загрузи свою.');$('gallery').scrollIntoView({behavior:'smooth',block:'center'});};return b}));$('galleryTitle').textContent=i===4?'Загрузи свою фотографию':'Выбери фото';$('galleryHint').textContent=i===4?'Загрузи свою фотографию, на которой ты такая, какой хочешь себя видеть: здоровая, счастливая, красивая и полная сил. Можно выбрать любимую фотографию из прошлого.':i===0?'Выбери то, что богатство означает для тебя, или загрузи своё фото.':'Выбери одну фотографию для этого сектора или загрузи свою. Новая заменит предыдущую.';$('masterclassLead').textContent='Шаг '+(step+1)+'. '+d[0]+'. '+tips[i];document.querySelectorAll('[data-design]').forEach(b=>b.setAttribute('aria-pressed',String(+b.dataset.design===design)));$('step').textContent='Шаг '+(step+1)+' из 9';$('bar').style.width=((step+1)/9*100)+'%';$('heading').textContent=d[0];$('where').textContent=d[1];$('sectorIntro').textContent=d[2].trim()+' '+(i===4?'Выбери фото, на котором ты счастлива и здорова.':'Выбери желание, которое тебе ближе.');$('miniMap').replaceChildren(...data.map((v,n)=>{const z=document.createElement('button');z.type='button';z.setAttribute('aria-label','Перейти в сектор '+v[0]);z.setAttribute('aria-current',String(n===i));z.onclick=()=>goto(n,false);const label=document.createElement('strong');label.textContent=v[0];const num=document.createElement('small');num.className='sector-num';num.textContent='Сектор '+(n+1);z.append(label,num);z.title=v[0];if(n===i)z.className='active';return z}));$('why').textContent=d[2];$('colorNote').textContent=d[3];$('swatches').replaceChildren(...d[4].map(c=>{const b=document.createElement('button');b.className='swatch';b.style.background=c;b.setAttribute('aria-label','Цвет '+c);b.setAttribute('aria-pressed',String(c===a.tone));b.onclick=()=>{a.tone=c;changed();show()};return b}));$('ideas').textContent=d[5];$('tip').textContent=tips[i];$('wish').value=a.wish;$('money').hidden=i!==0;$('code').value=moneyCode;$('prev').disabled=step===0;$('next').textContent=step===8?'Собрать мою карту ✨':'Готово, дальше →';$('gallery').replaceChildren(...(i===4?[]:photos[i]).map(([id,label])=>{const b=document.createElement('button'),im=document.createElement('img'),t=document.createElement('span');if(id===null){const ph=document.createElement('div');ph.className='photo-placeholder';ph.textContent='+';ph.setAttribute('aria-hidden','true');b.append(ph)}else{im.src=typeof id==='string'?id:'photos/'+id+'.jpg';im.alt=label;b.append(im)}t.textContent=label;b.append(t);b.disabled=id===null;b.title=id===null?'Фотография скоро появится':label;b.setAttribute('aria-pressed',String(id!==null&&a.pics.some(p=>p.src===(typeof id==='string'?id:'photos/'+id+'.jpg'))));b.onclick=()=>{if(id!==null)addStock(i,id)};return b}));$('examples').replaceChildren(...d[6].map(v=>{const b=document.createElement('button');b.type='button';b.textContent=v;b.style.cssText='display:inline-flex!important;flex:0 0 auto!important;width:auto!important;max-width:100%!important;min-width:0!important;min-height:32px!important;padding:6px 9px!important;font-size:12px!important;line-height:1.25!important;text-align:center!important;white-space:normal!important;overflow-wrap:normal!important;word-break:normal!important;align-items:center;justify-content:center;box-sizing:border-box';b.onclick=()=>{$('wish').value=v;a.wish=v;changed();updateGrid()};return b}));$('selected').replaceChildren(...a.pics.map((p,n)=>{const b=document.createElement('button'),im=document.createElement('img'),t=document.createElement('span');im.src=p.src;im.alt='Фото '+(n+1);t.textContent='Фото '+(n+1);b.setAttribute('aria-pressed',String(n===a.active));b.append(im,t);b.onclick=()=>{a.active=n;show();schedule()};return b}));const p=a.pics[a.active];$('next').disabled=i===4&&!a.pics.length;$('photoOptions').hidden=!p;if(p){$('zoom').value=p.zoom;$('panX').value=p.x;$('panY').value=p.y}$('titles').checked=titles;$('titles').disabled=!showWishes;$('showWishes').checked=showWishes;$('photoGap').value=photoGap;updateGrid();render()}
async function addStock(i,id){if(busy)return;const a=state[i],src=typeof id==='string'?id:'photos/'+id+'.jpg';if(a.pics.some(p=>p.src===src)){message('Это фото уже выбрано.');return}busy=true;try{const img=await decode(src);a.pics=[{src,img,zoom:1,x:0,y:0}];a.active=0;changed();show();message('Фото выбрано. Чтобы поменять его, нажми на другое.')}catch(e){message('Не удалось загрузить фото. Попробуйте своё.')}finally{busy=false}}
$('upload').onchange=async e=>{if(busy)return;const files=Array.from(e.target.files).slice(0,1),i=current(),a=state[i];e.target.value='';busy=true;let count=0;try{for(const f of files){if(f.size>25*1024*1024)continue;const url=URL.createObjectURL(f);try{const img=await decode(url),sc=Math.min(1,850/Math.max(img.width,img.height)),c=document.createElement('canvas');c.width=Math.max(1,Math.round(img.width*sc));c.height=Math.max(1,Math.round(img.height*sc));const g=c.getContext('2d');g.fillStyle='#fff';g.fillRect(0,0,c.width,c.height);g.drawImage(img,0,0,c.width,c.height);const src=c.toDataURL('image/jpeg',.78);a.pics=[{src,img:c,zoom:1,x:0,y:0}];a.active=0;count++}catch(e){}finally{URL.revokeObjectURL(url)}}changed();show();message(count?'Фото выбрано. Новое фото заменит предыдущее.':'Не удалось добавить фото: проверьте формат и размер.')}finally{busy=false}};
$('wish').oninput=e=>{state[current()].wish=e.target.value;changed();updateGrid()};$('code').oninput=e=>{moneyCode=e.target.value.replace(/[^0-9]/g,'').slice(0,4);e.target.value=moneyCode;changed()};for(const [id,k] of [['zoom','zoom'],['panX','x'],['panY','y']])$(id).oninput=e=>{const a=state[current()],p=a.pics[a.active];if(p){p[k]=Number(e.target.value);changed()}};$('remove').onclick=()=>{if(busy)return;const a=state[current()];a.pics.splice(a.active,1);a.active=Math.max(0,a.pics.length-1);changed();show()};$('prev').onclick=()=>{if(step>0)goto(order[step-1])};$('next').onclick=()=>{if(current()===4&&!state[4].pics.length){message('Для центрального сектора сначала добавь свою фотографию.');return}if(step<8)goto(order[step+1]);else{boardFinished=true;changed();show();$('finalBoard').scrollIntoView({behavior:'smooth',block:'start'})}};$('editJump').onclick=()=>$('editor').scrollIntoView({behavior:'smooth'});
$('titles').onchange=e=>{titles=e.target.checked;changed()};$('showWishes').onchange=e=>{showWishes=e.target.checked;$('titles').disabled=!showWishes;changed()};$('photoGap').oninput=e=>{photoGap=Number(e.target.value);changed()};canvas.onclick=e=>{const r=canvas.getBoundingClientRect(),x=(e.clientX-r.left)*canvas.width/r.width,y=(e.clientY-r.top)*canvas.height/r.height;if(layoutStyle===8){const i=rectMosaicCellAt(x,y,canvas.width,canvas.height);if(i>=0){goto(i,false);$('photoLibrary').scrollIntoView({behavior:'smooth',block:'start'})}return}if(layoutStyle===7){goto(ribbonCellAt(x,y,canvas.width,canvas.height),false);$('photoLibrary').scrollIntoView({behavior:'smooth',block:'start'});return}for(let i=0;i<9;i++){const [l,t,w,h]=bounds(i);if(x>=l&&x<=l+w&&y>=t&&y<=t+h){goto(i,false);$('photoLibrary').scrollIntoView({behavior:'smooth',block:'start'});break}}};
async function checkBoardAccess(){
  if(!boardAccess)return false;
  try{
    const response=await fetch(location.pathname+'?access_check=1',{credentials:'same-origin',cache:'no-store'});
    const result=await response.json();
    if(response.ok&&result.allowed===true)return true;
    if(response.status===403){persist();location.replace(location.pathname);return false}
  }catch(e){}
  message('Не удалось проверить подписку. Проверьте соединение и попробуйте ещё раз.');
  return false;
}
document.addEventListener('visibilitychange',()=>{if(!document.hidden)void checkBoardAccess()});
async function prepareExport(){if(!await checkBoardAccess())return;if(!boardFinished){message('Сначала заверши девятый шаг.');return}if(busy){message('Дождитесь загрузки фотографий.');return}clearExport();const v=version;try{const out=document.createElement('canvas'),sw=Math.min(screen.width,screen.height),sh=Math.max(screen.width,screen.height),ratio=[6,7,8].includes(layoutStyle)?19.5/9:(sw>0?Math.max(16/9,Math.min(2.4,sh/sw)):16/9);out.width=[6,7,8].includes(layoutStyle)?1440:1080;out.height=Math.round(out.width*ratio);const g=out.getContext('2d');if(layoutStyle===8){drawRectMosaic(g,out.width,out.height);drawCenterLabel(g,out.width,out.height)}else if(layoutStyle===6||layoutStyle===7){drawSoftCollage(g,out.width,out.height,layoutStyle===7);drawCenterLabel(g,out.width,out.height)}else{const theme=boardTheme(),bg=g.createLinearGradient(0,0,0,out.height);bg.addColorStop(0,layoutStyle===5?'#fffaf0':theme.bg);bg.addColorStop(1,layoutStyle===5?'#e5d4b8':theme.surface);g.fillStyle=bg;g.fillRect(0,0,out.width,out.height);const scale=Math.min(out.width/canvas.width,out.height/canvas.height)*0.92,dw=canvas.width*scale,dh=canvas.height*scale;g.drawImage(canvas,(out.width-dw)/2,(out.height-dh)/2,dw,dh);}const b=await new Promise((ok,bad)=>out.toBlob(x=>x?ok(x):bad(Error('PNG')),'image/png'));if(v!==version)return;exportURL=URL.createObjectURL(b);exportFile=new File([b],'karta-zhelaniy-2027.png',{type:'image/png'});$('output').src=exportURL;$('download').href=exportURL;beginStage(exportFile);$('share').hidden=false;$('exportStatus').textContent='';$('export').hidden=false;$('export').scrollIntoView({behavior:'smooth',block:'start'});persist()}catch(e){message('Не удалось создать PNG. Попробуйте ещё раз.')}}$('save').onclick=()=>{if(!boardFinished){message('Сначала заверши девятый шаг.');return}prepareExport()};
// Stage a real HTTPS file for Telegram, whose Android WebView may not save blob URLs.
let stagedBoard = null;
let stagePromise = null;
function beginStage(file) {
  stagePromise=stageBoard(file).then(result => { if (file===exportFile) stagedBoard=result; return result; }).finally(() => { stagePromise=null; });
  stagePromise.catch(()=>{});
  return stagePromise;
}
async function stageBoard(file) {
  const response = await fetch(location.pathname + '?board_upload=1', {
    method: 'POST', credentials: 'same-origin', cache: 'no-store',
    headers: {'Content-Type':'image/png', 'X-Board-Upload':'1'}, body: file
  });
  const data = await response.json();
  if (!response.ok || !data.ok || !/^[a-f0-9]{64}$/.test(data.id)) throw new Error('upload');
  const url = new URL(location.pathname, location.origin);
  url.searchParams.set('board_file', data.id);
  return {url:url.href, expires:Date.now()+9*60*1000, file};
}
$('download').addEventListener('click', async e => {
  if (!exportFile || !exportURL) { e.preventDefault(); return; }
  e.preventDefault();
  const file=exportFile;
  const button=$('download');
  if (button.dataset.busy==='1') return;
  button.dataset.busy='1';
  $('exportStatus').textContent='Готовим файл для сохранения…';
  try {
    if (!stagedBoard || stagedBoard.file!==file || stagedBoard.expires<Date.now()) {
      await (stagePromise || beginStage(file));
      if (file===exportFile) $('exportStatus').textContent='Файл готов. Нажмите «Скачать PNG» ещё раз.';
      return;
    }
    if (file!==exportFile) return;
    const tg=window.Telegram && window.Telegram.WebApp;
    if (tg && tg.initData && typeof tg.downloadFile==='function' && typeof tg.isVersionAtLeast==='function' && tg.isVersionAtLeast('8.0')) {
      tg.downloadFile({url:stagedBoard.url,file_name:'karta-zhelaniy-2027.png'});
    } else {
      const a=document.createElement('a'); a.href=stagedBoard.url; a.download='karta-zhelaniy-2027.png';
      document.body.append(a); a.click(); a.remove();
    }
    $('exportStatus').textContent='';
  } catch (err) {
    $('exportStatus').textContent='Не удалось подготовить фото. Попробуйте ещё раз.';
  } finally { delete button.dataset.busy; }
});
$('saveBot').onclick=async()=>{
  const button=$('saveBot'), file=exportFile;
  if(!file||button.disabled)return;
  const initData=window.Telegram?.WebApp?.initData;
  if(!initData){$('exportStatus').textContent='Чтобы отправить карту в бот, откройте карту через нашего Telegram-бота.';return}
  button.disabled=true;
  $('exportStatus').textContent='Отправляем карту в бот…';
  try{
    let image=file;
    if(image.size>10*1024*1024){
      const img=await decode(exportURL), c=document.createElement('canvas');
      c.width=img.naturalWidth||img.width;c.height=img.naturalHeight||img.height;
      const ctx=c.getContext('2d');if(!ctx)throw new Error('canvas');
      ctx.fillStyle='#fff';ctx.fillRect(0,0,c.width,c.height);ctx.drawImage(img,0,0);
      image=await new Promise((resolve,reject)=>c.toBlob(blob=>blob?resolve(blob):reject(new Error('image')),'image/jpeg',0.94));
    }
    if(file!==exportFile)return;
    if(image.size>10*1024*1024)throw new Error('size');
    const response=await fetch(location.pathname+'?board_bot=1',{
      method:'POST',credentials:'same-origin',cache:'no-store',
      headers:{'Content-Type':image.type,'X-Board-Bot':'1','X-Telegram-Init-Data':initData},body:image
    });
    const result=await response.json();
    if(!response.ok||result.ok!==true)throw new Error(result.error||'delivery');
    const status=$('exportStatus');status.textContent='Карта отправлена в чат с ботом. Откройте фото и сохраните его в галерею. ';const link=document.createElement('a');link.href='https://t.me/Numerologiaonline_bot';link.textContent='Открыть бот';link.target='_blank';link.rel='noopener';link.onclick=event=>{const tg=window.Telegram?.WebApp;if(typeof tg?.openTelegramLink==='function'){event.preventDefault();tg.openTelegramLink(link.href)}};status.append(link);
  }catch(e){
    $('exportStatus').textContent=e?.message==='TELEGRAM'?'Не удалось подтвердить Telegram. Откройте карту через нашего бота и попробуйте ещё раз.':'Не удалось отправить карту в бот. Попробуйте ещё раз.';
  }finally{button.disabled=false}
};
$('share').onclick=async()=>{if(!exportFile)return;try{if(typeof navigator.share!=='function')throw new Error('share unavailable');await navigator.share({files:[exportFile]})}catch(e){if(e.name!=='AbortError')$('exportStatus').textContent='Не удалось открыть сохранение фото на этом устройстве.'}};
$('designOptions').onclick=e=>{const b=e.target.closest('[data-design]');if(!b)return;design=Number(b.dataset.design);changed();show()};$('layoutOptions').onclick=e=>{const b=e.target.closest('[data-layout]');if(!b)return;layoutStyle=+b.dataset.layout;changed();show()};$('reset').onclick=()=>{if(busy||!confirm('Удалить все фотографии и желания из черновика?'))return;state=blank();step=0;format='phone';design=0;layoutStyle=0;moneyCode='';titles=true;showWishes=true;photoGap=20;boardFinished=false;photoFilter='original';labelEnabled=false;labelText='2027 год';labelFont='serif';labelTone='light';labelShade=35;changed();show();persist()};$('codeLink').addEventListener('click',()=>{clearTimeout(saveTimer);persist()});window.addEventListener('pagehide',persist);
const shortWishes={"Я свободно выражаю свои мысли и не боюсь высказывать своё мнение":"Я свободно выражаю свои мысли","Моё дело невероятно успешно и с каждым днём всё больше процветает":"Моё дело невероятно успешно","Я радую себя и близких своими блюдами":"Я вкусно готовлю","У меня получается создавать красоту своими руками":"Я создаю красоту своими руками","В моей жизни есть любимое занятие, которое приносит мне удовольствие":"У меня есть любимое занятие","Я обнаруживаю в себе новые таланты":"Я раскрываю новые таланты","Я смело проявляю свои способности":"Я не боюсь проявляться","Я занимаюсь любимым делом и получаю удовольствие от работы":"Я занимаюсь любимым делом","Я получаю заслуженное повышение и успешно развиваю свою карьеру":"Я получила повышение","Моё любимое увлечение приносит мне стабильный и растущий доход":"Моё хобби приносит доход","Я самостоятельно распоряжаюсь своим рабочим временем":"Я сама управляю своим временем","У меня надёжная работа, и я уверена в завтрашнем дне":"У меня надёжная работа","Я путешествую с палаткой, наслаждаюсь природой и свободой":"Я наслаждаюсь отдыхом на природе","Я свободно путешествую, открываю новые страны и культуры":"Я открываю новые страны","Я путешествую по самым интересным городам мира":"Я путешествую по городам мира","Я регулярно читаю книги и расширяю свой кругозор":"Я читаю и расширяю кругозор","В моих отношениях есть романтика и страсть":"В моих отношениях есть страсть","Я получила награду за свои достижения":"Я получила заслуженную награду","Я открываю удивительные уголки нашей планеты":"Я открываю мир"};async function init(){if(!boardAccess){busy=true;layoutStyle=8;photoFilter='cinema';labelEnabled=true;labelText="Всё получится\nМОЙ 2027";labelFont='italic';labelTone='light';labelShade=0;photoGap=0;titles=false;showWishes=false;state.forEach((a,i)=>{a.wish=String(data[i][6][0]||'')});const ids=[20270001,20270101,20270201,20270301,6697377,20270701,20270601,20270501,20270402];await Promise.all(ids.map(async(id,i)=>{try{const src='photos/'+id+'.jpg',img=await decode(src);state[i].pics=[{src,img,zoom:1,x:0,y:0}];state[i].active=0}catch(e){}}));busy=false;show();return}busy=true;try{const raw=localStorage.getItem(key);if(raw){const p=JSON.parse(raw);if(Array.isArray(p.state)&&p.state.length===9){for(let i=0;i<9;i++){const a=p.state[i],d=state[i];d.wish=shortWishes[String(a.wish||'')]||String(a.wish||'').slice(0,75);d.tone=data[i][4][0];for(const q of (Array.isArray(a.pics)?a.pics:[]).slice(0,1)){if(typeof q.src!=='string'||!(/^(data:image\/(jpeg|png|webp);base64,|photos\/[0-9]+\.jpg$|https:\/\/images\.pexels\.com\/photos\/)/.test(q.src)))continue;try{d.pics.push({src:q.src,img:await decode(q.src),zoom:Math.min(3,Math.max(1,+q.zoom||1)),x:Math.min(1,Math.max(-1,+q.x||0)),y:Math.min(1,Math.max(-1,+q.y||0))})}catch(e){}}d.active=Math.min(d.pics.length-1,Math.max(0,+a.active||0));if(d.active<0)d.active=0}step=Math.min(8,Math.max(0,Math.floor(+p.step||0)));format='phone';design=Number.isInteger(+p.design)&&+p.design>=0&&+p.design<11?+p.design:0;layoutStyle=Number.isInteger(+p.layoutStyle)&&+p.layoutStyle>=0&&+p.layoutStyle<9?+p.layoutStyle:0;moneyCode=String(p.moneyCode||'').replace(/[^0-9]/g,'').slice(0,4);titles=p.titles!==false;showWishes=p.showWishes!==false;photoGap=Number.isFinite(p.photoGap)?Math.max(0,Math.min(40,p.photoGap)):20;boardFinished=p.boardFinished===true;photoFilter=Object.prototype.hasOwnProperty.call(photoFilters,p.photoFilter)?p.photoFilter:'original';labelEnabled=p.labelEnabled===true;labelText=typeof p.labelText==='string'?p.labelText.slice(0,240):'2027 год';labelFont=['serif','sans','italic','editorial','modern','typewriter'].includes(p.labelFont)?p.labelFont:'serif';labelTone=p.labelTone==='dark'?'dark':'light';labelShade=Number.isFinite(p.labelShade)?Math.max(0,Math.min(100,p.labelShade)):35}}}catch(e){$('draftStatus').textContent='Черновик недоступен. Сохраните готовую карту отдельно.'}busy=false;show()}mountCenterControls();init();
</script></body></html>

