<?php
declare(strict_types=1);
/** Canonical server-side Club tariff policy, in integer kopeks. */
function naClubPlans(): array {
    return [
        'day'=>['id'=>'day','price_kopeks'=>2900,'bonus_kopeks'=>0,'period'=>'day','recurring'=>false],
        'month'=>['id'=>'month','price_kopeks'=>49000,'bonus_kopeks'=>49000,'period'=>'month','recurring'=>true],
        'max'=>['id'=>'max','price_kopeks'=>99000,'bonus_kopeks'=>200000,'period'=>'month','recurring'=>true],
    ];
}
function naClubPlan(mixed $id): array {
    $plans=naClubPlans();
    if(!is_string($id)||!isset($plans[$id]))throw new InvalidArgumentException('INVALID_CLUB_PLAN');
    return $plans[$id];
}
function naClubPlanFromPrice(int $price): array {
    foreach(naClubPlans() as $plan)if($plan['price_kopeks']===$price)return $plan;
    throw new RuntimeException('INVALID_CLUB_PLAN_PRICE');
}
function naClubPlansEnabled(array $config): bool {
    return (($config['live_club_plans_enabled']??false)===true || is_file(__DIR__.'/club-plans.enabled')) && naLiveRecurringAllowed($config);
}
function naClubPlanExpiry(int $price,DateTimeImmutable $start): string {
    return naClubPlanFromPrice($price)['period']==='day'
        ?$start->setTimezone(new DateTimeZone('UTC'))->add(new DateInterval('PT24H'))->format('Y-m-d H:i:s')
        :naStoreExpiry('club_month',$start);
}
function naClubPlanAssertConsent(array $plan,bool $auto): void {
    if($auto&&!$plan['recurring'])throw new InvalidArgumentException('CLUB_DAY_NO_RENEWAL');
}
/** A confirmed Club purchase starts a new period. Preserve old orders and awards. */
function naClubEndPreviousPeriods(PDO $db,string $accountId,string $newOrderId,string $at): void {
    if(!$db->inTransaction())throw new RuntimeException('CLUB_PERIOD_TRANSACTION_REQUIRED');
    $db->prepare("UPDATE numi_entitlements e
        JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
        SET e.expires_at=?
        WHERE e.account_id=? AND e.product_code='club_month' AND e.order_id<>?
          AND e.status='active' AND e.expires_at>? AND o.product_code='club_month'
          AND o.status='paid' AND o.verified_at IS NOT NULL
          AND o.provider IN ('real_wallet','real_subscription','referral_bonus')")
        ->execute([$at,$accountId,$newOrderId,$at]);
}
/** Idempotent correction of a previously stacked Club period.
 * Only confirmed real-money repeat purchases with demonstrable overlap qualify.
 * No order, bonus, wallet or consent mutation. Single purchases remain untouched.
 */
function naClubCorrectStackedPeriod(PDO $db,string $accountId): bool {
    $db->beginTransaction();
    try{
        $lock=$db->prepare('SELECT id FROM numi_accounts WHERE id=? FOR UPDATE');
        $lock->execute([$accountId]);if(!$lock->fetchColumn())throw new RuntimeException('ACCOUNT_NOT_FOUND');
        $pending=$db->prepare("SELECT 1 FROM numi_orders WHERE account_id=? AND product_code='club_month' AND status='pending' LIMIT 1");
        $pending->execute([$accountId]);
        if($pending->fetchColumn()){$db->commit();return false;}
        $q=$db->prepare("SELECT e.id AS entitlement_id,e.expires_at,o.id AS order_id,o.amount_kopeks,o.provider,o.verified_at
            FROM numi_entitlements e JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
            WHERE e.account_id=? AND e.product_code='club_month' AND e.status='active'
              AND o.product_code='club_month' AND o.status='paid' AND o.verified_at IS NOT NULL
              AND o.currency='RUB' AND o.provider IN ('real_wallet','real_subscription','referral_bonus')
            ORDER BY o.verified_at DESC,o.id DESC LIMIT 2 FOR UPDATE");
        $q->execute([$accountId]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==2){$db->commit();return false;}
        [$latest,$previous]=$rows;
        $price=(int)$latest['amount_kopeks'];
        if(!in_array($price,[49000,99000],true)||!in_array($latest['provider'],['real_wallet','real_subscription'],true)
          ||!in_array((int)$previous['amount_kopeks'],[0,100,49000,99000],true)
          ||((int)$previous['amount_kopeks']===0 && $previous['provider']!=='referral_bonus')
          ||$previous['verified_at']>=$latest['verified_at']
          ||!is_string($latest['expires_at'])||!is_string($previous['expires_at'])
          ||$previous['expires_at']<=$latest['verified_at']){$db->commit();return false;}
        $tz=new DateTimeZone('UTC');$paid=new DateTimeImmutable($latest['verified_at'],$tz);
        $old=new DateTimeImmutable($previous['expires_at'],$tz);
        $remaining=$old->getTimestamp()-$paid->getTimestamp();
        // A verified monthly purchase cannot have more than 31 days left.
        // Historical imports can differ from the precise former stacking formula.
        // Require two confirmed overlapping purchases, and retain the other
        // repair safeguards (no pending order, current source, unexpired term).
        $maxRemaining=(new DateTimeImmutable('now',$tz))->add(new DateInterval('P31D'))->format('Y-m-d H:i:s');
        $overlong=$latest['expires_at']>$maxRemaining;
        if($remaining<=0
          ||(!$overlong&&$latest['expires_at']!==naClubPlanExpiry($price,$old))){$db->commit();return false;}
        $pref=$db->prepare("SELECT source_order_id FROM numi_subscription_settings WHERE account_id=? AND product_code='club_month' FOR UPDATE");
        $pref->execute([$accountId]);if($pref->fetchColumn()!==$latest['order_id']){$db->commit();return false;}
        $correct=naClubPlanExpiry($price,$paid);
        // Do not retroactively revoke a period which is still displayed as paid.
        // Expired corrected periods require separate review to avoid surprise charges.
        if($correct<=gmdate('Y-m-d H:i:s')||$correct>=$latest['expires_at']){$db->commit();return false;}
        $u=$db->prepare("UPDATE numi_entitlements SET expires_at=? WHERE id=? AND account_id=? AND order_id=? AND expires_at=? AND status='active'");
        $u->execute([$correct,$latest['entitlement_id'],$accountId,$latest['order_id'],$latest['expires_at']]);
        if($u->rowCount()!==1)throw new RuntimeException('CLUB_PERIOD_REPAIR_CONFLICT');
        naClubEndPreviousPeriods($db,$accountId,$latest['order_id'],$latest['verified_at']);
        $db->commit();return true;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

