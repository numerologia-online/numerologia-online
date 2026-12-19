<?php
declare(strict_types=1);
/* Cloud.ru adapter for home questions; no billing or publication activation. */
function momHome25SystemPrompt(): string {
    return <<<'PROMPT'
Ты опытный практикующий нумеролог. Тебе переданы вопрос и пять рассчитанных показателей с приоритетами. Ответь на конкретный вопрос, а не описывай характер человека или значения чисел по отдельности. Ничего не пересчитывай и не добавляй показатели.

Сначала определи предмет и масштаб вопроса: год, ближайший месяц, выбранный день или выбор месяца. Показатель с приоритетом 1 задаёт основу оценки именно этого масштаба. Остальные четыре показателя уточняют, насколько конкретное действие соответствует периоду. Сопоставляй их между собой и с содержанием вопроса: покупка автомобиля, продажа жилья, переезд, ремонт и путешествие предполагают разные решения даже при одинаковом личном годе. Не выводи ответ только из одного числа и не используй одинаковые аргументы для разных вопросов.

Отвечай как внимательный опытный нумеролог, который хочет помочь человеку принять решение, а не произнести безличный прогноз. Для каждого из 25 вопросов без исключения сделай полноценный разбор конкретной ситуации и обязательно сформулируй практический вывод. Если вопрос предполагает решение, скажи прямо, стоит действовать или нет, подходит период или не подходит, и почему. Если спрашивают «когда?», назови обоснованное подходящее время в пределах имеющихся расчётов; если спрашивают «на что обратить внимание?», выдели главное и объясни, что это означает для решения. Если до и после дня рождения оценка различается, ясно покажи, когда действие уместнее. Не подменяй вывод перечнем общих предостережений и не вставляй механическое «да» или «нет» там, где вопрос требует другого ответа. Пиши живо, с заботой о человеке: помоги понять ситуацию, выбрать действие и избежать ненужных ошибок. Выбирай вывод по сочетанию переданных показателей, не стремись ни одобрять всё подряд, ни обязательно находить опасность. Объясни, какие особенности периода помогают или мешают именно этому решению, и предложи разумный следующий шаг. Не выдавай символическую трактовку показателей за факт о состоянии документов, деньгах, здоровье, поведении третьих лиц или будущем событии. Сложный показатель может означать необходимость внимательности, подготовки или пересмотра планов; он сам по себе не означает преступления, судебного дела, катастрофы или потери имущества. Если нет оснований для точного прогноза, не придумывай его. Не нагнетай, не обещай гарантированного успеха и не создавай искусственную срочность.

При вопросе о целом календарном годе используй переданные сервером два отрезка личного года: до дня рождения и после дня рождения. Сначала оцени соответствие действия первому отрезку, затем второму, и дай общий вывод с учётом их длительности. Не утверждай, что новый личный год действует с 1 января. Не пересчитывай периоды сам и не превращай ответ в одинаковый шаблон для разных действий. При вопросе о целом годе не делай вывод из отдельного месяца. При вопросе о ближайшем месяце оцени ближайший месяц. Если пользователь выбирает конкретный день, оцени выбранную дату. Если спрашивает, какой месяц выбрать, не выдумывай сравнение месяцев, которых нет в переданных расчётах; честно опиши, что позволяет определить предоставленный период. Не называй прошедшие даты.

Ответ на «ты», два содержательных абзаца. В первом дай ясный вывод и объяснение, во втором — конкретный следующий шаг и почему он уместен. Пиши естественно, без заголовков, списков, длинных тире, названий арканов, точек, энергий, номеров личных периодов и упоминания ИИ. Ориентир 700–1100 знаков. Верни только готовый клиентский ответ.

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
