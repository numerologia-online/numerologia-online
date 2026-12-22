<?php
declare(strict_types=1);
/* Owner-only demo for 300 Moment questions. No wallet, orders, other reports. */
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
function omReply(int $status,array $data): never {
    http_response_code($status);
    echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit;
}
function omDate(mixed $value): bool {
    if(!is_string($value)||!preg_match('/^(19|20)\d\d-\d\d-\d\d$/D',$value))return false;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    return $date instanceof DateTimeImmutable&&$date->format('Y-m-d')===$value;
}
try{
    $db=naDB();$account=naCurrent($db);
    if(!naTestOwner($account))omReply(403,['ok'=>false,'error'=>'OWNER_LOGIN_REQUIRED']);
    $catalog=json_decode((string)file_get_contents(__DIR__.'/questions.json'),true,20,JSON_THROW_ON_ERROR);
    if(!isset($catalog['questions'])||count($catalog['questions'])!==300)omReply(503,['ok'=>false,'error'=>'CATALOG_NOT_READY']);
    if($_SERVER['REQUEST_METHOD']==='GET')omReply(200,['ok'=>true,'owner'=>true,'question_count'=>300,'mode'=>'test_only']);
    if($_SERVER['REQUEST_METHOD']!=='POST')omReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))
        omReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
    $raw=file_get_contents('php://input',false,null,0,2049);
    if(!is_string($raw)||strlen($raw)>2048)omReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $body=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($body))omReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $id=$body['question_id']??null;
    if(!is_string($id)||!preg_match('/^[a-z]+-\d{3}$/D',$id))omReply(400,['ok'=>false,'error'=>'INVALID_QUESTION']);
    $q=null;foreach($catalog['questions'] as $item)if(($item['id']??null)===$id){$q=$item;break;}
    if(!$q)omReply(400,['ok'=>false,'error'=>'UNKNOWN_QUESTION']);
    $birth=$body['birth_date']??null;$other=$body['other_date']??null;
    if(!omDate($birth))omReply(400,['ok'=>false,'error'=>'BIRTH_DATE_REQUIRED']);
    if($q['mode']==='partner'&&!omDate($other))omReply(400,['ok'=>false,'error'=>'OTHER_DATE_REQUIRED']);
    if($other!==null&&$other!==''&&!omDate($other))omReply(400,['ok'=>false,'error'=>'INVALID_OTHER_DATE']);
    $moment=$body['moment']??null;
    if($moment!==null&&$moment!==''&&(!is_string($moment)||!preg_match('/^\d{4}-\d\d-\d\dT(?:[01]\d|2[0-3]):[0-5]\d$/D',$moment)))
        omReply(400,['ok'=>false,'error'=>'INVALID_MOMENT']);
    if(($q['category']??null)==='dates'){
        if(!is_string($moment)||!omDate(substr($moment,0,10)))omReply(400,['ok'=>false,'error'=>'EVENT_DATE_REQUIRED']);
        $asOf=substr($moment,0,10);
        if($birth>$asOf||($id==='dates-001'&&(!omDate($other)||$other>$asOf)))omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Samara')))->format('Y-m-d');
        if($asOf<$today||$birth>$today||($other!==null&&$other!==''&&$other>$today))omReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
        if($id==='dates-001')require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-work25.php';
        // Read the same approved table used by Important Numbers of the Month.
        $source=file_get_contents(dirname(__DIR__).'/personal-month-links.js');
        if(!is_string($source)||!preg_match('/const groups = (\[.*?\]);/s',$source,$match))throw new RuntimeException('MONTH_LINKS');
        $groups=json_decode($match[1],true,20,JSON_THROW_ON_ERROR);
        if(count($groups)!==12)throw new RuntimeException('MONTH_GROUPS');
        $themes=[[6,10],[7,11],[5],[5,6],[5,7],[6,10],[6,7],[7,11],[5,7],[5,6],[6,10],[6],[6,8],[5,8],[5],[7,10],[7],[6,10],[8],[5,6],[7,10],[5,7],[7,8],[7,11],[8]];
        $index=(int)substr($id,-3)-1;
        if(!isset($themes[$index]))throw new RuntimeException('DATE_THEME');
        $lookup=[];
        foreach($groups as $i=>$group)foreach($group['pairs'] as $pair){
            if($group['status']==='risk')$lookup[$pair]='bad';
            elseif(in_array($i,$themes[$index],true)&&($lookup[$pair]??'')!=='bad')$lookup[$pair]='good';
        }
        $sum=static fn(int $n):int=>array_sum(array_map('intval',str_split((string)$n)));
        $r9=static fn(int $n):int=>($n-1)%9+1;
        $classify=static function(string $dob,DateTimeImmutable $d)use($sum,$r9,$lookup,$index):string{
            [$by,$bm,$bd]=array_map('intval',explode('-',$dob));
            $y=(int)$d->format('Y');$m=(int)$d->format('n');$day=(int)$d->format('j');
            $pm=$r9($r9($bd+$bm+$sum($y))+$m);
            $pd=$r9($pm+$day);$ud=$r9($day+$m+$sum($y));
            $lp=$sum($bd)+$sum($bm)+$sum($by);
            while($lp>9&&!in_array($lp,[11,22,33],true))$lp=$sum($lp);
            $energy=($pd+$pm+$ud+$bd+$m-1)%22+1;
            $position=($lp+$bd+$day+$sum($by)-1)%31+1;
            $status=$lookup[$energy.'×'.$position]??'neutral';
            if($index===20&&$pd===1&&$status==='neutral')return 'good';
            return $status;
        };
        $first=new DateTimeImmutable(substr($asOf,0,7).'-01',new DateTimeZone('Europe/Samara'));
        $days=[];
        for($d=$first;$d->format('Y-m')===$first->format('Y-m');$d=$d->modify('+1 day')){
            $status='past';
            if($d->format('Y-m-d')>=$today){
                $status=$classify($birth,$d);
                if($id==='dates-001'){
                    $nums=[momWorkPeriods($birth,$d->format('Y-m-d'))['day'],momWorkPeriods($other,$d->format('Y-m-d'))['day'],momLoveR9(array_sum(array_map('intval',str_split($d->format('Ymd')))))];
                    $good=count(array_intersect($nums,[1,3,6,8]));
                    $bad=count(array_intersect($nums,[5,7,9]));
                    $status=$good===3?'good':($bad===3?'bad':'neutral');
                }
            }
            $days[]=['day'=>(int)$d->format('j'),'weekday'=>(int)$d->format('N'),'status'=>$status];
        }
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'local','question_id'=>$id,'month'=>$first->format('Y-m'),'days'=>$days]);

    }
    if(($q['category']??null)==='men'&&($q['mode']??null)==='partner'){
        // Keep the existing owner and origin checks above. Only the Love category changes provider.
        if($moment!==null&&$moment!==''&&!omDate(substr($moment,0,10)))
            omReply(400,['ok'=>false,'error'=>'INVALID_MOMENT']);
        $asOf=$moment!==null&&$moment!==''?substr($moment,0,10):(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        if($birth>$asOf||$other>$asOf)omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        if(function_exists('set_time_limit'))@set_time_limit(125);
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-men25.php';
        $answer=momMenGenerate($birth,$other,$asOf,$id);
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview',
          'question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
    }
    if(($q['category']??null)==='family'&&($q['mode']??null)==='partner'){
        // Keep the existing owner and origin checks above. Only the Love category changes provider.
        if($moment!==null&&$moment!==''&&!omDate(substr($moment,0,10)))
            omReply(400,['ok'=>false,'error'=>'INVALID_MOMENT']);
        $asOf=$moment!==null&&$moment!==''?substr($moment,0,10):(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        if($birth>$asOf||$other>$asOf)omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        if(function_exists('set_time_limit'))@set_time_limit(125);
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-family25.php';
        $answer=momFamilyGenerate($birth,$other,$asOf,$id);
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview',
          'question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
    }
    if(($q['category']??null)==='love'&&($q['mode']??null)==='partner'){
        // Keep the existing owner and origin checks above. Only the Love category changes provider.
        if($moment!==null&&$moment!==''&&!omDate(substr($moment,0,10)))
            omReply(400,['ok'=>false,'error'=>'INVALID_MOMENT']);
        $asOf=$moment!==null&&$moment!==''?substr($moment,0,10):(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        if($birth>$asOf||$other>$asOf)omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        if(function_exists('set_time_limit'))@set_time_limit(125);
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love001.php';
        $answer=momLoveGenerate($birth,$other,$asOf,$id,(string)$q['title']);
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview',
          'question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
    }
    $configPath=dirname(__DIR__,3).'/private/numi-moment-groq/config.local.php';
    if(!is_file($configPath))omReply(503,['ok'=>false,'error'=>'GROQ_CONFIG_NOT_READY']);
    $config=require $configPath;$key=is_array($config)?($config['groq_api_key']??null):null;
    if(!is_string($key)||!str_starts_with($key,'gsk_'))omReply(503,['ok'=>false,'error'=>'GROQ_CONFIG_NOT_READY']);
    // Connect only the authenticated owner's 300-question test to the separate
    // Cloudflare Worker. The original Groq key never leaves the REG.RU server.
    $proof=hash_hmac('sha256','numi-moment-cloudflare-bridge-v1',$key);
    $payload=[
      'question_id'=>$id,
      'title'=>(string)$q['title'],
      'birth_date'=>$birth,
      'other_date'=>(is_string($other)&&$other!=='')?$other:null,
      'moment'=>(is_string($moment)&&$moment!=='')?$moment:null
    ];
    $encoded=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $worker='https://numerologia-300-ai.tankraft431.workers.dev/v1/owner-preview';
    $curl=curl_init($worker);
    if($curl===false)omReply(503,['ok'=>false,'error'=>'WORKER_CONNECT_FAILED']);
    curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,
      CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>85,
      CURLOPT_MAXREDIRS=>0,CURLOPT_HTTPHEADER=>[
        'Content-Type: application/json','Accept: application/json',
        'X-Numi-Moment-Proof: '.$proof,
        'User-Agent: NumiMomentOwnerPreview/2.0'
      ],CURLOPT_POSTFIELDS=>$encoded]);
    $response=curl_exec($curl);
    $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    $curlError=curl_errno($curl);
    curl_close($curl);
    if(!is_string($response)||$status!==200||strlen($response)>40000){
      error_log('MOMENT_WORKERS_AI_STATUS:'.($status?:'network').';curl:'.$curlError);
      omReply(503,['ok'=>false,'error'=>'WORKER_MODEL_UNAVAILABLE']);
    }
    $parsed=json_decode($response,true,20,JSON_THROW_ON_ERROR);
    $answer=is_array($parsed)?($parsed['answer']??null):null;
    if(($parsed['ok']??false)!==true||!is_string($answer)||mb_strlen(trim($answer))<70||mb_strlen($answer)>5000)
      omReply(503,['ok'=>false,'error'=>'WORKER_MODEL_OUTPUT_NOT_READY']);
    $answer=str_replace('—',':',trim($answer));
    header('X-Numi-Moment-AI: cloudflare');
    omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudflare',
      'question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
}catch(Throwable $e){
    error_log('MOMENT_OWNER_PREVIEW:'.get_class($e));
    omReply(503,['ok'=>false,'error'=>'TEMPORARILY_UNAVAILABLE']);
}
