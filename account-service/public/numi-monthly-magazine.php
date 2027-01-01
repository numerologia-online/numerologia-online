<?php
declare(strict_types=1);
/**
 * Premium personal monthly magazine for 2027.
 * No Gemini calls, no birth-date input, no payments and no writes to existing account tables.
 * JSON chapters are published under the private FTP directory, never in the web document root.
 */
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');

// Use the annual report's personal year and personal month for the cycle
// covering the most calendar days; on an equal split choose the new cycle.
function numiMonthlyLink(string $date, int $year, int $month): array {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
        || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])
        || $year !== 2027 || $month < 1 || $month > 12) {
        throw new RuntimeException('MAGAZINE_INVALID_BIRTH');
    }
    $birthMonth=(int)$parts[2];
    $birthDay=(int)$parts[3];
    $days=(int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');
    $useNew=$month>$birthMonth || ($month===$birthMonth && $birthDay-1 <= $days-$birthDay+1);
    $cycleYear=$useNew ? $year : $year-1;
    $reduce=static function(int $value): int {
        while($value>9)$value=array_sum(array_map('intval',str_split((string)$value)));
        return $value ?: 9;
    };
    $yearDigits=array_sum(array_map('intval',str_split((string)$cycleYear)));
    $personalYear=$reduce($birthDay+$birthMonth+$yearDigits);
    return [$personalYear,$reduce($personalYear+$month)];
}

function numiReadMonthlyChapters(string $file,int $year,int $month,int $py,int $pm): array {
    $source=file_get_contents($file);
    if(!is_string($source)||strlen($source)>500000)throw new RuntimeException('MAGAZINE_INVALID_CONTENT');
    $journal=json_decode($source,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($journal)||($journal['calendar_year']??null)!==$year
       ||($journal['calendar_month']??null)!==$month||($journal['personal_year']??null)!==$py
       ||($journal['personal_month']??null)!==$pm
       ||count($journal['chapters']??[])!==10)throw new RuntimeException('MAGAZINE_INVALID_CONTENT');
    $chapters=[];
    for($i=0;$i<10;$i++){
        $chapter=$journal['chapters'][(string)$i]??null;
        if(!is_array($chapter)||!is_string($chapter['title']??null)
          ||!is_string($chapter['text']??null)||mb_strlen($chapter['text'])<650)
          throw new RuntimeException('MAGAZINE_INVALID_CHAPTER');
        $chapters[]=['number'=>$i+1,'title'=>$chapter['title'],'text'=>$chapter['text']];
    }
    return $chapters;
}

function numiMonthlyStoredBirth(PDO $db, array $account): ?string {
    $birth=$account['birth_date']??null;
    if(is_string($birth) && $birth!=='')return $birth;
    $q=$db->prepare("SELECT provider_user_id FROM numi_identities WHERE account_id=? AND provider='telegram' LIMIT 1");
    $q->execute([(string)$account['id']]);$telegramId=$q->fetchColumn();
    if(!is_string($telegramId)||$telegramId==='')return null;
    $q=$db->prepare("SELECT birth_date FROM users WHERE telegram_id=? LIMIT 1");
    $q->execute([$telegramId]);$birth=$q->fetchColumn();
    return is_string($birth)&&$birth!==''?$birth:null;
}

try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','POST'], true)) {
        naReply(405, ['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    }
    $mode=$_SERVER['REQUEST_METHOD']==='POST' ? 'open' : 'status';
    if ($mode==='open') {
        $origin=(string)($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin!=='' && !in_array($origin,naAllowedOrigins(),true)) {
            naReply(403,['ok'=>false,'error'=>'ORIGIN_FORBIDDEN']);
        }
        // All mutations require the normal same-origin credentialed browser session.
        $site=(string)($_SERVER['HTTP_SEC_FETCH_SITE']??'');
        if($site!==''&&!in_array($site,['same-origin','none'],true)){
            naReply(403,['ok'=>false,'error'=>'ORIGIN_FORBIDDEN']);
        }
    }

    $db=naDB();
    $account=naCurrent($db);
    if (!$account)naReply(401,['ok'=>false,'error'=>'LOGIN_REQUIRED']);

    $ownerPreview=naTestOwner($account);
$ownerDateOverride=null;
if($mode==='open'){
    $body=json_decode((string)file_get_contents('php://input'),true);
    if(is_array($body) && array_key_exists('owner_birth_date',$body)){
        if(!$ownerPreview)naReply(403,['ok'=>false,'error'=>'FORBIDDEN']);
        $requested=$body['owner_birth_date'];
        if(!is_string($requested)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$requested,$parts)
           ||!checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]))
            naReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        $ownerDateOverride=$requested;
    }
}

    // The 990-RUB verified active payment is authoritative. Club 490, day,
    // free trial, gift bonuses and historical purchases never grant premium access.
    $premium=$db->prepare("SELECT 1
        FROM numi_entitlements e
        JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
        WHERE e.account_id=? AND e.product_code='club_month'
          AND e.status='active' AND e.expires_at>UTC_TIMESTAMP()
          AND o.product_code='club_month' AND o.status='paid'
          AND o.verified_at IS NOT NULL AND o.currency='RUB'
          AND o.amount_kopeks=99000
          AND o.provider IN ('real_wallet','real_subscription')
        LIMIT 1");
    $premium->execute([(string)$account['id']]);
    if(!$premium->fetchColumn() && !$ownerPreview){
        naReply(200,['ok'=>true,'state'=>'premium_required','price_rubles'=>990]);
    }

    $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow'));
    if(!$ownerPreview && $now < new DateTimeImmutable('2027-01-01 00:00:00',new DateTimeZone('Europe/Moscow'))){
        naReply(200,['ok'=>true,'state'=>'not_yet_available','opens_on'=>'2027-01-01']);
    }

    $calendarYear=2027;
    $calendarMonth=(int)$now->format('Y')===2027 ? (int)$now->format('n') : 1;
    if ((int)$now->format('Y')>2027) {
        naReply(200,['ok'=>true,'state'=>'not_yet_available','opens_on'=>null]);
    }
    $monthNames=['','Январь','Февраль','Март','Апрель','Май','Июнь','Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];
    $birth=$ownerDateOverride ?? numiMonthlyStoredBirth($db,$account);
    if(!is_string($birth)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$birth,$m)
       ||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])){
        naReply(200,['ok'=>true,'state'=>'birth_required']);
    }

    // One immutable claim per server-authenticated account and calendar month.
    // Profile edits do not create a second journal; the selected link is frozen.
    $claim=null;
    if($ownerDateOverride===null){
    $db->exec("CREATE TABLE IF NOT EXISTS numi_monthly_magazine_claims (
        account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        calendar_year SMALLINT UNSIGNED NOT NULL,
        calendar_month TINYINT UNSIGNED NOT NULL,
        birth_date DATE NOT NULL,
        personal_year TINYINT UNSIGNED NOT NULL,
        personal_month TINYINT UNSIGNED NOT NULL,
        claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (account_id,calendar_year,calendar_month)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $select=$db->prepare("SELECT birth_date,personal_year,personal_month
        FROM numi_monthly_magazine_claims
        WHERE account_id=? AND calendar_year=? AND calendar_month=? LIMIT 1");
    $select->execute([(string)$account['id'],$calendarYear,$calendarMonth]);
    $claim=$select->fetch(PDO::FETCH_ASSOC);
}
if($ownerDateOverride!==null){
    [$personalYear,$personalMonth]=numiMonthlyLink($birth,$calendarYear,$calendarMonth);
    $claim=['birth_date'=>$birth,'personal_year'=>$personalYear,'personal_month'=>$personalMonth];
}
if (!$claim && $mode==='open' && $ownerPreview) {
        [$personalYear,$personalMonth]=numiMonthlyLink($birth,$calendarYear,$calendarMonth);
        $claim=['birth_date'=>$birth,'personal_year'=>$personalYear,'personal_month'=>$personalMonth];
    }
    if (!$claim && $mode==='open') {
        [$personalYear,$personalMonth]=numiMonthlyLink($birth,$calendarYear,$calendarMonth);
        $candidate=dirname(__DIR__,3).'/private/numi-account-20261031/monthly-magazine/'.sprintf('%04d-%02d-%d-%d.json',$calendarYear,$calendarMonth,$personalYear,$personalMonth);
        if(!is_file($candidate))naReply(200,['ok'=>true,'state'=>'content_pending','calendar_year'=>$calendarYear,'calendar_month'=>$calendarMonth]);
        numiReadMonthlyChapters($candidate,$calendarYear,$calendarMonth,$personalYear,$personalMonth);
        $insert=$db->prepare("INSERT IGNORE INTO numi_monthly_magazine_claims
            (account_id,calendar_year,calendar_month,birth_date,personal_year,personal_month)
            VALUES (?,?,?,?,?,?)");
        $insert->execute([(string)$account['id'],$calendarYear,$calendarMonth,$birth,$personalYear,$personalMonth]);
        $select->execute([(string)$account['id'],$calendarYear,$calendarMonth]);
        $claim=$select->fetch(PDO::FETCH_ASSOC);
    }

    if (!$claim)naReply(200,['ok'=>true,'state'=>'ready_to_open','calendar_year'=>$calendarYear,'calendar_month'=>$calendarMonth]);
    // Derive from the original frozen birth date, including claims made before this fix.
    [$py,$pm]=numiMonthlyLink((string)$claim['birth_date'],$calendarYear,$calendarMonth);
    if($py<1||$py>9||$pm<1||$pm>9)throw new RuntimeException('MAGAZINE_INVALID_CLAIM');
    $file=dirname(__DIR__,3).'/private/numi-account-20261031/monthly-magazine/'.sprintf('%04d-%02d-%d-%d.json',$calendarYear,$calendarMonth,$py,$pm);
    if(!is_file($file))naReply(200,['ok'=>true,'state'=>'content_pending','calendar_year'=>$calendarYear,'calendar_month'=>$calendarMonth]);
    $chapters=numiReadMonthlyChapters($file,$calendarYear,$calendarMonth,$py,$pm);
    $d=explode('-', (string)$claim['birth_date']);
    $date=sprintf('%02d.%02d.%04d',(int)$d[2],(int)$d[1],(int)$d[0]);
    naReply(200,[
        'ok'=>true,'state'=>'open','month'=>$monthNames[$calendarMonth].' '.$calendarYear,
        'calendar_year'=>$calendarYear,'calendar_month'=>$calendarMonth,
        'birth_date'=>$date,'name'=>$ownerDateOverride!==null ? '' : (string)($account['display_name']??''),
        'chapters'=>$chapters,
        'claim_frozen'=>$ownerDateOverride===null,'no_generation'=>true
    ]);
} catch(Throwable $e) {
    // Do not leak credentials, DB paths or internal query details.
    error_log('MONTHLY_MAGAZINE: '.get_class($e).' '.$e->getMessage());
    naReply(503,['ok'=>false,'error'=>'MAGAZINE_TEMPORARILY_UNAVAILABLE']);
}

