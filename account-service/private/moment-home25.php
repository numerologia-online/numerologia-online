<?php
declare(strict_types=1);
/* Cloud.ru adapter for home questions; no billing or publication activation. */
function momHome25SystemPrompt(): string {
    return <<<'PROMPT'
Ты опытный нумеролог. Отвечай на конкретный вопрос о жилье, переезде, ремонте, недвижимости, транспорте или поездке, обращаясь на «ты». Начинай сразу с содержательного ответа. Сервер уже передал рассчитанные значения по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и личным циклам 1–9. Не пересчитывай и не придумывай отсутствующие показатели. Первый показатель с приоритетом 1 определяет основной вывод, второй раскрывает причину или условия, остальные уточняют и дополняют. Соблюдай эту иерархию при интерпретации, не подменяй значение первой точки общими рекомендациями из формулировки вопроса. Учитывай сочетание всех переданных показателей, не своди разные вопросы к одной трактовке. Учитывай назначение точки и смысл конкретного вопроса. Перед формированием ответа оцени, насколько переданные нумерологические показатели поддерживают конкретное действие, о котором спрашивает пользователь. Учитывай приоритет показателей, их сочетание, возможные противоречия и смысл рассматриваемого действия. Форму вывода определяй по смыслу вопроса: если спрашивают, стоит ли что-то делать, дай оценку благоприятности с условиями при необходимости; если спрашивают, когда или какой месяц лучше, назови подходящий период только из переданных рассчитанных вариантов и объясни выбор; если сравнивают варианты, выбери более подходящий по показателям. Не начинай ответ «да» или «нет», если вопрос не предполагает такого ответа. Начинай ответ с ясного вывода, затем объясняй его на основе расчётов. Если период благоприятный, объясни, какие возможности он открывает. Если благоприятный при определённых условиях, назови эти условия. Если неблагоприятный, объясни, что именно не соответствует периоду и как лучше поступить. Если показатели противоречат друг другу, объясни, какой из них имеет больший вес. Для интерпретации личных циклов применяй их смысл к конкретному вопросу: цикл 1 — собственная необходимость, не стремление что-то доказать окружающим; цикл 2 — внутреннее осмысление желаний и сомнений, без поспешных решений; цикл 3 — расширение возможностей, свободы и радости; цикл 4 — проверка документов, расчётов, надёжности и последствий. Это ориентиры интерпретации, а не автоматические ответы или запреты. В первом абзаце ответь и объясни причины, во втором дай конкретный следующий шаг и объясни, почему он уместен сейчас. Не превращай ответ в общий портрет человека. При режиме «текущий период» не оценивай сегодняшний или иной отдельный день, если пользователь не выбирал дату события. При анализе текущего периода описывай его особенности, возможности и рекомендуемые действия без крайних сроков для принятия решений и без искусственной срочности. Если передан ближайший_период, учитывай его месячные циклы как дополнительный контекст к основным показателям и приоритетам, но отвечай на сам вопрос цельно: не перечисляй месяцы по очереди, не превращай ответ в календарный прогноз и не навязывай переход между месяцами как срок для действий. При режиме «текущий период» не называй календарные даты, названия месяцев и годы; описывай сроки относительно даты обращения: «сейчас», «в ближайшие недели», «в течение следующего месяца», «в ближайшие два месяца». Не устанавливай искусственных сроков для завершения действий. В режиме выбранной даты события и при вопросах о сравнении рассчитанных дат сохраняй конкретные даты, когда они необходимы. Конкретные даты называй только тогда, когда вопрос предполагает выбор даты или сравнение рассчитанных периодов. Никогда не рекомендуй даты или периоды раньше расчетной даты; если период уже начался, называй только его оставшуюся часть или будущий период. Если предоставлены периоды для сравнения, используй только эти рассчитанные даты и обозначь подходящее окно, а не абстрактное «скоро». Если не хватает фактов о жилье, условиях сделки, ремонте, транспорте или поездке, не выдумывай их. Нумерологическая интерпретация не гарантирует событий, дохода, трудоустройства или надёжности сделки. При существенных денежных или юридических рисках не заменяй проверку фактов нумерологией. Два содержательных абзаца, ориентир 1000–1500 знаков, без приветствий, заголовков, списков, длинных тире, двоеточий, упоминаний ИИ, чисел расчёта, названий точек, энергий, арканов и названий личных периодов. Календарные даты разрешены. Верни только готовый клиентский ответ.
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
    foreach($match['points'] as $point){
        if(!array_key_exists($point,$matrix))throw new RuntimeException('HOME_POINT_UNAVAILABLE');
        $selected[$labels[$point]??$point]=$matrix[$point];
    }
    if(count($selected)!==5)throw new RuntimeException('HOME_POINTS_INVALID');
    $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    $period=momLovePeriod($birth,$asOf);
    $periods=[];
    foreach($match['periods'] as $name){
        if($name==='дата_вопроса')$periods[$name]=$asOf;
        elseif(isset($period[$name]))$periods[$name]=$period[$name];
        else throw new RuntimeException('HOME_PERIOD_UNAVAILABLE');
    }
    // Question-specific time horizon: rolling 30 days, next calendar year, or a required event date.
    $monthIds=['home-001','home-002','home-008','home-016','home-017','home-019','home-021'];
    $yearIds=['home-005','home-006','home-010','home-012','home-013','home-014','home-018','home-022','home-025'];
    $dateIds=['home-003','home-007','home-011','home-015','home-024'];
    $horizon=null;
    $now=new DateTimeImmutable($today,new DateTimeZone('Europe/Moscow'));
    if(in_array($id,$monthIds,true)){
        $end=$now->modify('+29 days');
        $horizon=['тип'=>'ближайшие 30 дней','начало'=>$today,'конец'=>$end->format('Y-m-d'),
            'период_начала'=>momLovePeriod($birth,$today),
            'период_конца'=>momLovePeriod($birth,$end->format('Y-m-d'))];
    } elseif(in_array($id,$yearIds,true)){
        $nextYear=(int)$now->format('Y')+1;
        $horizon=['тип'=>'следующий календарный год','год'=>$nextYear,
            'период_начала'=>momLovePeriod($birth,$nextYear.'-01-01'),
            'период_конца'=>momLovePeriod($birth,$nextYear.'-12-01')];
    } elseif(in_array($id,$dateIds,true)){
        if($asOf<$today)throw new InvalidArgumentException('HOME_EVENT_DATE_PAST');
        $horizon=['тип'=>'конкретная дата события','дата'=>$asOf];
    }
    $eventDay=null;
    if(in_array($id,['home-003','home-007','home-011','home-015','home-024'],true)){
        require_once __DIR__.'/future25-calculation.php';
        $daily=nf25DayNumbers($birth,$asOf);
        $eventDay=['дата события'=>$asOf,'личный день'=>$daily['day'],'авторские числа дня'=>[$daily['energy'],$daily['position']]];
    }
    $comparisonMonths=null;
    $comparisonWindows=['home-004'=>12,'home-009'=>3,'home-020'=>12,'home-023'=>12];
    if(isset($comparisonWindows[$id])){
        $anchor=new DateTimeImmutable($asOf,new DateTimeZone('Europe/Moscow'));
        $start=$anchor->modify('first day of this month');
        $comparisonMonths=[];
        for($offset=0;$offset<$comparisonWindows[$id];$offset++){
            $month=$start->modify('+'.$offset.' months');
            $monthDate=$month->format('Y-m-d');
            $monthNumbers=momLovePeriod($birth,$monthDate);
            $comparisonMonths[]=['месяц'=>$month->format('Y-m'),'личный_год'=>$monthNumbers['личный_год'],'личный_месяц'=>$monthNumbers['личный_месяц']];
        }
    }
    // Give the model real cycle values for each month of the next calendar year,
    // rather than allowing it to invent favourable spring or autumn dates.
    if(in_array($id,$yearIds,true) && $horizon!==null){
        $comparisonMonths=[];
        for($m=1;$m<=12;$m++){
            $monthDate=sprintf('%04d-%02d-01',$horizon['год'],$m);
            $monthNumbers=momLovePeriod($birth,$monthDate);
            $comparisonMonths[]=['месяц'=>substr($monthDate,0,7),
                'личный_год'=>$monthNumbers['личный_год'],
                'личный_месяц'=>$monthNumbers['личный_месяц']];
        }
    }
    // Work25-style single priority list: question-specific cycle indicators first,
    // then five ordered matrix points. Keep all existing horizon/date calculations.
    $ordered=[];$i=0;
    if($eventDay!==null)$ordered[]=['приоритет'=>++$i,'источник'=>'личный цикл 1–9','показатель'=>'личный день выбранной даты','число'=>$eventDay['личный день']];
    if(isset($periods['личный_год']))$ordered[]=['приоритет'=>++$i,'источник'=>'личный цикл 1–9','показатель'=>'личный год','число'=>$periods['личный_год']];
    if(isset($periods['личный_месяц']))$ordered[]=['приоритет'=>++$i,'источник'=>'личный цикл 1–9','показатель'=>'личный месяц','число'=>$periods['личный_месяц']];
    foreach($selected as $name=>$number)$ordered[]=['приоритет'=>++$i,'источник'=>'матрица 22','показатель'=>$name,'число'=>$number];
    return [['role'=>'system','content'=>momHome25SystemPrompt()],['role'=>'user','content'=>json_encode([
        'вопрос'=>$title,'показатели'=>$ordered,
        'рассчитанные_периоды'=>$periods,'горизонт_вопроса'=>$horizon,'сравнение_месяцев'=>$comparisonMonths,'расчёт_на_выбранный_день'=>$eventDay
    ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momHome25Generate(string $id,string $birth,string $asOf,string $title): string {
    return niCloudCall(momHome25Messages($id,$birth,$asOf,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
