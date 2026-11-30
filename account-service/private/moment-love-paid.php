<?php
declare(strict_types=1);
// Only the published Love category. Private immutable cache, never a public answer bank.
function momPaidEnabled(): bool {
    $path=__DIR__.'/moment-love-sales-enabled';
    return is_file($path)&&trim((string)file_get_contents($path))==='love25-v1';
}
function momPaidQuestions(): array {
    static $list=null;
    if($list!==null)return $list;
    $raw=json_decode((string)file_get_contents(__DIR__.'/moment-love-paid-questions.json'),true,8,JSON_THROW_ON_ERROR);
    if(!is_array($raw)||count($raw)!==25)throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $list=[];
    foreach($raw as $q){
        if(!is_string($q['id']??null)||!preg_match('/^love-(00[1-9]|01[0-9]|02[0-5])$/D',$q['id'])||
            !is_string($q['title']??null)||isset($list[$q['id']]))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
        $list[$q['id']]=$q['title'];
    }
    return $list;
}
function momPaidParse(string $resource): ?array {
    if(!preg_match('/^moment:(love-(?:00[1-9]|01[0-9]|02[0-5])):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/D',$resource,$m))return null;
    if(!naCatalogDate($m[2])||!naCatalogDate($m[3])||!naCatalogDate($m[4])||$m[2]>$m[4]||$m[3]>$m[4])return null;
    return ['id'=>$m[1],'self'=>$m[2],'other'=>$m[3],'date'=>$m[4]];
}
function momPaidResolve(array $input): string {
    $id=$input['question_id']??null;$self=$input['birth_date']??null;
    $other=$input['other_date']??null;$date=$input['question_date']??null;
    foreach([$id,$self,$other,$date] as $v)if(!is_string($v))throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
    $resource='moment:'.$id.':'.$self.':'.$other.':'.$date;
    if(!momPaidParse($resource))throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
    $now=new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow'));
    if($date<$now->modify('-1 day')->format('Y-m-d')||$date>$now->modify('+1 day')->format('Y-m-d'))
        throw new InvalidArgumentException('INVALID_QUESTION_DATE');
    return $resource;
}
function momPaidReady(array $item): bool {
    return ($item['product_code']??null)==='moment_question'
        &&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'
        &&momPaidEnabled()&&momPaidParse((string)($item['resource_id']??''))!==null
        &&is_file(__DIR__.'/moment-love001.php')&&is_file(__DIR__.'/intimacy-live-config.php')
        &&count(momPaidQuestions())===25;
}
function momPaidCacheDir(): string {
    $dir=__DIR__.'/moment-love-paid-cache';
    if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    return $dir;
}
function momPaidCachePath(string $resource): string {
    if(!momPaidParse($resource))throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
    return momPaidCacheDir().'/'.hash('sha256',$resource).'.json';
}
function momPaidRead(string $resource): ?string {
    $path=momPaidCachePath($resource);
    clearstatcache(true,$path);
    if(!is_file($path)||filesize($path)>22000)return null;
    $data=json_decode((string)file_get_contents($path),true);
    $answer=$data['answer']??null;
    return ($data['version']??null)===1&&($data['resource']??null)===$resource&&is_string($answer)
      &&mb_strlen($answer,'UTF-8')>=250&&mb_strlen($answer,'UTF-8')<=3500?$answer:null;
}
function momPaidEnsure(string $resource,?callable $generate=null): string {
    if(!momPaidEnabled()||!($p=momPaidParse($resource)))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $title=momPaidQuestions()[$p['id']]??null;
    if(!is_string($title))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $path=momPaidCachePath($resource);
    $lock=fopen($path.'.lock','c');
    if($lock===false)throw new RuntimeException('MOMENT_CACHE_LOCK_OPEN_FAILED');
    try{
        if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('MOMENT_CACHE_BUSY');
        $existing=momPaidRead($resource);if($existing!==null)return $existing;
        require_once __DIR__.'/moment-love001.php';
        $answer=$generate===null?momLoveGenerate($p['self'],$p['other'],$p['date'],$p['id'],$title):$generate($p,$title);
        if(!is_string($answer)||mb_strlen($answer,'UTF-8')<250||mb_strlen($answer,'UTF-8')>3500)throw new RuntimeException('MOMENT_CACHE_ANSWER_INVALID');
        $blob=json_encode(['version'=>1,'resource'=>$resource,'answer'=>$answer],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $tmp=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
        // Create the temporary answer with private permissions before writing.
        $mask=umask(0077);
        try{
            if(file_put_contents($tmp,$blob,LOCK_EX)!==strlen($blob))throw new RuntimeException('MOMENT_CACHE_WRITE_FAILED');
            clearstatcache(true,$tmp);
            if((fileperms($tmp)&0777)!==0600 && !chmod($tmp,0600))throw new RuntimeException('MOMENT_CACHE_PERMISSION_FAILED');
            if(!rename($tmp,$path))throw new RuntimeException('MOMENT_CACHE_RENAME_FAILED');
            clearstatcache(true,$path);
            if(momPaidRead($resource)!==$answer)throw new RuntimeException('MOMENT_CACHE_READBACK_FAILED');
        }finally{
            umask($mask);
            if(is_file($tmp))@unlink($tmp);
        }
        return $answer;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
function momPaidMaterial(string $resource): array {
    $p=momPaidParse($resource);if(!$p)throw new RuntimeException('MATERIAL_NOT_READY');
    $text=momPaidRead($resource);$title=momPaidQuestions()[$p['id']]??null;
    if($text===null||!is_string($title))throw new RuntimeException('MATERIAL_NOT_READY');
    return ['title'=>$title,'sections'=>[['title'=>$title,'paragraphs'=>preg_split('/\n\s*\n/u',$text)]],
        'links'=>[],'pdf_available'=>false];
}
function momPaidPurchase(PDO $db,array $account,array $config,array $input,string $key,int $confirmed,?callable $generate=null): array {
    naRealWalletRequireLive($config);
    // The verified owner stays in the free preview, even if a stale browser uses the purchase route.
    if(naTestOwner($account))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    if(!momPaidEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $lock=fopen(momPaidCacheDir().'/account-'.hash('sha256',(string)$account['id']).'.lock','c');
    if($lock===false)throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    try{
        if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
        $quote=naCatalogResolve($input,naRealWalletHasAccess($db,$account,'club_month','club'));
        if(!momPaidReady($quote))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
        $resource=$quote['resource_id'];$price=(int)$quote['price_kopeks'];
        $prior=$db->prepare('SELECT product_code,resource_id FROM numi_real_wallet_spends WHERE account_id=? AND request_key=?');
        $prior->execute([$account['id'],$key]);$old=$prior->fetch();
        if($old&&($old['product_code']!=='moment_question'||$old['resource_id']!==$resource))
            throw new InvalidArgumentException('REAL_REQUEST_KEY_REUSED');
        if(naRealWalletHasAccess($db,$account,'moment_question',$resource)){
            $q=$db->prepare("SELECT e.id FROM numi_entitlements e JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
                WHERE e.account_id=? AND e.product_code='moment_question' AND e.resource_id=? AND e.status='active'
                  AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP()) AND o.status='paid'
                  AND o.verified_at IS NOT NULL AND o.provider IN ('real_wallet','real_subscription','referral_bonus') LIMIT 1");
            $q->execute([$account['id'],$resource]);$id=$q->fetchColumn();
            if(!$id)throw new RuntimeException('REAL_MATERIAL_NOT_READY');
            return ['already_purchased'=>true,'entitlement_id'=>$id,'balance_kopeks'=>naRealWalletBalance($db,$account['id']),
                'material'=>momPaidMaterial($resource)];
        }
        if($old)throw new RuntimeException('REAL_MATERIAL_NOT_READY'); // Do not reopen a revoked prior entitlement.
        naRealWalletAssertOpen($db,$account['id']);
        if($price>$confirmed)throw new RuntimeException('REAL_PRICE_CHANGED');
        $split=nrCheckoutSplit($db,(string)$account['id'],$input,$price);
        if(naRealWalletBalance($db,$account['id'])<$split['cash_kopeks'])throw new RuntimeException('REAL_INSUFFICIENT_BALANCE');
        // If generation or durable cache write fails, the debit function is never reached.
        try{momPaidEnsure($resource,$generate);$material=momPaidMaterial($resource);}
        catch(Throwable $e){
            // Log only a safe machine error code, not dates, texts, credentials or account IDs.
            $reason=$e->getMessage();
            if(!preg_match('/^[A-Z][A-Z0-9_]{2,80}$/D',$reason))$reason=get_class($e);
            error_log('MOMENT_PAID_GENERATION:'.$reason);
            throw new RuntimeException('REAL_MATERIAL_NOT_READY',0,$e);
        }
        $ready=static function(array $item):bool{
            if(!momPaidReady($item))return false;
            try{return !empty(momPaidMaterial($item['resource_id'])['sections']);}catch(Throwable $e){return false;}
        };
        $result=naRealWalletBuy($db,$account,$config,$input,$key,$ready,$confirmed);
        $result['material']=$material;
        return $result;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
