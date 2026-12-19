<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
require_once dirname(__DIR__,3).'/private/numi-account-20261031/question-repeat.php';
naHeaders();
header('X-Robots-Tag: noindex, nofollow, noarchive');
function moneyFreeExpandedMaterial(string $date): array {
    $bank=json_decode((string)file_get_contents(dirname(__DIR__,3).'/private/numi-account-20261031/store-content/data/redflag/money/gift.json'),true,32,JSON_THROW_ON_ERROR);
    [, $month,$day]=array_map('intval',explode('-',$date));$key=$day.'-'.$month;
    if(($bank['section']??null)!=='money'||($bank['questionId']??null)!=='gift'||($bank['status']??null)!=='ready'||!is_string($bank['entries'][$key]??null)||!is_string($bank['question']??null))
        throw new RuntimeException('MONEY_FREE_SOURCE');
    return ['title'=>$bank['question'],'sections'=>[['title'=>$bank['question'],'paragraphs'=>[$bank['entries'][$key]]]],'links'=>[],'pdf_available'=>false];
}
function moneyFreeExpandCached(string $date,array $material,?array $account): array {
    $original=implode("\n\n",$material['sections'][0]['paragraphs']);
    $fallback=['answer'=>$original,'ai_generated'=>false];
    $dir=dirname(__DIR__,3).'/private/numi-account-20261031/money-free-expanded-v1';
    if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))return $fallback;
    $key=hash('sha256',substr($date,5).'|'.$original);$path=$dir.'/'.$key.'.json';
    $read=static function()use($path):?string{
        if(!is_file($path)||filesize($path)>12000)return null;
        try{
            $row=json_decode((string)file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
            return naRepeatMoneyLength((string)($row['answer']??''),'stop');
        }catch(Throwable $e){return null;}
    };
    if(($a=$read())!==null)return ['answer'=>$a,'ai_generated'=>true];
    $quota=null;$lock=null;$tmp=null;
    try{
        if(!($account!==null&&naTestOwner($account))){
            // Retain the existing free-question abuse guard: one newly generated date per IP/day.
            // Previously cached dates remain free; unavailable generation falls back to the author's original.
            $quota=@fopen($dir.'/quota-'.hash('sha256',gmdate('Ymd').'|'.(string)($_SERVER['REMOTE_ADDR']??'')).'.lock','c+');
            if($quota===false||!flock($quota,LOCK_EX))return $fallback;
            if(($a=$read())!==null)return ['answer'=>$a,'ai_generated'=>true];
            rewind($quota);
            if(trim((string)stream_get_contents($quota))!=='')return $fallback;
        }
        $lock=@fopen($path.'.lock','c');
        if($lock===false||!flock($lock,LOCK_EX))return $fallback;
        if(($a=$read())!==null)return ['answer'=>$a,'ai_generated'=>true];
        if(is_resource($quota)){
            rewind($quota);ftruncate($quota,0);fwrite($quota,'used');fflush($quota);
        }
        $expanded=naRepeatMoneyExpand($material);
        $a=implode("\n\n",$expanded['sections'][0]['paragraphs']);
        $raw=json_encode(['answer'=>$a],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $tmp=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
        if(file_put_contents($tmp,$raw,LOCK_EX)!==strlen($raw)||!chmod($tmp,0600)||!rename($tmp,$path))throw new RuntimeException('MONEY_FREE_CACHE');
        return ['answer'=>$a,'ai_generated'=>true];
    }catch(Throwable $e){
        error_log('MONEY_FREE_EXPANSION:'.get_class($e));
        return $fallback;
    }finally{
        if(is_string($tmp)&&is_file($tmp))@unlink($tmp);
        if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
        if(is_resource($quota)){flock($quota,LOCK_UN);fclose($quota);}
    }
}
try{
    $body=naReadPost();
    if(($body['question_id']??null)!=='gift')naReply(400,['ok'=>false,'error'=>'INVALID_FREE_QUESTION']);
    $date=naCatalogDate($body['birth_date']??null);
    if(!is_string($date)||(int)substr($date,0,4)>(int)gmdate('Y'))naReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
    if(!naAdultBirthDate($date))naReply(400,['ok'=>false,'error'=>'REDFLAG_AGE_RESTRICTED']);
    if(function_exists('set_time_limit'))@set_time_limit(125);
    $material=moneyFreeExpandedMaterial($date);
    $account=naCurrent(naDB());
    $a=moneyFreeExpandCached($date,$material,$account);
    naReply(200,array_merge(['ok'=>true,'free'=>true,'question_id'=>'gift','birth_date'=>$date],$a));
}catch(JsonException|InvalidArgumentException $e){naReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);}
catch(Throwable $e){error_log('MONEY_FREE_ENDPOINT:'.get_class($e));naReply(503,['ok'=>false,'error'=>'GENERATION_UNAVAILABLE']);}
