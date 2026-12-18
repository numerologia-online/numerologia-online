<?php
declare(strict_types=1);
// Money pilot uses the existing account authorization. No billing or public release.
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
function moneyPilotReply(int $status,array $payload): never {
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    exit;
}
function moneyPilotDate(mixed $value): bool {
    if(!is_string($value)||!preg_match('/^(19|20)\d\d-\d\d-\d\d$/D',$value))return false;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    return $d instanceof DateTimeImmutable&&$d->format('Y-m-d')===$value;
}
try {
    $db=naDB();$account=naCurrent($db);
    if(!naTestOwner($account))moneyPilotReply(403,['ok'=>false,'error'=>'OWNER_LOGIN_REQUIRED']);
    $engine=dirname(__DIR__,3).'/private/numi-account-20261031/moment-money001.php';
    if($_SERVER['REQUEST_METHOD']==='GET'){
        // Readiness check for the signed-in owner only; never invoke the AI provider.
        if(!is_file($engine)||!is_readable($engine))
            moneyPilotReply(200,['ok'=>true,'owner'=>true,'ready'=>false,'stage'=>'engine']);
        try {
            require_once $engine;
            if(!function_exists('momMoney001Data')||!function_exists('momMoney001Generate')||!function_exists('niCloudCall'))
                throw new RuntimeException('ENGINE_FUNCTION_MISSING');
            $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
            $check=momMoney001Data('1990-04-15',$today);
            if(!isset($check['личный_год_1_9'],$check['личный_месяц_1_9'],$check['показатели_матрицы_1_22']))
                throw new RuntimeException('CALCULATION_INVALID');
            moneyPilotReply(200,['ok'=>true,'owner'=>true,'ready'=>true,'stage'=>'calculation']);
        } catch(Throwable $e) {
            error_log('MONEY001_READINESS:'.get_class($e));
            moneyPilotReply(200,['ok'=>true,'owner'=>true,'ready'=>false,'stage'=>'calculation']);
        }
    }
    if($_SERVER['REQUEST_METHOD']!=='POST')moneyPilotReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))
        moneyPilotReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
    $raw=file_get_contents('php://input',false,null,0,2049);
    if(!is_string($raw)||strlen($raw)>2048)moneyPilotReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $body=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($body)||($body['question_id']??null)!=='money-001')
        moneyPilotReply(400,['ok'=>false,'error'=>'INVALID_QUESTION']);
    $birth=$body['birth_date']??null;$date=$body['purchase_date']??null;
    $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    if(!moneyPilotDate($birth)||$birth>$today||($date!==null&&(!moneyPilotDate($date)||$date<$today)))
        moneyPilotReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
    if(!is_file($engine))moneyPilotReply(503,['ok'=>false,'error'=>'ENGINE_NOT_READY']);
    require_once $engine;
    if(function_exists('set_time_limit'))@set_time_limit(150);
    $answer=momMoney001Generate($birth,$date,$today);
    moneyPilotReply(200,['ok'=>true,'question_id'=>'money-001','answer'=>$answer]);
}catch(Throwable $e){
    error_log('MONEY001_OWNER:'.get_class($e));
    moneyPilotReply(503,['ok'=>false,'error'=>'TEMPORARILY_UNAVAILABLE']);
}
