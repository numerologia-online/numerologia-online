<?php
declare(strict_types=1);
require __DIR__.'/../private/club-plans.php';
function naStoreExpiry(string $code,DateTimeImmutable $now): string {
    $next=$now->modify('first day of next month');
    return $next->setDate((int)$next->format('Y'),(int)$next->format('m'),min((int)$now->format('d'),(int)$next->format('t')))->format('Y-m-d H:i:s');
}
function naLiveRecurringAllowed(array $c): bool {return ($c['approved']??false)===true;}
function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
foreach(['day'=>[100,0,false],'month'=>[49000,49000,true],'max'=>[99000,200000,true]] as $id=>$v){
    $p=naClubPlan($id);check([$p['price_kopeks'],$p['bonus_kopeks'],$p['recurring']]===$v,$id);
    check(naClubPlanFromPrice($v[0])['id']===$id,'price identity '.$id);
}
$now=new DateTimeImmutable('2026-12-14 08:34:12',new DateTimeZone('UTC'));
check(naClubPlanExpiry(100,$now)==='2026-12-15 08:34:12','exact day');
check(naClubPlanExpiry(99000,$now)==='2027-01-14 08:34:12','month');
try{naClubPlanAssertConsent(naClubPlan('day'),true);throw new LogicException('day auto accepted');}
catch(InvalidArgumentException $e){check($e->getMessage()==='CLUB_DAY_NO_RENEWAL','day refusal');}
check(!naClubPlansEnabled(['approved'=>true]),'flag off by default');
check(!naClubPlansEnabled(['live_club_plans_enabled'=>true]),'approval required');
check(naClubPlansEnabled(['live_club_plans_enabled'=>true,'approved'=>true]),'both flags');
echo "Club tariff policy OK\n";
