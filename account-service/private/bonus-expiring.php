<?php
declare(strict_types=1);

/** Time-limited grants are included in the usual bonus balance. Every
 * redemption consumes the earliest-expiring active grant first. The expired
 * unused amount is excluded, while spent and lifecycle-burned amounts remain
 * in the ledger so ordinary bonuses cannot be deducted twice. */
function neUsed(PDO $db,string $key): int {
    $q=$db->prepare("SELECT COALESCE(SUM(a.bonus_kopeks),0)
      FROM numi_bonus_expiring_allocations a
      JOIN numi_orders o ON o.id=a.order_id
      WHERE a.grant_key=? AND o.status IN ('pending','paid')");
    $q->execute([$key]);return (int)$q->fetchColumn();
}
function neActive(PDO $db,string $account,string $at): array {
    if(!$db->inTransaction())throw new RuntimeException('EXPIRING_BONUS_TRANSACTION_REQUIRED');
    $q=$db->prepare('SELECT grant_key,amount_kopeks,burned_kopeks,expires_at FROM numi_bonus_expiring_grants WHERE account_id=? AND expires_at>? ORDER BY expires_at,grant_key FOR UPDATE');
    $q->execute([$account,$at]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function neIsProtectedNewYear(string $key): bool {
    foreach(['newyear-2027-premium-','newyear-2027-club490-','newyear-2027-everyone-'] as $prefix)
        if(str_starts_with($key,$prefix))return true;
    return false;
}
function neAllocate(PDO $db,string $account,string $order,int $bonus): void {
    if(!$db->inTransaction())throw new RuntimeException('EXPIRING_BONUS_TRANSACTION_REQUIRED');
    $now=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    foreach(neActive($db,$account,$now) as $grant){
        $left=max(0,(int)$grant['amount_kopeks']-(int)$grant['burned_kopeks']-neUsed($db,(string)$grant['grant_key']));
        $take=min($left,$bonus);
        if($take>0){
            $q=$db->prepare('INSERT INTO numi_bonus_expiring_allocations(grant_key,order_id,bonus_kopeks) VALUES(?,?,?)');
            $q->execute([(string)$grant['grant_key'],$order,$take]);$bonus-=$take;
        }
        if($bonus<=0)break;
    }
}
function neRecordBurn(PDO $db,string $account,int $amount,string $at): void {
    if(!$db->inTransaction())throw new RuntimeException('EXPIRING_BONUS_TRANSACTION_REQUIRED');
    foreach(neActive($db,$account,$at) as $grant){
        if(neIsProtectedNewYear((string)$grant['grant_key']))continue;
        $left=max(0,(int)$grant['amount_kopeks']-(int)$grant['burned_kopeks']-neUsed($db,(string)$grant['grant_key']));
        $take=min($left,$amount);
        if($take>0){
            $q=$db->prepare('UPDATE numi_bonus_expiring_grants SET burned_kopeks=burned_kopeks+? WHERE grant_key=?');
            $q->execute([$take,(string)$grant['grant_key']]);$amount-=$take;
        }
        if($amount<=0)break;
    }
}
/** New Year gifts remain frozen without a subscription until their own
 * deadline. Other balances keep their normal subscription grace period. */
function neProtectedNewYear(PDO $db,string $account,string $at): array {
    $amount=0;$deadline=null;
    foreach(neActive($db,$account,$at) as $grant){
        if(!neIsProtectedNewYear((string)$grant['grant_key']))continue;
        $left=max(0,(int)$grant['amount_kopeks']-(int)$grant['burned_kopeks']-neUsed($db,(string)$grant['grant_key']));
        if($left>0){
            $amount+=$left;
            if($deadline===null||(string)$grant['expires_at']<$deadline)$deadline=(string)$grant['expires_at'];
        }
    }
    return ['amount'=>$amount,'deadline'=>$deadline];
}
function neExpiredAdjustment(PDO $db,string $account): int {
    $q=$db->prepare('SELECT grant_key,amount_kopeks,burned_kopeks FROM numi_bonus_expiring_grants WHERE account_id=? AND expires_at<=UTC_TIMESTAMP()');
    $q->execute([$account]);$sum=0;
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $grant)
        $sum+=max(0,(int)$grant['amount_kopeks']-(int)$grant['burned_kopeks']-neUsed($db,(string)$grant['grant_key']));
    return $sum;
}

