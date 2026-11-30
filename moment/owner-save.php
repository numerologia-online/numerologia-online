<?php
declare(strict_types=1);
// Only the verified site owner may send an explicitly selected preview to their own linked Telegram chat.
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
try{
    $db=naDB();$account=naCurrent($db);
    if(!naTestOwner($account))naReply(403,['ok'=>false,'error'=>'OWNER_LOGIN_REQUIRED']);
    if($_SERVER['REQUEST_METHOD']!=='POST')naReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))naReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
    $raw=file_get_contents('php://input',false,null,0,18001);
    if(!is_string($raw)||strlen($raw)>18000)naReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $body=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    $id=$body['question_id']??null;$text=$body['text']??null;
    $catalog=json_decode((string)file_get_contents(__DIR__.'/questions.json'),true,20,JSON_THROW_ON_ERROR);
    $q=null;foreach($catalog['questions']??[] as $item)if(($item['id']??null)===$id&&($item['category']??null)==='love'){$q=$item;break;}
    if(!$q||!is_string($text)||mb_strlen($text)<100||mb_strlen($text)>3800||
        !str_starts_with($text,"✨ 300 вопросов о жизни\nВопрос: ".$q['title']."\n"))
        naReply(400,['ok'=>false,'error'=>'INVALID_REPORT']);
    $stmt=$db->prepare("SELECT provider_user_id FROM numi_identities WHERE account_id=? AND provider='telegram' LIMIT 2");
    $stmt->execute([$account['id']]);$ids=$stmt->fetchAll(PDO::FETCH_COLUMN);
    if(count($ids)!==1||!preg_match('/^[1-9][0-9]{0,15}$/D',(string)$ids[0]))
        naReply(409,['ok'=>false,'error'=>'TELEGRAM_NOT_LINKED']);
    require_once dirname(__DIR__,3).'/private/numi-content-reg-20261031/core.php';
    $token=numiBotToken(numiConfig());
    if(!is_string($token)||!preg_match('/^[0-9]{5,15}:[A-Za-z0-9_-]{30,100}$/D',$token))
        naReply(503,['ok'=>false,'error'=>'TELEGRAM_SEND_FAILED']);
    $ch=curl_init('https://api.telegram.org/bot'.$token.'/sendMessage');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>json_encode(['chat_id'=>(string)$ids[0],'text'=>$text,'disable_web_page_preview'=>true],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    $response=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    $result=is_string($response)?json_decode($response,true):null;
    if($status!==200||($result['ok']??false)!==true)naReply(503,['ok'=>false,'error'=>'TELEGRAM_SEND_FAILED']);
    naReply(200,['ok'=>true]);
}catch(Throwable $e){error_log('MOMENT_OWNER_SAVE:'.get_class($e));naReply(503,['ok'=>false,'error'=>'TELEGRAM_SEND_FAILED']);}
