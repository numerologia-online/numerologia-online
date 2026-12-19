<?php
declare(strict_types=1);
header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
if(time()-filemtime(__FILE__)>7200){http_response_code(410);exit('Форма закрыта.');}
$secure=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||(($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https');
if(!$secure){http_response_code(426);exit('Требуется HTTPS.');}
$error='';$done=false;
function cfSetupRequest(string $path,string $token):array{
 $h=curl_init('https://api.cloudflare.com/client/v4/'.$path);curl_setopt_array($h,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15]);$body=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_HTTP_CODE);curl_close($h);return [$status,is_string($body)?$body:''];
}
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 try{
  $token=trim((string)($_POST['token']??''));$account=trim((string)($_POST['account']??''));
  if(!preg_match('/^[a-f0-9]{32}$/D',$account)||!preg_match('/^[A-Za-z0-9_-]{20,200}$/D',$token))throw new RuntimeException('Проверь ID аккаунта и токен.');
  [$status,$body]=cfSetupRequest('user/tokens/verify',$token);$v=json_decode($body,true);
  if($status!==200||($v['result']['status']??'')!=='active')throw new RuntimeException('Cloudflare не подтвердил токен. Проверь его и срок действия.');
  [$status,$source]=cfSetupRequest('accounts/'.$account.'/workers/scripts/numerologia-online-bot',$token);
  if($status!==200||strlen($source)<100)throw new RuntimeException('Нет доступа к numerologia-online-bot. Проверь ID аккаунта и право Workers Scripts: Edit.');
  $private=dirname(__DIR__,2).'/private/numi-cloudflare';
  if(!is_dir($private)&&!mkdir($private,0700,true)&&!is_dir($private))throw new RuntimeException('Не удалось сохранить подключение.');
  $target=$private.'/connection.json';if(file_exists($target))throw new RuntimeException('Подключение уже существует. Повторная запись отключена.');
  $tmp=tempnam($private,'setup-');if(!$tmp)throw new RuntimeException('Не удалось сохранить подключение.');
  chmod($tmp,0600);file_put_contents($tmp,json_encode(['account_id'=>$account,'api_token'=>$token,'worker'=>'numerologia-online-bot','created_at'=>gmdate('c')],JSON_THROW_ON_ERROR),LOCK_EX);
  if(!rename($tmp,$target))throw new RuntimeException('Не удалось сохранить подключение.');
  file_put_contents($private.'/worker-before-edit.raw',$source,LOCK_EX);chmod($private.'/worker-before-edit.raw',0600);
  $done=true;unset($token,$source);unlink(__FILE__);
 }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'Не удалось проверить подключение. Попробуй позже.';}
}
?><!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Подключение управления ботом</title><style>body{font:17px/1.5 system-ui;margin:0;background:#f6f4ef;color:#20334b}main{max-width:560px;margin:35px auto;padding:24px}h1{font-size:26px}label{display:block;margin:20px 0 8px}input,button{box-sizing:border-box;width:100%;padding:15px;border:1px solid #b7c1cc;border-radius:12px;font:inherit}button{margin-top:24px;background:#24496b;color:#fff;cursor:pointer}.error{color:#a32232}small{display:block;color:#586777}</style><main>
<?php if($done): ?><h1>Подключение сохранено</h1><p>Доступ к нашему боту проверен. Исходный код сохранён для резервной копии. Форма закрыта.</p><p>Вернись в переписку и напиши «готово».</p>
<?php else: ?><h1>Подключение управления ботом</h1><p>Только для владельца «Нумерология онлайн». Карту и оплату вводить не нужно.</p><p>Введи ID аккаунта и ограниченный API-токен Cloudflare. Данные сохранятся в закрытой папке твоего хостинга. Бот и рассылки пока не изменятся.</p><?php if($error):?><p class="error"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></p><?php endif;?>
<form method="post" autocomplete="off"><label for="account">Cloudflare Account ID</label><input id="account" name="account" required pattern="[a-f0-9]{32}" autocapitalize="off" spellcheck="false"><small>ID из адреса страницы Cloudflare, 32 символа.</small><label for="token">Cloudflare API token</label><input id="token" name="token" type="password" required autocomplete="off" autocapitalize="off" spellcheck="false"><small>Workers Scripts: Edit. Только аккаунт, где находится numerologia-online-bot.</small><button type="submit">Проверить и сохранить подключение</button></form><p><small>Форма одноразовая, действует два часа. Токен в чат или скриншоты не отправляй.</small></p><?php endif;?></main></html>
