<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
try{
    $db=naDB();$account=naCurrent($db);
    if(!$account)naReply(401,['ok'=>false,'error'=>'LOGIN_REQUIRED']);
    $body=naReadPost();
    $id=$body['entitlement_id']??null;
    if(!is_string($id)||!preg_match('/^[a-f0-9-]{36}$/D',$id))naReply(400,['ok'=>false,'error'=>'INVALID_ENTITLEMENT']);
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/fulfillment.php';
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love-paid.php';
    $e=naMaterialEntitlement($db,$account,$id);
    if(!$e||$e['product_code']!=='moment_question'||!($p=momPaidParse($e['resource_id'])))naReply(403,['ok'=>false,'error'=>'ACCESS_REQUIRED']);
    $material=momPaidMaterial($e['resource_id']);
    $format=static fn(string $d):string=>implode('.',array_reverse(explode('-',$d)));
    $subject=mom2027Id($p['id'])?"\nГод: 2027":((str_starts_with($p['id'],'money-')||str_starts_with($p['id'],'self-')||str_starts_with($p['id'],'future-')||str_starts_with($p['id'],'choice-')||str_starts_with($p['id'],'work-'))?"\nПериод: ".$format($p['date']):"\nЕго дата: ".$format($p['other']));
    $text="✨ 300 вопросов обо всём\nВопрос: ".$material['title']."\nТвоя дата: ".$format($p['self']).$subject."\n\n"
      .implode("\n\n",$material['sections'][0]['paragraphs'])."\n\nНумерология онлайн\nhttps://нумерология-онлайн.рф/moment/";
    if(mb_strlen($text)>3800)naReply(409,['ok'=>false,'error'=>'INVALID_REPORT']);
    $stmt=$db->prepare("SELECT provider_user_id FROM numi_identities WHERE account_id=? AND provider='telegram' LIMIT 2");
    $stmt->execute([$account['id']]);$ids=$stmt->fetchAll(PDO::FETCH_COLUMN);
    if(count($ids)!==1||!preg_match('/^[1-9][0-9]{0,15}$/D',(string)$ids[0]))naReply(409,['ok'=>false,'error'=>'TELEGRAM_NOT_LINKED']);
    require_once dirname(__DIR__,3).'/private/numi-content-reg-20261031/core.php';
    $token=numiBotToken(numiConfig());
    if(!is_string($token)||!preg_match('/^[0-9]{5,15}:[A-Za-z0-9_-]{30,100}$/D',$token))naReply(503,['ok'=>false,'error'=>'TELEGRAM_SEND_FAILED']);
    $ch=curl_init('https://api.telegram.org/bot'.$token.'/sendMessage');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>json_encode(['chat_id'=>(string)$ids[0],'text'=>$text,'disable_web_page_preview'=>true],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    $response=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    $result=is_string($response)?json_decode($response,true):null;
    if($status!==200||($result['ok']??false)!==true){$code=(int)($result['error_code']??$status);naReply(503,['ok'=>false,'error'=>'TELEGRAM_SEND_FAILED','telegram_error_code'=>$code]);}
    naReply(200,['ok'=>true]);
}catch(Throwable $e){error_log('MOMENT_PAID_SAVE:'.get_class($e));naReply(503,['ok'=>false,'error'=>'TELEGRAM_SEND_FAILED']);}
