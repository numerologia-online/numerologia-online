<?php
declare(strict_types=1);
/**
 * Isolated bonus redemption accounting. No HTTP entry point, no access grant,
 * no wallet/receipt mutation. Checkout must explicitly integrate after review.
 * Caller must reserve and create the order in one account-locked transaction.
 */
require_once __DIR__.'/referrals.php';
require_once __DIR__.'/club-plans.php';
require_once __DIR__.'/bonus-lifecycle.php';

/** Bonus discounts are only for questions and reports, never subscriptions. */
const NR_BONUS_PRODUCTS=['year_full','life_full','compatibility_full','child_full_v1','redflag_question','moment_question','ariel_question'];

/** A new, settled Club payment grants one separate bonus award. The order id
 * is the idempotency key. A refunded order stops contributing to the balance. */
function nrClubSubscriptionGrant(PDO $db,string $account,string $order): void {
    if(!$db->inTransaction())throw new RuntimeException('CLUB_BONUS_TRANSACTION_REQUIRED');
    $q=$db->prepare("SELECT amount_kopeks FROM numi_orders WHERE id=? AND account_id=?
        AND product_code='club_month' AND amount_kopeks IN (100,2900,49000,99000) AND currency='RUB'
        AND provider IN ('real_wallet','real_subscription') AND status='paid'
        AND verified_at IS NOT NULL FOR UPDATE");
    $q->execute([$order,$account]);
    $price=$q->fetchColumn();
    if($price===false)throw new RuntimeException('CLUB_BONUS_ORDER_NOT_SETTLED');
    $bonus=naClubPlanFromPrice((int)$price)['bonus_kopeks'];
    if($bonus===0)return;
    $q=$db->prepare("INSERT INTO numi_referral_pilot_grants
        (grant_key,account_id,bonus_kopeks,created_at)
        VALUES(?,?,?,UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE grant_key=grant_key");
    $q->execute(['club-subscription-'.$order,$account,$bonus]);
}

function nrRedemptionSplit(int $gross,int $available,bool $useBonus): array {
    if($gross<=0||$available<0)throw new InvalidArgumentException('REF_BAD_PRICE');
    $bonus=$useBonus?min($gross,$available):0;
    return ['gross_kopeks'=>$gross,'cash_kopeks'=>$gross-$bonus,'bonus_kopeks'=>$bonus];
}

/** Re-evaluate confirmed, non-refunded source orders. Negative balance is
 * intentionally preserved when a previously spent award is later reversed. */
function nrRawRedemptionBalance(PDO $db,string $account): int {
    $q=$db->prepare("SELECT COALESCE(SUM(r.reward_kopeks),0)
       FROM numi_referral_rewards r
       JOIN numi_referral_bindings b ON b.invitee_id=r.invitee_id
       JOIN numi_orders o ON o.id=r.order_id AND o.account_id=r.invitee_id
       WHERE b.inviter_id=? AND b.state='active' AND b.inviter_id<>b.invitee_id
       AND r.release_at<=UTC_TIMESTAMP()
       AND o.status='paid' AND o.verified_at IS NOT NULL AND o.currency='RUB'
       AND o.provider IN ('real_wallet','real_subscription') AND o.amount_kopeks=r.amount_kopeks");
    $q->execute([$account]);$earned=(int)$q->fetchColumn();
    // Pilot credit is isolated from earned rewards and is never real money.
    $q=$db->prepare("SELECT COALESCE(SUM(g.bonus_kopeks),0)
        FROM numi_referral_pilot_grants g
        LEFT JOIN numi_orders o ON g.grant_key=CONCAT('club-subscription-',o.id)
            AND o.account_id=g.account_id
        WHERE g.account_id=? AND
          (g.grant_key NOT LIKE 'club-subscription-%' OR
           (o.status='paid' AND o.verified_at IS NOT NULL
            AND o.product_code='club_month' AND o.amount_kopeks IN (49000,99000)
            AND o.provider IN ('real_wallet','real_subscription')))");
    $q->execute([$account]);$earned+=(int)$q->fetchColumn();
    $q=$db->prepare("SELECT COALESCE(SUM(d.bonus_kopeks),0)
        FROM numi_referral_redemptions d JOIN numi_orders o ON o.id=d.order_id AND o.account_id=d.account_id
        WHERE d.account_id=? AND o.status IN ('pending','paid')");
    $q->execute([$account]);return $earned-(int)$q->fetchColumn()-neExpiredAdjustment($db,$account);
}

function nrRedemptionBalance(PDO $db,string $account): int {
    return nbBonusState($db,$account)['balance_kopeks'];
}

/** Internal only. Do not expose a route or call this in live checkout until
 * fiscal and fulfillment integration has passed the full release gate.
 * Account id comes from verified session; gross and club pricing come from
 * server catalog, never from browser. Pending orders reserve bonus amounts;
 * cancellation/refund releases them. No transfers to another account. */
function nrReserveRedemption(PDO $db,string $account,string $order,int $gross,int $cash,int $bonus,bool $clubPrice): array {
    if(!$db->inTransaction())throw new RuntimeException('REF_CHECKOUT_TRANSACTION_REQUIRED');
    if($gross<=0||$cash<0||$bonus<=0||$cash+$bonus!==$gross)throw new InvalidArgumentException('REF_BAD_SPLIT');
    $q=$db->prepare('SELECT id FROM numi_accounts WHERE id=? FOR UPDATE');
    $q->execute([$account]);if(!$q->fetchColumn())throw new RuntimeException('REF_ACCOUNT_MISSING');
    $q=$db->prepare('SELECT * FROM numi_orders WHERE id=? FOR UPDATE');
    $q->execute([$order]);$o=$q->fetch(PDO::FETCH_ASSOC);
    if(!$o||$o['account_id']!==$account||$o['currency']!=='RUB'
        ||!in_array($o['product_code'],NR_BONUS_PRODUCTS,true)
        ||!in_array($o['status'],['pending','paid'],true)
        ||(int)$o['amount_kopeks']!==$cash
        ||$o['provider']!==($cash>0?'real_wallet':'referral_bonus'))
        throw new RuntimeException('REF_ORDER_SPLIT_MISMATCH');
    $q=$db->prepare('SELECT * FROM numi_referral_redemptions WHERE order_id=? FOR UPDATE');
    $q->execute([$order]);$prior=$q->fetch(PDO::FETCH_ASSOC);
    if($prior){
        if($prior['account_id']!==$account||(int)$prior['gross_kopeks']!==$gross
            ||(int)$prior['cash_kopeks']!==$cash||(int)$prior['bonus_kopeks']!==$bonus
            ||(int)$prior['club_price']!==(int)$clubPrice)
            throw new RuntimeException('REF_ORDER_ALREADY_RESERVED');
        return ['already_reserved'=>true,'gross_kopeks'=>$gross,'cash_kopeks'=>$cash,'bonus_kopeks'=>$bonus];
    }
    if(!nrQualified($db,$account)||nbBonusState($db,$account)['available_kopeks']<$bonus)
        throw new RuntimeException('REF_INSUFFICIENT_BONUS_BALANCE');
    $q=$db->prepare('INSERT INTO numi_referral_redemptions(order_id,account_id,gross_kopeks,cash_kopeks,bonus_kopeks,club_price,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())');
    $q->execute([$order,$account,$gross,$cash,$bonus,(int)$clubPrice]);
    neAllocate($db,$account,$order,$bonus);
    return ['already_reserved'=>false,'gross_kopeks'=>$gross,'cash_kopeks'=>$cash,'bonus_kopeks'=>$bonus];
}

/** Owner-only accounting, same verified purchase date range as Insights.
 * No inferred historical club pricing, no inclusion of bonus in cash. */
function nrRedemptionTotals(PDO $db,string $start,string $end): array {
    $q=$db->prepare("SELECT o.product_code,d.club_price,
        COUNT(*) orders, SUM(d.cash_kopeks=0) bonus_only_orders,SUM(d.cash_kopeks>0) mixed_orders,
        COALESCE(SUM(d.cash_kopeks),0) cash_kopeks,COALESCE(SUM(d.bonus_kopeks),0) bonus_kopeks,
        COALESCE(SUM(d.gross_kopeks),0) gross_kopeks
        FROM numi_referral_redemptions d JOIN numi_orders o ON o.id=d.order_id AND o.account_id=d.account_id
        WHERE o.status='paid' AND o.verified_at>=? AND o.verified_at<?
          AND o.currency='RUB' AND o.amount_kopeks=d.cash_kopeks
          AND ((d.cash_kopeks=0 AND o.provider='referral_bonus') OR (d.cash_kopeks>0 AND o.provider='real_wallet'))
        GROUP BY o.product_code,d.club_price");
    $q->execute([$start,$end]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    $out=['orders'=>0,'bonus_only_orders'=>0,'mixed_orders'=>0,'cash_kopeks'=>0,'bonus_kopeks'=>0,'gross_kopeks'=>0,'rows'=>[]];
    foreach($rows as $r){
        $r['club_price']=(bool)$r['club_price'];
        foreach(['orders','bonus_only_orders','mixed_orders','cash_kopeks','bonus_kopeks','gross_kopeks'] as $k){
            $r[$k]=(int)$r[$k];$out[$k]+=$r[$k];
        }
        $out['rows'][]=$r;
    }
    return $out;
}

/** Owner aggregate: current liabilities are snapshots, not period flows. */
function nrBonusSnapshot(PDO $db): array {
    $q=$db->query("SELECT b.inviter_id, COALESCE(SUM(CASE WHEN r.release_at<=UTC_TIMESTAMP() THEN r.reward_kopeks ELSE 0 END),0) mature,
      COALESCE(SUM(CASE WHEN r.release_at>UTC_TIMESTAMP() THEN r.reward_kopeks ELSE 0 END),0) pending
      FROM numi_referral_rewards r JOIN numi_referral_bindings b ON b.invitee_id=r.invitee_id
      JOIN numi_orders o ON o.id=r.order_id AND o.account_id=r.invitee_id
      WHERE b.state='active' AND b.inviter_id<>b.invitee_id AND o.status='paid'
      AND o.verified_at IS NOT NULL AND o.currency='RUB'
      AND o.provider IN ('real_wallet','real_subscription') AND o.amount_kopeks=r.amount_kopeks
      GROUP BY b.inviter_id");
    $balances=[];$pending=0;
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
        $balances[$row['inviter_id']]=(int)$row['mature'];
        $pending+=(int)$row['pending'];
    }
    $q=$db->query("SELECT g.account_id,SUM(g.bonus_kopeks) granted
      FROM numi_referral_pilot_grants g
      LEFT JOIN numi_orders o ON g.grant_key=CONCAT('club-subscription-',o.id)
        AND o.account_id=g.account_id
      WHERE g.grant_key NOT LIKE 'club-subscription-%' OR
        (o.status='paid' AND o.verified_at IS NOT NULL
         AND o.product_code='club_month' AND o.amount_kopeks IN (49000,99000)
         AND o.provider IN ('real_wallet','real_subscription'))
      GROUP BY g.account_id");
    $pilotGranted=0;
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
        $id=$row['account_id'];$amount=(int)$row['granted'];
        $balances[$id]=($balances[$id]??0)+$amount;$pilotGranted+=$amount;
    }
    $q=$db->query("SELECT d.account_id,SUM(d.bonus_kopeks) spent FROM numi_referral_redemptions d
      JOIN numi_orders o ON o.id=d.order_id AND o.account_id=d.account_id
      WHERE o.status IN ('pending','paid') GROUP BY d.account_id");
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
        $id=$row['account_id'];$balances[$id]=($balances[$id]??0)-(int)$row['spent'];
    }
    $positive=0;$deficit=0;$suspended=0;
    foreach($balances as $id=>$balance){
        $balance-=neExpiredAdjustment($db,(string)$id);
        if($balance<0){$deficit-=$balance;continue;}
        if(nrQualified($db,(string)$id))$positive+=$balance;else $suspended+=$balance;
    }
    return ['mature_balance_kopeks'=>$positive,'pending_balance_kopeks'=>$pending,
      'deficit_kopeks'=>$deficit,'suspended_balance_kopeks'=>$suspended,'pilot_granted_kopeks'=>$pilotGranted];
}
function nrOwnerBonusReport(PDO $db,string $start,string $end): array {
    $out=nrOwnerReport($db,$start,$end);
    $split=nrRedemptionTotals($db,$start,$end);
    $q=$db->prepare("SELECT COALESCE(SUM(r.reward_kopeks),0) FROM numi_referral_rewards r
      JOIN numi_orders o ON o.id=r.order_id AND o.account_id=r.invitee_id
      WHERE o.status='refunded' AND o.verified_at>=? AND o.verified_at<?");
    $q->execute([$start,$end]);$reversed=(int)$q->fetchColumn();
    return array_merge($out,nrBonusSnapshot($db),[
      'spent_kopeks'=>$split['bonus_kopeks'],'bonus_only_orders'=>$split['bonus_only_orders'],
      'mixed_orders'=>$split['mixed_orders'],'mixed_cash_kopeks'=>$split['cash_kopeks'],
      'reversed_source_cohort_kopeks'=>$reversed,'redemption_rows'=>$split['rows'],
      'redemption_connected'=>nrDiscountsEnabled()
    ]);
}

/** Owner pilot only; never called automatically by public registration. */
function nrOwnerPilotAllowed(PDO $db,string $account): bool {
    if(!nrEnabled()||!is_file(__DIR__.'/referrals-owner-pilot.enabled'))return false;
    $q=$db->prepare("SELECT 1 FROM numi_accounts WHERE id=? AND email_verified_at IS NOT NULL AND SHA2(LOWER(email),256)=?");
    $q->execute([$account,'f289c5906895cbbd1b42d74e4e2e07d531fc1af4e91bcf7e5700835856003d29']);
    return (bool)$q->fetchColumn();
}
function nrOwnerPilotGrant(PDO $db,string $account): int {
    if(!nrOwnerPilotAllowed($db,$account))throw new RuntimeException('REF_PILOT_NOT_ALLOWED');
    if($db->inTransaction())throw new RuntimeException('REF_PILOT_TRANSACTION_ACTIVE');
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT id FROM numi_accounts WHERE id=? FOR UPDATE');
        $q->execute([$account]);if(!$q->fetchColumn()||!nrOwnerPilotAllowed($db,$account))throw new RuntimeException('REF_PILOT_NOT_ALLOWED');
        $q=$db->prepare("INSERT INTO numi_referral_pilot_grants(grant_key,account_id,bonus_kopeks,created_at)
          VALUES('owner-pilot-20261129-v1',?,10000,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE grant_key=grant_key");
        $q->execute([$account]);
        $q=$db->prepare("SELECT bonus_kopeks FROM numi_referral_pilot_grants WHERE grant_key='owner-pilot-20261129-v1' AND account_id=?");
        $q->execute([$account]);$amount=(int)$q->fetchColumn();
        if($amount!==10000)throw new RuntimeException('REF_PILOT_GRANT_CONFLICT');
        $db->commit();return $amount;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

/** Separate kill switch: earned balances remain readable with discounts off. */
function nrDiscountsEnabled(): bool {
    return nrEnabled()&&is_file(__DIR__.'/referrals-discounts.enabled');
}
function nrAvailable(PDO $db,string $account): int {
    if(!nrQualified($db,$account))return 0;
    return nbBonusState($db,$account)['available_kopeks'];
}
/** Browser confirms the exact discount. Never silently increase the cash debit. */
function nrCheckoutSplit(PDO $db,string $account,array $input,int $gross): array {
    if($gross<=0)throw new InvalidArgumentException('REF_BAD_PRICE');
    $eligible=in_array($input['product_code']??'',NR_BONUS_PRODUCTS,true);
    $available=$eligible?nrAvailable($db,$account):0;
    $bonus=min($gross,$available);
    if(($input['use_bonus']??false)===true){
        $expected=$input['expected_bonus_kopeks']??null;
        if(!is_int($expected)||$expected!==$bonus)throw new RuntimeException('REAL_PRICE_CHANGED');
    }
    return ['gross_kopeks'=>$gross,'cash_kopeks'=>$gross-$bonus,'bonus_kopeks'=>$bonus];
}