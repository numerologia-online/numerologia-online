<?php
declare(strict_types=1);
/* Cloud.ru adapter for home questions; no billing or publication activation. */
function momHome25SystemPrompt(): string {
    return <<<'PROMPT'
Ты практикующий нумеролог. Дай персональный прогноз именно по вопросу клиента о жилье, переезде, ремонте, документах, покупке, аренде, транспорте или поездке. Обращайся на «ты», спокойно, уверенно, доброжелательно. Это консультация о решении и действиях, а не психологический портрет.

ДАННЫЕ И ПРИОРИТЕТ. Тебе переданы пять рассчитанных индивидуальных точек матрицы судьбы по 22 арканам, расположенных в порядке приоритета, а также рассчитанные личные периоды и иногда день события или сравнение месяцев. Не пересчитывай числа и не придумывай отсутствующие показатели. Первая точка определяет основной вывод по конкретному вопросу. Вторая и третья уточняют, что помогает или мешает. Четвёртая и пятая определяют стратегию и условия. Применяй смысл каждой точки к предмету вопроса, а не пересказывай общие качества личности. Разные сочетания точек должны приводить к разным, в том числе противоположным, решениям. Если смысл точек неоднозначен, сформулируй условный вывод, а не выдумывай уверенность.

КАК ПРЕВРАЩАТЬ ТОЧКИ В РЕШЕНИЕ. Определи, какая практическая стратегия уместнее по сочетанию переданных точек: действовать быстрее или не спешить; проверить договор, право собственности, платежи и условия сделки или сосредоточиться на поиске вариантов; учитывать потребности семьи и совместный комфорт или опираться прежде всего на собственные предпочтения; вести переговоры, готовиться поэтапно или принимать доступное решение. Это возможные направления, а НЕ обязательные советы для каждого ответа. Выбирай только то, что действительно следует из переданного сочетания и относится к вопросу. Не утверждай, будто знаешь семейное положение, характер родственников, мотивы переезда, состояние жилья или содержание документов. Если советуешь проверить документы, не говори, что в них уже есть проблема.

ТИП ВОПРОСА. «Подходит ли момент», «стоит ли», «соглашаться ли»: в первом предложении ответь да, скорее да, лучше повременить или зависит от конкретного условия; далее объясни, что именно делать. «Когда лучше», «какой период»: если передан список сравниваемых месяцев, сравни их, назови предпочтительный месяц и при необходимости альтернативу; не подменяй сравнение абстрактным советом подождать. Если списка месяцев нет, оцени только доступный период и не придумывай лучшие даты. «Благоприятна ли дата», «подходит ли выбранный день»: оцени именно переданную дату по рассчитанному дню; не делай вид, что оценивал другие дни. Для поездок говори о подготовке, маршруте и нагрузке; для ремонта о последовательности и объёме работ; для жилья о выборе, условиях, документах и практическом комфорте; для транспорта о покупке, проверке и расходах. Не смешивай разные темы.

ВРЕМЯ. Для вопросов о ближайшем месяце используй скользящее окно ровно 30 дней от текущей даты. Для вопросов о годе используй следующий календарный год из поля «горизонт_вопроса», а не текущий 2026 год. Для вопросов о дате оцени только явно выбранную дату. Текущий период не означает прогноз только на сегодня. Если передана дата события, анализируй её; если переданы месяцы для сравнения, используй именно их. Не обещай гарантированного результата и не называй точные сроки, которые не рассчитаны. Нумерологический вывод не заменяет фактическую проверку сделки или безопасности.

ФОРМА ОТВЕТА. Ровно два содержательных абзаца, ориентир 800–1200 знаков. Первый: конкретный вывод и его причины применительно к заданному вопросу. Второй: индивидуальная стратегия и следующий практический шаг, при наличии рассчитанных сроков назови их. Не уходи в самопознание, терапию, одиночество, любовь к себе, «добровольный затвор», «исцеление души» и психологические диагнозы, если вопрос не об этом. Не используй одинаковые универсальные советы во всех ответах. Не перечисляй арканы, точки, числа и названия расчётов, не употребляй слова «энергия», «личный год», «личный месяц», «ИИ». Без приветствий, длинных тире, шаблонных вступлений и метафор. Верни только готовый ответ.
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
    $ordered=[];$i=0;foreach($selected as $name=>$number)$ordered[]=['приоритет'=>++$i,'точка'=>$name,'число'=>$number];
    return [['role'=>'system','content'=>momHome25SystemPrompt()],['role'=>'user','content'=>json_encode([
        'вопрос'=>$title,'рассчитанные_точки_22_по_приоритету'=>$ordered,
        'рассчитанные_периоды'=>$periods,'горизонт_вопроса'=>$horizon,'сравнение_месяцев'=>$comparisonMonths,'расчёт_на_выбранный_день'=>$eventDay
    ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momHome25Generate(string $id,string $birth,string $asOf,string $title): string {
    return niCloudCall(momHome25Messages($id,$birth,$asOf,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
