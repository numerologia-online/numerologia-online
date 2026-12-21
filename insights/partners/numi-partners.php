<?php
declare(strict_types=1);
/**
 * Isolated first-touch partner attribution for REG.RU.
 * Does not create orders, modify payment statuses, or grant paid access.
 * Migration: insights/partners/schema.sql. Install and verify before enabling clients.
 */
const NP_OWNER_HASH = 'f289c5906895cbbd1b42d74e4e2e07d531fc1af4e91bcf7e5700835856003d29';
const NP_COOKIE = 'numi_partner_ref';
const NP_HINT_COOKIE = 'numi_partner_hint';
const NP_LIFETIME = 2592000; // 30 days

function npReply(int $code, array $body): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
function npOwner(?array $account): bool {
    return $account !== null && !empty($account['email_verified_at'])
        && is_string($account['email'] ?? null)
        && hash_equals(NP_OWNER_HASH, hash('sha256', strtolower($account['email'])));
}
function npCode(mixed $value): ?string {
    if (!is_string($value)) return null;
    $v = strtolower(trim($value));
    return preg_match('/^[a-z][a-z0-9_-]{2,39}$/D', $v) ? $v : null;
}
function npPublicNumber(int $id): string {
    return (string)(720572 + $id * 7919);
}
function npPublicUrl(int $id): string {
    return 'https://нумерология-онлайн.рф/?id='.npPublicNumber($id);
}
function npNumberId(mixed $value): ?int {
    if(!is_string($value)||!preg_match('/^[1-9][0-9]{5,14}$/D',$value))return null;
    $delta=(int)$value-720572;
    return $delta>0 && $delta%7919===0 ? intdiv($delta,7919) : null;
}
function npSafeOrigin(): bool {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    return in_array($host, ['xn----8sbhhqijddjgdebdz2c2o.xn--p1ai', 'www.xn----8sbhhqijddjgdebdz2c2o.xn--p1ai'], true)
        && hash_equals('https://' . $host, $origin);
}
function npToken(): string {
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}
function npCookieValue(): ?string {
    $s = $_COOKIE[NP_COOKIE] ?? null;
    return is_string($s) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $s) ? $s : null;
}
function npSetCookies(string $token): void {
    $opts = ['expires' => time() + NP_LIFETIME, 'path' => '/', 'secure' => true, 'samesite' => 'Lax'];
    setcookie(NP_COOKIE, $token, $opts + ['httponly' => true]);
    setcookie(NP_HINT_COOKIE, '1', $opts + ['httponly' => false]);
}
function npTablesReady(PDO $db): bool {
    try {
        foreach (['numi_partner_codes','numi_partner_tokens','numi_partner_clicks','numi_partner_accounts','numi_partner_view_keys','numi_partner_payouts'] as $table) {
            $db->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
        }
        return true;
    } catch (PDOException $e) { return false; }
}
function npBind(PDO $db, ?array $account, ?string $token): bool {
    if (!$account || !$token || !isset($account['id'])) return false;
    $hash = hash('sha256', $token);
    // First eligible partner wins. No retroactive attribution for prior paying customers.
    $stmt = $db->prepare("INSERT IGNORE INTO numi_partner_accounts
        (account_id,partner_id,token_hash,bound_at,expires_at)
        SELECT a.id,t.partner_id,t.token_hash,UTC_TIMESTAMP(),DATE_ADD(a.created_at,INTERVAL 3 MONTH)
        FROM numi_partner_tokens t JOIN numi_partner_codes p ON p.id=t.partner_id
        JOIN numi_accounts a ON a.id=?
        WHERE t.token_hash=? AND t.expires_at>UTC_TIMESTAMP() AND p.active=1
          AND a.created_at>=t.created_at AND DATE_ADD(a.created_at,INTERVAL 3 MONTH)>UTC_TIMESTAMP()
          AND NOT EXISTS (
            SELECT 1 FROM numi_orders o WHERE o.account_id=?
            AND o.status='paid' AND o.verified_at IS NOT NULL
            AND o.verified_at<t.created_at
          )");
    $stmt->execute([$account['id'], $hash, $account['id']]);
    return $stmt->rowCount() === 1;
}
function npVisit(PDO $db, string $code, ?array $account, ?int $numberId=null): array {
    $q = $db->prepare('SELECT id FROM numi_partner_codes WHERE '.($numberId===null?'code':'id').'=? AND active=1 LIMIT 1');
    $q->execute([$numberId??$code]); $clicked = $q->fetchColumn();
    if (!$clicked) return ['ok' => false, 'error' => 'UNKNOWN_PARTNER'];
    $raw = npCookieValue(); $firstTouch = null;
    if ($raw !== null) {
        $q = $db->prepare('SELECT partner_id FROM numi_partner_tokens WHERE token_hash=? AND expires_at>UTC_TIMESTAMP()');
        $q->execute([hash('sha256', $raw)]);
        $firstTouch = $q->fetchColumn();
    }
    if (!$firstTouch) {
        $raw = npToken(); $hash = hash('sha256', $raw);
        $q = $db->prepare('INSERT INTO numi_partner_tokens(token_hash,partner_id,expires_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY))');
        $q->execute([$hash, (int)$clicked]);
    }
    npSetCookies($raw);
    $hash = hash('sha256', $raw);
    // De-duplicate repeated click requests for the same browser and partner within 30 seconds.
    $q = $db->prepare('SELECT 1 FROM numi_partner_clicks WHERE partner_id=? AND token_hash=? AND clicked_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 SECOND) LIMIT 1');
    $q->execute([(int)$clicked, $hash]);
    if (!$q->fetchColumn()) {
        $q = $db->prepare('INSERT INTO numi_partner_clicks(partner_id,token_hash) VALUES(?,?)');
        $q->execute([(int)$clicked, $hash]);
    }
    npBind($db, $account, $raw);
    return ['ok' => true, 'recorded' => true];
}
function npCreate(PDO $db, array $data): array {
    $code = array_key_exists('code',$data) ? npCode($data['code']) : 'p'.bin2hex(random_bytes(12));
    $label = trim((string)($data['label'] ?? ''));
    $rate = $data['rate_bps'] ?? 2500;
    if (!$code || mb_strlen($label) < 2 || mb_strlen($label) > 80
        || !is_int($rate) || $rate < 0 || $rate > 5000) {
        return ['ok' => false, 'error' => 'INVALID_PARTNER'];
    }
    try {
        $q = $db->prepare('INSERT INTO numi_partner_codes(code,label,rate_bps) VALUES(?,?,?)');
        $q->execute([$code, $label, $rate]);
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '23000') return ['ok' => false, 'error' => 'CODE_EXISTS'];
        throw $e;
    }
    return ['ok' => true, 'code' => $code, 'url' => npPublicUrl((int)$db->lastInsertId())];
}
function npEligibleOrders(): string {
    return "        FROM numi_partner_accounts b JOIN numi_partner_codes p ON p.id=b.partner_id
        JOIN numi_accounts a ON a.id=b.account_id
        JOIN numi_orders o ON o.account_id=b.account_id
        WHERE o.status='paid' AND o.verified_at IS NOT NULL
          AND o.amount_kopeks>0 AND o.currency='RUB'
          AND o.provider IN ('real_wallet','real_subscription')
          AND o.created_at>=b.bound_at
          AND o.verified_at>=b.bound_at
          AND o.verified_at<DATE_ADD(a.created_at,INTERVAL 3 MONTH)";
}
function npPayoutBalances(PDO $db, ?int $onlyPartner=null): array {
    $filter=$onlyPartner===null?'':' AND b.partner_id=?';
    $args=$onlyPartner===null?[]:[$onlyPartner];
    $q=$db->prepare("SELECT b.partner_id,SUM(FLOOR((o.amount_kopeks*p.rate_bps+5000)/10000)) earned ".npEligibleOrders().$filter." GROUP BY b.partner_id");
    $q->execute($args);
    $balances=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$balances[(int)$r['partner_id']]=['total_commission_kopeks'=>(int)$r['earned'],'paid_out_kopeks'=>0];
    $q=$db->prepare('SELECT partner_id,SUM(amount_kopeks) paid FROM numi_partner_payouts'.($onlyPartner===null?'':' WHERE partner_id=?').' GROUP BY partner_id');
    $q->execute($args);
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $id=(int)$r['partner_id'];
        $balances[$id]=array_replace($balances[$id]??['total_commission_kopeks'=>0],['paid_out_kopeks'=>(int)$r['paid']]);
    }
    foreach($balances as &$r){
        $net=$r['total_commission_kopeks']-$r['paid_out_kopeks'];
        $r['available_kopeks']=max(0,$net);
        $r['overpaid_kopeks']=max(0,-$net);
    }
    unset($r);
    return $balances;
}
function npEmptyBalance(): array {
    return ['total_commission_kopeks'=>0,'paid_out_kopeks'=>0,'available_kopeks'=>0,'overpaid_kopeks'=>0];
}
function npPayoutHistory(PDO $db,int $id): array {
    $q=$db->prepare('SELECT amount_kopeks,recorded_at FROM numi_partner_payouts WHERE partner_id=? ORDER BY id DESC LIMIT 20');
    $q->execute([$id]);
    $rows=[];
    $zone=new DateTimeZone('Europe/Samara');
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$rows[]=[
        'amount_kopeks'=>(int)$r['amount_kopeks'],
        'recorded_at'=>(new DateTimeImmutable($r['recorded_at'],new DateTimeZone('UTC')))->setTimezone($zone)->format('d.m.Y H:i')
    ];
    return $rows;
}
function npPayout(PDO $db,array $data): array {
    $code=npCode($data['code']??null);
    $amount=$data['amount_kopeks']??null;
    $key=$data['request_key']??null;
    if(!$code||!is_int($amount)||$amount<=0||$amount>1000000000000||!is_string($key)||!preg_match('/^[a-f0-9]{32}$/D',$key))
        return ['ok'=>false,'error'=>'INVALID_PAYOUT'];
    $db->beginTransaction();
    try {
        // Serialize payments for the same partner and reject duplicate retries.
        $q=$db->prepare('SELECT id FROM numi_partner_codes WHERE code=? FOR UPDATE');
        $q->execute([$code]);$id=(int)$q->fetchColumn();
        if(!$id){$db->rollBack();return ['ok'=>false,'error'=>'UNKNOWN_PARTNER'];}
        $q=$db->prepare('SELECT partner_id,amount_kopeks FROM numi_partner_payouts WHERE request_key=? FOR UPDATE');
        $q->execute([$key]);$existing=$q->fetch(PDO::FETCH_ASSOC);
        if($existing){
            $db->commit();
            return (int)$existing['partner_id']===$id&&(int)$existing['amount_kopeks']===$amount
                ?['ok'=>true,'duplicate'=>true]:['ok'=>false,'error'=>'PAYOUT_KEY_CONFLICT'];
        }
        $balance=npPayoutBalances($db,$id)[$id]??npEmptyBalance();
        if($amount>$balance['available_kopeks']){$db->rollBack();return ['ok'=>false,'error'=>'PAYOUT_EXCEEDS_BALANCE'];}
        $db->prepare('INSERT INTO numi_partner_payouts(partner_id,amount_kopeks,request_key) VALUES(?,?,?)')->execute([$id,$amount,$key]);
        $db->commit();
        return ['ok'=>true,'duplicate'=>false];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function npReport(PDO $db, string $from, string $to, ?int $onlyPartner=null): array {
    $zone = new DateTimeZone('Europe/Samara');
    $utc = new DateTimeZone('UTC');
    $start = (new DateTimeImmutable($from . ' 00:00:00', $zone))->setTimezone($utc)->format('Y-m-d H:i:s');
    $end = (new DateTimeImmutable($to . ' 00:00:00', $zone))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
    $q = $db->prepare('SELECT id,code,label,rate_bps,active,created_at FROM numi_partner_codes'.($onlyPartner===null?'':' WHERE id=?').' ORDER BY created_at DESC,id DESC LIMIT 1000');
    $q->execute($onlyPartner===null?[]:[$onlyPartner]);
    $partners = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['clicks'] = 0; $r['unique_links'] = 0; $r['accounts'] = 0;
        $r['registrations'] = 0; $r['buyers'] = 0; $r['paid_orders'] = 0;
        $r['revenue_kopeks'] = 0; $r['commission_kopeks'] = 0;
        $r['rate_bps'] = (int)$r['rate_bps']; $r['active'] = (bool)$r['active'];
        $r['url'] = npPublicUrl((int)$r['id']);
        $partners[(int)$r['id']] = $r;
    }
    $q = $db->prepare('SELECT partner_id,COUNT(*) clicks,COUNT(DISTINCT token_hash) unique_links
        FROM numi_partner_clicks WHERE clicked_at>=? AND clicked_at<?'.($onlyPartner===null?'':' AND partner_id=?').' GROUP BY partner_id');
    $q->execute($onlyPartner===null?[$start,$end]:[$start,$end,$onlyPartner]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id = (int)$row['partner_id'];
        if (isset($partners[$id])) {
            $partners[$id]['clicks'] = (int)$row['clicks'];
            $partners[$id]['unique_links'] = (int)$row['unique_links'];
        }
    }
    $q = $db->prepare('SELECT b.partner_id,COUNT(*) accounts,
        SUM(IF(a.created_at>=t.created_at AND a.created_at<=b.bound_at,1,0)) registrations
        FROM numi_partner_accounts b
        JOIN numi_accounts a ON a.id=b.account_id
        JOIN numi_partner_tokens t ON t.token_hash=b.token_hash
        WHERE b.bound_at>=? AND b.bound_at<?'.($onlyPartner===null?'':' AND b.partner_id=?').' GROUP BY b.partner_id');
    $q->execute($onlyPartner===null?[$start,$end]:[$start,$end,$onlyPartner]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id = (int)$row['partner_id'];
        if (isset($partners[$id])) {
            $partners[$id]['accounts'] = (int)$row['accounts'];
            $partners[$id]['registrations'] = (int)$row['registrations'];
        }
    }
    // Read ONLY verified real payments from the authoritative order table.
    // Refunded/cancelled/test/pending payments never count. Nothing is written to orders.
    $q = $db->prepare("SELECT b.partner_id,
        COUNT(DISTINCT o.account_id) buyers,COUNT(*) paid_orders,
        COALESCE(SUM(o.amount_kopeks),0) revenue_kopeks,
        COALESCE(SUM(FLOOR((o.amount_kopeks*p.rate_bps+5000)/10000)),0) commission_kopeks
        ".npEligibleOrders()."
          AND o.verified_at>=? AND o.verified_at<?".($onlyPartner===null?"":" AND b.partner_id=?")."
        GROUP BY b.partner_id");
    $q->execute($onlyPartner===null?[$start,$end]:[$start,$end,$onlyPartner]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id = (int)$row['partner_id'];
        if (isset($partners[$id])) foreach (['buyers','paid_orders','revenue_kopeks','commission_kopeks'] as $key)
            $partners[$id][$key] = (int)$row[$key];
    }
    // Settlement balances are lifetime figures, independent of the selected statistics period.
    $balances=npPayoutBalances($db,$onlyPartner);
    foreach($partners as $id=>&$r)$r=array_merge($r,$balances[$id]??npEmptyBalance());
    unset($r);
    return ['ok'=>true,'from'=>$from,'to'=>$to,'timezone'=>'Europe/Samara',
        'method'=>'first_touch_verified_cash_orders',
        'payouts_automated'=>false,'partners'=>array_values($partners)];
}
/** Only owner can issue or rotate a private read-only dashboard link. */
function npViewLink(PDO $db, string $code, bool $rotate=false): ?string {
    $q=$db->prepare('SELECT id FROM numi_partner_codes WHERE code=?');
    $q->execute([$code]); $id=$q->fetchColumn();
    if(!$id)return null;
    $key=bin2hex(random_bytes(32));
    $sql='INSERT INTO numi_partner_view_keys(partner_id,view_key) VALUES(?,?) ON DUPLICATE KEY UPDATE view_key='.($rotate?'VALUES(view_key)':'view_key');
    $db->prepare($sql)->execute([$id,$key]);
    $q=$db->prepare('SELECT view_key FROM numi_partner_view_keys WHERE partner_id=?');
    $q->execute([$id]);
    return 'https://нумерология-онлайн.рф/insights/partners/view.html#'.$q->fetchColumn();
}
function npPublicView(PDO $db, mixed $key): ?array {
    if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))return null;
    $q=$db->prepare('SELECT p.id,p.created_at FROM numi_partner_view_keys k JOIN numi_partner_codes p ON p.id=k.partner_id WHERE k.view_key=?');
    $q->execute([$key]); $p=$q->fetch(PDO::FETCH_ASSOC);
    if(!$p)return null;
    $zone=new DateTimeZone('Europe/Samara');
    $from=(new DateTimeImmutable($p['created_at'],new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
    $to=(new DateTimeImmutable('now',$zone))->format('Y-m-d');
    $r=npReport($db,$from,$to,(int)$p['id'])['partners'][0]??null;
    if(!$r)return null;
    // Explicit allowlist: no other partners, private keys, customer IDs or site-wide revenue.
    return ['ok'=>true,'name'=>$r['label'],'url'=>$r['url'],
        'clicks'=>$r['clicks'],'registrations'=>$r['registrations'],'buyers'=>$r['buyers'],
        'paid_orders'=>$r['paid_orders'],'commission_kopeks'=>$r['total_commission_kopeks'],
        'paid_out_kopeks'=>$r['paid_out_kopeks'],'available_kopeks'=>$r['available_kopeks'],
        'overpaid_kopeks'=>$r['overpaid_kopeks'],'payouts'=>npPayoutHistory($db,(int)$p['id'])];
}
function npMain(): never {
    header('Cache-Control: no-store, private, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    try {
        require_once dirname(__DIR__,3) . '/private/numi-account-20261031/core.php';
        $db = naDB();
        $db->exec("SET time_zone='+00:00'");
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $action = $_GET['action'] ?? '';
        $account = naCurrent($db);
        if ($method === 'POST' && !npSafeOrigin()) npReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
        if ($method === 'POST') {
            if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>2048) npReply(413,['ok'=>false,'error'=>'TOO_LARGE']);
            $raw = file_get_contents('php://input',false,null,0,2049);
            if (!is_string($raw)||strlen($raw)>2048) npReply(413,['ok'=>false,'error'=>'TOO_LARGE']);
            $data = json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            if (!is_array($data)) npReply(400,['ok'=>false,'error'=>'BAD_BODY']);
        } else $data = [];
        if (!npTablesReady($db)) npReply(503,['ok'=>false,'error'=>'PARTNERS_NOT_INSTALLED']);
        if ($method==='POST' && $action==='visit') {
            if (array_key_exists('id',$data)) {
                $id=npNumberId($data['id']);
                if ($id===null) npReply(400,['ok'=>false,'error'=>'INVALID_CODE']);
                $res=npVisit($db,'',$account,$id);
            } else {
                $code=npCode($data['code']??null);
                if(!$code) npReply(400,['ok'=>false,'error'=>'INVALID_CODE']);
                $res=npVisit($db,$code,$account);
            }
            npReply($res['ok']?200:404,$res);
        }
        if ($method==='POST' && $action==='bind') {
            npReply(200,['ok'=>true,'bound'=>npBind($db,$account,npCookieValue())]);
        }
        if ($method==='POST' && $action==='partner_view') {
            $r=npPublicView($db,$data['key']??null);
            npReply($r===null?404:200,$r??['ok'=>false,'error'=>'LINK_NOT_FOUND']);
        }
        if (!npOwner($account)) npReply(401,['ok'=>false,'error'=>'OWNER_LOGIN_REQUIRED']);
        if ($method==='POST' && $action==='record_payout') {
            $r=npPayout($db,$data);
            npReply($r['ok']?200:409,$r);
        }
        if ($method==='POST' && $action==='payout_history') {
            $code=npCode($data['code']??null);
            $q=$db->prepare('SELECT id FROM numi_partner_codes WHERE code=?');
            $q->execute([$code]);$id=(int)$q->fetchColumn();
            npReply($id?200:404,$id?['ok'=>true,'payouts'=>npPayoutHistory($db,$id)]:['ok'=>false,'error'=>'UNKNOWN_PARTNER']);
        }
        if ($method==='POST' && $action==='view_link') {
            $code=npCode($data['code']??null);
            $url=$code?npViewLink($db,$code,($data['rotate']??false)===true):null;
            npReply($url?200:404,$url?['ok'=>true,'url'=>$url]:['ok'=>false,'error'=>'UNKNOWN_PARTNER']);
        }
        if ($method==='POST' && $action==='create') {
            $res = npCreate($db,$data);
            npReply($res['ok']?201:400,$res);
        }
        if ($method==='GET' && $action==='partners') {
            $from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? '';
            if (!is_string($from)||!is_string($to)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$from)
                ||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$to)
                ||!checkdate((int)substr($from,5,2),(int)substr($from,8,2),(int)substr($from,0,4))
                ||!checkdate((int)substr($to,5,2),(int)substr($to,8,2),(int)substr($to,0,4))
                ||$from>$to || (strtotime($to)-strtotime($from))>366*86400) {
                npReply(400,['ok'=>false,'error'=>'BAD_RANGE']);
            }
            npReply(200,npReport($db,$from,$to));
        }
        npReply(404,['ok'=>false,'error'=>'NOT_FOUND']);
    } catch (JsonException $e) {
        npReply(400,['ok'=>false,'error'=>'BAD_JSON']);
    } catch (Throwable $e) {
        error_log('NUMI_PARTNERS '.get_class($e));
        npReply(503,['ok'=>false,'error'=>'PARTNERS_UNAVAILABLE']);
    }
}
if (!defined('NUMI_PARTNERS_TEST')) npMain();
