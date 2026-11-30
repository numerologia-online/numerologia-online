<?php
declare(strict_types=1);
// Adult Yes/No: shared daily quota with standard answers; unlimited for Club and verified owner.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function ynUncensoredReply(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
function ynuCreateQuotaTable(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS numi_yesno_daily_uses (
      account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      use_day DATE NOT NULL,
      question_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      question_time CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (account_id, use_day)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function ynuClubMember(PDO $db, string $accountId): bool {
    // Use the account service's canonical, provider-verified Club entitlement.
    // In live mode sandbox subscriptions cannot unlock answers.
    return naCatalogHasAccess($db,['id'=>$accountId],'club_month','club');
}
function ynuUsed(PDO $db, string $accountId, string $day): ?array {
    $stmt=$db->prepare('SELECT question_id,question_time FROM numi_yesno_daily_uses WHERE account_id=? AND use_day=? LIMIT 1');
    $stmt->execute([$accountId,$day]);
    $row=$stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}
// Read the legacy Telegram cabinet only for the authenticated account's own identity.
function ynuTelegramBirth(PDO $db,array $account,mixed $signed): ?string {
    if (!is_string($signed)||$signed===''||strlen($signed)>6000) return null;
    $telegram=naTelegramUser($signed);
    if (!$telegram||empty($telegram['id'])) return null;
    $linked=naByIdentity($db,'telegram',(string)$telegram['id']);
    if (!$linked||$linked['id']!==$account['id']) return null;
    $payload=json_encode(['action'=>'get','init_data'=>$signed],JSON_THROW_ON_ERROR);
    $url='https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/api/profile.php';
    $raw=false;
    if (function_exists('curl_init')) {
        $curl=curl_init($url);
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>4,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
        $raw=curl_exec($curl);
        $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($status!==200) return null;
    } else {
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\n",'content'=>$payload,'timeout'=>4,'follow_location'=>0]]);
        $raw=@file_get_contents($url,false,$context,0,16384);
    }
    if (!is_string($raw)||strlen($raw)>16384) return null;
    $data=json_decode($raw,true);
    if (!is_array($data)||($data['ok']??false)!==true) return null;
    if (isset($data['user']['id'])&&(string)$data['user']['id']!==(string)$telegram['id']) return null;
    return naCatalogDate($data['birth_date']??null);
}
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST')
        ynUncensoredReply(405,['ok'=>false,'error'=>'POST_REQUIRED']);
    $private=dirname(__DIR__,3).'/private';
    $accountCore=$private.'/numi-account-20261031/core.php';
    if (!is_file($accountCore)) ynUncensoredReply(503,['ok'=>false,'error'=>'ACCESS_UNAVAILABLE']);
    require_once $accountCore;
    $origin=(string)($_SERVER['HTTP_ORIGIN']??'');
    $fetchSite=(string)($_SERVER['HTTP_SEC_FETCH_SITE']??'');
    if (($origin!=='' && !in_array($origin,naAllowedOrigins(),true)) || $fetchSite==='cross-site')
        ynUncensoredReply(403,['ok'=>false,'error'=>'FORBIDDEN_ORIGIN']);
    $db=naDB();
    $account=naCurrent($db);
    if (!$account) ynUncensoredReply(401,['ok'=>false,'error'=>'LOGIN_REQUIRED']);
    $owner=naTestOwner($account);
    $tz=new DateTimeZone('Europe/Moscow');
    $today=new DateTimeImmutable('today',$tz);
    $raw=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($raw)||strlen($raw)>8192) ynUncensoredReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $request=json_decode($raw,true);
    if (!is_array($request)) ynUncensoredReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $birth=$account['birth_date']??null;
    if (!$owner) {
        if ($birth===null||$birth==='') {
            $birth=ynuTelegramBirth($db,$account,$request['init_data']??null);
        }
        if (!is_string($birth)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$birth))
            ynUncensoredReply(403,['ok'=>false,'error'=>'AGE_REQUIRED']);
        $born=DateTimeImmutable::createFromFormat('!Y-m-d',$birth,$tz);
        if (!$born || $born->format('Y-m-d')!==$birth || $born>$today->modify('-18 years'))
            ynUncensoredReply(403,['ok'=>false,'error'=>'AGE_RESTRICTED']);
    }
    $id=(string)$account['id'];
    $day=$today->format('Y-m-d');
    ynuCreateQuotaTable($db);
    $member=ynuClubMember($db,$id);
    $unlimited=$owner || $member;
    $q=$request['question']??null;
    $clock=$request['time']??null;
    if (!is_string($q)||!preg_match('/^yn-(man|love|work|money|choice|future|home)-[0-9]{3}$/D',$q))
        ynUncensoredReply(404,['ok'=>false,'error'=>'UNCENSORED_NOT_READY']);
    if (!is_string($clock)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$clock))
        ynUncensoredReply(400,['ok'=>false,'error'=>'INVALID_TIME']);
    $sum=array_sum(array_map('intval',str_split(str_replace(':','',$clock))));
    while ($sum>9) $sum=array_sum(array_map('intval',str_split((string)$sum)));
    $path=$private.'/numi-yesno-v1/uncensored/answer-bank.json';
    if (!is_file($path)) ynUncensoredReply(404,['ok'=>false,'error'=>'UNCENSORED_NOT_READY']);
    $bank=json_decode((string)file_get_contents($path),true);
    if (!is_array($bank)||($bank['mode']??'')!=='uncensored'||($bank['calculation_version']??'')!=='time-digit-sum-v1')
        ynUncensoredReply(503,['ok'=>false,'error'=>'ACCESS_UNAVAILABLE']);
    $data=$bank['questions'][$q]??null;
    if (!is_array($data)||($data['question_id']??'')!==$q||($data['calculation_version']??'')!=='time-digit-sum-v1'
        ||!in_array($data['status']??'', ['draft','approved'],true))
        ynUncensoredReply(404,['ok'=>false,'error'=>'UNCENSORED_NOT_READY']);
    $answer=$data['answers'][(string)$sum]??null;
    if (!is_string($answer)||trim($answer)==='')
        ynUncensoredReply(404,['ok'=>false,'error'=>'UNCENSORED_NOT_READY']);
    // Same primary key as the ordinary mode. Namespaced question ID prevents
    // switching modes from being treated as an exact retry of a free answer.
    if (!$unlimited) {
        $quotaQuestion='uncensored:'.$q;
        $stmt=$db->prepare('INSERT IGNORE INTO numi_yesno_daily_uses(account_id,use_day,question_id,question_time) VALUES(?,?,?,?)');
        $stmt->execute([$id,$day,$quotaQuestion,$clock]);
        if ($stmt->rowCount()!==1) {
            $used=ynuUsed($db,$id,$day);
            if (!$used || $used['question_id']!==$quotaQuestion || $used['question_time']!==$clock)
                ynUncensoredReply(429,['ok'=>false,'error'=>'DAILY_LIMIT_REACHED','remaining'=>0]);
        }
    }
    ynUncensoredReply(200,['ok'=>true,'question_id'=>$q,'answer'=>$answer,'mode'=>'uncensored',
        'subscribed'=>$member,'remaining'=>$unlimited ? null : 0]);
} catch (Throwable $error) {
    error_log('NUMI_YESNO_UNCENSORED:'.get_class($error));
    ynUncensoredReply(503,['ok'=>false,'error'=>'ACCESS_UNAVAILABLE']);
}
