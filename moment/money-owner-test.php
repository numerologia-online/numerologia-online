<?php
declare(strict_types=1);
// Separate owner-only preview. No sales or wallet access.
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
function moneyOwnerReply(int $status,array $body): never {
    http_response_code($status);
    echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit;
}
function moneyOwnerValidate(string $text,string $finish): string {
    if($finish!=='stop') throw new RuntimeException('INCOMPLETE');
    $text=niValidateGeneratedText($text,$finish);
    if(!is_string($text)||mb_strlen(trim($text),'UTF-8')<200||mb_strlen($text,'UTF-8')>3500)
        throw new RuntimeException('INVALID_OUTPUT');
    $text=preg_replace('/\s*[:—–]\s*/u',' - ',$text);
    $parts=preg_split('/\R\s*\R/u',trim($text));
    if(count($parts)>2)$text=$parts[0]."\n\n".implode(' ',array_slice($parts,1));
    return trim($text);
}
try {
    $db=naDB();
    $account=naCurrent($db);
    if(!naTestOwner($account)) moneyOwnerReply(403,['ok'=>false,'error'=>'OWNER_LOGIN_REQUIRED']);
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-money25-owner-prompts.php';
    $questions=momMoneyQuestionsDraft();
    if($_SERVER['REQUEST_METHOD']==='GET'){
        $items=[];
        foreach($questions as $id=>$row)$items[]=['id'=>$id,'title'=>$row[0]];
        moneyOwnerReply(200,['ok'=>true,'questions'=>$items]);
    }
    if($_SERVER['REQUEST_METHOD']!=='POST') moneyOwnerReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))
        moneyOwnerReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
    $raw=file_get_contents('php://input',false,null,0,2049);
    if(!is_string($raw)||strlen($raw)>2048) moneyOwnerReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $body=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    $id=$body['question_id']??null; $birth=$body['birth_date']??null; $date=$body['event_date']??null;
    if(!is_string($id)||!isset($questions[$id])||!is_string($birth)||($date!==null&&!is_string($date)))
        moneyOwnerReply(400,['ok'=>false,'error'=>'INVALID_INPUT']);
    $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    if(function_exists('set_time_limit')) @set_time_limit(125);
    $messages=momMoneyDraftMessages($id,$birth,$date,$today);
    $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','moneyOwnerValidate');
    moneyOwnerReply(200,['ok'=>true,'question_id'=>$id,'answer'=>$answer]);
} catch(InvalidArgumentException $e) {
    moneyOwnerReply(400,['ok'=>false,'error'=>'INVALID_INPUT']);
} catch(Throwable $e) {
    error_log('MONEY_OWNER_PREVIEW:'.get_class($e));
    moneyOwnerReply(503,['ok'=>false,'error'=>'TEMPORARILY_UNAVAILABLE']);
}
