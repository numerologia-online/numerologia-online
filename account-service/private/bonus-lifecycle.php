<?php
declare(strict_types=1);
require_once __DIR__.'/bonus-expiring.php';
/** All timestamps are UTC. The burn total is permanent, including after renewal. */
function nbBonusWindow(?string $expiry, ?string $firstCredit, DateTimeImmutable $now): array {
    $tz=new DateTimeZone('UTC');
    $end=$expiry!==null?new DateTimeImmutable($expiry,$tz):null;
    $deadline=$end?->add(new DateInterval('PT72H'));
    if($deadline===null && $firstCredit!==null)
        $deadline=(new DateTimeImmutable($firstCredit,$tz))->add(new DateInterval('PT72H'));
    $active=$end!==null && $now<$end;
    return ['active'=>$active,'deadline'=>$deadline?->format('Y-m-d H:i:s'),
        'expired'=>!$active && $deadline!==null && $now>=$deadline,
        'seconds'=>$active||$deadline===null?0:max(0,$deadline->getTimestamp()-$now->getTimestamp())];
}
/** Serialize all balance changes against checkout and subscription settlement.
 * Pending provider payments can have been captured before their callback arrives.
 * Hold expiration until they are reconciled; frozen funds remain unspendable.
 */
function nbBonusState(PDO $db,string $account,?string $at=null,?string $settlingOrder=null): array {
    $own=!$db->inTransaction();
    if($own)$db->beginTransaction();
    try {
        $q=$db->prepare('SELECT id FROM numi_accounts WHERE id=? FOR UPDATE');
        $q->execute([$account]);if(!$q->fetchColumn())throw new RuntimeException('ACCOUNT_NOT_FOUND');
        $now=$at!==null?new DateTimeImmutable($at,new DateTimeZone('UTC')):new DateTimeImmutable('now',new DateTimeZone('UTC'));
        $q=$db->prepare("SELECT MAX(e.expires_at) FROM numi_entitlements e
            JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
            WHERE e.account_id=? AND e.product_code='club_month' AND e.status='active'
            AND o.product_code='club_month' AND o.status='paid' AND o.verified_at IS NOT NULL
            AND o.currency='RUB' AND o.amount_kopeks IN (100,2900,49000,99000)
            AND o.provider IN ('real_wallet','real_subscription')");
        $q->execute([$account]);$expiry=$q->fetchColumn()?:null;
        $first=null;
        if($expiry===null){
            $q=$db->prepare("SELECT MIN(t) FROM (
                SELECT created_at t FROM numi_referral_pilot_grants WHERE account_id=?
                UNION ALL SELECT r.release_at t FROM numi_referral_rewards r
                JOIN numi_referral_bindings b ON b.invitee_id=r.invitee_id WHERE b.inviter_id=?
            ) credits");
            $q->execute([$account,$account]);$first=$q->fetchColumn()?:null;
        }
        $window=nbBonusWindow($expiry,$first,$now);
        $q=$db->prepare('SELECT burned_kopeks FROM numi_bonus_burn_totals WHERE account_id=? FOR UPDATE');
        $q->execute([$account]);$burned=(int)($q->fetchColumn()?:0);
        $raw=nrRawRedemptionBalance($db,$account);
        $balance=max(0,$raw-$burned);
        $dailyLimit=null;$dailyUsed=0;
        $q=$db->prepare("SELECT o.verified_at,e.expires_at FROM numi_entitlements e
            JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
            WHERE e.account_id=? AND e.product_code='club_month' AND e.status='active'
              AND e.expires_at>? AND o.product_code='club_month' AND o.status='paid'
              AND o.verified_at IS NOT NULL AND o.currency='RUB'
              AND o.amount_kopeks IN (100,2900)
              AND o.provider IN ('real_wallet','real_subscription')
            ORDER BY e.expires_at DESC,o.verified_at DESC LIMIT 1");
        $q->execute([$account,$now->format('Y-m-d H:i:s')]);$dayPlan=$q->fetch(PDO::FETCH_ASSOC);
        if($dayPlan){
            $dailyLimit=10000;
            $q=$db->prepare("SELECT COALESCE(SUM(d.bonus_kopeks),0)
                FROM numi_referral_redemptions d
                JOIN numi_orders ro ON ro.id=d.order_id AND ro.account_id=d.account_id
                WHERE d.account_id=? AND d.created_at>=? AND d.created_at<?
                  AND ro.status IN ('pending','paid')");
            $q->execute([$account,$dayPlan['verified_at'],$dayPlan['expires_at']]);
            $dailyUsed=(int)$q->fetchColumn();
        }
        $held=false;
        if($window['expired'] && $balance>0){
            if($expiry!==null){
                $q=$db->prepare("SELECT 1 FROM numi_orders WHERE account_id=? AND product_code='club_month'
                    AND provider='real_subscription' AND status='pending' AND amount_kopeks IN (100,2900,49000,99000)
                    AND created_at<? AND (? IS NULL OR id<>?) LIMIT 1");
                $q->execute([$account,$window['deadline'],$settlingOrder,$settlingOrder]);$held=(bool)$q->fetchColumn();
            }
            if($held && $settlingOrder!==null)throw new RuntimeException('BONUS_PAYMENT_RECONCILIATION_REQUIRED');
            if(!$held){
                $protected=neProtectedNewYear($db,$account,$now->format('Y-m-d H:i:s'));
                $burnable=max(0,$balance-(int)$protected['amount']);
                if($burnable>0){
                    neRecordBurn($db,$account,$burnable,$now->format('Y-m-d H:i:s'));
                    $db->prepare("INSERT INTO numi_bonus_burn_totals(account_id,burned_kopeks)
                        VALUES(?,?) ON DUPLICATE KEY UPDATE burned_kopeks=VALUES(burned_kopeks)")
                        ->execute([$account,$burned+$burnable]);
                    $balance-=$burnable;
                }
            }
        }
        $available=$window['active']?$balance:0;
        if($dailyLimit!==null)$available=min($available,max(0,$dailyLimit-$dailyUsed));
        $displayDeadline=$window['active']?null:$window['deadline'];
        $displaySeconds=$window['active']?0:$window['seconds'];
        if(!$window['active'] && !$held && $balance>0){
            $protected=neProtectedNewYear($db,$account,$now->format('Y-m-d H:i:s'));
            if($protected['deadline']!==null && (int)$protected['amount']>0){
                if($balance<=(int)$protected['amount'] || $displayDeadline===null || $protected['deadline']<$displayDeadline){
                    $displayDeadline=$protected['deadline'];
                    $displaySeconds=max(0,(new DateTimeImmutable($displayDeadline,new DateTimeZone('UTC')))->getTimestamp()-$now->getTimestamp());
                }
            }
        }
        $result=['active'=>$window['active'],'balance_kopeks'=>$balance,
            'available_kopeks'=>$available,'daily_bonus_limit_kopeks'=>$dailyLimit,
            'daily_bonus_used_kopeks'=>$dailyUsed,
            'deadline'=>$displayDeadline,
            'server_now'=>$now->format('Y-m-d H:i:s'),'seconds_remaining'=>$displaySeconds,
            'payment_pending'=>$held];
        if($own)$db->commit();
        return $result;
    } catch(Throwable $e){if($own&&$db->inTransaction())$db->rollBack();throw $e;}
}

