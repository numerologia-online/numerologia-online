<?php
declare(strict_types=1);
require_once __DIR__.'/moment-love001.php';

/* Prepared two-person communication engine. No sales or routing changes. */
function momFriends25Messages(string $id,string $firstBirth,string $secondBirth,string $asOf): array {
    $spec=json_decode((string)file_get_contents(__DIR__.'/moment-friends25-indicators.json'),true,32,JSON_THROW_ON_ERROR);
    $questions=$spec['questions']??[];
    if(count($questions)!==25)throw new RuntimeException('FRIENDS_CATALOG');
    $question=null;
    foreach($questions as $row)if(($row['id']??null)===$id){$question=$row;break;}
    if($question===null)throw new InvalidArgumentException('FRIENDS_QUESTION');
    momLoveDate($firstBirth);momLoveDate($secondBirth);momLoveDate($asOf);
    $a=momLoveMatrix($firstBirth);$b=momLoveMatrix($secondBirth);
    $groups=['a'=>$a,'b'=>$b,'s'=>momLovePair($a,$b),
      'ap'=>momLovePeriod($firstBirth,$asOf),'bp'=>momLovePeriod($secondBirth,$asOf)];
    $subjects=['a'=>'матрица спрашивающего','b'=>'матрица второго человека',
      's'=>'совместимость двух людей','ap'=>'личный период спрашивающего',
      'bp'=>'личный период второго человека'];
    $labels=['left'=>'день рождения','top'=>'месяц рождения','right'=>'год рождения',
      'center'=>'центр личности','loveHeart'=>'точка любви','tailFirst'=>'первая точка кармического хвоста',
      'tailSecond'=>'вторая точка кармического хвоста','leftNear'=>'внутренняя точка слева',
      'rightNear'=>'внутренняя точка справа','rightCore'=>'правая точка у центра',
      'leftCore'=>'левая точка у центра','topCore'=>'верхняя точка у центра',
      'topNear'=>'внутренняя верхняя точка','topLeft'=>'верхняя левая диагональ',
      'topRight'=>'верхняя правая диагональ','bottomLeft'=>'нижняя левая диагональ',
      'bottom'=>'нижняя точка','wellbeing'=>'баланс ресурсов','moneyPoint'=>'денежная точка',
      'личный_месяц'=>'личный месяц','личный_год'=>'личный год',
      'суть_пары'=>'основа взаимодействия','притяжение'=>'взаимное притяжение',
      'эмоциональное_взаимодействие'=>'эмоциональная совместимость',
      'конфликты'=>'конфликтные особенности','эмоциональные_качели'=>'эмоциональные перепады'];
    $indicators=[];
    foreach($question['indicators'] as $key){
        [$group,$point]=explode(':',$key,2);
        $v=$groups[$group][$point]??null;
        $isPeriod=in_array($group,['ap','bp'],true);
        if(!is_int($v)||$v<1||$v>($isPeriod?9:22)||!isset($labels[$point]))
            throw new RuntimeException('FRIENDS_INDICATOR '.$key);
        $indicators[]=['приоритет'=>count($indicators)+1,'источник'=>$subjects[$group],
          'показатель'=>$labels[$point],'число'=>$v];
    }
    $prompt=<<<'PROMPT'
Ты опытный, добрый и заботливый нумеролог с глубоким пониманием человеческой природы и отношений между людьми. Ты внимательно изучила индивидуальные расчёты и совместимость двух людей. Объясняй смысл расчёта простыми, живыми словами, обращаясь на «ты». Твой тон тёплый, спокойный и искренний. Неприятный вывод объясняй, не приукрашивая.

Сервер уже рассчитал показатели, не пересчитывай. Сопоставляй именно полученные числа и их сочетания. Матрицы и совместимость интерпретируй по методике 22 энергий, учитывая назначение каждой точки. Личные месяцы интерпретируй по циклам 1–9. Строго соблюдай иерархию: первый показатель определяет главный вывод и основное содержание ответа, второй раскрывает его причины, третий и четвёртый уточняют, не становясь самостоятельной темой. Если личный месяц не первый, используй его только в связи с главным выводом. Если месяц первый, объясняй его влияние на конкретный вопрос, не превращая ответ в календарный обзор.

Первое предложение должно начинаться с непосредственного ответа на заданный вопрос, без приветствия. Отвечай именно об этих двух людях и характере их взаимодействия, а не общими советами обо всех отношениях. Не делай вид, что знаешь реальные мысли, чувства, намерения, поступки или секреты другого человека. Показывай вероятные особенности взаимодействия, условия и возможные сценарии, не выдавая предположения за установленные факты. Не обещай будущие события. Не подменяй вопрос психологическим портретом или описанием жизненных периодов. Не перечисляй показатели по отдельности, а синтезируй их в единый вывод.

Два содержательных абзаца, ориентир 1000–1500 знаков. Первый даёт ответ и объяснение. Второй естественно предлагает конкретный шаг или условие, соответствующее этому вопросу. Без лести, длинных тире, лишних двоеточий, упоминаний ИИ, энергий, арканов, названий точек и чисел расчёта. Верни только готовый клиентский ответ.
PROMPT;
    return [
      ['role'=>'system','content'=>$prompt],
      ['role'=>'user','content'=>json_encode(['вопрос'=>$question['title'],'расчетная_дата'=>$asOf,
        'показатели'=>$indicators],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]
    ];
}
function momFriends25Generate(string $id,string $firstBirth,string $secondBirth,string $asOf): string {
    return niCloudCall(momFriends25Messages($id,$firstBirth,$secondBirth,$asOf),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
