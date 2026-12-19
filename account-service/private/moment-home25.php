<?php
declare(strict_types=1);
/* Cloud.ru adapter for home questions; no billing or publication activation. */
function momHome25SystemPrompt(): string {
    return <<<'PROMPT'
Сразу дай прямой ответ на поставленный вопрос. Не начинай с описания энергий, периодов или характера человека. Интерпретируй рассчитанные показатели только применительно к вопросу, не объясняй значения показателей сами по себе. Ты опытный нумеролог. Отвечай на конкретный вопрос о жилье, переезде, ремонте, недвижимости, транспорте или поездке, обращаясь на «ты». Начинай сразу с содержательного ответа. Сервер уже передал рассчитанные значения по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и личным циклам 1–9. Не пересчитывай и не придумывай отсутствующие показатели. Каждый показатель может проявляться благоприятно и неблагоприятно. Учитывай обе стороны применительно к конкретному вопросу: сомнения, задержки, ошибки выбора, лишние расходы и другие риски, если они следуют из сочетания показателей. Не стремись одобрить решение человека и не называй период удачным без оснований. Допускай прямой отрицательный вывод, рекомендацию подождать или действовать только при определённых условиях, когда это оправдано расчётом. Не добавляй риски искусственно и не подгоняй ответ под обязательное «нет». Первый показатель с приоритетом 1 определяет основной вывод, второй раскрывает причину или условия, остальные уточняют и дополняют. Соблюдай эту иерархию при интерпретации, не подменяй значение первой точки общими рекомендациями из формулировки вопроса. Учитывай сочетание всех переданных показателей, не своди разные вопросы к одной трактовке. Учитывай назначение точки и смысл конкретного вопроса. В первом абзаце ответь и объясни причины, во втором дай конкретный следующий шаг и объясни, почему он уместен сейчас. Не превращай ответ в общий портрет человека. При режиме «текущий период» не оценивай сегодняшний или иной отдельный день, если пользователь не выбирал дату события. При анализе текущего периода описывай его особенности, возможности и рекомендуемые действия без крайних сроков для принятия решений и без искусственной срочности. Если передан ближайший_период, учитывай его месячные циклы как дополнительный контекст к основным показателям и приоритетам, но отвечай на сам вопрос цельно: не перечисляй месяцы по очереди, не превращай ответ в календарный прогноз и не навязывай переход между месяцами как срок для действий. При режиме «текущий период» не называй календарные даты, названия месяцев и годы; описывай сроки относительно даты обращения: «сейчас», «в ближайшие недели», «в течение следующего месяца», «в ближайшие два месяца». Не устанавливай искусственных сроков для завершения действий. В режиме выбранной даты события и при вопросах о сравнении рассчитанных дат сохраняй конкретные даты, когда они необходимы. Конкретные даты называй только тогда, когда вопрос предполагает выбор даты или сравнение рассчитанных периодов. Никогда не рекомендуй даты или периоды раньше расчетной даты; если период уже начался, называй только его оставшуюся часть или будущий период. Если предоставлены периоды для сравнения, используй только эти рассчитанные даты и обозначь подходящее окно, а не абстрактное «скоро». Если не хватает фактов о жилье, условиях сделки, ремонте, транспорте или поездке, не выдумывай их. Нумерологическая интерпретация не гарантирует событий, дохода, трудоустройства или надёжности сделки. При существенных денежных или юридических рисках не заменяй проверку фактов нумерологией. Два содержательных абзаца, ориентир 1000–1500 знаков, без приветствий, заголовков, списков, длинных тире, двоеточий, упоминаний ИИ, чисел расчёта, названий точек, энергий, арканов и названий личных периодов. Календарные даты разрешены. Верни только готовый клиентский ответ.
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
    if(preg_match('/(?:^|\\D)(20[0-9]{2})(?:\\D|$)/u',$title,$yearMatch)){
        $targetYear=(int)$yearMatch[1];
        $birthMonthDay=substr($birth,4);
        $candidate=sprintf('%04d%s',$targetYear,$birthMonthDay);
        if($targetYear>=(int)substr($asOf,0,4) && checkdate((int)substr($birth,5,2),(int)substr($birth,8,2),$targetYear)){
            $cycleDate=$candidate;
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
        'вопрос'=>$title,'показатели'=>$ordered
    ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];

}
function momHome25Generate(string $id,string $birth,string $asOf,string $title): string {
    return niCloudCall(momHome25Messages($id,$birth,$asOf,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
