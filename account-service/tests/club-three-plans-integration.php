<?php
declare(strict_types=1);
/** Isolated database and simulated YooKassa only; never use production DSN. */
require_once __DIR__.'/../private/core.php';
require_once __DIR__.'/../private/wallet-real-payment.php';
$dsn=getenv('NUMI_TEST_MYSQL_DSN');
if(!is_string($dsn)||!preg_match('/^mysql:host=127\.0\.0\.1;port=3306;dbname=numi_(?:club_test|club_merge_test);charset=utf8mb4$/D',$dsn))throw new RuntimeException('TEST_DATABASE_REQUIRED');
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
$db->exec("CREATE TABLE numi_referral_redemptions(order_id CHAR(36),account_id CHAR(36),bonus_kopeks INT) ENGINE=InnoDB");
naRealWalletSchema($db);
$config=['wallet_mode'=>'live','real_wallet_enabled'=>true,'fiscalization_verified'=>true,'refunds_verified'=>true,
 'advance_offset_receipts_verified'=>true,'offset_receipt_worker_verified'=>true,'launch_approved'=>true,'provider_test_mode'=>false,
 'shop_id'=>'1234567','secret_key'=>'live_ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789','recurring_merchant_approved'=>true,
 'subscription_receipts_verified'=>true,'live_recurring_enabled'=>true,'offset_receipt_reviewed'=>true,'offset_receipt_vat_code'=>1,
 'live_club_plans_enabled'=>true];
function verify(bool $ok,string $label): void {if(!$ok)throw new RuntimeException('CLUB_TEST_FAILED '.$label);echo "PASS ".$label."\n";}
function refuses(callable $fn,string $code): void {try{$fn();}catch(Throwable $e){verify($e->getMessage()===$code,$code);return;}throw new RuntimeException('EXPECTED_REFUSAL '.$code);}
function newAccount(PDO $db): array {$id=naUuid();$db->prepare('INSERT INTO numi_accounts(id,email) VALUES(?,?)')->execute([$id,$id.'@example.test']);return ['id'=>$id];}
$requests=[];$payments=[];
$send=static function(array $body,string $key)use(&$requests,&$payments):array{
 $id='mock-club-'.(count($requests)+1);$requests[]=$body;
 $p=['id'=>$id,'test'=>false,'status'=>'pending','paid'=>false,'amount'=>$body['amount'],'metadata'=>$body['metadata']];
 if(isset($body['confirmation']))$p['confirmation']=['type'=>'redirect','confirmation_url'=>'https://yookassa.ru/mock'];
 return $payments[$id]=$p;
};
$read=static function(string $id)use(&$payments):array{return $payments[$id]??throw new RuntimeException('MISSING_MOCK');};
$settle=static function(array $checkout,array $account,bool $saved=true)use($db,$config,$read,&$payments):array{
 $id=$checkout['payment_id'];$payments[$id]['status']='succeeded';$payments[$id]['paid']=true;
 $payments[$id]['receipt_registration']='succeeded';$payments[$id]['payment_method']=['type'=>'bank_card','saved'=>$saved,'id'=>'mock-method-'.$id];
 return naLiveSubscriptionSync($db,$config,$checkout['checkout_id'],$account['id'],$read);
};
$expire=static function(array $a)use($db):void{$db->prepare("UPDATE numi_entitlements SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE account_id=?")->execute([$a['id']]);};
$assertExpiry=static function(array $a,bool $day)use($db):void{
 $q=$db->prepare("SELECT MAX(expires_at) FROM numi_entitlements WHERE account_id=? AND status='active'");$q->execute([$a['id']]);
 $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));$want=$day?naClubPlanExpiry(100,$now):naStoreExpiry('club_month',$now);
 verify(abs(strtotime($q->fetchColumn().' UTC')-strtotime($want.' UTC'))<=8,'correct expiry '.$a['id']);
};
foreach(['day'=>[100,0,false],'month'=>[49000,49000,true],'max'=>[99000,200000,true]] as $id=>$v){
 [$price,$bonus,$renew]=$v;$a=newAccount($db);$key=naUuid();
 $item=naCatalogResolve(['product_code'=>'club_month','club_plan'=>$id],false);verify($item['price_kopeks']===$price,'server price '.$id);
 if($id==='day')refuses(fn()=>naLiveSubscriptionStart($db,$a,$config,'club_month','day@example.test',naUuid(),$send,'day',true),'CLUB_DAY_NO_RENEWAL');
 $before=count($requests);$order=naLiveSubscriptionStart($db,$a,$config,'club_month','test@example.test',$key,$send,$id,$renew,$read);
 $body=end($requests);verify($body['amount']['value']===naStoreAmount($price)&&$body['save_payment_method']===$renew&&!isset($body['payment_method_id']),'card amount and consent '.$id);
 $same=naLiveSubscriptionStart($db,$a,$config,'club_month','test@example.test',$key,$send,$id,$renew,$read);
 verify($same['checkout_id']===$order['checkout_id']&&count($requests)===$before+1,'idempotent card request '.$id);
 verify(!naRealWalletHasAccess($db,$a,'club_month','club'),'no access before payment '.$id);
 // Cabinet status must reconcile a confirmed existing charge even without the return URL.
 $beforeRead=count($requests);
 $waiting=naLiveClubSyncOwnPending($db,$config,$a,$read);
 verify($waiting['pending_subscriptions']===1&&$waiting['subscription_check']==='pending','cabinet shows pending '.$id);
 $pid=$order['payment_id'];$payments[$pid]['status']='succeeded';$payments[$pid]['paid']=true;
 $payments[$pid]['receipt_registration']='pending';
 $waiting=naLiveClubSyncOwnPending($db,$config,$a,$read);
 verify($waiting['subscription_check']==='pending_receipt'&&!naRealWalletHasAccess($db,$a,'club_month','club'),'cabinet shows receipt pending '.$id);
 $payments[$pid]['receipt_registration']='succeeded';
 $payments[$pid]['payment_method']=['type'=>'bank_card','saved'=>true,'id'=>'mock-method-'.$pid];
 $paid=naLiveClubSyncOwnPending($db,$config,$a,$read);
 verify($paid['subscription_check']==='paid'&&$paid['pending_subscriptions']===0&&count($requests)===$beforeRead,'cabinet reconciles without new charge '.$id);
 $paid=$settle($order,$a,true);
 verify($paid['status']==='paid'&&$paid['auto_renew']===$renew,'paid access and auto renewal '.$id);
 verify(naRealWalletHasAccess($db,$a,'club_month','club'),'common club access '.$id);$assertExpiry($a,$id==='day');
 $settle($order,$a,true);
 verify(nrRedemptionBalance($db,$a['id'])===$bonus,'single bonus award '.$id);
 verify(naRealWalletBalance($db,$a['id'])===0,'card does not alter wallet '.$id);
 $expire($a);
 $intent=naLiveSubscriptionRenewIntent($db,$config,$a['id'],'club_month');
 if(!$renew){
   verify($intent===null,'day never renews automatically');
   $again=naLiveSubscriptionStart($db,$a,$config,'club_month','test@example.test',naUuid(),$send,'day',false,$read);
   verify($again['checkout_id']!==$order['checkout_id'],'day can be bought again after expiry');
   $settle($again,$a,false);verify(nrRedemptionBalance($db,$a['id'])===0,'repeat day no bonus');
 }else{
   verify(is_array($intent)&&!$intent['has_payment'],'renewal intent '.$id);
   $next=naLiveSubscriptionCreatePayment($db,$config,$intent['checkout_id'],$a['id'],$intent['payment_method_id'],$send);
   $body=end($requests);verify($body['amount']['value']===naStoreAmount($price)&&isset($body['payment_method_id']),'same renewal amount '.$id);
   $settle($next,$a);verify(nrRedemptionBalance($db,$a['id'])===2*$bonus,'renewal bonus '.$id);
   $payments[$order['payment_id']]['refunded_amount']=['value'=>naStoreAmount($price),'currency'=>'RUB'];
   naLiveSubscriptionSync($db,$config,$order['checkout_id'],$a['id'],$read);
   $q=$db->prepare('SELECT auto_renew FROM numi_subscription_settings WHERE account_id=? AND product_code=?');$q->execute([$a['id'],'club_month']);
   verify((int)$q->fetchColumn()===1&&nrRedemptionBalance($db,$a['id'])===$bonus,'old refund preserves new renewal and removes old bonus '.$id);
 }
}
foreach(['day'=>[100,0],'month'=>[49000,49000],'max'=>[99000,200000]] as $id=>$v){
 [$price,$bonus]=$v;$a=newAccount($db);$cash=150000;
 naRealWalletBalance($db,$a['id']);
 $db->prepare('UPDATE numi_real_wallet_balances SET kopeks=? WHERE account_id=?')->execute([$cash,$a['id']]);
 $db->prepare("INSERT INTO numi_real_wallet_topups(id,account_id,request_key,kopeks,receipt_email,provider_payment_id,status,credited_at) VALUES(?,?,?,?,?,?,'credited',UTC_TIMESTAMP())")
 ->execute([naUuid(),$a['id'],naUuid(),$cash,'test@example.test','mock-topup-'.$a['id']]);
 $item=['product_code'=>'club_month','club_plan'=>$id];$ready=static fn()=>true;$key=naUuid();
 refuses(fn()=>naRealWalletBuy($db,$a,$config,$item+['use_bonus'=>true,'expected_bonus_kopeks'=>$price],naUuid(),$ready,$price),'REAL_PRICE_CHANGED');
 $buy=naRealWalletBuy($db,$a,$config,$item,$key,$ready,$price);
 verify($buy['price_kopeks']===$price&&$buy['balance_kopeks']===$cash-$price,'cash wallet debit '.$id);
 verify(nrRedemptionBalance($db,$a['id'])===$bonus,'wallet bonus '.$id);
 verify(naLiveSubscriptionRenewIntent($db,$config,$a['id'],'club_month')===null,'wallet no auto renewal '.$id);
 $assertExpiry($a,$id==='day');
 $retry=naRealWalletBuy($db,$a,$config,$item,$key,$ready,$price);
 verify($retry['already_purchased']===true&&naRealWalletBalance($db,$a['id'])===$cash-$price,'wallet replay safe '.$id);
}
// Early manual upgrade, including a previous automatic renewal preference.
$a=newAccount($db);
$first=naLiveSubscriptionStart($db,$a,$config,'club_month','test@example.test',naUuid(),$send,'month',true,$read);
$settle($first,$a);$q=$db->prepare("SELECT MAX(expires_at) FROM numi_entitlements WHERE account_id=? AND product_code='club_month'");
$q->execute([$a['id']]);$oldUntil=$q->fetchColumn();
$upgradeKey=naUuid();$upgrade=naLiveSubscriptionStart($db,$a,$config,'club_month','test@example.test',$upgradeKey,$send,'max',true,$read);
$q->execute([$a['id']]);verify($q->fetchColumn()===$oldUntil&&nrRedemptionBalance($db,$a['id'])===49000,'pending upgrade preserves existing period and bonuses');
$pref=$db->prepare("SELECT auto_renew,source_order_id FROM numi_subscription_settings WHERE account_id=? AND product_code='club_month'");
$pref->execute([$a['id']]);verify((int)$pref->fetch()['auto_renew']===1,'old consent remains until settlement');
verify(naLiveSubscriptionRenewIntent($db,$config,$a['id'],'club_month')===null,'no early automatic charge');
$expire($a);verify(naLiveSubscriptionRenewIntent($db,$config,$a['id'],'club_month')===null,'due worker must not charge manual pending order');
$db->prepare("UPDATE numi_entitlements SET expires_at=? WHERE account_id=? AND product_code='club_month'")->execute([$oldUntil,$a['id']]);
$settle($upgrade,$a);$assertExpiry($a,false);
verify(nrRedemptionBalance($db,$a['id'])===249000,'upgrade adds 2000 bonuses without discarding previous award');
$settle($upgrade,$a);verify(nrRedemptionBalance($db,$a['id'])===249000,'upgrade reconciliation idempotent');
$pref->execute([$a['id']]);$p=$pref->fetch();verify((int)$p['auto_renew']===1,'new recurring consent after upgrade');
$q2=$db->prepare("SELECT amount_kopeks FROM numi_orders WHERE id=?");$q2->execute([$p['source_order_id']]);verify((int)$q2->fetchColumn()===99000,'auto-renew points at new tariff');
$renew=naLiveSubscriptionStart($db,$a,$config,'club_month','test@example.test',naUuid(),$send,'max',true,$read);
$settle($renew,$a);$assertExpiry($a,false);verify(nrRedemptionBalance($db,$a['id'])===449000,'early same tariff adds another package without extending prior month');
$cancel=naLiveSubscriptionStart($db,$a,$config,'club_month','test@example.test',naUuid(),$send,'month',true,$read);
$payments[$cancel['payment_id']]['status']='canceled';
naLiveSubscriptionSync($db,$config,$cancel['checkout_id'],$a['id'],$read);
$pref->execute([$a['id']]);verify((int)$pref->fetch()['auto_renew']===1&&nrRedemptionBalance($db,$a['id'])===449000,'cancelled replacement keeps previous paid tariff and consent');
// Upgrade from card Club to one-off Premium using only real wallet rubles.
$a=newAccount($db);$first=naLiveSubscriptionStart($db,$a,$config,'club_month','test@example.test',naUuid(),$send,'month',true,$read);$settle($first,$a);
naRealWalletBalance($db,$a['id']);
$db->prepare('UPDATE numi_real_wallet_balances SET kopeks=150000 WHERE account_id=?')->execute([$a['id']]);
$db->prepare("INSERT INTO numi_real_wallet_topups(id,account_id,request_key,kopeks,receipt_email,provider_payment_id,status,credited_at) VALUES(?,?,?,?,?,?,'credited',UTC_TIMESTAMP())")
 ->execute([naUuid(),$a['id'],naUuid(),150000,'test@example.test','mock-topup-'.$a['id']]);
$item=['product_code'=>'club_month','club_plan'=>'max'];$ready=static fn()=>true;$key=naUuid();
refuses(fn()=>naRealWalletBuy($db,$a,$config,$item+['use_bonus'=>true,'expected_bonus_kopeks'=>49000],naUuid(),$ready,99000),'REAL_PRICE_CHANGED');
$buy=naRealWalletBuy($db,$a,$config,$item,$key,$ready,99000);
$assertExpiry($a,false);verify($buy['balance_kopeks']===51000&&nrRedemptionBalance($db,$a['id'])===249000,'wallet upgrade charges cash and keeps bonuses');
$pref->execute([$a['id']]);verify((int)$pref->fetch()['auto_renew']===0,'wallet purchase switches to one-off only after debit');
$retry=naRealWalletBuy($db,$a,$config,$item,$key,$ready,99000);verify($retry['already_purchased']===true&&nrRedemptionBalance($db,$a['id'])===249000,'wallet upgrade replay safe');
// Recreate the owner's observed stacked expiry with verified fixture payments.
$oldOrder=$db->prepare("SELECT id FROM numi_orders WHERE account_id=? AND product_code='club_month' AND amount_kopeks=49000 AND status='paid'");
$oldOrder->execute([$a['id']]);$oldId=$oldOrder->fetchColumn();
$newOrder=$db->prepare("SELECT id,verified_at FROM numi_orders WHERE account_id=? AND product_code='club_month' AND amount_kopeks=99000 AND status='paid'");
$newOrder->execute([$a['id']]);$n=$newOrder->fetch();
$paid=new DateTimeImmutable($n['verified_at'],new DateTimeZone('UTC'));$oldAt=$paid->modify('+15 days');
$db->prepare("UPDATE numi_orders SET verified_at=? WHERE id=?")->execute([$paid->modify('-15 days')->format('Y-m-d H:i:s'),$oldId]);
$db->prepare("UPDATE numi_entitlements SET expires_at=? WHERE order_id=?")->execute([$oldAt->format('Y-m-d H:i:s'),$oldId]);
$db->prepare("UPDATE numi_entitlements SET expires_at=? WHERE order_id=?")->execute([naClubPlanExpiry(99000,$oldAt),$n['id']]);
// The repair applies to any account with a proven stacked period, not an owner ID.
verify(naClubCorrectStackedPeriod($db,$a['id']),'guarded repair of exact stacked Premium');
verify(!naClubCorrectStackedPeriod($db,$a['id']),'owner repair idempotent');
$q->execute([$a['id']]);verify($q->fetchColumn()===naClubPlanExpiry(99000,$paid),'owner expiry from original payment date');
verify(nrRedemptionBalance($db,$a['id'])===249000&&naRealWalletBalance($db,$a['id'])===51000,'owner repair never changes money or bonuses');
// A single purchase cannot be shortened.
$single=newAccount($db);
$one=naLiveSubscriptionStart($db,$single,$config,'club_month','test@example.test',naUuid(),$send,'max',true,$read);
$settle($one,$single);
$q->execute([$single['id']]);$singleUntil=$q->fetchColumn();
verify(!naClubCorrectStackedPeriod($db,$single['id']),'single purchase untouched');
$q->execute([$single['id']]);verify($q->fetchColumn()===$singleUntil&&nrRedemptionBalance($db,$single['id'])===200000,'single expiry and bonus unchanged');
// Same-tariff paid repeat with a former stacked period.
$repeat=newAccount($db);
$p1=naLiveSubscriptionStart($db,$repeat,$config,'club_month','test@example.test',naUuid(),$send,'max',true,$read);$settle($p1,$repeat);
$p2=naLiveSubscriptionStart($db,$repeat,$config,'club_month','test@example.test',naUuid(),$send,'max',true,$read);$settle($p2,$repeat);
$orders=$db->prepare("SELECT id,verified_at FROM numi_orders WHERE account_id=? AND product_code='club_month' AND status='paid' ORDER BY verified_at,id");
$orders->execute([$repeat['id']]);$rr=$orders->fetchAll();
$pref->execute([$repeat['id']]);$latestId=$pref->fetch()['source_order_id'];
$priorId=$rr[0]['id']===$latestId?$rr[1]['id']:$rr[0]['id'];
$at=new DateTimeImmutable('now',new DateTimeZone('UTC'));$oldEnd=$at->modify('+14 days');
$db->prepare("UPDATE numi_orders SET verified_at=? WHERE id=?")->execute([$at->modify('-17 days')->format('Y-m-d H:i:s'),$priorId]);
$db->prepare("UPDATE numi_orders SET verified_at=? WHERE id=?")->execute([$at->format('Y-m-d H:i:s'),$latestId]);
$db->prepare("UPDATE numi_entitlements SET expires_at=? WHERE order_id=?")->execute([$oldEnd->format('Y-m-d H:i:s'),$priorId]);
$db->prepare("UPDATE numi_entitlements SET expires_at=? WHERE order_id=?")->execute([naClubPlanExpiry(99000,$oldEnd),$latestId]);
verify(naClubCorrectStackedPeriod($db,$repeat['id']),'same tariff stacked repeat corrected');
$q->execute([$repeat['id']]);verify($q->fetchColumn()===naClubPlanExpiry(99000,$at)&&nrRedemptionBalance($db,$repeat['id'])===400000,'same tariff period reset; bonuses preserved');
// A verified overlapping repeat may have an imported 46-day expiry which
// does not exactly match the old stacking expression.
$priorEnd=$at->modify('+12 days')->format('Y-m-d H:i:s');
$invalidEnd=$at->modify('+46 days')->format('Y-m-d H:i:s');
$db->prepare("UPDATE numi_entitlements SET expires_at=? WHERE order_id=?")->execute([$priorEnd,$priorId]);
$db->prepare("UPDATE numi_entitlements SET expires_at=? WHERE order_id=?")->execute([$invalidEnd,$latestId]);
verify(naClubCorrectStackedPeriod($db,$repeat['id']),'overlong 46-day repeat corrected from verified purchase');
$q->execute([$repeat['id']]);verify($q->fetchColumn()===naClubPlanExpiry(99000,$at),'overlong repeat uses real paid date');
verify(nrRedemptionBalance($db,$repeat['id'])===400000,'overlong correction preserves bonuses');
verify(!naClubCorrectStackedPeriod($db,$repeat['id']),'overlong correction idempotent');
// A valid monthly period never exceeds 31 days, including leap years.
foreach(['2024-01-31 12:00:00','2024-02-29 12:00:00','2026-12-15 12:00:00','2026-04-30 12:00:00'] as $date){
  $start=new DateTimeImmutable($date,new DateTimeZone('UTC'));
  $end=new DateTimeImmutable(naClubPlanExpiry(99000,$start),new DateTimeZone('UTC'));
  verify($end>$start&&$end->getTimestamp()-$start->getTimestamp()<=31*86400,'calendar month cap');
}
echo "CLUB_31_DAY_CAP_PASS\n";
echo "CLUB_EARLY_RENEWAL_AND_SCOPED_REPAIR_PASS\n";
echo "CLUB_THREE_PLAN_INTEGRATION_PASS\n";
