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
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-work25.php';
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Samara')))->format('Y-m-d');
        if($asOf<$today||$birth>$today||($other!==null&&$other!==''&&$other>$today))omReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
        if(in_array($id,['dates-001','dates-002','dates-003','dates-004','dates-005','dates-007','dates-008','dates-009','dates-010','dates-011'],true)){
            $first=new DateTimeImmutable(substr($asOf,0,7).'-01',new DateTimeZone('Europe/Samara'));
            $days=[];
            for($d=$first;$d->format('Y-m')===$first->format('Y-m');$d=$d->modify('+1 day')){
                $iso=$d->format('Y-m-d');
                $status='past';
                if($iso>=$today){
                    if($id==='dates-001'){
                    $nums=[momWorkPeriods($birth,$iso)['day'],momWorkPeriods($other,$iso)['day'],momLoveR9(array_sum(array_map('intval',str_split(str_replace('-','',$iso)))))];
                    $good=count(array_intersect($nums,[1,3,6,8]));
                    $bad=count(array_intersect($nums,[5,7,9]));
                    $status=$good===3?'good':($bad===3?'bad':'neutral');
                    }else{
                        $personal=momWorkPeriods($birth,$iso)['day'];
                        $general=momLoveR9(array_sum(array_map('intval',str_split(str_replace('-','',$iso)))));
                        $good=$id==='dates-011'?[1,6]:($id==='dates-010'?[4,9]:(in_array($id,['dates-008','dates-009'],true)?[1,8]:($id==='dates-007'?[1,3]:($id==='dates-005'?[5,7]:($id==='dates-004'?[2,8]:($id==='dates-003'?[4,8]:[1,7]))))));$bad=$id==='dates-011'?[3,5]:($id==='dates-010'?[5,6]:($id==='dates-009'?[2,9]:($id==='dates-007'?[2,7]:($id==='dates-005'?[4,9]:($id==='dates-004'?[5,7]:[5,9])))));
                        $status=in_array($personal,$good,true)&&in_array($general,$good,true)?'good':(in_array($personal,$bad,true)&&in_array($general,$bad,true)?'bad':'neutral');
                    }
                }
                $days[]=['day'=>(int)$d->format('j'),'weekday'=>(int)$d->format('N'),'status'=>$status];
            }
            omReply(200,['ok'=>true,'test'=>true,'provider'=>'local','question_id'=>$id,'month'=>$first->format('Y-m'),'days'=>$days]);
        }
        $period=momWorkPeriods($birth,$asOf);
        $matrix=momLoveMatrix($birth);
        $general=momLoveR9(array_sum(array_map('intval',str_split(str_replace('-','',$asOf)))));
        $keys=['loveHeart','bottom','moneyPoint','right','moneyPoint','loveHeart','rightNear','rightCore','moneyPoint','topRight','loveHeart','tailFirst','top','right','moneyPoint','rightOuter','bottom','wellbeing','rightCore','topLeft','leftNear','topRight','topCore','moneyPoint','right'];
        $key=$keys[(int)substr($id,-3)-1]??null;
        $labels=momWorkLabels();
        $value=$matrix[$key]??null;
        if(!is_int($value)||$value<1||$value>22)throw new RuntimeException('DATES_POINT');
        $data=['вопрос'=>$q['title'],'расчетная_дата'=>$asOf,'показатели'=>[
          ['приоритет'=>1,'показатель'=>'личный день','число'=>$period['day'],'система'=>'1–9'],
          ['приоритет'=>2,'показатель'=>'общий день','число'=>$general,'система'=>'1–9'],
          ['приоритет'=>3,'показатель'=>'личный месяц','число'=>$period['month'],'система'=>'1–9'],
          ['приоритет'=>4,'показатель'=>'личный год','число'=>$period['year'],'система'=>'1–9'],
          ['приоритет'=>5,'показатель'=>$labels[$key]??'точка любви','число'=>$value,'система'=>'матрица 22']
        ]];
        if($other!==null&&$other!==''){
          $data['циклы_второго_человека']=momWorkPeriods($other,$asOf);
          $data['совместимость']=momLovePair($matrix,momLoveMatrix($other));
        }
        $system=<<<'PROMPT'
Ты опытный практикующий нумеролог. Ответь на конкретный вопрос клиента по переданным расчётам с учётом приоритетности показателей. Первая точка определяет основной вывод, вторая уточняет его применительно к общему дню, остальные раскрывают условия. Не считай любую дату благоприятной: допускай прямое да, нет или условную рекомендацию в зависимости от сочетания точек и назначения события. Не чередуй выводы искусственно. Сразу скажи, подходит ли выбранная дата для указанного события, и объясни почему. Если дата не подходит, объясни почему. Если подходит при определённых условиях, дай рекомендации по проведению события в этот день. Говори только о самом событии в выбранную дату. Пиши живым, понятным и интересным языком, обращаясь на «ты». Два содержательных абзаца. В первом абзаце дай конкретный вывод и его причины, во втором предложи конкретное действие или объясни, почему лучше воздержаться. Не называй числа расчёта, личные периоды и энергии. Не используй длинные тире. Не обещай гарантированного результата и не подменяй нумерологией проверку финансовых и юридических рисков.
PROMPT;
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall([['role'=>'system','content'=>$system],['role'=>'user','content'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]],2800,'google/gemini-3-flash-preview','momLoveValidate');
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview','question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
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
