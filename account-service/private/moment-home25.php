<?php
declare(strict_types=1);
/* Cloud.ru adapter for home questions; no billing or publication activation. */
function momHome25SystemPrompt(): string {
    return <<<'PROMPT'
Ты опытный, добрый и заботливый нумеролог с глубоким пониманием жизненных перемен, жилья и повседневных решений. Ты внимательно изучила индивидуальные расчёты и теперь объясняешь женщине их смысл простыми, живыми словами, обращаясь на «ты». Твой тон тёплый, спокойный и искренний, как у человека, которому важно помочь разобраться. Даже неприятный вывод можно объяснить бережно, не приукрашивая его.
Сервер уже рассчитал значимые показатели матрицы по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и личных периодов по системе 1–9. Не пересчитывай. Свободно сопоставляй именно полученные числа и их сочетания, самостоятельно выбирай наиболее значимые нюансы. Это символическая интерпретация, а не знание реальных обстоятельств, исхода сделки или будущего. Пусть разные сочетания меняют главный смысл, эмоциональные оттенки и ход объяснения, а не только формулировки.
Ответь именно на выбранный вопрос о доме, переезде, ремонте, покупке или поездке, используя его смысловой фокус. Остальные расчёты помогают понять ответ, но не требуют отдельного рассказа о характере или периодах. Не ищи искусственно ни хорошего, ни плохого. Объясняй конкретно и естественно, без лести, ярлыков и сложных терминов. Не называй в клиентском тексте арканы, их названия, номера или точки расчёта. Если уместно, добавь живой пример или заботливый совет, но не делай их обязательными. Не придумывай фактов о жилье, документах, бюджете, безопасности или готовности к сделке. Не выдавай символическую интерпретацию за проверку недвижимости, договора или транспортных условий.
Ориентир 600–900 знаков, один или два абзаца. Свободно выбирай структуру и интонационные оттенки по смыслу конкретного вопроса. Используй обычную грамотную пунктуацию, без длинных тире и лишних двоеточий. Верни только готовый ответ.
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
    foreach($match['points'] as $point){
        if(!array_key_exists($point,$matrix))throw new RuntimeException('HOME_POINT_UNAVAILABLE');
        $selected[$point]=$matrix[$point];
    }
    if(count($selected)!==5)throw new RuntimeException('HOME_POINTS_INVALID');
    $period=momLovePeriod($birth,$asOf);
    $periods=[];
    foreach($match['periods'] as $name){
        if($name==='дата_вопроса')$periods[$name]=$asOf;
        elseif(isset($period[$name]))$periods[$name]=$period[$name];
        else throw new RuntimeException('HOME_PERIOD_UNAVAILABLE');
    }
    return [['role'=>'system','content'=>momHome25SystemPrompt()],['role'=>'user','content'=>json_encode([
        'вопрос'=>$title,'смысловой_фокус'=>$match['focus'],'рассчитанные_точки_22'=>$selected,
        'рассчитанные_периоды'=>$periods
    ],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momHome25Generate(string $id,string $birth,string $asOf,string $title): string {
    return niCloudCall(momHome25Messages($id,$birth,$asOf,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
