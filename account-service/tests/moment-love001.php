<?php
declare(strict_types=1);
require __DIR__.'/../private/moment-love001.php';
function eq($a,$b,string $label):void {if($a!==$b)throw new RuntimeException($label.': '.json_encode([$a,$b]));}
eq(momLovePeriod('1986-09-09','2026-09-08'),['личный_год'=>9,'личный_месяц'=>9],'before birthday');
eq(momLovePeriod('1986-09-09','2026-09-09'),['личный_год'=>1,'личный_месяц'=>1],'birthday');
eq(momLovePeriod('1986-09-09','2026-11-29'),['личный_год'=>1,'личный_месяц'=>3],'November');
eq(momLovePeriod('1986-09-09','2026-12-01'),['личный_год'=>1,'личный_месяц'=>4],'December');
$a=momLoveData('1988-02-14','1985-10-31','2026-11-17');
$b=momLoveData('1988-02-14','1985-10-31','2026-12-17');
$c=momLoveData('1988-02-14','1997-10-31','2026-11-17');
eq(count($a),5,'five blocks');
foreach(['матрица_мужчины_22','матрица_женщины_22','совместимость_22'] as $k){eq($a[$k],$b[$k],'stable matrix');eq(count($a[$k]),5,'five positions');}
if($a['личные_месяцы_1_9']===$b['личные_месяцы_1_9'])throw new RuntimeException('MONTH');
if($a['матрица_мужчины_22']===$c['матрица_мужчины_22']||$a['совместимость_22']===$c['совместимость_22'])throw new RuntimeException('YEAR');
try{momLoveData('2027-01-01','1985-10-31','2026-11-17');throw new RuntimeException('FUTURE_NOT_REJECTED');}catch(InvalidArgumentException $e){}
$payload=momLoveMessages('1988-02-14','1985-10-31','2026-11-17');
eq(count($payload),2,'messages');
if(str_contains($payload[1]['content'],'1988-02-14'))throw new RuntimeException('RAW_DATE');
echo json_encode($a,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
