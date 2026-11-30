<?php
declare(strict_types=1);
/** Preview estimates only. No wallet credits, bonus spends or receipt changes. */
function nrEnabled(): bool {
    return is_file(__DIR__.'/referrals-preview.enabled');
}
function nrValidCode(mixed $value): bool {
    return is_string($value)&&preg_match('/^[a-f0-9]{24}$/D',$value)===1;
}
const NR_PRODUCTS=['club_month','school_week','year_full','life_full','compatibility_full','child_full_v1','redflag_question','moment_question'];
function nrProductSql(string $alias): string {
    if(!in_array($alias,['o','p'],true))throw new InvalidArgumentException('REF_BAD_ALIAS');
    return $alias.".product_code IN ('".implode("','",NR_PRODUCTS)."')";
}
function nrReward(string $code,int $kopeks,bool $first=false): int {
    if($kopeks<=0||!in_array($code,NR_PRODUCTS,true))return 0;
    return intdiv($kopeks*($first?20:10),100);
}
/** Entitlement expiry is deliberately irrelevant. A confirmed, non-refunded
 * club order paid entirely with real money unlocks participation.
 * Future bonus/split checkout must store actual cash separately and must
 * never use these legacy providers for a bonus-only purchase. */
function nrQualificationSql(string $accountExpression): string {
    if(!in_array($accountExpression,['?','b.inviter_id'],true))throw new InvalidArgumentException('REF_BAD_QUALIFICATION');
    $ownerHash='f289c5906895cbbd1b42d74e4e2e07d531fc1af4e91bcf7e5700835856003d29';
    return "EXISTS (SELECT 1 FROM numi_accounts qualified_account WHERE qualified_account.id=".$accountExpression."
        AND ((qualified_account.email_verified_at IS NOT NULL AND SHA2(LOWER(qualified_account.email),256)='".$ownerHash."')
        OR EXISTS (SELECT 1 FROM numi_orders club_order
        WHERE club_order.account_id=qualified_account.id
          AND club_order.product_code='club_month'
          AND club_order.amount_kopeks=49000 AND club_order.currency='RUB'
          AND club_order.status='paid' AND club_order.verified_at IS NOT NULL
          AND club_order.provider IN ('real_wallet','real_subscription'))))";
}
function nrQualified(PDO $db,string $owner): bool {
    $q=$db->prepare('SELECT '.nrQualificationSql('?'));
    $q->execute([$owner]);return (bool)$q->fetchColumn();
}
function nrIssue(PDO $db,string $owner): ?string {
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT id FROM numi_accounts WHERE id=? FOR UPDATE');
        $q->execute([$owner]);
        if(!$q->fetchColumn())throw new RuntimeException('REF_ACCOUNT_MISSING');
        if(!nrQualified($db,$owner)){$db->commit();return null;}
        $q=$db->prepare('SELECT code FROM numi_referral_codes WHERE owner_id=? ORDER BY created_at,code LIMIT 1');
        $q->execute([$owner]);$code=$q->fetchColumn();
        if($code===false){
            $code=bin2hex(random_bytes(12));
            $db->prepare('INSERT INTO numi_referral_codes(code,owner_id,created_at) VALUES(?,?,UTC_TIMESTAMP())')->execute([$code,$owner]);
        }
        $db->commit();return (string)$code;
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
/** Only call inside creation of a genuinely new account. */
function nrBindNew(PDO $db,string $invitee,mixed $code): void {
    if(!nrValidCode($code))return;
    if(!$db->inTransaction())throw new RuntimeException('REF_REGISTRATION_TRANSACTION_REQUIRED');
    $q=$db->prepare('SELECT owner_id FROM numi_referral_codes WHERE code=? FOR UPDATE');
    $q->execute([$code]);$inviter=$q->fetchColumn();
    if(!$inviter||$inviter===$invitee||!nrQualified($db,(string)$inviter))return;
    $q=$db->prepare("INSERT INTO numi_referral_bindings(invitee_id,inviter_id,bound_at) VALUES(?,?,UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE invitee_id=invitee_id");
    $q->execute([$invitee,$inviter]);
}
/** Preserve inviter links; ambiguous invitee merges stay under review. */
function nrMerge(PDO $db,string $from,string $to): void {
    if($from===$to)return;
    if(!$db->inTransaction())throw new RuntimeException('REF_MERGE_TRANSACTION_REQUIRED');
    $db->prepare('UPDATE numi_referral_codes SET owner_id=? WHERE owner_id=?')->execute([$to,$from]);
    $db->prepare('UPDATE numi_referral_pilot_grants SET account_id=? WHERE account_id=?')->execute([$to,$from]);
    $db->prepare('UPDATE numi_referral_redemptions SET account_id=? WHERE account_id=?')->execute([$to,$from]);
    $db->prepare("UPDATE numi_referral_bindings SET state='review' WHERE invitee_id IN (?,?)")->execute([$from,$to]);
    $db->prepare('UPDATE numi_referral_bindings SET inviter_id=? WHERE inviter_id=?')->execute([$to,$from]);
    $db->exec("UPDATE numi_referral_bindings SET state='review' WHERE invitee_id=inviter_id AND state='active'");
}
/** Order PK is idempotency key. Only real paid orders and eligible products.
 * Persistent attribution; every eligible real paid subscription, including renewals.
 * No writes to the order, wallet, entitlement or fiscal tables. */
function nrAccrue(PDO $db,?string $inviter=null): int {
    $filter=$inviter===null?'':' AND b.inviter_id=?';
    $qualified=nrQualificationSql('b.inviter_id');
    $products=nrProductSql('o');$earlier=nrProductSql('p');
    // Freeze first purchase once per invitee. Even if refunded, the 20% slot
    // is never recycled. A delayed or simultaneous confirmation cannot create
    // a second 20% claim; the primary key is on the invitee.
    $q=$db->prepare("INSERT IGNORE INTO numi_referral_first_orders(invitee_id,order_id)
      SELECT b.invitee_id,o.id FROM numi_referral_bindings b
      JOIN numi_orders o ON o.account_id=b.invitee_id
      WHERE b.state='active' AND b.inviter_id<>b.invitee_id AND ".$qualified."
        AND o.status IN ('paid','refunded') AND o.verified_at IS NOT NULL AND o.currency='RUB'
        AND o.amount_kopeks>0 AND o.provider IN ('real_wallet','real_subscription') AND ".$products."
        AND o.created_at>=b.bound_at AND o.verified_at>=b.bound_at
        AND NOT EXISTS (SELECT 1 FROM numi_referral_first_orders x WHERE x.invitee_id=b.invitee_id)
        AND NOT EXISTS (SELECT 1 FROM numi_orders p WHERE p.account_id=b.invitee_id
            AND p.status IN ('paid','refunded') AND p.verified_at IS NOT NULL AND p.currency='RUB'
            AND p.amount_kopeks>0 AND p.provider IN ('real_wallet','real_subscription') AND ".$earlier."
            AND p.created_at>=b.bound_at AND p.verified_at>=b.bound_at
            AND (p.verified_at<o.verified_at OR (p.verified_at=o.verified_at AND p.id<o.id)))".$filter."
      ORDER BY o.verified_at,o.id LIMIT 200");
    $q->execute($inviter===null?[]:[$inviter]);
    $sql="INSERT IGNORE INTO numi_referral_rewards(order_id,invitee_id,amount_kopeks,reward_kopeks,created_at,release_at)
      SELECT o.id,b.invitee_id,o.amount_kopeks,
        FLOOR(o.amount_kopeks * CASE WHEN first_order.order_id=o.id THEN 20 ELSE 10 END / 100),
        UTC_TIMESTAMP(),DATE_ADD(o.verified_at,INTERVAL 14 DAY)
      FROM numi_referral_bindings b JOIN numi_orders o ON o.account_id=b.invitee_id
      JOIN numi_referral_first_orders first_order ON first_order.invitee_id=b.invitee_id
      WHERE b.state='active' AND b.inviter_id<>b.invitee_id
        AND o.status='paid' AND o.verified_at IS NOT NULL AND o.currency='RUB'
        AND o.amount_kopeks>0 AND o.provider IN ('real_wallet','real_subscription')
        AND ".$qualified." AND ".$products."
        AND o.created_at>=b.bound_at AND o.verified_at>=b.bound_at
        AND NOT EXISTS (SELECT 1 FROM numi_referral_rewards r WHERE r.order_id=o.id)".$filter."
      ORDER BY o.verified_at,o.id LIMIT 200";
    $q=$db->prepare($sql);$q->execute($inviter===null?[]:[$inviter]);return $q->rowCount();
}
function nrMine(PDO $db,string $owner): array {
    $code=nrIssue($db,$owner);
    if($code===null)return ['enabled'=>true,'preview'=>!nrDiscountsEnabled(),'eligible'=>false,'code'=>null,'spendable_kopeks'=>0];
    if(nrOwnerPilotAllowed($db,$owner))nrOwnerPilotGrant($db,$owner);
    nrAccrue($db,$owner);
    $q=$db->prepare("SELECT COUNT(*) FROM numi_referral_bindings WHERE inviter_id=? AND state='active'");
    $q->execute([$owner]);$invited=(int)$q->fetchColumn();
    $q=$db->prepare("SELECT
        COALESCE(SUM(CASE WHEN r.release_at>UTC_TIMESTAMP() THEN r.reward_kopeks ELSE 0 END),0) pending,
        COALESCE(SUM(CASE WHEN r.release_at<=UTC_TIMESTAMP() THEN r.reward_kopeks ELSE 0 END),0) calculated,
        COUNT(DISTINCT b.invitee_id) buyers
      FROM numi_referral_rewards r JOIN numi_referral_bindings b ON b.invitee_id=r.invitee_id
      JOIN numi_orders o ON o.id=r.order_id AND o.account_id=r.invitee_id
      WHERE b.inviter_id=? AND b.state='active' AND b.inviter_id<>b.invitee_id
        AND o.status='paid' AND o.verified_at IS NOT NULL AND o.currency='RUB'
        AND o.provider IN ('real_wallet','real_subscription') AND o.amount_kopeks=r.amount_kopeks");
    $q->execute([$owner]);$row=$q->fetch(PDO::FETCH_ASSOC);
    return ['enabled'=>true,'preview'=>!nrDiscountsEnabled(),'eligible'=>true,'code'=>$code,'invited'=>$invited,
        'buyers'=>(int)$row['buyers'],'pending_kopeks'=>(int)$row['pending'],
        'calculated_kopeks'=>(int)$row['calculated'],'spendable_kopeks'=>nrDiscountsEnabled()?max(0,nrRedemptionBalance($db,$owner)):0];
}
function nrWorkerPreview(PDO $db): array {
    if(!nrEnabled())return ['enabled'=>false];
    try{return ['enabled'=>true,'estimated'=>nrAccrue($db)];}
    catch(Throwable $e){error_log('NUMI_REFERRAL_PREVIEW:'.get_class($e));return ['enabled'=>true,'review'=>true];}
}

/** Owner-only aggregate; dates are UTC, same range as existing Insights.
 * No individual invitees or account identifiers. No writes. */
function nrOwnerReport(PDO $db,string $start,string $end): array {
    $qualified=nrQualificationSql('b.inviter_id');
    $q=$db->prepare("SELECT COUNT(*) FROM numi_referral_bindings b
        WHERE state='active' AND inviter_id<>invitee_id AND bound_at>=? AND bound_at<? AND ".$qualified);
    $q->execute([$start,$end]);$invited=(int)$q->fetchColumn();
    $q=$db->prepare("SELECT COUNT(*) orders,COUNT(DISTINCT b.invitee_id) buyers,
        COALESCE(SUM(o.amount_kopeks),0) cash_order_kopeks,
        COALESCE(SUM(r.reward_kopeks),0) reward_kopeks,
        COALESCE(SUM(CASE WHEN r.release_at>UTC_TIMESTAMP() THEN r.reward_kopeks ELSE 0 END),0) pending_kopeks
        FROM numi_referral_rewards r
        JOIN numi_referral_bindings b ON b.invitee_id=r.invitee_id
        JOIN numi_orders o ON o.id=r.order_id AND o.account_id=r.invitee_id
        WHERE b.state='active' AND b.inviter_id<>b.invitee_id
          AND ".$qualified."
          AND o.status='paid' AND o.verified_at>=? AND o.verified_at<?
          AND o.currency='RUB' AND o.provider IN ('real_wallet','real_subscription')
          AND o.amount_kopeks=r.amount_kopeks");
    $q->execute([$start,$end]);$row=$q->fetch(PDO::FETCH_ASSOC);
    return ['preview'=>!nrDiscountsEnabled(),'invited'=>$invited,'buyers'=>(int)$row['buyers'],
        'orders'=>(int)$row['orders'],'cash_order_kopeks'=>(int)$row['cash_order_kopeks'],
        'reward_kopeks'=>(int)$row['reward_kopeks'],'pending_kopeks'=>(int)$row['pending_kopeks'],
        'spent_kopeks'=>null,'bonus_only_orders'=>null,'mixed_orders'=>null];
}
