<?php
declare(strict_types=1);
// Isolated user-requested answer delivery. No webhook, database or scheduled jobs.
function answerSaveReply(array $body, int $status=200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body,JSON_UNESCAPED_UNICODE);exit;
}
function answerSaveUser(string $init,string $token,int $now): int {
    if(strlen($init)>12000)throw new RuntimeException('INIT_DATA_FORMAT');
    parse_str($init,$data);$hash=$data['hash']??'';unset($data['hash']);
    if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new RuntimeException('INIT_DATA_FORMAT');
    ksort($data,SORT_STRING);$lines=[];
    foreach($data as $key=>$value){if(!is_string($value))throw new RuntimeException('INIT_DATA_FORMAT');$lines[]=$key.'='.$value;}
    $secret=hash_hmac('sha256',$token,'WebAppData',true);
    if(!hash_equals(hash_hmac('sha256',implode("\n",$lines),$secret),$hash))throw new RuntimeException('SIGNATURE_MISMATCH');
    $date=filter_var($data['auth_date']??null,FILTER_VALIDATE_INT);
    if(!$date||$date>$now+60||$now-$date>86400)throw new RuntimeException('SESSION_EXPIRED');
    $user=json_decode($data['user']??'',true);
    $id=$user['id']??null;
    if(!is_int($id)||$id<=0)throw new RuntimeException('USER_NOT_PRESENT');
    return $id;
}
function answerSaveValidText(string $text): bool {
    $length=mb_strlen($text,'UTF-8');
    if($length<90||$length>3800||(!str_contains($text,'https://xn--c1adkkdfjbp1a4l.online/')&&!str_contains($text,'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/')))return false;
    if(str_starts_with($text,"🔮 Личный расчёт дня\n"))return str_contains($text,"\nДата рождения: ");
    if(str_starts_with($text,"🚩 Мужчина или Red Flag\n"))return str_contains($text,"\nВопрос: ")&&str_contains($text,"\nДата рождения мужчины: ");
    return str_starts_with($text,"❓ Вопрос «Да или нет»\n")&&str_contains($text,"\nВопрос: ")&&str_contains($text,"\nВремя вопроса: ")&&str_contains($text,"\nОтвет: ");
}
if(PHP_SAPI==='cli'){
    if(($argv[1]??'')==='--selftest'){
        $token='12345:test-only';$now=1800000000;
        $data=['auth_date'=>(string)$now,'signature'=>'test-ed25519-field','user'=>json_encode(['id'=>1234567])];ksort($data);
        $lines=[];foreach($data as $k=>$v)$lines[]=$k.'='.$v;
        $data['hash']=hash_hmac('sha256',implode("\n",$lines),hash_hmac('sha256',$token,'WebAppData',true));
        $init=http_build_query($data);
        if(answerSaveUser($init,$token,$now)!==1234567)exit(2);
        foreach([[$init.'x',$now],[$init,$now+86401]] as [$bad,$clock]){
            try{answerSaveUser($bad,$token,$clock);exit(3);}catch(RuntimeException $e){}
        }
        foreach(['🔮 Личный расчёт дня'."\nДата рождения: 01.01.1990",'🚩 Мужчина или Red Flag'."\nВопрос: Тест\nДата рождения мужчины: 01.01.1990",'❓ Вопрос «Да или нет»'."\nВопрос: Тест\nВремя вопроса: 12:30\nОтвет: Да."] as $head){
            if(!answerSaveValidText($head."\n".str_repeat('Текст ',20).'https://xn--c1adkkdfjbp1a4l.online/'))exit(4);
        }
        if(answerSaveValidText(str_repeat('x',150))||answerSaveValidText(str_repeat('x',4000)))exit(5);
        echo "ANSWER_SAVE_AUTH_AND_FORMAT_SELFTEST_OK\n";exit;
    }
    fwrite(STDERR,"Use --selftest\n");exit(2);
}
$secure=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||(($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https');
if(!$secure)answerSaveReply(['ok'=>false,'error'=>'HTTPS_REQUIRED'],426);
$origin=(string)($_SERVER['HTTP_ORIGIN']??'');
if($origin!==''&&!in_array($origin,['https://xn--c1adkkdfjbp1a4l.online','https://www.xn--c1adkkdfjbp1a4l.online','https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai','https://www.xn----8sbhhqijddjgdebdz2c2o.xn--p1ai'],true))answerSaveReply(['ok'=>false,'error'=>'ORIGIN_NOT_ALLOWED'],403);
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')answerSaveReply(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED'],405);
if((int)($_SERVER['CONTENT_LENGTH']??0)>30000)answerSaveReply(['ok'=>false,'error'=>'INVALID_BODY'],413);
try{
    $body=json_decode(file_get_contents('php://input',false,null,0,30001),true,12,JSON_THROW_ON_ERROR);
    if(!is_array($body)||!is_string($body['init_data']??null)||!is_string($body['text']??null)||!answerSaveValidText($body['text']))answerSaveReply(['ok'=>false,'error'=>'INVALID_FORECAST'],400);
    $config=require dirname(__DIR__,3).'/private/bot-config.php';$token=$config['token']??'';
    if(!is_string($token)||!preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D',$token))throw new RuntimeException('CONFIG_ERROR');
    $userId=answerSaveUser($body['init_data'],$token,time());
    // Only the signed user's own chat is used. Client-supplied chat IDs are ignored.
    $dir=dirname(__DIR__,3).'/private/numi-answer-save';
    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('STORAGE_ERROR');
    $lock=fopen($dir.'/'.hash('sha256',(string)$userId).'.json','c+');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))answerSaveReply(['ok'=>false,'error'=>'PLEASE_WAIT'],429);
    $state=json_decode(stream_get_contents($lock),true)?:[];$now=time();$digest=hash('sha256',$body['text']);
    if(($state['digest']??'')===$digest&&$now-($state['sent_at']??0)<300)answerSaveReply(['ok'=>true]);
    $recent=array_values(array_filter($state['recent']??[],fn($t)=>is_int($t)&&$t>$now-60));
    if(count($recent)>=6)answerSaveReply(['ok'=>false,'error'=>'RATE_LIMITED'],429);
    $recent[]=$now;$state['recent']=$recent;
    rewind($lock);ftruncate($lock,0);fwrite($lock,json_encode($state));fflush($lock);
    $ch=curl_init('https://api.telegram.org/bot'.$token.'/sendMessage');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['chat_id'=>$userId,'text'=>$body['text'],'disable_web_page_preview'=>'true']),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>9]);
    $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    $result=is_string($raw)?json_decode($raw,true):null;
    if($code!==200||($result['ok']??false)!==true)answerSaveReply(['ok'=>false,'error'=>$code===403?'BOT_CHAT_UNAVAILABLE':'DELIVERY_FAILED'],502);
    $state['digest']=$digest;$state['sent_at']=$now;
    rewind($lock);ftruncate($lock,0);fwrite($lock,json_encode($state));fflush($lock);flock($lock,LOCK_UN);fclose($lock);
    answerSaveReply(['ok'=>true]);
}catch(RuntimeException $e){
    $safe=['INIT_DATA_FORMAT','SIGNATURE_MISMATCH','SESSION_EXPIRED','USER_NOT_PRESENT'];
    $error=in_array($e->getMessage(),$safe,true)?$e->getMessage():'DELIVERY_UNAVAILABLE';
    answerSaveReply(['ok'=>false,'error'=>$error],in_array($error,$safe,true)?401:503);
}catch(Throwable $e){answerSaveReply(['ok'=>false,'error'=>'INVALID_REQUEST'],400);}
