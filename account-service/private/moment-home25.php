<?php
declare(strict_types=1);
/* Cloud.ru adapter for home questions; no billing or publication activation. */
function momHome25SystemPrompt(): string {
    return <<<'PROMPT'
Ты опытный практикующий нумеролог. Ответь именно на заданный вопрос, опираясь на пять рассчитанных показателей и, если переданы, периоды до и после дня рождения. Не пересчитывай их.

Самостоятельно сопоставь действие с нумерологическими показателями: что в этом периоде способствует именно этому действию, а что противоречит ему? Сделай определённый вывод: да, сейчас стоит действовать, или нет, сейчас не стоит, и объясни причинно-следственную связь. Для вопросов о выборе времени или условиях дай столь же конкретный вывод по существу. Не склоняйся заранее ни к положительному, ни к отрицательному ответу. Не подменяй анализ действия общим описанием периода, психологическими советами или выдуманными событиями.

Пиши живо, с заботой, на «ты», двумя содержательными абзацами. Без заголовков, названий точек, энергий и упоминания ИИ. Верни только ответ клиенту.

PROMPT;
}

require_once __DIR__.'/moment-love001.php';
function momHome25Messages(string $id,string $birth,string $asOf,string $title): array {
    $path=__DIR__.'/moment-home25-point-selection.json';
    $raw=json_decode((string)file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
    $match=null;
    foreach(($raw['questions']??[]) as $item)if(($item['id']??null)===$id){$match=$item;break;}
    if($match===null)throw new InvalidArgumentException('HOME_UNKNOWN_QUESTION');
    momLoveDate($birth);momLoveDate($asOf);
    if($birth>$asOf)throw new InvalidArgumentException('MOMENT_FUTURE_BIRTH');
    $matrix=momLoveMatrix($birth);
    $selected=[];
    $labels=['left'=>'день рождения','top'=>'месяц рождения','right'=>'год рождения','bottom'=>'нижняя точка','center'=>'центр личности','leftNear'=>'внутренняя точка слева','rightNear'=>'внутренняя точка справа','topLeft'=>'верхняя точка слева','topRight'=>'верхняя точка справа','bottomLeft'=>'нижняя точка слева','bottomRight'=>'нижняя точка справа','tailFirst'=>'первая точка кармического хвоста','tailSecond'=>'вторая точка кармического хвоста','loveHeart'=>'точка любви'];
    // Explicit calendar-year questions must use that year's birthday, not today's cycles.
    // The birthday anchors the personal year that governs most of the named year.
    $cycleDate=$asOf;
    $annualSegments=null;
    if(preg_match('/(?:^|\\D)(20[0-9]{2})(?:\\D|$)/u',$title,$yearMatch)){
        $targetYear=(int)$yearMatch[1];
        $birthMonthDay=substr($birth,4);
        $candidate=sprintf('%04d%s',$targetYear,$birthMonthDay);
        if($targetYear>=(int)substr($asOf,0,4) && checkdate((int)substr($birth,5,2),(int)substr($birth,8,2),$targetYear)){
            $cycleDate=$candidate;
            $yearStart=sprintf('%04d-01-01',$targetYear);
            $yearEnd=sprintf('%04d-12-31',$targetYear);
            $beforeEnd=(new DateTimeImmutable($candidate))->modify('-1 day')->format('Y-m-d');
            $annualSegments=[];
            if($yearStart<=$beforeEnd){
                $before=momLovePeriod($birth,$yearStart);
                $annualSegments[]=['с'=>$yearStart,'по'=>$beforeEnd,'личный_год'=>$before['личный_год']];
            }
            $after=momLovePeriod($birth,$candidate);
            $annualSegments[]=['с'=>$candidate,'по'=>$yearEnd,'личный_год'=>$after['личный_год']];
        }
    }
    $period=momLovePeriod($birth,$cycleDate);
    $cycleValues=['year'=>$period['личный_год'],'month'=>$period['личный_месяц']];
    $cycleLabels=['year'=>'личный год','month'=>'личный месяц','day'=>'личный день'];
    if(in_array('day',$match['points'],true)){
        require_once __DIR__.'/future25-calculation.php';
        $daily=nf25DayNumbers($birth,$cycleDate);
        $cycleValues['day']=$daily['day'];
    }
    foreach($match['points'] as $point){
        if(array_key_exists($point,$cycleValues))$selected[$cycleLabels[$point]]=$cycleValues[$point];
        elseif(array_key_exists($point,$matrix))$selected[$labels[$point]??$point]=$matrix[$point];
        else throw new RuntimeException('HOME_POINT_UNAVAILABLE');
    }
    if(count($selected)!==5)throw new RuntimeException('HOME_POINTS_INVALID');
    // Exactly five question-specific matrix indicators. No implicit periods,
    // comparison calendars, horizon data, or additional day numbers.
    $ordered=[];$i=0;
    foreach($selected as $name=>$number){
        $isCycle=in_array($name,['личный год','личный месяц','личный день'],true);
        $ordered[]=['приоритет'=>++$i,'источник'=>$isCycle?'личный цикл 1–9':'матрица 22','показатель'=>$name,'число'=>$number];
    }
    return [['role'=>'system','content'=>momHome25SystemPrompt()],['role'=>'user','content'=>json_encode([
        'вопрос'=>$title,'показатели'=>$ordered,'периоды_календарного_года'=>$annualSegments
    ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];

}
function momHome25Generate(string $id,string $birth,string $asOf,string $title): string {
    return niCloudCall(momHome25Messages($id,$birth,$asOf,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
