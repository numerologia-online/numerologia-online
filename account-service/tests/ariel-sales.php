<?php
declare(strict_types=1);
// Only synthetic localhost database, never production balances or real provider calls.
$dsn=getenv('NUMI_TEST_MYSQL_DSN');
if($dsn!=='mysql:host=127.0.0.1;port=3306;dbname=numi_ariel_fixture;charset=utf8mb4')throw new RuntimeException('FIXTURE_DSN_REQUIRED');
require_once __DIR__.'/../private/core.php';
require_once __DIR__.'/../private/ariel-sales.php';
$db=new PDO($dsn,'root','test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("SET time_zone='+00:00'");
$db->exec("CREATE TABLE numi_accounts(id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,email VARCHAR(191),email_verified_at DATETIME) ENGINE=InnoDB");
$db->exec("CREATE TABLE numi_orders(id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,product_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 resource_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,amount_kopeks INT UNSIGNED NOT NULL,currency CHAR(3) DEFAULT 'RUB',
 provider VARCHAR(50),provider_payment_id VARCHAR(191),status ENUM('pending','paid','refunded','cancelled') DEFAULT 'pending',
 verified_at DATETIME,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$db->exec("CREATE TABLE numi_entitlements(id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 account_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,order_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 product_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,resource_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('active','revoked') DEFAULT 'active',expires_at DATETIME,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$db->exec("CREATE TABLE numi_referral_pilot_grants(grant_key VARCHAR(191) PRIMARY KEY,account_id CHAR(36),bonus_kopeks BIGINT,created_at DATETIME) ENGINE=InnoDB");
$db->exec("CREATE TABLE numi_referral_rewards(order_id CHAR(36),invitee_id CHAR(36),amount_kopeks INT,reward_kopeks INT,release_at DATETIME) ENGINE=InnoDB");
$db->exec("CREATE TABLE numi_referral_bindings(invitee_id CHAR(36),inviter_id CHAR(36),state VARCHAR(20)) ENGINE=InnoDB");
$db->exec("CREATE TABLE numi_referral_redemptions(order_id CHAR(36) PRIMARY KEY,account_id CHAR(36),gross_kopeks INT,cash_kopeks INT,bonus_kopeks INT,club_price TINYINT,created_at DATETIME) ENGINE=InnoDB");
naRealWalletSchema($db);
$config=['wallet_mode'=>'live','real_wallet_enabled'=>true,'fiscalization_verified'=>true,'refunds_verified'=>true,
 'advance_offset_receipts_verified'=>true,'offset_receipt_worker_verified'=>true,'launch_approved'=>true,'provider_test_mode'=>false,
 'shop_id'=>'1234567','secret_key'=>'live_ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789','recurring_merchant_approved'=>true,
 'subscription_receipts_verified'=>true,'live_recurring_enabled'=>true,'offset_receipt_reviewed'=>true,'offset_receipt_vat_code'=>1,
 'live_club_plans_enabled'=>true];
$private=realpath(__DIR__.'/../private');
if(!str_starts_with($private,'/tmp/'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
$dir=dirname($private).'/numi-wallet-live';if(!is_dir($dir))mkdir($dir,0700,true);
file_put_contents($dir.'/config.local.php','<?php return '.var_export($config,true).';');
touch($private.'/referrals-preview.enabled');touch($private.'/referrals-discounts.enabled');
function verify(bool $ok,string $label): void {if(!$ok)throw new RuntimeException('ARIEL_TEST_FAILED '.$label);echo "PASS ".$label."\n";}
function refuses(callable $fn,string $code): void {try{$fn();}catch(Throwable $e){if($e->getMessage()!==$code)throw $e;echo "PASS refusal ".$code."\n";return;}throw new RuntimeException('EXPECTED_REFUSAL '.$code);}
function fixtureAccount(PDO $db,int $club,int $cash,int $bonus): array {
    $id=naUuid();$a=['id'=>$id];$db->prepare('INSERT INTO numi_accounts(id,email,email_verified_at) VALUES(?,?,UTC_TIMESTAMP())')->execute([$id,$id.'@example.test']);
    if($club){
        $order=naUuid();
        $db->prepare("INSERT INTO numi_orders(id,account_id,product_code,resource_id,amount_kopeks,provider,status,verified_at)
           VALUES(?,?,'club_month','club',?,'real_subscription','paid',UTC_TIMESTAMP())")->execute([$order,$id,$club]);
        $db->prepare("INSERT INTO numi_entitlements(id,account_id,order_id,product_code,resource_id,status,expires_at)
           VALUES(?,?,?,'club_month','club','active',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))")->execute([naUuid(),$id,$order]);
    }
    naRealWalletBalance($db,$id);
    if($cash){
        $top=naUuid();
        $db->prepare('UPDATE numi_real_wallet_balances SET kopeks=? WHERE account_id=?')->execute([$cash,$id]);
        $db->prepare("INSERT INTO numi_real_wallet_topups(id,account_id,request_key,kopeks,receipt_email,provider_payment_id,status,credited_at)
            VALUES(?,?,?,?,?,?,'credited',UTC_TIMESTAMP())")->execute([$top,$id,naUuid(),$cash,'fixture@example.test','mock-'.$top]);
        $db->prepare("INSERT INTO numi_real_wallet_ledger(id,account_id,kind,reference_id,delta_kopeks,balance_after_kopeks)
            VALUES(?,?,'topup',?,?,?)")->execute([naUuid(),$id,$top,$cash,$cash]);
    }
    if($bonus)$db->prepare('INSERT INTO numi_referral_pilot_grants(grant_key,account_id,bonus_kopeks,created_at) VALUES(?,?,?,UTC_TIMESTAMP())')->execute(['fixture-'.$id,$id,$bonus]);
    return $a;
}
function body(string $cid,int $step,int $price): array {
    return ['consultation_id'=>$cid,'request_id'=>bin2hex(random_bytes(16)),'expected_step'=>$step,'maximum_price_kopeks'=>$price,'situation'=>'Синтетический тестовый запрос.'];
}
$ready=static fn()=>true;
verify(!nsSaleEnabled(),'customer gate closed');
verify(function_exists('arielPlan')&&function_exists('arielPurchase'),'legacy catalog compatible');
foreach([[0,10000,7000,10000,0],[100,4900,7000,4900,0],[49000,4900,2000,2900,2000],[99000,2900,200000,0,2900]] as [$club,$price,$bonus,$cashPaid,$bonusPaid]){
    $a=fixtureAccount($db,$club,30000,$bonus);$cid=bin2hex(random_bytes(16));$resource=nsSaleResource($a['id'],$cid,1);
    $offer=nsSaleQuote($db,$a);verify($offer['price_kopeks']===$price&&$offer['cash_kopeks']===$cashPaid&&$offer['bonus_kopeks']===$bonusPaid,'tariff '.$club);
    refuses(fn()=>nsSalePurchase($db,$a,$config,$resource,$price,static fn()=>false),'REAL_MATERIAL_NOT_READY');
    verify(naRealWalletBalance($db,$a['id'])===30000,'failed generation leaves cash untouched '.$club);
    $receipt=nsSalePurchase($db,$a,$config,$resource,$price,$ready);
    verify($receipt===['cash_kopeks'=>$cashPaid,'bonus_kopeks'=>$bonusPaid,'gross_kopeks'=>$price],'actual split '.$club);
    verify(naRealWalletBalance($db,$a['id'])===30000-$cashPaid&&nrRedemptionBalance($db,$a['id'])===$bonus-$bonusPaid,'actual balances '.$club);
    $again=nsSalePurchase($db,$a,$config,$resource,$price,$ready);
    verify($again===$receipt&&naRealWalletBalance($db,$a['id'])===30000-$cashPaid,'idempotent debit '.$club);
    $q=$db->prepare("SELECT COUNT(*) FROM numi_real_wallet_spends WHERE account_id=?");$q->execute([$a['id']]);verify((int)$q->fetchColumn()===1,'single spend '.$club);
    $q=$db->prepare("SELECT COUNT(*) FROM numi_real_wallet_fiscal_events f JOIN numi_real_wallet_spends s ON f.reference_id=s.id WHERE s.account_id=? AND f.kind='advance_offset'");
    $q->execute([$a['id']]);verify((int)$q->fetchColumn()===($cashPaid>0?1:0),'fiscal outbox '.$club);
    naRealWalletInvariant($db,$a['id']);
}
$a=fixtureAccount($db,0,1000,0);$resource=nsSaleResource($a['id'],bin2hex(random_bytes(16)),1);
refuses(fn()=>nsSalePurchase($db,$a,$config,$resource,10000,$ready),'REAL_INSUFFICIENT_BALANCE');
verify(nsSaleReceipt($db,$a,$resource)===null&&naRealWalletBalance($db,$a['id'])===1000,'insufficient funds no debit');
$a=fixtureAccount($db,0,30000,0);$resource=nsSaleResource($a['id'],bin2hex(random_bytes(16)),1);
refuses(fn()=>nsSalePurchase($db,$a,$config,$resource,2900,$ready),'REAL_PRICE_CHANGED');
verify(nsSaleReceipt($db,$a,$resource)===null&&naRealWalletBalance($db,$a['id'])===30000,'expired discount no debit');

// Exercise exactly the journal/response adapter used by the one live endpoint.
$a=fixtureAccount($db,0,30000,0);$cid=bin2hex(random_bytes(16));
$b=body($cid,0,10000);$ctx=nsSaleBegin($db,$a,$b,$cid);$ctx['state']['mode']='check';
$d=nsSaleFinish($ctx,['ok'=>true,'kind'=>'safety_check','answer'=>'Тестовая проверка безопасности.','step'=>0],false);
verify($d['payment']['gross_kopeks']===0&&$d['step']===0,'safety free no step');unset($ctx);
$b=body($cid,0,10000);$ctx=nsSaleBegin($db,$a,$b,$cid);$ctx['state']['mode']='normal';$ctx['state']['cleared']=true;$ctx['state']['step']=1;
$d=nsSaleFinish($ctx,['ok'=>true,'kind'=>'answer','answer'=>'Короткий резервный шаблон.','step'=>1],true);
verify($d['free_retry']===true&&$d['step']===0&&$d['payment']['gross_kopeks']===0,'flagged template free no step');unset($ctx);
$b=body($cid,0,10000);$ctx=nsSaleBegin($db,$a,$b,$cid);$ctx['state']['step']=1;
$ctx['state']['context']=['situation'=>'Тест','first_answer'=>'Полноценный ответ','history'=>[]];
$d=nsSaleFinish($ctx,['ok'=>true,'kind'=>'answer','answer'=>'Полноценный ответ','step'=>1],false);
verify($d['payment']['gross_kopeks']===10000&&$d['step']===1,'ordinary response paid even when short');
unset($ctx);$again=nsSaleBegin($db,$a,$b,$cid);verify($again['replay']===$d&&naRealWalletBalance($db,$a['id'])===20000,'lost HTTP response replay');unset($again);
$j=new NsSaleJournal($a['id']);$r=$j->record;$b2=body($cid,1,10000);$next=$r['state'];$next['step']=2;
$resource=nsSaleResource($a['id'],$cid,2);
$r['pending']=['resource'=>$resource,'id'=>$b2['request_id'],'hash'=>hash('sha256',json_encode($b2,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),
    'request'=>$b2,'response'=>['ok'=>true,'kind'=>'answer','answer'=>'Ответ после обрыва','step'=>2],'state'=>$next];
$j->write($r);nsSalePurchase($db,$a,$config,$resource,10000,$ready);unset($j);
$j=new NsSaleJournal($a['id']);$restored=nsSaleResume($db,$a,$j);
verify($restored['state']['step']===2&&$restored['last']['response']['answer']==='Ответ после обрыва'&&naRealWalletBalance($db,$a['id'])===10000,'crash after debit restores exact answer');
unset($j);
$again=nsSaleBegin($db,$a,$b2,$cid);verify($again['replay']['answer']==='Ответ после обрыва'&&naRealWalletBalance($db,$a['id'])===10000,'crash replay no duplicate charge');
unset($again);
$new=bin2hex(random_bytes(16));$bad=body($new,0,10000)+['new_dialogue'=>true,'previous_cid'=>$cid,'previous_request_id'=>$b['request_id']];
refuses(fn()=>nsSaleBegin($db,$a,$bad,$new),'STALE_CONSULTATION');
$b3=body($cid,2,10000);$ctx=nsSaleBegin($db,$a,$b3,$cid);$ctx['state']['mode']='stopped';
$d=nsSaleFinish($ctx,['ok'=>true,'kind'=>'safety_stop','answer'=>'Тест экстренной остановки','step'=>2],false);
verify($d['step']===2&&$d['payment']['gross_kopeks']===0&&naRealWalletBalance($db,$a['id'])===10000,'emergency stop no debit');
unset($ctx);
$a=fixtureAccount($db,0,150000,0);
$item=['product_code'=>'year_full','birth_date'=>'1990-04-15','year'=>2027];$quote=naCatalogResolve($item,false);
$res=naRealWalletBuy($db,$a,$config,$item,naUuid(),static fn()=>true,$quote['price_kopeks']);
verify($res['gross_kopeks']===$quote['price_kopeks']&&naRealWalletBalance($db,$a['id'])===150000-$quote['price_kopeks'],'ordinary existing wallet unchanged');
echo "ARIEL_PAYMENT_FIXTURES_PASS\n";
