<?php
declare(strict_types=1);
$private=dirname(__DIR__,3).'/private/numi-account-20261031/';
require_once $private.'core.php';
naHeaders();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
try {
    $db=naDB();$account=naCurrent($db);
    if(!naTestOwner($account))naReply(403,['ok'=>false,'error'=>'OWNER_LOGIN_REQUIRED']);
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST')naReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))naReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
    $raw=file_get_contents('php://input',false,null,0,4097);
    if(!is_string($raw)||strlen($raw)>4096)naReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $body=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    $id=$body['question_id']??null;
    $first=$body['birth_date']??null;
    $second=$body['other_birth_date']??null;
    if(!is_string($id)||preg_match('/^friends-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)!==1||
       !is_string($first)||!is_string($second))naReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    require_once $private.'moment-love001.php';
    momLoveDate($first);momLoveDate($second);
    $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Samara')))->format('Y-m-d');
    if($first>$today||$second>$today)naReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
    require_once $private.'moment-friends25.php';
    $answer=momFriends25Generate($id,$first,$second,$today);
    naReply(200,['ok'=>true,'question_id'=>$id,'answer'=>$answer]);
}catch(Throwable $e){
    error_log('MOMENT_FRIENDS_OWNER:'.get_class($e));
    naReply(503,['ok'=>false,'error'=>'TEMPORARILY_UNAVAILABLE']);
}
