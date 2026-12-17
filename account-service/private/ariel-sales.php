<?php
declare(strict_types=1);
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
    $price=match($plan){'max'=>2900,'day','month','legacy'=>4900,default=>10000};
    return ['plan'=>$plan,'price_kopeks'=>$price,'bonus_allowed'=>in_array($plan,['month','max'],true)];
}
function nsSaleQuote(PDO $db,array $account): array {
    $t=nsSaleTariff($db,$account);
    $bonus=$t['bonus_allowed']?min($t['price_kopeks'],nrAvailable($db,(string)$account['id'])):0;
    return $t+['bonus_kopeks'=>$bonus,'cash_kopeks'=>$t['price_kopeks']-$bonus,
        'balance_kopeks'=>naRealWalletBalance($db,$account['id'])];
}
function nsSaleResource(string $account,string $cid,int $step): string {
    if(!preg_match('/\A[a-f0-9]{32}\z/D',$cid)||$step<1||$step>10)throw new InvalidArgumentException('INVALID_CONSULTATION');
    return 'ariel:'.hash('sha256',$account."\0".$cid).':'.$step;
}
function nsSaleKey(string $resource): string {return 'ariel-'.substr(hash('sha256',$resource),0,56);}
function nsSaleResolve(PDO $db,array $account,string $resource): array {
    if(!preg_match('/\Aariel:[a-f0-9]{64}:(?:[1-9]|10)\z/D',$resource))throw new InvalidArgumentException('INVALID_CONSULTATION');
    $t=nsSaleQuote($db,$account);
    return ['item'=>['product_code'=>'moment_question','resource_id'=>$resource,'kind'=>'question',
        'price_kopeks'=>$t['price_kopeks'],'currency'=>'RUB','club_active'=>$t['plan']!=='none',
        'member_included'=>false,'availability'=>'FULFILLMENT_NOT_CONNECTED'],
        'input'=>['product_code'=>'moment_question','use_bonus'=>$t['bonus_kopeks']>0,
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
    if($row['product_code']!=='moment_question'||$row['resource_id']!==$resource||
       $row['status']!=='paid'||!$row['verified_at'])throw new RuntimeException('REAL_REQUEST_KEY_REUSED');
    $cash=(int)$row['kopeks'];$bonus=(int)$row['bonus_kopeks'];
    return ['cash_kopeks'=>$cash,'bonus_kopeks'=>$bonus,'gross_kopeks'=>$cash+$bonus];
}
function nsSalePurchase(PDO $db,array $account,array $config,string $resource,int $maximum,callable $ready): array {
    if(!in_array($maximum,[2900,4900,10000],true))throw new InvalidArgumentException('REAL_PRICE_CHANGED');
    if(!$ready())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    if(($existing=nsSaleReceipt($db,$account,$resource))!==null)return $existing;
    $resolve=static fn(PDO $db,array $account,array $ignored):array=>nsSaleResolve($db,$account,$resource);
    $material=static fn(array $item):bool=>$item['resource_id']===$resource&&$item['product_code']==='moment_question'&&$ready();
    naRealWalletBuy($db,$account,$config,['product_code'=>'moment_question'],nsSaleKey($resource),$material,$maximum,$resolve);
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
