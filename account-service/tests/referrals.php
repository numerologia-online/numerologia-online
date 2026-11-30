<?php
declare(strict_types=1);
require __DIR__.'/../private/referral-redemptions.php';
function rfAssert(bool $v,string $why): void {if(!$v)throw new RuntimeException($why);}
rfAssert(nrReward('club_month',49000,true)===9800,'first club');
rfAssert(nrReward('year_full',99000)===9900,'subsequent report');
rfAssert(nrReward('child_full_v1',49000,true)===9800,'first report');
rfAssert(nrReward('redflag_question',1000,true)===200&&nrReward('redflag_question',1000)===100,'small paid question');
rfAssert(nrReward('moment_question',4900)===490&&nrReward('school_week',14900)===1490,'catalog paid items');
foreach(['wallet_topup','yesno_question','money_rituals','unknown'] as $x)
    rfAssert(nrReward($x,49000,true)===0,'excluded '.$x);
rfAssert(nrReward('club_month',0,true)===0,'no free reward');
rfAssert(nrReward('redflag_question',101)===10,'integer kopeck rounding');
rfAssert(nrRedemptionSplit(49000,20000,true)===['gross_kopeks'=>49000,'cash_kopeks'=>29000,'bonus_kopeks'=>20000],'mixed quote');
rfAssert(nrRedemptionSplit(49000,50000,true)['cash_kopeks']===0,'bonus-only quote');
rfAssert(nrRedemptionSplit(49000,50000,false)['bonus_kopeks']===0,'explicit opt-in');
rfAssert(!nrValidCode('bad')&&nrValidCode(str_repeat('a',24)),'token');
if(!getenv('NUMI_TEST_MYSQL_DSN')){echo "REFERRAL_UNIT_PASS; MYSQL_NOT_RUN\n";exit(0);}
$db=new PDO(getenv('NUMI_TEST_MYSQL_DSN'),getenv('NUMI_TEST_MYSQL_USER')?:'root',getenv('NUMI_TEST_MYSQL_PASSWORD')?:'test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
foreach(['schema.sql','referrals-schema.sql'] as $file){
    $sql=preg_replace('/^--[^\n]*$/m','',file_get_contents(__DIR__.'/../'.$file));
    foreach(explode(';',$sql) as $s)if(trim($s)!=='')$db->exec($s);
}
$a='00000000-0000-4000-8000-000000000101';$b='00000000-0000-4000-8000-000000000102';$c='00000000-0000-4000-8000-000000000103';
foreach([$a,$b,$c] as $id)$db->prepare('INSERT INTO numi_accounts(id) VALUES(?)')->execute([$id]);
function rfOrder(PDO $db,string $account,int $i,string $product,int $price,string $provider='real_wallet',string $status='paid',int $days=15): string {
    $id=sprintf('00000000-0000-4000-8000-%012d',$i);
    $q=$db->prepare("INSERT INTO numi_orders(id,account_id,product_code,resource_id,amount_kopeks,provider,status,verified_at,created_at)
        VALUES(?,?,?,'fixture',?,?,?,DATE_SUB(UTC_TIMESTAMP(),INTERVAL ".$days." DAY),DATE_SUB(UTC_TIMESTAMP(),INTERVAL ".$days." DAY))");
    $q->execute([$id,$account,$product,$price,$provider,$status]);return $id;
}
$freeCode=nrIssue($db,$a);rfAssert(nrValidCode($freeCode)&&nrMine($db,$a)['eligible'],'free account gets a referral link without purchases');
rfAssert(!nrQualified($db,'00000000-0000-4000-8000-999999999999'),'nonexistent account is not eligible');
rfOrder($db,$a,90,'club_month',49000,'sandbox');
rfOrder($db,$a,91,'club_month',49000,'real_subscription','refunded');
rfOrder($db,$a,92,'club_month',49000,'real_subscription','pending');
rfAssert(nrIssue($db,$a)===$freeCode,'test refunded and pending orders do not affect participation');
$qualifying=rfOrder($db,$a,93,'club_month',49000,'real_subscription','paid',90);
$code=nrIssue($db,$a);rfAssert(is_string($code)&&nrIssue($db,$a)===$code,'stable link after paid club, even expired');
$db->beginTransaction();nrBindNew($db,$a,$code);nrBindNew($db,$b,$code);nrBindNew($db,$b,str_repeat('f',24));$db->commit();
$db->exec("UPDATE numi_referral_bindings SET bound_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 60 DAY)");
$first=rfOrder($db,$b,1,'club_month',49000,'real_subscription');
rfOrder($db,$b,2,'club_month',49000,'real_wallet','paid',1);
$report=rfOrder($db,$b,3,'life_full',99000);
rfOrder($db,$b,4,'year_full',49000,'real_wallet','paid',1);
rfOrder($db,$b,5,'redflag_question',1000);
rfOrder($db,$b,6,'life_full',99000,'sandbox');
rfOrder($db,$b,7,'life_full',99000,'real_wallet','pending');
rfOrder($db,$c,8,'life_full',99000);
rfOrder($db,$b,9,'wallet_topup',10000);
rfOrder($db,$b,10,'redflag_question',0);
rfAssert(nrAccrue($db)===5,'five eligible orders including small question and renewal after 30 days');
rfAssert(nrAccrue($db)===0,'repeat idempotency');
$m=nrMine($db,$a);rfAssert($m['invited']===1&&$m['buyers']===1,'counts');
rfAssert($m['calculated_kopeks']===19800&&$m['pending_kopeks']===9800&&$m['spendable_kopeks']===0,'held estimates');
$stats=nrOwnerReport($db,'2000-01-01 00:00:00','2099-01-01 00:00:00');
rfAssert($stats['orders']===5&&$stats['cash_order_kopeks']===247000&&$stats['reward_kopeks']===29600,'owner cash and bonus estimates separate');
rfAssert($stats['spent_kopeks']===null,'unimplemented spending must not be reported as zero');
rfAssert(nrRedemptionBalance($db,$a)===19800,'mature awards only');
$db->beginTransaction();
$bonusOrder=rfOrder($db,$a,80,'redflag_question',0,'referral_bonus');
nrReserveRedemption($db,$a,$bonusOrder,1000,0,1000,true);
rfAssert(nrReserveRedemption($db,$a,$bonusOrder,1000,0,1000,true)['already_reserved'],'idempotent debit');
$mixedOrder=rfOrder($db,$a,81,'year_full',44000,'real_wallet');
nrReserveRedemption($db,$a,$mixedOrder,49000,44000,5000,true);
$db->commit();
rfAssert(nrRedemptionBalance($db,$a)===13800,'separate balance spent 60 rubles');
$split=nrRedemptionTotals($db,'2000-01-01 00:00:00','2099-01-01 00:00:00');
rfAssert($split['bonus_only_orders']===1&&$split['mixed_orders']===1&&$split['cash_kopeks']===44000&&$split['bonus_kopeks']===6000&&$split['gross_kopeks']===50000,'owner cash/bonus split');
$db->beginTransaction();
$over=rfOrder($db,$a,82,'year_full',0,'referral_bonus');
try{nrReserveRedemption($db,$a,$over,49000,0,49000,false);throw new LogicException('overdraw accepted');}
catch(RuntimeException $e){rfAssert($e->getMessage()==='REF_INSUFFICIENT_BONUS_BALANCE','overdraw rejected');}
$db->rollBack();
$db->prepare("UPDATE numi_orders SET status='refunded' WHERE id=?")->execute([$bonusOrder]);
rfAssert(nrRedemptionBalance($db,$a)===14800,'bonus-only refund releases original debit');
$db->prepare("UPDATE numi_orders SET status='refunded' WHERE id=?")->execute([$report]);
rfAssert(nrMine($db,$a)['calculated_kopeks']===9900,'refund removed');
$db->prepare("UPDATE numi_orders SET status='refunded' WHERE id=?")->execute([$first]);
rfAssert(nrMine($db,$a)['calculated_kopeks']===100,'first refund removed');
rfAssert(nrRedemptionBalance($db,$a)===-4900,'late source refund preserves debt instead of issuing new bonuses');
rfOrder($db,$b,11,'redflag_question',1000,'real_wallet','paid',0);
rfAssert(nrAccrue($db)===1,'new order after refund');
$q=$db->prepare('SELECT MAX(reward_kopeks) FROM numi_referral_rewards WHERE invitee_id=? AND order_id<>?');$q->execute([$b,$first]);rfAssert((int)$q->fetchColumn()===9900,'first slot not recycled');
$db->prepare("UPDATE numi_orders SET status='refunded' WHERE id=?")->execute([$qualifying]);
rfAssert(nrIssue($db,$a)===$code&&nrMine($db,$a)['eligible'],'club refund preserves referral participation');
$db->beginTransaction();nrBindNew($db,$c,$code);$db->commit();
$q=$db->prepare("SELECT COUNT(*) FROM numi_referral_bindings WHERE invitee_id=?");$q->execute([$c]);rfAssert((int)$q->fetchColumn()===1,'can invite without a paid club purchase');
rfOrder($db,$b,94,'year_full',99000,'real_wallet','paid',0);
rfAssert(nrAccrue($db)===1,'accrual continues without paid club');
rfAssert(nrOwnerReport($db,'2000-01-01 00:00:00','2099-01-01 00:00:00')['reward_kopeks']>0,'earned rewards remain available without paid club');
rfOrder($db,$a,95,'club_month',49000,'real_wallet','paid',0);
rfAssert(nrIssue($db,$a)===$code,'repurchase restores original code');
$db->beginTransaction();nrMerge($db,$b,$c);$db->commit();
rfAssert(nrMine($db,$a)['calculated_kopeks']===0,'merged invitee reviewed');
// A fully bonus-paid Club must neither reward the inviter nor consume the first 20% slot.
$x='00000000-0000-4000-8000-000000000201';$y='00000000-0000-4000-8000-000000000202';
foreach([$x,$y] as $id)$db->prepare('INSERT INTO numi_accounts(id) VALUES(?)')->execute([$id]);
$codeX=nrIssue($db,$x);
$db->beginTransaction();nrBindNew($db,$y,$codeX);$db->commit();
$db->prepare('UPDATE numi_referral_bindings SET bound_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 60 DAY) WHERE invitee_id=?')->execute([$y]);
$db->prepare("INSERT INTO numi_referral_pilot_grants VALUES('bonus-exclusion-fixture',?,100000,UTC_TIMESTAMP())")->execute([$y]);
$db->beginTransaction();
$freeClub=rfOrder($db,$y,201,'club_month',0,'referral_bonus');
nrReserveRedemption($db,$y,$freeClub,49000,0,49000,false);
$db->commit();
rfAssert(nrAccrue($db,$x)===0,'bonus-only Club produces no referral reward');
$q=$db->prepare('SELECT COUNT(*) FROM numi_referral_rewards WHERE order_id=?');
$q->execute([$freeClub]);rfAssert((int)$q->fetchColumn()===0,'no reward record for bonus-only purchase');
$q=$db->prepare('SELECT COUNT(*) FROM numi_referral_first_orders WHERE invitee_id=?');
$q->execute([$y]);rfAssert((int)$q->fetchColumn()===0,'bonus-only purchase does not consume first cash reward');
$db->beginTransaction();
$mixedClub=rfOrder($db,$y,202,'club_month',900,'real_wallet');
nrReserveRedemption($db,$y,$mixedClub,49000,900,48100,false);
$db->commit();
rfAssert(nrAccrue($db,$x)===1,'mixed purchase creates one reward');
$q=$db->prepare('SELECT amount_kopeks,reward_kopeks FROM numi_referral_rewards WHERE order_id=?');
$q->execute([$mixedClub]);$mixedReward=$q->fetch(PDO::FETCH_ASSOC);
rfAssert((int)$mixedReward['amount_kopeks']===900&&(int)$mixedReward['reward_kopeks']===180,'20 percent only on 9 cash rubles, never on 481 bonus points');
rfAssert(nrAccrue($db,$x)===0,'repeat accrual cannot duplicate mixed reward');
echo "REFERRAL_BONUS_ONLY_EXCLUDED_AND_MIXED_CASH_ONLY_PASS\n";

echo "REFERRAL_MYSQL_PASS\n";
