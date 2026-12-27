<?php
declare(strict_types=1);
/* Owner-only customer lookup for the analytics dashboard. */
function ncReply(int $status,array $body): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    exit;
}
function ncOrigin(): bool {
    $host=strtolower((string)($_SERVER['HTTP_HOST']??''));
    return in_array($host,['xn----8sbhhqijddjgdebdz2c2o.xn--p1ai','www.xn----8sbhhqijddjgdebdz2c2o.xn--p1ai','xn--c1adkkdfjbp1a4l.online','www.xn--c1adkkdfjbp1a4l.online'],true)
      && ($_SERVER['HTTP_ORIGIN']??'')==='https://'.$host;
}
/** Determine membership from the most recent current, verified paid period. */
function ncPaidSubquery(): string {
    return "(SELECT o.amount_kopeks FROM numi_entitlements e
      JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
      WHERE e.account_id=a.id AND e.product_code='club_month' AND e.resource_id='club'
        AND e.status='active' AND e.expires_at>UTC_TIMESTAMP()
        AND o.product_code='club_month' AND o.status='paid'
        AND o.verified_at IS NOT NULL AND o.currency='RUB'
        AND o.provider IN ('real_wallet','real_subscription')
        AND o.amount_kopeks IN (100,2900,49000,99000)
      ORDER BY e.expires_at DESC,o.verified_at DESC,e.id DESC LIMIT 1)";
}
function ncRows(PDO $db): array {
    $paid=ncPaidSubquery();
    $sql="SELECT a.id,a.email,a.display_name,
      (SELECT i.provider_user_id FROM numi_identities i WHERE i.account_id=a.id AND i.provider='telegram' LIMIT 1) telegram_id,
      $paid AS paid_price,
      EXISTS(SELECT 1 FROM numi_gift_club g WHERE g.account_id=a.id AND g.activated_at IS NOT NULL AND g.expires_at>UTC_TIMESTAMP()) AS gift_active,
      EXISTS(SELECT 1 FROM numi_orders o WHERE o.account_id=a.id AND o.product_code='club_month'
        AND o.status='paid' AND o.verified_at IS NOT NULL AND o.provider IN ('real_wallet','real_subscription')) AS ever_paid
      FROM numi_accounts a ORDER BY a.created_at DESC,a.id DESC";
    return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
function ncGroup(array $row): string {
    if($row['paid_price']!==null) {
        return match((int)$row['paid_price']){100=>'1',2900=>'29',49000=>'490',99000=>'990',default=>'other'};
    }
    return (int)$row['gift_active']===1?'gift':'none';
}
function ncMain(): never {
    header('X-Content-Type-Options: nosniff');
    try {
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
        naHeaders();
        $db=naDB();$db->exec("SET time_zone='+00:00'");
        if(!naTestOwner(naCurrent($db)))ncReply(403,['ok'=>false,'error'=>'OWNER_REQUIRED']);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!ncOrigin())ncReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
        if((int)($_SERVER['CONTENT_LENGTH']??0)>2048)ncReply(413,['ok'=>false,'error'=>'TOO_LARGE']);
        $input=json_decode((string)file_get_contents('php://input'),true,8,JSON_THROW_ON_ERROR);
        $term=trim((string)($input['query']??''));
        $group=(string)($input['group']??'all');$page=$input['page']??0;
        if(strlen($term)>191||!is_int($page)||$page<0||$page>100000||!in_array($group,['all','1','29','490','990','gift','none'],true))throw new InvalidArgumentException('INPUT');
        $counts=['all'=>0,'1'=>0,'29'=>0,'490'=>0,'990'=>0,'gift'=>0,'none'=>0];
        $found=[];
        foreach(ncRows($db) as $row){
            $type=ncGroup($row);$counts['all']++;
            if(isset($counts[$type]))$counts[$type]++;
            if($group!=='all'&&$type!==$group)continue;
            if($term!==''&&!hash_equals((string)($row['telegram_id']??''),$term)
                &&strcasecmp((string)($row['email']??''),$term)!==0)continue;
            $found[]=['name'=>$row['display_name'],'email'=>$row['email'],
              'telegram_id'=>$row['telegram_id'],'group'=>$type,'ever_paid'=>(bool)$row['ever_paid']];
        }
        ncReply(200,['ok'=>true,'counts'=>$counts,'total'=>count($found),'page'=>$page,'accounts'=>array_slice($found,$page*50,50)]);
    }catch(JsonException|InvalidArgumentException $e){ncReply(400,['ok'=>false,'error'=>'BAD_REQUEST']);}
    catch(Throwable $e){error_log('CUSTOMERS_LOOKUP '.get_class($e));ncReply(503,['ok'=>false,'error'=>'UNAVAILABLE']);}
}
if(!defined('NC_TEST'))ncMain();
