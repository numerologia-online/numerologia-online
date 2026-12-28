<?php
declare(strict_types=1);
// Draft-only, owner-only editorial endpoint. Not connected to customer generation.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
function mmReply(int $status,array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}
function mmValidate(string $text,string $finish): string {
    $text=trim($text);
    if($finish!=='stop'||mb_strlen($text)<450||mb_strlen($text)>7000||!preg_match('/[а-яё]/iu',$text))
        throw new RuntimeException('MAGAZINE_GENERATION_INCOMPLETE');
    return $text;
}
function mmReduce(int $n): int {
    while($n>9)$n=array_sum(array_map('intval',str_split((string)$n)));
    return $n ?: 9;
}
function mmSource(int $personalYear): array {
    $month=mmReduce($personalYear+1);
    $filename=dirname(__DIR__).'/data/year/odd/energy-'.$personalYear.'.txt';
    $text=@file_get_contents($filename);
    if(!is_string($text))throw new RuntimeException('SOURCE_NOT_FOUND');
    $heading='## Связка '.$personalYear.'-'.$month;
    $start=strpos($text,$heading."\n");
    if($start===false)throw new RuntimeException('SOURCE_LINK_NOT_FOUND');
    $next=strpos($text,"\n## ",$start+strlen($heading));
    $block=substr($text,$start,$next===false?null:$next-$start);
    if(mb_strlen($block)<400)throw new RuntimeException('SOURCE_TOO_SHORT');
    return [$month,$block];
}
function mmStoreRoot(): string {
    $path=dirname(__DIR__,3).'/private/numi-account-20261031/monthly-magazine-drafts';
    if(!is_dir($path)&&!@mkdir($path,0700,true)&&!is_dir($path))throw new RuntimeException('DRAFT_DIRECTORY_UNAVAILABLE');
    return $path;
}
function mmPath(int $personalYear): string {
    return mmStoreRoot().'/2027-01-'. $personalYear .'-'.mmReduce($personalYear+1).'.json';
}
$chapters=[
    'Главная история января',
    'Ваши возможности и главный поворот',
    'Деньги и финансовые перспективы',
    'Работа, дело и новые направления',
    'Любовь и близкие отношения',
    'Семья, друзья и окружение',
    'Внутреннее состояние и ресурс',
    'Главный риск и возможные ошибки',
    'Важные решения и ситуации месяца',
    'Главное послание и завершение месяца'
];
try{
    require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
    $db=naDB();
    $account=naCurrent($db);
    if(!$account||!naTestOwner($account))mmReply(403,['ok'=>false,'error'=>'OWNER_ONLY']);
    $method=$_SERVER['REQUEST_METHOD']??'';
    $body=[];
    if($method==='POST'){
        if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))mmReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
        $raw=file_get_contents('php://input',false,null,0,32001);
        if(!is_string($raw)||strlen($raw)>32000)mmReply(400,['ok'=>false,'error'=>'BODY_INVALID']);
        $body=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($body))mmReply(400,['ok'=>false,'error'=>'BODY_INVALID']);
    }
    $personalYear=(int)($body['personal_year']??$_GET['personal_year']??1);
    if($personalYear<1||$personalYear>9)mmReply(400,['ok'=>false,'error'=>'YEAR_RANGE']);
    [$personalMonth,$source]=mmSource($personalYear);
    $path=mmPath($personalYear);
    $draft=is_file($path)?json_decode((string)file_get_contents($path),true):null;
    if(!is_array($draft))$draft=[
        'schema_version'=>1,'product'=>'Большой разбор месяца','calendar_year'=>2027,'calendar_month'=>1,
        'personal_year'=>$personalYear,'personal_month'=>$personalMonth,'status'=>'draft',
        'source'=>'data/year/odd/energy-'.$personalYear.'.txt','chapters'=>[]
    ];
    if($method==='GET')mmReply(200,['ok'=>true,'personal_year'=>$personalYear,'personal_month'=>$personalMonth,'chapter_titles'=>$chapters,'draft'=>$draft]);
    if($method!=='POST')mmReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    $action=(string)($body['action']??'');
    $chapter=(int)($body['chapter']??-1);
    if($chapter<0||$chapter>=count($chapters))mmReply(400,['ok'=>false,'error'=>'CHAPTER_RANGE']);
    if($action==='generate'){
        $prompt=<<<'PROMPT'
Ты опытный автор женского журнала и практикующий редактор нумерологических прогнозов. Пишешь персональную главу большого разбора месяца на основании готовой авторской трактовки, которую тебе передали.
Главное в тексте: глубокая нумерологическая интерпретация именно этой связки и конкретные сценарии того, что может происходить в соответствующей сфере жизни. Красота языка помогает раскрыть смысл, но никогда не заменяет его психологическими советами.
Сохраняй индивидуальные особенности, возможности, риски, тон и выводы исходной трактовки. Расширяй существующие мысли, не выдумывай новые значения чисел, конкретные факты о читательнице или обещания событий. Возможные события описывай условно, ярко и узнаваемо: встречи, разговоры, предложения, сомнения, решения, неожиданные развороты повседневной жизни. Используй точные метафоры и живые примеры, с теплотой и заботой, без навязчивого утешения.
Пиши как целостную главу дорогого печатного журнала: 3–5 полноценных литературных абзацев, с разнообразным ритмом и естественными переходами. Не разбивай каждое предложение на отдельный абзац. Не превращай текст в список указаний, не повторяй одно и то же. Избегай сухого коучинга, клише, назидательности, длинных тире, технических обозначений вроде «связка 1-2», упоминаний ИИ. Не пиши вступительные комментарии от модели, списки и Markdown.
В каждой главе делай упор на её конкретную тему. В первую очередь рассказывай о возможных жизненных сюжетах, опираясь на исходную нумерологическую трактовку, и только затем предлагай разумные действия. Не выдавай нумерологию за научно подтверждённое предсказание.
Напиши 450–650 слов. Обращайся на «вы», не используй гендерно маркированное предположение о личных обстоятельствах.
PROMPT;
        $input=['месяц'=>'Январь 2027','глава'=>$chapters[$chapter],'исходная_авторская_трактовка'=>$source];
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall([
            ['role'=>'system','content'=>$prompt],
            ['role'=>'user','content'=>json_encode($input,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]
        ],2800,'google/gemini-3-flash-preview','mmValidate');
        mmReply(200,['ok'=>true,'chapter'=>$chapter,'title'=>$chapters[$chapter],'text'=>$answer,'saved'=>false]);
    }
    if($action==='approve'){
        $text=$body['text']??null;
        if(!is_string($text)||mb_strlen(trim($text))<450||mb_strlen($text)>8500)mmReply(400,['ok'=>false,'error'=>'TEXT_INVALID']);
        $draft['chapters'][(string)$chapter]=['title'=>$chapters[$chapter],'text'=>trim($text),'approved_at'=>gmdate('c')];
        $draft['status']=count($draft['chapters'])===count($chapters)?'complete_draft':'draft';
        $json=json_encode($draft,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $tmp=tempnam(mmStoreRoot(),'mag-');
        if($tmp===false||file_put_contents($tmp,$json,LOCK_EX)===false||!rename($tmp,$path))throw new RuntimeException('DRAFT_SAVE_FAILED');
        @chmod($path,0600);
        mmReply(200,['ok'=>true,'saved'=>true,'chapters_saved'=>count($draft['chapters']),'status'=>$draft['status']]);
    }
    mmReply(400,['ok'=>false,'error'=>'ACTION_INVALID']);
}catch(Throwable $e){
    error_log('MONTHLY_MAGAZINE_EDITOR:'.get_class($e).':'.$e->getMessage());
    mmReply(503,['ok'=>false,'error'=>'EDITOR_UNAVAILABLE']);
}
