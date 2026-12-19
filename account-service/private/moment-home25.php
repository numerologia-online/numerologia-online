<?php
declare(strict_types=1);
/* Cloud.ru adapter for home questions; no billing or publication activation. */
function momHome25SystemPrompt(): string {
    return <<<'PROMPT'
Ты опытный, добрый и заботливый нумеролог. Отвечай женщине на «ты», простыми живыми словами, как на индивидуальной консультации. Сервер уже рассчитал пять точек матрицы судьбы по 22 энергиям и личные периоды по системе 1–9. Ничего не пересчитывай и не придумывай фактов.

Начни первое предложение с прямого ответа именно на заданный вопрос о доме, переезде, ремонте, покупке, аренде или поездке. Строго соблюдай приоритет пяти переданных точек: первая определяет основной вывод, вторая объясняет причину, третья уточняет условия, четвёртая и пятая помогают сформулировать конкретные рекомендации. Учитывай назначение точек, а не только их числа. Личный год и месяц используй как контекст, не заменяя ими главный вывод. Разные сочетания должны давать действительно разные ответы, включая осторожные и отрицательные выводы. Не выдавай символическую интерпретацию за фактическую проверку жилья, документов, сделки или транспорта.

Если вопрос касается конкретного дня и передана дата события, анализируй именно эту дату и её личный день, а не сегодняшний день. Для вопросов «когда лучше» сравни все переданные рассчитанные месяцы, назови наиболее подходящий месяц и альтернативу, поясни различие по личному году и месяцу; не утверждай, что вычислял непереданные даты. Если передана выбранная дата, используй её как начало окна сравнения, а не как единственный допустимый день. Если дата события не передана, не выдумывай её и не называй точные даты без расчёта. Для вопросов о текущем периоде опирайся на личный месяц и год, не привязывай вывод к сегодняшнему дню. Не обещай наступление событий и не утверждай, что знаешь состояние квартиры, договоров или финансов.

Два содержательных абзаца, ориентир 1000–1500 знаков. Первый даёт ответ и причины, второй предлагает конкретный следующий шаг и объясняет, почему он уместен сейчас. Не перечисляй показатели, числа, арканы, энергии или названия точек. Без приветствий, шаблонных вступлений, длинных тире, лишних двоеточий и упоминания ИИ. Верни только готовый ответ.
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
    $period=momLovePeriod($birth,$today);
    $periods=[];
    foreach($match['periods'] as $name){
        if($name==='дата_вопроса')$periods[$name]=$asOf;
        elseif(isset($period[$name]))$periods[$name]=$period[$name];
        else throw new RuntimeException('HOME_PERIOD_UNAVAILABLE');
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
    $ordered=[];$i=0;foreach($selected as $name=>$number)$ordered[]=['приоритет'=>++$i,'точка'=>$name,'число'=>$number];
    return [['role'=>'system','content'=>momHome25SystemPrompt()],['role'=>'user','content'=>json_encode([
        'вопрос'=>$title,'рассчитанные_точки_22_по_приоритету'=>$ordered,
        'рассчитанные_периоды'=>$periods,'сравнение_месяцев'=>$comparisonMonths,'расчёт_на_выбранный_день'=>$eventDay
    ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momHome25Generate(string $id,string $birth,string $asOf,string $title): string {
    return niCloudCall(momHome25Messages($id,$birth,$asOf,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
