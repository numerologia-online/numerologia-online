<?php
declare(strict_types=1);
define('NUMI_PARTNERS_TEST',true);
ob_start(); // PHP CLI visit tests use setcookie(); do not emit headers first.
require __DIR__ . '/../numi-partners.php';
function check(bool $ok, string $what): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $what);
    echo 'PASS ' . $what . PHP_EOL;
}
check(npCode('Vasya_1')==='vasya_1' && npCode('x')===null && npCode('../evil')===null, 'strict partner codes');
check(!npOwner(null) && !npOwner(['email'=>'x@example.org','email_verified_at'=>'2026-11-01']), 'owner-only reporting');
$dsn = getenv('NP_TEST_DSN');
if (!$dsn) {echo "MySQL required; set NP_TEST_DSN\n";exit(2);}
$db = new PDO($dsn,'root','partners_test_only',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES=>false,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
]);
$db->exec("SET time_zone='+00:00'");
$db->exec('CREATE TABLE numi_accounts (id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
$db->exec("CREATE TABLE numi_orders (
    id CHAR(36) PRIMARY KEY,account_id CHAR(36) NOT NULL, product_code VARCHAR(64),
    amount_kopeks INT, currency CHAR(3),provider VARCHAR(50),status VARCHAR(16),
    verified_at DATETIME,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
)");
$schema = file_get_contents(__DIR__ . '/../schema.sql');
foreach (explode(';',$schema) as $statement) if (trim($statement) !== '') $db->exec($statement);
check(npTablesReady($db),'isolated schema installed');
$db->exec("INSERT INTO numi_partner_codes(code,label,rate_bps) VALUES
    ('anna','Anna',2500),('vasya','Vasya',2000)");
$anna=(int)$db->query("SELECT id FROM numi_partner_codes WHERE code='anna'")->fetchColumn();
$vasya=(int)$db->query("SELECT id FROM numi_partner_codes WHERE code='vasya'")->fetchColumn();
$account='33333333-3333-4333-8333-333333333333';
$old='44444444-4444-4444-8444-444444444444';
$raw=npToken(); $other=npToken();
$db->prepare('INSERT INTO numi_partner_tokens(token_hash,partner_id,expires_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))')
    ->execute([hash('sha256',$raw),$anna]);
$db->prepare('INSERT INTO numi_partner_tokens(token_hash,partner_id,expires_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY))')
    ->execute([hash('sha256',$other),$vasya]);
$db->prepare('INSERT INTO numi_accounts(id) VALUES(?),(?)')->execute([$account,$old]);
check(npBind($db,['id'=>$account],$raw),'first touch binds account');
check(!npBind($db,['id'=>$account],$other),'second partner cannot overwrite first touch');
$_COOKIE[NP_COOKIE]=$raw;
check(npVisit($db,'anna',null)['ok'],'valid landing records a click');
check(npVisit($db,'anna',null)['ok'],'duplicate visit accepted');
check(npNumberId(npPublicNumber($anna))===$anna && npNumberId(npPublicNumber($vasya))===$vasya,'numeric public codes stable and distinct');
check(npNumberId('000001')===null && npNumberId('728492')===null,'malformed numbers refused');
check(npVisit($db,'',null,npNumberId(npPublicNumber($anna)))['ok'],'numeric link preserves legacy attribution');
check(!npVisit($db,'',null,999999)['ok'],'unknown numeric partner refused');
$count=(int)$db->query('SELECT COUNT(*) FROM numi_partner_clicks')->fetchColumn();
check($count===1,'retries within 30 seconds deduplicate clicks');
$insert=$db->prepare('INSERT INTO numi_orders(id,account_id,product_code,amount_kopeks,currency,provider,status,verified_at,created_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP())');
$base='00000000-0000-4000-8000-';
$orders=[
    ['000000000001',$account,49000,'RUB','real_wallet','paid','NOW'],
    ['000000000002',$account,9900,'RUB','real_wallet','paid','NOW'],
    ['000000000003',$account,99000,'RUB','real_wallet','pending',null],
    ['000000000004',$account,20000,'RUB','real_wallet','refunded','NOW'],
    ['000000000005',$account,20000,'RUB','sandbox','paid','NOW'],
    ['000000000007',$account,0,'RUB','referral_bonus','paid','NOW'],
    ['000000000008',$account,20000,'RUB','club_question_gift','paid','NOW'],
    ['000000000009',$account,20000,'RUB','unknown_provider','paid','NOW'],
    ['000000000010',$account,2900,'RUB','real_subscription','paid','NOW'],
];
foreach($orders as [$suffix,$id,$sum,$currency,$provider,$status,$verified]){
    $stmt=$verified===null?'NULL':'UTC_TIMESTAMP()';
    $db->prepare('INSERT INTO numi_orders(id,account_id,product_code,amount_kopeks,currency,provider,status,verified_at,created_at) VALUES(?,?,?,?,?,?,?,' . $stmt . ',UTC_TIMESTAMP())')
        ->execute([$base.$suffix,$id,'full',$sum,$currency,$provider,$status]);
}
$db->prepare("INSERT INTO numi_orders(id,account_id,product_code,amount_kopeks,currency,provider,status,verified_at,created_at)
  VALUES(?,?, 'full',9900,'RUB','real_wallet','paid',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY),DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY))")
  ->execute([$base.'000000000006',$old]);
check(!npBind($db,['id'=>$old],$other),'past customer not attributed retroactively');
$day=(new DateTimeImmutable('now',new DateTimeZone('Europe/Samara')))->format('Y-m-d');
$report=npReport($db,$day,$day);
$rows=array_column($report['partners'],null,'code');
check($rows['anna']['clicks']===1 && $rows['anna']['unique_links']===1,'accurate click and browser count');
check($rows['anna']['accounts']===1 && $rows['anna']['registrations']===1,'new registrations and linked accounts');
check($rows['anna']['buyers']===1 && $rows['anna']['paid_orders']===3,'confirmed buyer and orders');
check($rows['anna']['revenue_kopeks']===61800 && $rows['anna']['commission_kopeks']===15450,'net confirmed revenue and 25 percent commission');
check($rows['vasya']['paid_orders']===0,'other partners do not inherit sales');
$db->prepare("UPDATE numi_orders SET status='refunded' WHERE id=?")->execute([$base.'000000000001']);
$after=npReport($db,$day,$day);
$annaAfter=array_column($after['partners'],null,'code')['anna'];
check($annaAfter['revenue_kopeks']===12800 && $annaAfter['commission_kopeks']===3200,'refunded order immediately excluded from estimates');
// The report is based on registration, not click expiry or a rolling payment window.
$db->prepare("UPDATE numi_accounts SET created_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 MONTH) WHERE id=?")->execute([$account]);
$db->prepare("UPDATE numi_partner_accounts SET bound_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 MONTH),expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MONTH) WHERE account_id=?")->execute([$account]);
check(array_column(npReport($db,$day,$day)['partners'],null,'code')['anna']['revenue_kopeks']===12800,'month two purchases count even after original token expired');
$db->prepare("UPDATE numi_accounts SET created_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 3 MONTH) WHERE id=?")->execute([$account]);
check(array_column(npReport($db,$day,$day)['partners'],null,'code')['anna']['revenue_kopeks']===0,'three calendar month boundary excludes further payments');
$link=npViewLink($db,'anna');
$key=substr($link,strrpos($link,'#')+1);
check(strlen($key)===64 && npViewLink($db,'anna')===$link,'stable private link');
$view=npPublicView($db,$key);
check($view['name']==='Anna' && $view['clicks']===1 && $view['commission_kopeks']===0,'private dashboard matches owner statistics');
check($view['url']===npPublicUrl($anna) && $rows['anna']['url']===$view['url'],'both dashboards use the same numeric link');
$created=npCreate($db,['label'=>'New creator','rate_bps'=>2500]);
check($created['ok'] && preg_match('~[?]id=[0-9]+$~D',$created['url'])===1,'new partner gets automatic numeric link');
check(array_keys($view)===['ok','name','url','clicks','registrations','buyers','paid_orders','commission_kopeks','paid_out_kopeks','available_kopeks','overpaid_kopeks','payouts'],'only allowed partner statistics returned');
$otherLink=npViewLink($db,'vasya');
check(npPublicView($db,substr($otherLink,-64))['name']==='Vasya','partner keys isolated');
check(npPublicView($db,'anna')===null && npPublicView($db,str_repeat('0',64))===null,'guessable codes and invalid keys refused');
$new=npViewLink($db,'anna',true);
check($new!==$link && npPublicView($db,$key)===null && npPublicView($db,substr($new,-64))['name']==='Anna','rotation revokes previous link');
// Restore eligible purchases for settlement tests. All records are disposable fixtures.
$db->prepare("UPDATE numi_accounts SET created_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 MONTH) WHERE id=?")->execute([$account]);
$balance=npPayoutBalances($db,$anna)[$anna];
check($balance['available_kopeks']===3200 && $balance['paid_out_kopeks']===0,'lifetime payable independent of date filter');
$pay=['code'=>'anna','amount_kopeks'=>2000,'request_key'=>str_repeat('a',32)];
check(npPayout($db,$pay)['ok'],'owner ledger records manual partial payout');
check(npPayout($db,$pay)['duplicate']===true,'duplicate submission idempotent');
check(!npPayout($db,array_replace($pay,['amount_kopeks'=>1000]))['ok'],'idempotency key cannot be reused for a different amount');
check(!npPayout($db,['code'=>'anna','amount_kopeks'=>1201,'request_key'=>str_repeat('b',32)])['ok'],'overpayment rejected');
check(!npPayout($db,['code'=>'anna','amount_kopeks'=>0,'request_key'=>str_repeat('c',32)])['ok'],'zero payment refused');
check(!npPayout($db,['code'=>'vasya','amount_kopeks'=>1,'request_key'=>str_repeat('d',32)])['ok'],'other partner cannot consume earnings');
$report=npReport($db,'2020-01-01','2020-01-01',$anna)['partners'][0];
check($report['commission_kopeks']===0 && $report['total_commission_kopeks']===3200 && $report['available_kopeks']===1200,'settlement independent of date filter');
check(npPayout($db,['code'=>'anna','amount_kopeks'=>1200,'request_key'=>str_repeat('e',32)])['ok'],'full remaining balance recorded');
$v=npPublicView($db,substr($new,-64));
check($v['commission_kopeks']===3200 && $v['paid_out_kopeks']===3200 && $v['available_kopeks']===0 && count($v['payouts'])===2,'private view shows zero balance and preserved history');
check(npPublicView($db,substr($otherLink,-64))['payouts']===[],'private payout history isolated');
$db->prepare("UPDATE numi_orders SET status='refunded' WHERE id=?")->execute([$base.'000000000002']);
$v=npPublicView($db,substr($new,-64));
check($v['available_kopeks']===0 && $v['paid_out_kopeks']===3200 && $v['overpaid_kopeks']===2475,'late refund never erases paid history or creates negative payable');
echo "All partner integration tests passed\n";
