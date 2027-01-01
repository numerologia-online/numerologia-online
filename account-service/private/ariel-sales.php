<?php
declare(strict_types=1);
require_once __DIR__.'/wallet-real-payment.php';

/** Durable, account-scoped consultation state. No browser history is authoritative. */
function arielSchema(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS numi_ariel_consultations (
      account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      consultation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      state_json MEDIUMTEXT NOT NULL,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(account_id,consultation_id), KEY ix_ariel_recent(account_id,updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS numi_ariel_free_claims (
      account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
      consultation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
      claimed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function arielPlan(PDO $db,string $accountId): string {
    $q=$db->prepare("SELECT o.amount_kopeks FROM numi_entitlements e
      JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
      WHERE e.account_id=? AND e.product_code='club_month' AND e.resource_id='club'
      AND e.status='active' AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP())
      AND o.status='paid' AND o.verified_at IS NOT NULL AND o.currency='RUB'
      AND o.provider IN ('real_wallet','real_subscription','referral_bonus')
      ORDER BY o.verified_at DESC,o.id DESC LIMIT 1");
    $q->execute([$accountId]);$amount=$q->fetchColumn();
    if($amount!==false)return match((int)$amount){100=>'day',49000=>'month',99000=>'max',default=>'gift'};
    return naGiftClubExpiry($db,$accountId)!==null?'gift':'none';
}
function arielPrice(string $plan): int {return $plan==='none'?10000:4900;}
function arielFreeUsed(PDO $db,string $accountId): bool {
    $q=$db->prepare('SELECT 1 FROM numi_ariel_free_claims WHERE account_id=?');$q->execute([$accountId]);return (bool)$q->fetchColumn();
}
function arielState(PDO $db,string $accountId,string $cid): array {
    $q=$db->prepare('SELECT state_json FROM numi_ariel_consultations WHERE account_id=? AND consultation_id=?');$q->execute([$accountId,$cid]);
    $raw=$q->fetchColumn();return $raw===false?['step'=>0,'mode'=>'normal','cleared'=>false,'cleared_hash'=>'','pending_hash'=>'','turns'=>[]]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
}
function arielSave(PDO $db,string $accountId,string $cid,array $state): void {
    $json=json_encode($state,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    if(strlen($json)>100000)throw new RuntimeException('ARIEL_STATE_LIMIT');
    $q=$db->prepare('INSERT INTO numi_ariel_consultations(account_id,consultation_id,state_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE state_json=VALUES(state_json)');
    $q->execute([$accountId,$cid,$json]);
}
function arielHistory(PDO $db,string $accountId): array {
    $q=$db->prepare('SELECT consultation_id,state_json FROM numi_ariel_consultations WHERE account_id=? ORDER BY updated_at DESC LIMIT 20');$q->execute([$accountId]);
    $rows=[];foreach($q->fetchAll() as $row){$s=json_decode($row['state_json'],true,32,JSON_THROW_ON_ERROR);$rows[]=['id'=>$row['consultation_id'],'step'=>(int)($s['step']??0),'turns'=>$s['turns']??[],'context'=>$s['context']??null];}
    return $rows;
}
function arielResource(string $cid,int $step): string {return 'ariel:'.$cid.':'.$step;}
function arielReady(PDO $db,string $accountId,string $resource): bool {
    if(!preg_match('/\Aariel:([a-f0-9]{32}):(10|[1-9])\z/D',$resource,$m))return false;
    $s=arielState($db,$accountId,$m[1]);
    return (int)($s['step']??0)===(int)$m[2]-1 && ($s['prepared']['resource']??'')===$resource
      && is_string($s['prepared']['answer']??null) && mb_strlen($s['prepared']['answer'])>=30;
}
/** Only this endpoint can set the internal context. Generic checkout cannot sell this product. */
function arielPurchase(PDO $db,array $account,string $cid,int $step,int $expected,int $bonus): array {
    $accountId=(string)$account['id'];$resource=arielResource($cid,$step);
    if(!arielReady($db,$accountId,$resource))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $already=naRealWalletHasAccess($db,$account,'ariel_question',$resource);
    if($already){
        $q=$db->prepare("SELECT e.id FROM numi_entitlements e JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
          WHERE e.account_id=? AND e.product_code='ariel_question' AND e.resource_id=? AND e.status='active'
          AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP()) AND o.status='paid' AND o.verified_at IS NOT NULL
          AND o.provider IN ('real_wallet','referral_bonus') LIMIT 1");
        $q->execute([$accountId,$resource]);$entitlement=$q->fetchColumn();
        if(!$entitlement)throw new RuntimeException('REAL_MATERIAL_NOT_READY');
        return ['already_purchased'=>true,'entitlement_id'=>$entitlement,'balance_kopeks'=>naRealWalletBalance($db,$accountId)];
    }
    $plan=arielPlan($db,$accountId);$price=arielPrice($plan);
    if(!$already&&$expected!==$price)throw new RuntimeException('REAL_PRICE_CHANGED');
    if(!$already&&($bonus<0||$bonus>$price))throw new RuntimeException('REAL_PRICE_CHANGED');
    if(!$already&&($bonus>nrAvailable($db,$accountId)||$price-$bonus>naRealWalletBalance($db,$accountId)))throw new RuntimeException('REAL_INSUFFICIENT_BALANCE');
    $GLOBALS['numi_ariel_internal']=['account'=>$accountId,'db'=>$db,'expected'=>$expected];
    try{
        $input=['product_code'=>'ariel_question','consultation_id'=>$cid,'ariel_step'=>$step,'use_bonus'=>$bonus>0,'expected_bonus_kopeks'=>$bonus];
        return naRealWalletBuy($db,$account,naRealWalletConfig(),$input,'ariel-'.$cid.'-'.$step,
          static fn(array $item):bool=>($item['product_code']??'')==='ariel_question'&&arielReady($db,$accountId,(string)$item['resource_id']),$expected);
    }finally{unset($GLOBALS['numi_ariel_internal']);}
}

// Server-only payment adapter for the existing consultation. No generation here.
require_once __DIR__.'/wallet-real.php';

function nsSaleEnabled(): bool {
    $marker=__DIR__.'/ariel-sales-enabled';
    return is_file($marker)&&trim((string)file_get_contents($marker))==='ariel-v1';
}
function nsSaleTariff(PDO $db,array $account): array {
    $q=$db->prepare("SELECT o.amount_kopeks FROM numi_entitlements e
        JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
        WHERE e.account_id=? AND e.product_code='club_month' AND e.resource_id='club'
          AND e.status='active' AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP())
          AND o.product_code='club_month' AND o.status='paid' AND o.verified_at IS NOT NULL
          AND o.provider IN ('real_wallet','real_subscription','referral_bonus')
        ORDER BY o.verified_at DESC,o.id DESC LIMIT 1");
    $q->execute([$account['id']]);$v=$q->fetchColumn();
    $plan=match($v===false?0:(int)$v){100=>'day',49000=>'month',99000=>'max',default=>'none'};
    // Existing verified legacy or gift Club access receives the ordinary Club
    // price, but not bonus eligibility of the explicitly paid monthly plans.
    if($plan==='none'&&naRealWalletHasAccess($db,$account,'club_month','club'))$plan='legacy';
    $price=match($plan){'max'=>4900,'day','month','legacy'=>4900,default=>10000};
    return ['plan'=>$plan,'price_kopeks'=>$price,'bonus_allowed'=>true];
}
function nsSaleQuote(PDO $db,array $account): array {
    $t=nsSaleTariff($db,$account);
    $bonus=$t['bonus_allowed']?min($t['price_kopeks'],nrAvailable($db,(string)$account['id'])):0;
    $state=nbBonusState($db,(string)$account['id']);
    $remaining=max(0,(int)($state['daily_bonus_limit_kopeks']??0)-(int)($state['daily_bonus_used_kopeks']??0));
    $limited=$t['bonus_allowed']&&($state['active']??false)===true&&($state['daily_bonus_limit_kopeks']??null)===10000
        &&$remaining<min($t['price_kopeks'],(int)($state['balance_kopeks']??0))
        &&$bonus<min($t['price_kopeks'],(int)($state['balance_kopeks']??0))&&nrQualified($db,(string)$account['id']);
    return $t+['bonus_kopeks'=>$bonus,'cash_kopeks'=>$t['price_kopeks']-$bonus,
        'balance_kopeks'=>naRealWalletBalance($db,$account['id']),'daily_bonus_limited'=>$limited];
}
function nsSaleResource(string $account,string $cid,int $step): string {
    if(!preg_match('/\A[a-f0-9]{32}\z/D',$cid)||$step<1||$step>10)throw new InvalidArgumentException('INVALID_CONSULTATION');
    return 'ariel:'.hash('sha256',$account."\0".$cid).':'.$step;
}
function nsSaleKey(string $resource): string {return 'ariel-'.substr(hash('sha256',$resource),0,56);}
function nsSaleResolve(PDO $db,array $account,string $resource): array {
    if(!preg_match('/\Aariel:[a-f0-9]{64}:(?:[1-9]|10)\z/D',$resource))throw new InvalidArgumentException('INVALID_CONSULTATION');
    $t=nsSaleQuote($db,$account);
    return ['item'=>['product_code'=>'ariel_question','resource_id'=>$resource,'kind'=>'question',
        'price_kopeks'=>$t['price_kopeks'],'currency'=>'RUB','club_active'=>$t['plan']!=='none',
        'member_included'=>false,'availability'=>'FULFILLMENT_NOT_CONNECTED'],
        'input'=>['product_code'=>'ariel_question','use_bonus'=>$t['bonus_kopeks']>0,
        'expected_bonus_kopeks'=>$t['bonus_kopeks']]];
}
// A paid receipt is looked up only by authenticated account, resource and stable
// request key. It is not inferred from a browser success flag or wallet balance.
function nsSaleReceipt(PDO $db,array $account,string $resource): ?array {
    $q=$db->prepare("SELECT s.product_code,s.resource_id,s.kopeks,o.status,o.verified_at,
        COALESCE(d.bonus_kopeks,0) AS bonus_kopeks
        FROM numi_real_wallet_spends s JOIN numi_orders o ON o.id=s.order_id AND o.account_id=s.account_id
        LEFT JOIN numi_referral_redemptions d ON d.order_id=o.id AND d.account_id=o.account_id
        WHERE s.account_id=? AND s.request_key=? LIMIT 1");
    $q->execute([$account['id'],nsSaleKey($resource)]);$row=$q->fetch();
    if(!$row)return null;
    if($row['product_code']!=='ariel_question'||$row['resource_id']!==$resource||
       $row['status']!=='paid'||!$row['verified_at'])throw new RuntimeException('REAL_REQUEST_KEY_REUSED');
    $cash=(int)$row['kopeks'];$bonus=(int)$row['bonus_kopeks'];
    return ['cash_kopeks'=>$cash,'bonus_kopeks'=>$bonus,'gross_kopeks'=>$cash+$bonus];
}
function nsSalePurchase(PDO $db,array $account,array $config,string $resource,int $maximum,callable $ready): array {
    if(!in_array($maximum,[2900,4900,10000],true))throw new InvalidArgumentException('REAL_PRICE_CHANGED');
    if(!$ready())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    if(($existing=nsSaleReceipt($db,$account,$resource))!==null)return $existing;
    $resolve=static fn(PDO $db,array $account,array $ignored):array=>nsSaleResolve($db,$account,$resource);
    $material=static fn(array $item):bool=>$item['resource_id']===$resource&&$item['product_code']==='ariel_question'&&$ready();
    naRealWalletBuy($db,$account,$config,['product_code'=>'ariel_question'],nsSaleKey($resource),$material,$maximum,$resolve);
    $receipt=nsSaleReceipt($db,$account,$resource);
    if($receipt===null)throw new RuntimeException('ARIEL_RECEIPT_UNAVAILABLE');
    return $receipt;
}

// One private, recoverable current dialogue per account. File lock serializes
// tabs/devices; a durable pending answer is written before the wallet transaction.
// The wallet's unique request key makes crash recovery idempotent.
final class NsSaleJournal {
    private string $path;
    private $lock;
    public array $record;
    public function __construct(string $account,?string $directory=null) {
        $directory=$directory??__DIR__.'/ariel-paid-state';
        if(!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory))throw new RuntimeException('ARIEL_STORAGE_UNAVAILABLE');
        if(is_link($directory)||!is_dir($directory)||!@chmod($directory,0700))throw new RuntimeException('ARIEL_STORAGE_UNAVAILABLE');
        $this->path=$directory.'/'.hash('sha256',$account).'.json';
        $mask=umask(0077);
        try{$this->lock=fopen($this->path.'.lock','c');}finally{umask($mask);}
        if(!$this->lock||!flock($this->lock,LOCK_EX|LOCK_NB))throw new RuntimeException('ARIEL_BUSY');
        $this->record=['cid'=>null,'state'=>self::emptyState(),'last'=>null,'pending'=>null];
        if(is_file($this->path)){
            if(is_link($this->path)||filesize($this->path)>300000)throw new RuntimeException('ARIEL_STORAGE_INVALID');
            $old=json_decode((string)file_get_contents($this->path),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($old)||!isset($old['state']['step'])||!array_key_exists('pending',$old))throw new RuntimeException('ARIEL_STORAGE_INVALID');
            $this->record=$old;
        }
    }
    public static function emptyState(): array {
        return ['step'=>0,'mode'=>'normal','cleared'=>false,'cleared_hash'=>'','pending_hash'=>''];
    }
    public function write(array $record): void {
        $blob=json_encode($record,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(strlen($blob)>300000)throw new RuntimeException('ARIEL_STORAGE_INVALID');
        $tmp=$this->path.'.'.bin2hex(random_bytes(6)).'.tmp';
        $mask=umask(0077);
        try {
            $f=fopen($tmp,'xb');
            if(!$f)throw new RuntimeException('ARIEL_STORAGE_UNAVAILABLE');
            try {
                if(fwrite($f,$blob)!==strlen($blob)||!fflush($f))throw new RuntimeException('ARIEL_STORAGE_UNAVAILABLE');
                if(function_exists('fsync')&&!fsync($f))throw new RuntimeException('ARIEL_STORAGE_UNAVAILABLE');
            }finally{fclose($f);}
            if(!chmod($tmp,0600)||!rename($tmp,$this->path))throw new RuntimeException('ARIEL_STORAGE_UNAVAILABLE');
            $this->record=$record;
        }finally{umask($mask);if(is_file($tmp))@unlink($tmp);}
    }
    public function __destruct(){if(is_resource($this->lock)){flock($this->lock,LOCK_UN);fclose($this->lock);}}
}
function nsSaleSnapshot(string $resource,int $step,string $situation,string $question,string $answer): void {
    require_once __DIR__.'/question-repeat.php';
    $subject=preg_replace('/\\s+/u',' ',trim($situation));
    $subject=is_string($subject)&&$subject!==''?mb_substr($subject,0,65):'Твоя ситуация';
    $material=['title'=>'Ариэль · '.$subject.' · шаг '.$step,
        'sections'=>[
            ['title'=>'Твой вопрос','paragraphs'=>[trim($question)]],
            ['title'=>'Ответ Ариэль','paragraphs'=>[trim($answer)]]
        ],'links'=>[],'pdf_available'=>false];
    if(trim($question)===''||trim($answer)==='')throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    naRepeatSave('ariel_question',$resource,$material);
}
function nsSaleBackfillCurrent(PDO $db,array $account): void {
    $journal=new NsSaleJournal((string)$account['id']);
    $record=$journal->record;$cid=$record['cid']??null;
    $state=$record['state']??[];$context=$state['context']??[];
    if(!is_string($cid)||!preg_match('/\\A[a-f0-9]{32}\\z/D',$cid)||!is_array($context))return;
    $situation=$context['situation']??null;$first=$context['first_answer']??null;
    if(!is_string($situation)||!is_string($first))return;
    $answers=[['question'=>$situation,'answer'=>$first]];
    foreach(($context['history']??[]) as $part)if(is_array($part))$answers[]=$part;
    $count=min(10,(int)($state['step']??0),count($answers));
    for($i=1;$i<=$count;$i++){
        $resource=nsSaleResource((string)$account['id'],$cid,$i);
        if(!naRealWalletHasAccess($db,$account,'ariel_question',$resource))continue;
        $part=$answers[$i-1];
        if(!is_string($part['question']??null)||!is_string($part['answer']??null))continue;
        nsSaleSnapshot($resource,$i,$situation,$part['question'],$part['answer']);
    }
}
function nsSaleCommitPending(NsSaleJournal $journal,array $receipt): array {
    $r=$journal->record;$p=$r['pending'];
    if(!is_array($p))throw new RuntimeException('ARIEL_STORAGE_INVALID');
    $response=$p['response']+['payment'=>$receipt,'test'=>false];
    $response['test']=false;
    $r['state']=$p['state'];
    $r['last']=['id'=>$p['id'],'hash'=>$p['hash'],'response'=>$response,'request'=>$p['request']];
    $r['pending']=null;$journal->write($r);
    return $response;
}
function nsSaleRecover(PDO $db,array $account,NsSaleJournal $journal): void {
    $p=$journal->record['pending'];
    if($p===null)return;
    $receipt=nsSaleReceipt($db,$account,$p['resource']);
    if($receipt!==null){nsSaleCommitPending($journal,$receipt);return;}
    // No wallet spend exists under the account lock; do not charge on resume.
    $r=$journal->record;$r['pending']=null;$journal->write($r);
}
function nsSaleResume(PDO $db,array $account,NsSaleJournal $journal): array {
    nsSaleRecover($db,$account,$journal);
    $r=$journal->record;
    return ['ok'=>true,'cid'=>$r['cid'],'state'=>$r['state'],'last'=>$r['last'],'offer'=>nsSaleQuote($db,$account)];
}
function nsSaleBegin(PDO $db,array $account,array $body,string $cid): array {
    $id=$body['request_id']??null;$step=$body['expected_step']??null;$maximum=$body['maximum_price_kopeks']??null;
    if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/D',$id)||!is_int($step)||$step<0||$step>10||
       !is_int($maximum)||!in_array($maximum,[2900,4900,10000],true))throw new InvalidArgumentException('INVALID_SALE_REQUEST');
    $journal=new NsSaleJournal((string)$account['id']);
    $hash=hash('sha256',json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    nsSaleRecover($db,$account,$journal);
    $r=$journal->record;
    if($r['cid']!==$cid){
        if($step!==0||($r['cid']!==null&&(($body['new_dialogue']??false)!==true||($body['previous_cid']??null)!==$r['cid']||($body['previous_request_id']??null)!==($r['last']['id']??null))))throw new RuntimeException('STALE_CONSULTATION');
        $r=['cid'=>$cid,'state'=>NsSaleJournal::emptyState(),'last'=>null,'pending'=>null];
        $journal->write($r);
    }
    if(($r['last']['id']??null)===$id){
        if(!hash_equals($r['last']['hash'],$hash))throw new InvalidArgumentException('REAL_REQUEST_KEY_REUSED');
        return ['replay'=>$r['last']['response']];
    }
    if($r['state']['step']!==$step)throw new RuntimeException('STALE_CONSULTATION');
    return ['journal'=>$journal,'db'=>$db,'account'=>$account,'request'=>$body,'id'=>$id,'hash'=>$hash,
        'state'=>$r['state'],'maximum'=>$maximum];
}
function nsSaleSaveFree(array $ctx,array $response,array $state): array {
    $journal=$ctx['journal'];$r=$journal->record;
    $response['test']=false;$response['payment']=['cash_kopeks'=>0,'bonus_kopeks'=>0,'gross_kopeks'=>0];
    $r['state']=$state;$r['last']=['id'=>$ctx['id'],'hash'=>$ctx['hash'],'response'=>$response,'request'=>$ctx['request']];
    $journal->write($r);return $response;
}
function nsSaleFinish(array $ctx,array $response,bool $shortFallback): array {
    $journal=$ctx['journal'];$r=$journal->record;$old=$r['state'];$state=$ctx['state'];
    $kind=$response['kind']??'';
    if(in_array($kind,['safety_check','safety_stop','date','clarify'],true)){
        if($state['step']!==$old['step'])throw new RuntimeException('ARIEL_FREE_STEP_CHANGED');
        return nsSaleSaveFree($ctx,$response,$state);
    }
    if($kind!=='answer')throw new RuntimeException('ARIEL_RESPONSE_INVALID');
    if($shortFallback){
        // Only the specifically flagged short server template is free; a short
        // real Gemini answer does not become free merely by its length.
        foreach(['mode','cleared','cleared_hash','pending_hash','risk_topic'] as $k)
            if(array_key_exists($k,$state))$old[$k]=$state[$k];
        $response['step']=$old['step'];$response['free_retry']=true;
        return nsSaleSaveFree($ctx,$response,$old);
    }
    if($state['step']!==$old['step']+1||($response['step']??null)!==$state['step']||
       !is_string($response['answer']??null)||trim($response['answer'])==='')throw new RuntimeException('ARIEL_RESPONSE_INVALID');
    $resource=nsSaleResource((string)$ctx['account']['id'],$r['cid'],$state['step']);
    $question=$ctx['request']['followup']??$ctx['request']['situation']??'';
    $situation=$ctx['request']['situation']??$question;
    nsSaleSnapshot($resource,$state['step'],(string)$situation,(string)$question,(string)$response['answer']);
    $r['pending']=['resource'=>$resource,'id'=>$ctx['id'],'hash'=>$ctx['hash'],'request'=>$ctx['request'],'response'=>$response,'state'=>$state];
    $journal->write($r);
    // Re-read durable pending record on the actual locked journal; never charge
    // an answer that has not already been durably saved.
    $ready=static fn():bool=>($journal->record['pending']['resource']??null)===$resource&&
        ($journal->record['pending']['response']['answer']??null)===$response['answer'];
    try{
        $receipt=nsSalePurchase($ctx['db'],$ctx['account'],naRealWalletConfig(),$resource,$ctx['maximum'],$ready);
    }catch(Throwable $e){
        // Unknown/ambiguous DB failure leaves the pending record recoverable.
        $receipt=nsSaleReceipt($ctx['db'],$ctx['account'],$resource);
        if($receipt===null){
            $r=$journal->record;$r['pending']=null;$journal->write($r);throw $e;
        }
    }
    return nsSaleCommitPending($journal,$receipt);
}
