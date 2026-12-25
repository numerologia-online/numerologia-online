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
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-work25.php';
        $goodSets=[[1,3,6,8],[1,7],[4,8],[2,8],[5,7],[2,6],[1,3],[1,8],[1,8],[4,9],[1,6],[2,3],[2,6],[4,8],[4,8],[5,7],[1,4],[3,6],[6,9],[2,8],[1,3],[1,8],[1,7],[1,4],[4,7]];
        $badSets=[[5,7,9],[5,9],[5,9],[5,7],[4,9],[5,9],[2,7],[5,9],[2,9],[5,6],[3,5],[1,8],[5,7],[3,5],[3,5],[3,9],[5,9],[7,9],[1,8],[1,9],[4,5],[2,7],[5,9],[3,5],[5,9]];
        $index=(int)substr($id,-3)-1;
        if(!isset($goodSets[$index],$badSets[$index]))throw new RuntimeException('DATE_THEME');
        $first=new DateTimeImmutable(substr($asOf,0,7).'-01',new DateTimeZone('Europe/Samara'));
        $days=[];
        for($d=$first;$d->format('Y-m')===$first->format('Y-m');$d=$d->modify('+1 day')){
            $status='past';
            if($d->format('Y-m-d')>=$today){
                $iso=$d->format('Y-m-d');
                $personal=momWorkPeriods($birth,$iso)['day'];
                $general=momLoveR9(array_sum(array_map('intval',str_split($d->format('Ymd')))));
                $status=in_array($personal,$goodSets[$index],true)&&in_array($general,$goodSets[$index],true)?'good':(in_array($personal,$badSets[$index],true)&&in_array($general,$badSets[$index],true)?'bad':'neutral');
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
    // Shared birthday-based period selection, exclusively for the 2027 questions.
    $year2027Guides=static function($bm,$bd,$guides){
        $start=new DateTimeImmutable('2027-01-01');
        $end=new DateTimeImmutable('2028-01-01');
        $transition=$start->setDate(2027,$bm,min($bd,cal_days_in_month(CAL_GREGORIAN,$bm,2027)));
        $previous=momLoveR9($bd+$bm+10);
        $next=momLoveR9($bd+$bm+11);
        $parts=[];
        if($transition >= $start->modify('+3 months')){
            $parts[]=['число'=>$previous,'с'=>$start->format('Y-m-d'),'по'=>$transition->modify('-1 day')->format('Y-m-d'),'дней'=>(int)$start->diff($transition)->days,'трактовка'=>$guides[$previous]];
        }
        if($transition <= $end->modify('-3 months')){
            $parts[]=['число'=>$next,'с'=>$transition->format('Y-m-d'),'по'=>$end->modify('-1 day')->format('Y-m-d'),'дней'=>(int)$transition->diff($end)->days,'трактовка'=>$guides[$next]];
        }
        $max=max(array_column($parts,'дней'));
        foreach($parts as &$part)$part['приоритет']=count($parts)===1||$max-$part['дней']<=7?'основной':'дополнительный';
        unset($part);
        return $parts;
    };
    if($id==='yesno-006'){
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love001.php';
        if($birth>(new DateTimeImmutable('today'))->format('Y-m-d'))omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        [$by,$bm,$bd]=momLoveDate($birth);
        $guides=[
            1=>'Начало нового девятилетнего цикла требует принципиально нового подхода. Не повторяй способы, которые уже не сработали. Прошлые попытки не поражение, а опыт: ты узнала, какие пути тебе не подходят. Подумай, какой результат хочешь получить и какой путь комфортен именно тебе. Если пробовала строгие диеты, но не обычное сбалансированное регулярное питание, попробуй его; если не пробовала приятную физическую активность, найди её. Новизна обязательна именно как начало цикла, но не означает рискованные эксперименты.',
            2=>'Объединись с равными, кто находится в той же точке пути, а не только с теми, кто уже давно в спорте или достиг желаемой формы. Найди подругу или сообщество с похожими целями и трудностями. Вместе придумывайте удобные способы, планируйте питание, гуляйте, поддерживайте друг друга, делитесь опытом. Не соревнуйтесь и не сравнивайте тела. Главное не двигаться в одиночку.',
            3=>'Меньше говори, больше делай. Желание громко объявлять о планах, хвастаться ещё не достигнутой фигурой и обсуждать будущие успехи может подменять реальные действия. Сохрани намерение при себе, спокойно меняй ежедневные привычки, например гуляй, занимайся приятной активностью, пересмотри привычку есть сладкое. Только когда появится результат, расскажи о достижениях. Не запрещай обращаться за поддержкой или медицинской помощью.',
            4=>'Создай собственную систему вместо чужого плана. Если готовые расписания, меню и строгие программы не помогали, не пытайся снова подстроить жизнь под них. Подстрой план под свой график, бюджет, вкусы, возможности и состояние здоровья. Упрости приготовление еды, выбери удобное время активности. Система должна быть твоей, реалистичной и устойчивой, а не идеальной на бумаге.',
            5=>'Реши, что каждый день делаешь что-то полезное для своей цели, но необязательно одно и то же. Сегодня прогулка или полезное блюдо, завтра танцы, послезавтра другая приятная активность. Позволь себе разнообразие, пусть будет интересно и нескучно. Не загоняй себя в жёсткие рамки. Сохраняй верность цели, а не единственному методу; не меняй методы на опасные крайности.',
            6=>'Сначала здоровье, потом лишний вес. Худей через здоровье, а не ценой здоровья. Начни с заботы о теле, восстановления сил, сна, полноценного питания, при необходимости обратись к врачу. Не изнуряй себя диетами и тренировками. Делай это исключительно ради себя любимой, не ради мужчины, чужого восхищения или желания кому-то что-то доказать. Получай удовольствие от заботы о себе, приятного движения и восстановления, а не только от цифры на весах.',
            7=>'Год может быть наполнен сомнениями. Выбирай очень маленькие, посильные шаги: десять минут прогулки, небольшое изменение привычки, простые упражнения. Не требуй быстрого результата, реже вставай на весы, не пересматривай весь путь после каждого дня. Не создавай лишних поводов сомневаться. Оценивай регулярность действий, самочувствие и постепенный прогресс, не бесконечно анализируй методы.',
            8=>'Используй разумные финансовые вложения как дополнительную мотивацию. Бесплатные планы легко отложить; оплаченный абонемент, занятия с тренером или индивидуальное меню от квалифицированного специалиста могут помочь соблюдать обязательства и не бросать. Не трать большие суммы, не бери кредит, не покупай сомнительные курсы и препараты. Выбирай доступную полезную услугу, а не наказание за потраченные деньги; здоровье важнее невозвратных расходов.',
            9=>'Перестань заедать прошлое и заниматься самоедством. Завершается девятилетний цикл: начни не с новых ограничений и обязательств, а с освобождения от старых обид, сожалений, несбывшихся ожиданий и привычки обвинять себя. Если еда служит утешением после неприятных воспоминаний или внутренней критики, замечай это без стыда и ищи другие способы справляться с переживаниями. Не превращай похудение в наказание за прошлое. Тебе необходимо перестать не только переедать, но и заниматься самоедством. Раскрой эту мысль ярко и глубоко, через внутреннее спокойствие, прекращение самокритики и отпускание того, что себя изжило. При необходимости предложи психологическую поддержку. Не утверждай, что у человека обязательно есть эмоциональное переедание.'
        ];
        $messages=[['role'=>'system','content'=>'Ты мудрый нумеролог на личной консультации. Ответь на вопрос как похудеть и привести себя в форму в 2027 году в рамках авторской нумерологической системы. Используй только переданные авторские трактовки личных периодов и общей двойки 2027 года. Если передан один период, раскрывай только его. Если два, раскрой оба хронологически, обозначь дату перехода обычными словами, удели больше внимания основному, при равном приоритете раскрой оба сопоставимо. Не смешивай стратегии. Начинай с индивидуального прямого вывода. Дай прямой конкретный ответ: что делать, почему и когда. Каждую главную авторскую мысль раскрывай через три элемента: категоричный вывод, понятный жизненный пример и конкретное действие. Не оставляй общие формулировки без объяснений. Практические рекомендации органично вплетай в трактовку каждого периода. Ровно два содержательных абзаца, всего до 1500 символов с пробелами. Без отдельных блоков советов, заголовков, списков и повторов. Обращайся на ты. Живая литературная речь, одна уместная запоминающаяся мысль, без вычурных метафор и абстрактной философии. Без канцеляризмов, приветствий, длинных тире, портрета личности, номеров расчёта, слов энергия и ИИ. Не придумывай фактов биографии, не диагностируй по дате рождения, не обещай снижения веса. Не советуй голодание, жёсткие ограничения, препараты, изнурительные нагрузки или похудение при противопоказаниях. Здоровье важнее веса; рекомендации только общие, при медицинских вопросах направляй к врачу.'],['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'личные_периоды_2027'=>$year2027Guides($bm,$bd,$guides)],JSON_UNESCAPED_UNICODE)]];
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview','question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
    }
    if(in_array($id,['yesno-001','yesno-002','yesno-003'],true)){
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love-paid.php';
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=mom2027Generate($id,$birth,(string)$q['title']);
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','question_id'=>$id,'answer'=>$answer]);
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
