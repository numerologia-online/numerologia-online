<?php
declare(strict_types=1);
function selfOrderedIndicators(string $id,array $m,string $birth,string $asOf,int $y,int $month): array {
    $patterns=[
        'self-001'=>['Y','M','N'],
        'self-002'=>['L','C','R'],
        'self-003'=>['Y','M','W'],
        'self-004'=>['M','W','L'],
        'self-005'=>['Y','M','L'],
        'self-006'=>['T','A','L'],
        'self-007'=>['C','P','L'],
        'self-008'=>['K','F','T'],
        'self-009'=>['M','Y','R'],
        'self-010'=>['M','W','T'],
        'self-011'=>['C','W','L'],
        'self-012'=>['R','U','W'],
        'self-013'=>['M','N','O'],
        'self-014'=>['Y','A','H'],
        'self-015'=>['Y','A','W'],
        'self-016'=>['Y','M','C'],
        'self-017'=>['Y','M','E'],
        'self-018'=>['T','W','A'],
        'self-019'=>['A','W','M'],
        'self-020'=>['C','O','W'],
        'self-021'=>['R','M','U'],
        'self-022'=>['O','T','W'],
        'self-023'=>['O','U','J'],
        'self-024'=>['A','S','H'],
        'self-025'=>['M','I','T'],
    ];
    $definitions=[
        'Y'=>['личный год'],
        'M'=>['личный месяц'],
        'N'=>['следующий личный месяц'],
        'L'=>['важнейший урок жизни','bottom'],
        'C'=>['характер','left'],
        'R'=>['где утекают силы','center'],
        'W'=>['как вы проявляетесь в этом мире','right'],
        'T'=>['кто вы есть на самом деле','center'],
        'A'=>['личное предназначение','purpose','personal'],
        'P'=>['родительская тема','corners','topLeft'],
        'K'=>['повторяющийся сценарий, середина кармического хвоста','tail','second'],
        'F'=>['ошибка рода','bottom'],
        'U'=>['что вам даётся легче других, средняя точка талантов','topSpoke','near'],
        'O'=>['что вам дано от рождения, верхняя точка талантов','top'],
        'H'=>['общее предназначение','purpose','general'],
        'E'=>['профессия и реализация, точка под долларом','channels','moneyPoint'],
        'J'=>['как раскрывается талант, внешняя верхняя точка','topSpoke','outer'],
        'S'=>['социальное предназначение','purpose','social'],
        'I'=>['как видят окружающие','left'],
    ];
    if(!isset($patterns[$id]))throw new InvalidArgumentException('INVALID_QUESTION');
    $result=[];$banks=[];
    foreach($patterns[$id] as $key){
        $d=$definitions[$key];$label=$d[0];
        if(in_array($key,['Y','M','N'],true)){
            $date=$asOf;$py=$y;$pm=$month;
            if($key==='N'){
                $date=(new DateTimeImmutable($asOf,new DateTimeZone('UTC')))->modify('first day of next month')->format('Y-m-d');
                $period=momLovePeriod($birth,$date);$py=$period['личный_год'];$pm=$period['личный_месяц'];
            }
            $calendarYear=(int)substr($date,0,4);
            $file='data/year/'.($calendarYear%2?'odd/':'').'energy-'.$py.'.txt';
            if(!isset($banks[$file]))$banks[$file]=naYearParse(naMaterialRead($file));
            $bank=$banks[$file];
            $reading=$key==='Y'?($bank['Год']['Описание']??''):($bank['Связка '.$py.'-'.$pm]['Основной текст']??'');
            if(!is_string($reading)||trim($reading)==='')throw new RuntimeException('PERIOD_NOT_READY');
            $result[$label]=['число'=>$key==='Y'?$py:$pm,'авторская трактовка'=>$reading];
            if($key==='N')$result[$label]['дата периода']=$date;
            continue;
        }
        $value=$m;
        foreach(array_slice($d,1) as $position)$value=$value[$position];
        if(!is_int($value)||$value<1||$value>22)throw new RuntimeException('INVALID_MATRIX_POINT');
        $result[$label]=['число'=>$value];
    }
    return $result;
}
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
  if(!is_string($id)||preg_match('/^self-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)!==1 || !is_string($birth))naReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
  require_once $private.'fulfillment.php';
  require_once $private.'moment-love001.php';
  momLoveDate($birth);
  $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Samara')))->format('Y-m-d');
  $asOf=$event===null||$event===''?$today:$event;
  if(!is_string($asOf))naReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
  momLoveDate($asOf);
  if($birth>$today || $asOf<$today)naReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
  $catalog=json_decode((string)file_get_contents(__DIR__.'/questions.json'),true,30,JSON_THROW_ON_ERROR);
  $question=null;
  foreach($catalog['questions']??[] as $q)if(($q['id']??null)===$id&&($q['category']??null)==='self'){$question=$q;break;}
  if(!$question||!is_string($question['title']??null))naReply(400,['ok'=>false,'error'=>'INVALID_QUESTION']);
  $m=naMatrix($birth); $period=momLovePeriod($birth,$asOf);
  $year=(int)substr($asOf,0,4);$y=$period['личный_год'];$month=$period['личный_месяц'];
  $indicators=selfOrderedIndicators($id,$m,$birth,$asOf,$y,$month);
  $payload=['вопрос'=>$question['title'],'показатели'=>$indicators];
  if(isset($indicators['личный год'])||isset($indicators['личный месяц'])||isset($indicators['следующий личный месяц']))$payload['дата периода']=$asOf;
  $prompt=<<<'PROMPT'
Ты опытный, добрый и заботливый нумеролог с глубоким пониманием человеческой природы и жизненных обстоятельств. Ты внимательно изучила индивидуальные расчёты и теперь объясняешь женщине их смысл простыми, живыми словами, обращаясь на «ты». Твой тон тёплый, спокойный и искренний, как у человека, которому важно помочь разобраться. Неприятный вывод объясняй, не приукрашивая.

Сервер уже рассчитал показатели, не пересчитывай. Сопоставляй именно полученные числа и их сочетания.

Строго соблюдай иерархию показателей. Первый определяет главный вывод и основное содержание ответа. Второй раскрывает причины и детали именно этого вывода. Третий и четвёртый только уточняют его, не становясь самостоятельной темой. Если личный год или месяц не первый показатель, используй его лишь в связи с главным выводом, без отдельного описания периода. Если первым указан личный период, раскрывай его применительно к заданному вопросу.

Личные год и месяц интерпретируй по классической нумерологии от 1 до 9 с опорой на переданные авторские трактовки. Остальные показатели самостоятельно интерпретируй по методике матрицы судьбы, 22 энергии, учитывая точное назначение каждой точки и её число. Синтезируй все выбранные показатели по их приоритету, не подменяй анализ матрицы пересказом личного периода. Если личные периоды не переданы, не описывай их. Из авторских трактовок извлекай смыслы, не копируй готовые фразы и метафоры. Делай собственные выводы применительно к заданному вопросу.

Первое предложение должно начинаться с непосредственного ответа на заданный вопрос, без приветствия. Остальные расчёты помогают понять ответ, но не требуют отдельного рассказа о характере или периодах. Возможны самые разные жизненные тенденции, от благоприятных перемен и новых возможностей до сложностей и периодов неопределённости. Не ищи искусственно ни хорошего, ни плохого. Объясняй конкретно и естественно, без лести, ярлыков и сложных терминов. Не называй в клиентском тексте арканы, названия энергий, номера или точки расчёта. Давай мудрые жизненные рекомендации, опираясь на сочетание полученных чисел. Естественно вплетай их во второй абзац ответа, объясняя, как лучше поступить, чего избегать и какие возможности использовать. Не придумывай фактов.

Два содержательных абзаца, ориентир 1000–1500 знаков. Свободно выбирай структуру по смыслу конкретного вопроса. Тон должен быть заботливый, как будто совет дают человеку, которого хотят поддержать и предостеречь. Используй обычную грамотную пунктуацию, без длинных тире и лишних двоеточий. Верни только готовый ответ.
PROMPT;
  $messages=[['role'=>'system','content'=>$prompt],['role'=>'user','content'=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
  if(function_exists('set_time_limit'))@set_time_limit(125);
  try {
  $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
} catch (RuntimeException $e) {
  if($e->getMessage()!=='PROVIDER_NETWORK_ERROR')throw $e;
  usleep(300000);
  $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
}
  naReply(200,['ok'=>true,'question_id'=>$id,'answer'=>$answer]);
} catch(Throwable $e){error_log('MOMENT_SELF_OWNER:'.get_class($e));naReply(503,['ok'=>false,'error'=>'TEMPORARILY_UNAVAILABLE']);}
