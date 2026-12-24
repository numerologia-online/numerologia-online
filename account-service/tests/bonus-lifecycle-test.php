<?php
declare(strict_types=1);
// Isolated MySQL integration test. Never point NUMI_TEST_MYSQL_DSN at production.
$dsn=getenv('NUMI_TEST_MYSQL_DSN');
if(!$dsn || !str_contains($dsn,'dbname=numi_bonus_test'))throw new RuntimeException('TEST_DATABASE_REQUIRED');
$db=new PDO($dsn,'root','test',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
foreach([
 'numi_accounts(id VARCHAR(64) PRIMARY KEY)',
 'numi_orders(id VARCHAR(64) PRIMARY KEY,account_id VARCHAR(64),product_code VARCHAR(64),amount_kopeks BIGINT,currency VARCHAR(3),provider VARCHAR(32),status VARCHAR(32),verified_at DATETIME,created_at DATETIME)',
 'numi_entitlements(id VARCHAR(64) PRIMARY KEY,account_id VARCHAR(64),order_id VARCHAR(64),product_code VARCHAR(64),status VARCHAR(32),expires_at DATETIME)',
 'numi_referral_pilot_grants(grant_key VARCHAR(100) PRIMARY KEY,account_id VARCHAR(64),bonus_kopeks BIGINT,created_at DATETIME)',
 'numi_referral_rewards(order_id VARCHAR(64) PRIMARY KEY,invitee_id VARCHAR(64),reward_kopeks BIGINT,amount_kopeks BIGINT,release_at DATETIME)',
 'numi_referral_bindings(invitee_id VARCHAR(64) PRIMARY KEY,inviter_id VARCHAR(64),state VARCHAR(32))',
 'numi_referral_redemptions(order_id VARCHAR(64) PRIMARY KEY,account_id VARCHAR(64),gross_kopeks BIGINT,cash_kopeks BIGINT,bonus_kopeks BIGINT,club_price INT,created_at DATETIME)',
 'numi_bonus_burn_totals(account_id VARCHAR(64) PRIMARY KEY,burned_kopeks BIGINT UNSIGNED NOT NULL)'
] as $schema)$db->exec('CREATE TEMPORARY TABLE '.$schema);
require_once __DIR__.'/../private/referral-redemptions.php';
function checkBonus(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);}
$db->exec("INSERT INTO numi_accounts VALUES('a')");
$db->exec("INSERT INTO numi_orders VALUES('m','a','club_month',49000,'RUB','real_wallet','paid','2030-01-01','2030-01-01')");
$db->exec("INSERT INTO numi_entitlements VALUES('e','a','m','club_month','active','2030-02-01 12:00:00')");
$db->exec("INSERT INTO numi_referral_pilot_grants VALUES('gift','a',1000000,'2030-01-01')");
$s=nbBonusState($db,'a','2030-02-01 11:59:59');checkBonus($s['active']&&$s['available_kopeks']===1000000,'active');
$s=nbBonusState($db,'a','2030-02-01 12:00:00');checkBonus(!$s['active']&&$s['balance_kopeks']===1000000&&$s['seconds_remaining']===259200,'freeze');
$s=nbBonusState($db,'a','2030-02-04 11:59:59');checkBonus($s['balance_kopeks']===1000000&&$s['seconds_remaining']===1,'last second');
$db->exec("INSERT INTO numi_orders VALUES('day','a','club_month',100,'RUB','real_wallet','paid','2030-02-02','2030-02-02')");
$db->exec("INSERT INTO numi_entitlements VALUES('daye','a','day','club_month','active','2030-02-05 12:00:00')");
$s=nbBonusState($db,'a','2030-02-04 12:00:00');checkBonus($s['active']&&$s['available_kopeks']===1000000,'day unlocks gifted bonuses');
$s=nbBonusState($db,'a','2030-02-05 12:00:00');checkBonus(!$s['active']&&$s['balance_kopeks']===1000000&&$s['seconds_remaining']===259200,'day plan gets 72-hour freeze');
$s=nbBonusState($db,'a','2030-02-08 11:59:59');checkBonus($s['balance_kopeks']===1000000&&$s['seconds_remaining']===1,'day freeze last second');
checkBonus(nbBonusState($db,'a','2030-02-08 12:00:00')['balance_kopeks']===0,'day expiry burns only after freeze');
$db->exec("INSERT INTO numi_orders VALUES('new','a','club_month',99000,'RUB','real_wallet','paid','2030-02-08 12:00:00','2030-02-08 12:00:00')");
$db->exec("INSERT INTO numi_entitlements VALUES('newe','a','new','club_month','active','2030-03-08 12:00:00')");
checkBonus(nbBonusState($db,'a','2030-02-08 12:00:00')['available_kopeks']===0,'new subscription starts with no bonuses');
$db->exec("INSERT INTO numi_referral_pilot_grants VALUES('newgift','a',200000,'2030-02-08 12:00:00')");
checkBonus(nbBonusState($db,'a','2030-02-08 12:00:00')['available_kopeks']===200000,'new credit');
$split=nrCheckoutSplit($db,'a',['product_code'=>'year_full'],99000);
checkBonus($split['bonus_kopeks']===99000&&$split['cash_kopeks']===0,'bonus first');
checkBonus(nrCheckoutSplit($db,'a',['product_code'=>'club_month'],49000)['bonus_kopeks']===0,'no subscription bonus payment');
$db->exec("INSERT INTO numi_orders VALUES('pending','a','club_month',49000,'RUB','real_subscription','pending',NULL,'2030-03-07')");
$s=nbBonusState($db,'a','2030-03-09');checkBonus($s['payment_pending']&&$s['available_kopeks']===0,'pending reconciliation');
$s=nbBonusState($db,'a','2030-03-03','pending');checkBonus($s['active']&&$s['available_kopeks']===200000,'timely capture');
$db->exec("DELETE FROM numi_orders WHERE id='pending'");
$s=nbBonusState($db,'a','2030-03-11 12:00:00');checkBonus($s['balance_kopeks']===0,'late expiration');
echo "BONUS_LIFECYCLE_TESTS_OK\n";
