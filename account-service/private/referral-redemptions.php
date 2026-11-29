<?php
declare(strict_types=1);
/**
 * Isolated bonus redemption accounting. No HTTP entry point, no access grant,
 * no wallet/receipt mutation. Checkout must explicitly integrate after review.
 * Caller must reserve and create the order in one account-locked transaction.
 */
require_once __DIR__.'/referrals.php';

function nrRedemptionSplit(int $gross,int $available,bool $useBonus): array {
    if($gross<=0||$available<0)throw new InvalidArgumentException('REF_BAD_PRICE');
    $bonus=$useBonus?min($gross,$available):0;
    return ['gross_kopeks'=>$gross,'cash_kopeks'=>$gross-$bonus,'bonus_kopeks'=>$bonus];
}

/** Re-evaluate confirmed, non-refunded source orders. Negative balance is
 * intentionally preserved when a previously spent award is later reversed. */
function nrRedemptionBalance(PDO $db,string $account): int {
    $q=$db->prepare("SELECT COALESCE(SUM(r.reward_kopeks),0)
       FROM numi_referral_rewards r
       JOIN numi_referral_bindings b ON b.invitee_id=r.invitee_id
       JOIN numi_orders o ON o.id=r.order_id AND o.account_id=r.invitee_id
       WHERE b.inviter_id=? AND b.state='active' AND b.inviter_id<>b.invitee_id
       AND r.release_at<=UTC_TIMESTAMP()
       AND o.status='paid' AND o.verified_at IS NOT NULL AND o.currency='RUB'
       AND o.provider IN ('real_wallet','real_subscription') AND o.amount_kopeks=r.amount_kopeks");
    $q->execute([$account]);$earned=(int)$q->fetchColumn();
    $q=$db->prepare("SELECT COALESCE(SUM(d.bonus_kopeks),0)
        FROM numi_referral_redemptions d JOIN numi_orders o ON o.id=d.order_id AND o.account_id=d.account_id
        WHERE d.account_id=? AND o.status IN ('pending','paid')");
    $q->execute([$account]);return $earned-(int)$q->fetchColumn();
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
        ||!in_array($o['product_code'],NR_PRODUCTS,true)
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
    if(!nrQualified($db,$account)||nrRedemptionBalance($db,$account)<$bonus)
        throw new RuntimeException('REF_INSUFFICIENT_BONUS_BALANCE');
    $q=$db->prepare('INSERT INTO numi_referral_redemptions(order_id,account_id,gross_kopeks,cash_kopeks,bonus_kopeks,club_price,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())');
    $q->execute([$order,$account,$gross,$cash,$bonus,(int)$clubPrice]);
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
    $q=$db->query("SELECT d.account_id,SUM(d.bonus_kopeks) spent FROM numi_referral_redemptions d
      JOIN numi_orders o ON o.id=d.order_id AND o.account_id=d.account_id
      WHERE o.status IN ('pending','paid') GROUP BY d.account_id");
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
        $id=$row['account_id'];$balances[$id]=($balances[$id]??0)-(int)$row['spent'];
    }
    $positive=0;$deficit=0;$suspended=0;
    foreach($balances as $id=>$balance){
        if($balance<0){$deficit-=$balance;continue;}
        if(nrQualified($db,(string)$id))$positive+=$balance;else $suspended+=$balance;
    }
    return ['mature_balance_kopeks'=>$positive,'pending_balance_kopeks'=>$pending,
      'deficit_kopeks'=>$deficit,'suspended_balance_kopeks'=>$suspended];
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
      'redemption_connected'=>false
    ]);
}
