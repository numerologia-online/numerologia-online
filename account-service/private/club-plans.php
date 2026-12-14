<?php
declare(strict_types=1);
/** Canonical server-side Club tariff policy, in integer kopeks. */
function naClubPlans(): array {
    return [
        'day'=>['id'=>'day','price_kopeks'=>100,'bonus_kopeks'=>0,'period'=>'day','recurring'=>false],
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
