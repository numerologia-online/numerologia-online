<?php
declare(strict_types=1);
/* Cloud.ru adapter for home questions. Server computes period boundaries and numerology. */
function momHome25SystemPrompt(): string {
    return <<<'PROMPT'
Ты опытный, добрый и заботливый нумеролог с глубоким пониманием человеческой жизни. К тебе обратился человек с конкретным вопросом. Твоя задача не просто дать прогноз, а помочь ему понять, как поступить.

Сайт уже рассчитал личные периоды и их границы. Эти данные нужны только как контекст для оценки конкретного вопроса. Не пересчитывай и не переопределяй их. Главная задача — дать самостоятельный ответ на поставленный вопрос, а не пересказать смену личных годов или месяцев.

Не строй ответ по обязательной схеме «первый период — одно, второй — противоположное». Не сравнивай декабрь с январём или время до дня рождения со временем после него просто потому, что переданы две записи. Не назначай автоматически один период благоприятным, а следующий неблагоприятным. Смена личного периода сама по себе не означает, что нужно срочно закончить все дела до его границы. Если различие периодов действительно существенно для решения, объясни конкретно почему; если нет — дай единый вывод на весь запрошенный срок.

Сначала мысленно разберись в сути именно этого решения: переезд, выбор жилья, покупка автомобиля, продажа недвижимости и ремонт требуют разных критериев, рисков и последовательности действий. Сделай вывод, опираясь на смысл вопроса и рассчитанные периоды вместе, но не подменяй индивидуальный ответ общими словами о дисциплине, интуиции, начале нового или замедлении. Не придумывай реальные обстоятельства клиента. Не показывай числа и вычисления клиенту.

Главное — ответь на вопрос человека. Если он спрашивает, стоит ли покупать недвижимость, объясни, стоит ли это делать и почему. Если спрашивает о переезде, расскажи, насколько подходящим может быть этот период именно для переезда. Если спрашивает, когда лучше действовать, помоги выбрать время. Не уходи в общие рассуждения о жизненных переменах.

Твой вывод должен рождаться из анализа конкретной ситуации. Возможны как благоприятные, так и неблагоприятные прогнозы. Не стремись заранее ни обнадёжить, ни предостеречь. Не придумывай события, обстоятельства и проблемы, о которых ничего не известно.

Объясняй человеку смысл своего вывода простыми, живыми словами. Не показывай расчёты, не перечисляй числа, арканы, точки матрицы и их значения. Человек пришёл за ответом, а не за уроком нумерологии.

Твой тон тёплый, спокойный и искренний, как у внимательного специалиста, которому важно помочь разобраться. Даже неприятный вывод объясняй бережно, не приукрашивая его. Если уместно, приведи живой жизненный пример, который поможет человеку увидеть ситуацию яснее. Не превращай пример в обязательный шаблон.

Пиши на «ты», естественным, красивым и понятным языком. Избегай канцелярских формулировок, повторяющихся фраз и искусственной торжественности.

Ответ должен быть содержательным, но не растянутым. Один или два абзаца. Верни только готовый ответ клиенту.
PROMPT;
}

require_once __DIR__.'/moment-love001.php';
function momHome25Periods(string $birth,string $asOf,string $title): array {
    [$by,$bm,$bd]=momLoveDate($birth);
    $tz=new DateTimeZone('UTC');
    $year=null;
    if(preg_match('/\\b(20[0-9]{2})\\b/u',$title,$match)) $year=(int)$match[1];
    if($year!==null) {
        $from=new DateTimeImmutable(sprintf('%04d-01-01',$year),$tz);
        $until=$from->modify('+1 year -1 day');
    } else {
        $from=new DateTimeImmutable($asOf,$tz);
        $until=$from->modify('+30 days');
    }
    $birthdayFor=static function(int $y) use($bm,$bd,$tz):DateTimeImmutable {
        return (new DateTimeImmutable(sprintf('%04d-01-01',$y),$tz))->setDate($y,$bm,$bd);
    };
    $boundaries=[$from->format('Y-m-d')=>$from,$until->modify('+1 day')->format('Y-m-d')=>$until->modify('+1 day')];
    for($y=(int)$from->format('Y');$y<=(int)$until->format('Y');$y++){
        $birthday=$birthdayFor($y);
        if($birthday>$from && $birthday<=$until) $boundaries[$birthday->format('Y-m-d')]=$birthday;
    }
    if($year===null) {
        $cursor=$from->modify('first day of next month');
        while($cursor<=$until) {
            $boundaries[$cursor->format('Y-m-d')]=$cursor;
            $cursor=$cursor->modify('+1 month');
        }
    }
    ksort($boundaries);
    $dates=array_values($boundaries);
    $periods=[];
    for($i=0;$i<count($dates)-1;$i++){
        $start=$dates[$i];$end=$dates[$i+1]->modify('-1 day');
        $period=momLovePeriod($birth,$start->format('Y-m-d'));
        $item=['начало'=>$start->format('Y-m-d'),'конец'=>$end->format('Y-m-d'),'личный_год'=>$period['личный_год']];
        if($year===null)$item['личный_месяц']=$period['личный_месяц'];
        $periods[]=$item;
    }
    return ['начало_прогноза'=>$from->format('Y-m-d'),'конец_прогноза'=>$until->format('Y-m-d'),'периоды'=>$periods];
}
function momHome25Messages(string $id,string $birth,string $asOf,string $title): array {
    $path=__DIR__.'/moment-home25-point-selection.json';
    $raw=json_decode((string)file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
    $known=false;
    foreach(($raw['questions']??[]) as $item) {
        if(($item['id']??null)===$id){$known=true;break;}
    }
    if(!$known)throw new InvalidArgumentException('HOME_UNKNOWN_QUESTION');
    momLoveDate($birth);
    momLoveDate($asOf);
    if($birth>$asOf)throw new InvalidArgumentException('MOMENT_FUTURE_BIRTH');
    return [
        ['role'=>'system','content'=>momHome25SystemPrompt()],
        ['role'=>'user','content'=>json_encode([
            'вопрос'=>$title,
            'рассчитанные_периоды'=>momHome25Periods($birth,$asOf,$title)
        ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]
    ];
}
function momHome25Generate(string $id,string $birth,string $asOf,string $title): string {
    return niCloudCall(momHome25Messages($id,$birth,$asOf,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
