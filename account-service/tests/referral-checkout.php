<?php
declare(strict_types=1);
if(($argv[1]??'')==='--concurrent'){
    require __DIR__.'/../private/core.php';require __DIR__.'/../private/wallet-real.php';
    $v=json_decode(base64_decode($argv[2]),true,32,JSON_THROW_ON_ERROR);
    $db=new PDO(getenv('NUMI_TEST_MYSQL_DSN'),getenv('NUMI_TEST_MYSQL_USER'),getenv('NUMI_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    try{$r=naRealWalletBuy($db,$v['account'],$v['config'],$v['item'],$v['key'],static fn()=>true,1000);echo json_encode(['ok'=>true,'id'=>$r['entitlement_id']]);}
    catch(Throwable $e){echo json_encode(['error'=>$e->getMessage()]);}
    exit;
}
// Disposable MySQL only. Reuse full existing money/subscription regression suite first.
require __DIR__.'/real-wallet.php';
require_once __DIR__.'/../private/fulfillment.php';
foreach(explode(';',preg_replace('/^--[^\n]*$/m','',file_get_contents(__DIR__.'/../referrals-schema.sql'))) as $sql)
    if(trim($sql)!=='')$db->exec($sql);
$flags=[__DIR__.'/../private/referrals-preview.enabled',__DIR__.'/../private/referrals-discounts.enabled'];
foreach($flags as $flag){if(is_file($flag))throw new RuntimeException('FIXTURE_REQUIRES_DISABLED_FLAGS');touch($flag);}
try{
    $id=naUuid();$account=['id'=>$id];
    $db->prepare('INSERT INTO numi_accounts(id,email,email_verified_at) VALUES(?,?,UTC_TIMESTAMP())')->execute([$id,'referral-checkout@example.test']);
    $db->prepare("INSERT INTO numi_orders(id,account_id,product_code,resource_id,amount_kopeks,provider,status,verified_at) VALUES(?,?,'club_month','club',49000,'real_wallet','paid',UTC_TIMESTAMP())")->execute([naUuid(),$id]);
    $db->prepare("INSERT INTO numi_referral_pilot_grants VALUES('synthetic-checkout',?,100000,UTC_TIMESTAMP())")->execute([$id]);
    assertReal(!nrOwnerPilotAllowed($db,$id),'ordinary verified email cannot receive owner grant');
    expectReal(fn()=>nrOwnerPilotGrant($db,$id),'REF_PILOT_NOT_ALLOWED');
    $top=naRealWalletTopupIntent($db,$account,$good,100,'referral-fixture-topup-0001','receipt@example.test');
    $stmt=$db->prepare('SELECT * FROM numi_real_wallet_topups WHERE id=?');$stmt->execute([$top['topup_id']]);$toprow=$stmt->fetch();
    $payment=$pay;$payment['id']='referral-fixture-provider';$payment['amount']['value']='100.00';$payment['metadata']['numi_real_wallet_topup']=$top['topup_id'];
    naRealWalletAttachVerifiedProvider($db,$toprow,$payment,$good);$stmt->execute([$top['topup_id']]);
    naRealWalletApplyVerifiedPayment($db,$stmt->fetch(),$payment,$good);
    $item=['product_code'=>'redflag_question','category'=>'money','question_id'=>'generosity','birth_date'=>'1986-09-09'];
    $regular=naRealWalletBuy($db,$account,$good,$item,'ref-ordinary-purchase-0001',$ready,2000);
    assertReal($regular['price_kopeks']===2000&&nrRedemptionBalance($db,$id)===100000,'ordinary payment unchanged');
    $item['birth_date']='1986-09-10';$item['use_bonus']=true;$item['expected_bonus_kopeks']=1000;
    $mixed=naRealWalletBuy($db,$account,$good,$item,'ref-mixed-purchase-0001',$ready,2000);
    assertReal($mixed['price_kopeks']===1000&&$mixed['bonus_kopeks']===1000&&$mixed['gross_kopeks']===2000,'partial discount');
    $receipt=$db->prepare('SELECT r.kopeks FROM numi_real_wallet_receipt_sources r JOIN numi_real_wallet_spends s ON s.id=r.spend_id WHERE s.entitlement_id=?');$receipt->execute([$mixed['entitlement_id']]);
    assertReal((int)$receipt->fetchColumn()===1000,'receipt uses only discounted cash price');
    $item['birth_date']='1986-09-11';$item['expected_bonus_kopeks']=2000;
    $ledger=(int)$db->query('SELECT COUNT(*) FROM numi_real_wallet_ledger')->fetchColumn();
    $events=(int)$db->query('SELECT COUNT(*) FROM numi_real_wallet_fiscal_events')->fetchColumn();
    $free=naRealWalletBuy($db,$account,$good,$item,'ref-free-purchase-0001',$ready,2000);
    assertReal($free['price_kopeks']===0&&$free['balance_kopeks']===7000,'100 percent discount no cash debit');
    assertReal((int)$db->query('SELECT COUNT(*) FROM numi_real_wallet_ledger')->fetchColumn()===$ledger,'no fake cash ledger');
    assertReal((int)$db->query('SELECT COUNT(*) FROM numi_real_wallet_fiscal_events')->fetchColumn()===$events,'no fake zero receipt');
    $repeat=naRealWalletBuy($db,$account,$good,$item,'ref-free-purchase-0001',$ready,2000);
    assertReal($repeat['entitlement_id']===$free['entitlement_id']&&nrRedemptionBalance($db,$id)===97000,'idempotent free checkout');
    $resource=naCatalogResolve($item,false)['resource_id'];
    assertReal(naRealWalletHasAccess($db,$account,'redflag_question',$resource),'discounted answer accessible');
    assertReal(naMaterialEntitlement($db,$account,$free['entitlement_id'])!==null,'saved materials use discounted entitlement');
    assertReal(naMaterialEntitlement($db,['id'=>$accountA],$free['entitlement_id'])===null,'other account cannot read material');
    $item['birth_date']='1986-09-12';$item['expected_bonus_kopeks']=2001;
    expectReal(fn()=>naRealWalletBuy($db,$account,$good,$item,'ref-invalid-purchase-0001',$ready,2000),'REF_BAD_SPLIT');
    $item['expected_bonus_kopeks']=2000;
    expectReal(fn()=>naRealWalletBuy($db,$account,$good,$item,'ref-failed-generation-001',static fn()=>false,2000),'REAL_MATERIAL_NOT_READY');
    assertReal(nrRedemptionBalance($db,$id)===97000,'unavailable material does not consume bonus');
    $club=['product_code'=>'club_month','use_bonus'=>true,'expected_bonus_kopeks'=>49000];
    // A previous saved card must not survive a manual bonus subscription.
    $db->prepare("INSERT INTO numi_subscription_settings(account_id,product_code,auto_renew,payment_method_id,receipt_email)
        VALUES(?,'club_month',1,'synthetic-previous-card','test@example.test')
        ON DUPLICATE KEY UPDATE auto_renew=1,payment_method_id='synthetic-previous-card',cancelled_at=NULL")
        ->execute([$id]);
    $assertNoRenewalAfterExpiry=function(string $label)use($db,$id,$subConfig):void{
        $periods=$db->prepare("SELECT id,expires_at FROM numi_entitlements WHERE account_id=? AND product_code='club_month'");
        $periods->execute([$id]);$saved=$periods->fetchAll(PDO::FETCH_ASSOC);
        $count=(int)$db->query("SELECT COUNT(*) FROM numi_orders WHERE provider='real_subscription'")->fetchColumn();
        try{
            $db->prepare("UPDATE numi_entitlements SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) WHERE account_id=? AND product_code='club_month'")->execute([$id]);
            assertReal(naLiveSubscriptionRenewIntent($db,$subConfig,$id,'club_month')===null,$label.' cannot initiate automatic renewal');
            assertReal((int)$db->query("SELECT COUNT(*) FROM numi_orders WHERE provider='real_subscription'")->fetchColumn()===$count,$label.' creates no card-charge order');
        }finally{
            $restore=$db->prepare('UPDATE numi_entitlements SET expires_at=? WHERE id=?');
            foreach($saved as $row)$restore->execute([$row['expires_at'],$row['id']]);
        }
    };
    $firstClub=naRealWalletBuy($db,$account,$good,$club,'ref-club-free-first-0001',$ready,49000);
    assertReal(naRealWalletHasAccess($db,$account,'club_month','club'),'bonus club grants access');
    $assertNoRenewalAfterExpiry('fully bonus-paid Club');
    $before=new DateTimeImmutable($firstClub['expires_at']);
    $club['expected_bonus_kopeks']=48000;
    $nextClub=naRealWalletBuy($db,$account,$good,$club,'ref-club-mixed-next-0001',$ready,49000);
    assertReal(new DateTimeImmutable($nextClub['expires_at'])>$before&&$nextClub['price_kopeks']===1000,'renewal extends existing bonus period');
    $st=$db->prepare("SELECT auto_renew,payment_method_id FROM numi_subscription_settings WHERE account_id=? AND product_code='club_month'");$st->execute([$id]);$settings=$st->fetch();
    assertReal((int)$settings['auto_renew']===0&&$settings['payment_method_id']===null,'bonus subscription no autocharge');
    $assertNoRenewalAfterExpiry('mixed manual Club');
    echo "BONUS_AND_MIXED_CLUB_NEVER_AUTOCHARGE_AFTER_EXPIRY_PASS\n";
    $item['expected_bonus_kopeks']=1000;
    expectReal(fn()=>naRealWalletBuy($db,$account,$good,$item,'ref-stale-quote-0001',$ready,1000),'REAL_PRICE_CHANGED');
    assertReal(nrRedemptionBalance($db,$id)===0,'no overspend');
    $stats=nrOwnerBonusReport($db,'2000-01-01','2099-01-01');
    assertReal($stats['spent_kopeks']===100000&&$stats['bonus_only_orders']===2&&$stats['mixed_orders']===2,'analytics count discounts and purchases');
    assertReal($stats['mixed_cash_kopeks']===2000&&$stats['pilot_granted_kopeks']===100000,'analytics cash and synthetic grants separated');
    $db->beginTransaction();
    $db->prepare('SELECT id FROM numi_accounts WHERE id=? FOR UPDATE')->execute([$id]);
    $db->prepare("UPDATE numi_orders o JOIN numi_entitlements e ON e.order_id=o.id SET o.status='refunded',e.status='revoked' WHERE e.id=?")->execute([$free['entitlement_id']]);
    $db->commit();
    assertReal(nrRedemptionBalance($db,$id)===2000&&!naRealWalletHasAccess($db,$account,'redflag_question',$resource),'refund returns bonus and revokes access');
    // Two real PDO processes contend for the same locked account.
    $race=function(array $items,array $keys)use($db,$id,$account,$good):array{
        $db->beginTransaction();$db->prepare('SELECT id FROM numi_accounts WHERE id=? FOR UPDATE')->execute([$id]);
        $children=[];
        foreach($items as $i=>$one){
            $payload=base64_encode(json_encode(['account'=>$account,'config'=>$good,'item'=>$one,'key'=>$keys[$i]]));
            $proc=proc_open([PHP_BINARY,__FILE__,'--concurrent',$payload],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if(!is_resource($proc))throw new RuntimeException('CONCURRENT_PROCESS_FAILED');
            fclose($pipes[0]);$children[]=[$proc,$pipes];
        }
        usleep(250000);$db->commit();$out=[];
        foreach($children as [$proc,$pipes]){
            $out[]=json_decode(stream_get_contents($pipes[1]),true,32,JSON_THROW_ON_ERROR);
            $err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            assertReal(proc_close($proc)===0&&$err==='','concurrent process clean');
        }
        return $out;
    };
    $item['birth_date']='1986-09-20';$item['expected_bonus_kopeks']=1000;
    $same=$race([$item,$item],['ref-concurrent-same-0001','ref-concurrent-same-0001']);
    assertReal(($same[0]['id']??null)!==null&&$same[0]['id']===($same[1]['id']??null)&&nrRedemptionBalance($db,$id)===1000,'concurrent same key debits once');
    $second=$item;$second['birth_date']='1986-09-21';$third=$item;$third['birth_date']='1986-09-22';
    $different=$race([$second,$third],['ref-concurrent-two-0001','ref-concurrent-two-0002']);
    assertReal(count(array_filter($different,fn($r)=>($r['ok']??false)))===1&&nrRedemptionBalance($db,$id)===0,'concurrent different keys cannot overspend');
    echo "REFERRAL_CONCURRENT_IDEMPOTENCY_AND_OVERSPEND_PASS\n";
    unlink($flags[1]);clearstatcache();
    assertReal(nrAvailable($db,$id)===0,'discount kill switch');
    assertReal(naRealWalletHasAccess($db,$account,'club_month','club'),'kill switch preserves existing subscription');
    $item['birth_date']='1986-09-23';
    expectReal(fn()=>naRealWalletBuy($db,$account,$good,$item,'ref-disabled-purchase-001',$ready,1000),'REAL_PRICE_CHANGED');
    naRealWalletInvariant($db,$id);
    echo "REFERRAL_CHECKOUT_CASH_MIXED_FREE_ACCESS_RENEWAL_REFUND_ANALYTICS_PASS\n";
}finally{foreach($flags as $flag)if(is_file($flag))unlink($flag);}
