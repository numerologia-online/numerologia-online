<?php
declare(strict_types=1);
$private=dirname(__DIR__,3).'/private/numi-account-20261031/';
require_once $private.'core.php';
naHeaders();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
try {
  $db=naDB(); $account=naCurrent($db);
  if(!naTestOwner($account)) naReply(403,['ok'=>false,'error'=>'OWNER_LOGIN_REQUIRED']);
  if(($_SERVER['REQUEST_METHOD']??'')!=='POST') naReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
  if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true)) naReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
  $raw=file_get_contents('php://input',false,null,0,4097);
  if(!is_string($raw)||strlen($raw)>4096) naReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
  $body=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
  $id=$body['question_id']??''; $birth=$body['birth_date']??'';
  $event=$body['event_date']??null;
  if(!is_string($id)||preg_match('/^work-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)!==1 || !is_string($birth))naReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
  require_once $private.'fulfillment.php';
  require_once $private.'moment-love001.php';
  momLoveDate($birth);
  $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Samara')))->format('Y-m-d');
  $hasEventDate=$event!==null&&$event!=='';
  if(in_array($id,['work-002','work-011','work-020'],true)&&!$hasEventDate)naReply(400,['ok'=>false,'error'=>'EVENT_DATE_REQUIRED']);
  $asOf=$hasEventDate?$event:$today;
  if(!is_string($asOf))naReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
  momLoveDate($asOf);
  if($birth>$today || $asOf<$today)naReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
  $catalog=json_decode((string)file_get_contents(__DIR__.'/questions.json'),true,30,JSON_THROW_ON_ERROR);
  $question=null;
  foreach($catalog['questions']??[] as $q)if(($q['id']??null)===$id&&($q['category']??null)==='work'){$question=$q;break;}
  if(!$question||!is_string($question['title']??null))naReply(400,['ok'=>false,'error'=>'INVALID_QUESTION']);
  require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-work25.php';
  $answer=momWorkGenerate($id,$birth,$asOf,$hasEventDate);
  naReply(200,['ok'=>true,'question_id'=>$id,'answer'=>$answer]);
} catch(Throwable $e){error_log('MOMENT_SELF_OWNER:'.get_class($e));naReply(503,['ok'=>false,'error'=>'TEMPORARILY_UNAVAILABLE']);}
