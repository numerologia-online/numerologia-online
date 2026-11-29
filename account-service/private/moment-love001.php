<?php
declare(strict_types=1);
// Isolated owner pilot. No authored interpretation bank, billing or public routes.
require_once __DIR__.'/intimacy-live.php';

function momLoveDate(string $iso): array {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$iso)) throw new InvalidArgumentException('MOMENT_DATE');
    [$y,$m,$d]=array_map('intval',explode('-',$iso));
    if ($y<1900 || !checkdate($m,$d,$y)) throw new InvalidArgumentException('MOMENT_DATE');
    return [$y,$m,$d];
}
function momLoveR9(int $n): int {
    while ($n>9) $n=array_sum(array_map('intval',str_split((string)$n)));
    return $n?:9;
}
function momLovePeriod(string $birth,string $asOf): array {
    [$by,$bm,$bd]=momLoveDate($birth);
    [$y,$m,$d]=momLoveDate($asOf);
    if ($birth>$asOf) throw new InvalidArgumentException('MOMENT_FUTURE_BIRTH');
    // Match year-feature.js: UTC calendar normalizes Feb 29 to March 1 in non-leap years.
    $birthday=(new DateTimeImmutable(sprintf('%04d-01-01',$y),new DateTimeZone('UTC')))->setDate($y,$bm,$bd)->format('Y-m-d');
    $active=$asOf<$birthday?$y-1:$y;
    $year=momLoveR9($bd+$bm+array_sum(array_map('intval',str_split((string)$active))));
    return ['личный_год'=>$year,'личный_месяц'=>momLoveR9($year+$m)];
}
function momLoveMatrix(string $date): array {
    [$y,$m,$d]=momLoveDate($date);
    return ni31($d,$m,$y);
}
function momLovePair(array $a,array $b): array {
    // Match compatibility-engine.js: reduce each individual's derived position,
    // combine corresponding positions, then derive pair themes.
    $join=static fn(int $x,int $y):int=>ni22($x+$y);
    $p=[];
    foreach (['left','top','right','bottom','center','topLeft','topRight','bottomRight','bottomLeft'] as $k)
        $p[$k]=$join($a[$k],$b[$k]);
    $bottomMiddle=$join($join($a['bottom'],$a['center']),$join($b['bottom'],$b['center']));
    return [
      'суть_пары'=>$p['center'],
      'притяжение'=>$p['bottomLeft'],
      'эмоциональное_взаимодействие'=>$join($p['topLeft'],$p['topRight']),
      'конфликты'=>$join($join($a['bottom'],$join($a['bottom'],$a['center'])),$join($b['bottom'],$join($b['bottom'],$b['center']))),
      'эмоциональные_качели'=>$join($p['bottomLeft'],$bottomMiddle)
    ];
}
function momLoveSelected(array $p): array {
    return ['день_рождения'=>$p['left'],'месяц_рождения'=>$p['top'],
        'год_рождения'=>$p['right'],'центр'=>$p['center'],'точка_любви'=>$p['loveHeart']];
}
function momLoveData(string $woman,string $man,string $asOf): array {
    $wp=momLovePeriod($woman,$asOf);$mp=momLovePeriod($man,$asOf);
    $a=momLoveMatrix($woman);$b=momLoveMatrix($man);
    return ['матрица_мужчины_22'=>momLoveSelected($b),
        'матрица_женщины_22'=>momLoveSelected($a),
        'совместимость_22'=>momLovePair($a,$b),
        'личные_годы_1_9'=>['мужчина'=>$mp['личный_год'],'женщина'=>$wp['личный_год']],
        'личные_месяцы_1_9'=>['мужчина'=>$mp['личный_месяц'],'женщина'=>$wp['личный_месяц']]];
}
// Each question selects only relevant positions and a one-line editorial focus.
// No interpretation bank or fixed answers: Gemini interprets the selected numbers.
function momLoveFocus(string $id): array {
    $map=[
      'love-001'=>['Только возможные чувства к ней и их глубина: от любви до равнодушия.', 'center,loveHeart,top,left,right','center,loveHeart,top,left,right','суть_пары,притяжение,эмоциональное_взаимодействие','both'],
      'love-002'=>['Возможная склонность возвращаться мыслями к ней, эмоциональный след, не утверждай что он вспоминает фактически.', 'center,top,loveHeart,left,tailFirst','center,top,loveHeart,left,tailFirst','эмоциональное_взаимодействие,притяжение','man'],
      'love-003'=>['Желание личной встречи, что может усиливать или снижать его желание.', 'left,right,leftNear,loveHeart,center','left,top,loveHeart,center,right','притяжение,эмоциональное_взаимодействие','man'],
      'love-004'=>['Возможные причины дистанции; не предполагай, что известны реальные события.', 'center,top,tailFirst,tailSecond,loveHeart','center,top,left,tailFirst,loveHeart','конфликты,эмоциональные_качели,эмоциональное_взаимодействие','both'],
      'love-005'=>['Стоит ли самой написать; возможная реакция и уместный способ первого сообщения.', 'left,top,center,leftNear,right','left,leftNear,center,top,right','эмоциональное_взаимодействие,конфликты','both'],
      'love-006'=>['Склонность проявлять инициативу, чем намерение отличается от действий.', 'left,leftNear,right,rightNear,center','left,top,center,loveHeart,right','притяжение,суть_пары','man'],
      'love-007'=>['Возможная взаимность, различия эмоциональных потребностей двух людей.', 'center,top,loveHeart,left,right','center,top,loveHeart,left,right','суть_пары,эмоциональное_взаимодействие,притяжение','both'],
      'love-008'=>['Конкретные противоречия и препятствия взаимодействию пары.', 'center,tailFirst,tailSecond,bottom,left','center,tailFirst,tailSecond,bottom,left','конфликты,эмоциональные_качели,суть_пары','both'],
      'love-009'=>['Возможное направление развития чувств, без гарантии или обещания событий.', 'top,center,loveHeart,right,tailFirst','top,center,loveHeart,right,tailFirst','эмоциональное_взаимодействие,притяжение','both'],
      'love-010'=>['Условия доверия, последовательность действий и проверяемые признаки; не определяй честность по дате.', 'right,center,bottom,tailFirst,tailSecond','center,top,left,tailFirst,bottom','конфликты,суть_пары','none'],
      'love-011'=>['Условия примирения и что мешает договориться, не обещай возвращения.', 'center,tailFirst,tailSecond,top,left','center,tailFirst,tailSecond,top,left','конфликты,эмоциональное_взаимодействие','both'],
      'love-012'=>['Возможная текущая динамика взаимодействия пары, не придумывай события.', 'center,top,left,loveHeart,tailFirst','center,top,left,loveHeart,tailFirst','суть_пары,эмоциональное_взаимодействие,эмоциональные_качели','both'],
      'love-013'=>['Уместность откровенного признания и возможная реакция на него.', 'top,center,left,tailFirst,loveHeart','top,left,leftNear,center,loveHeart','эмоциональное_взаимодействие,конфликты','both'],
      'love-014'=>['Вероятный стиль следующего общения, не выдумывай встречу или сообщение.', 'left,right,top,center,tailSecond','left,right,top,center,tailSecond','эмоциональное_взаимодействие,конфликты','both'],
      'love-015'=>['Что может помочь сближению и что может его затруднить.', 'top,center,loveHeart,tailFirst,left','top,center,loveHeart,tailFirst,left','притяжение,эмоциональное_взаимодействие','both'],
      'love-016'=>['Ключевая особенность его отношения к ней, которую важно понимать, не полный портрет.', 'center,top,right,loveHeart,left','center,top,loveHeart,left,right','суть_пары,эмоциональное_взаимодействие','man'],
      'love-017'=>['Уместность разговора сейчас, эмоциональная готовность обоих.', 'top,center,tailFirst,left,right','top,center,tailFirst,left,right','эмоциональное_взаимодействие,конфликты','both'],
      'love-018'=>['Практические условия восстановления доверия, взаимная ответственность.', 'center,bottom,right,tailFirst,tailSecond','center,bottom,right,tailFirst,tailSecond','конфликты,суть_пары','both'],
      'love-019'=>['Потенциал знакомства, условия перехода от интереса к устойчивой связи.', 'center,right,loveHeart,top,bottom','center,right,loveHeart,top,bottom','суть_пары,притяжение,эмоциональное_взаимодействие','both'],
      'love-020'=>['Стоит ли продолжать общение, что может давать или отнимать силы; решение остаётся за ней.', 'center,right,tailFirst,loveHeart,bottom','center,top,tailFirst,loveHeart,bottom','суть_пары,конфликты,эмоциональные_качели','both'],
      'love-021'=>['Характер притяжения и возможное направление его развития, не путай страсть с любовью.', 'loveHeart,center,top,left,bottom','loveHeart,center,top,left,bottom','притяжение,эмоциональные_качели,суть_пары','both'],
      'love-022'=>['Готовность к серьёзному разговору и реакция на неудобную тему.', 'center,right,top,tailSecond,left','center,right,top,tailSecond,left','конфликты,эмоциональное_взаимодействие','man'],
      'love-023'=>['Что может измениться при её инициативе, сравни возможные реакции без обещаний.', 'left,center,top,right,loveHeart','left,leftNear,right,center,top','эмоциональное_взаимодействие,притяжение,конфликты','both'],
      'love-024'=>['Какое значение эта связь может иметь для неё сейчас, а не его портрет.', 'center,loveHeart,top,right,left','center,top,bottom,tailFirst,loveHeart','суть_пары,эмоциональное_взаимодействие','woman'],
      'love-025'=>['Возможные перспективы взаимных чувств и условия их развития, не предсказывай итог как факт.', 'center,loveHeart,right,bottom,top','center,loveHeart,right,bottom,top','суть_пары,притяжение,эмоциональное_взаимодействие,конфликты','both']
    ];
    if(!isset($map[$id]))throw new InvalidArgumentException('MOMENT_QUESTION');
    return $map[$id];
}
function momLoveQuestionData(string $id,string $woman,string $man,string $asOf): array {
    [$focus,$mk,$wk,$pk,$period]=momLoveFocus($id);
    $a=momLoveMatrix($woman);$b=momLoveMatrix($man);
    $labels=['left'=>'день рождения','top'=>'месяц рождения','right'=>'год рождения','center'=>'центр личности','loveHeart'=>'точка любви','leftNear'=>'внутренняя точка слева','rightNear'=>'внутренняя точка справа','tailFirst'=>'первая точка кармического хвоста','tailSecond'=>'вторая точка кармического хвоста','bottom'=>'нижняя точка'];
    $pick=static function(array $m,string $keys)use($labels):array{
        $out=[];foreach(explode(',',$keys) as $k)$out[$labels[$k]]=$m[$k];return $out;
    };
    $out=['фокус'=>$focus,'матрица_мужчины_22'=>$pick($b,$mk),'матрица_женщины_22'=>$pick($a,$wk),
        'совместимость_22'=>array_intersect_key(momLovePair($a,$b),array_flip(explode(',',$pk)))];
    $wp=momLovePeriod($woman,$asOf);$mp=momLovePeriod($man,$asOf);
    if($period==='both'||$period==='woman')$out['периоды_женщины_1_9']=$wp;
    if($period==='both'||$period==='man')$out['периоды_мужчины_1_9']=$mp;
    return $out;
}
function momLoveMessages(string $woman,string $man,string $asOf,string $id='love-001',string $title='Что он чувствует ко мне?'): array {
    $system=<<<'PROMPT'
Ты опытный, добрый и заботливый нумеролог с глубоким пониманием человеческих отношений. Ты внимательно изучила индивидуальные расчёты и теперь объясняешь женщине их смысл простыми, живыми словами, обращаясь на «ты». Твой тон тёплый, спокойный и искренний, как у человека, которому важно помочь разобраться. Даже неприятный вывод можно объяснить бережно, не приукрашивая его.
Сервер уже рассчитал значимые показатели матриц и совместимости по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и личных периодов по системе 1–9. Не пересчитывай. Свободно сопоставляй именно полученные числа и их сочетания, самостоятельно выбирай наиболее значимые нюансы. Это символическая интерпретация, а не знание реальных чувств, поступков или будущего. Пусть разные сочетания меняют главный смысл, эмоциональные оттенки и ход объяснения, а не только формулировки.
Ответь именно на выбранный вопрос, используя его смысловой фокус. Остальные расчёты помогают понять ответ, но не требуют отдельного рассказа о характере или периодах. Возможны самые разные чувства, от любви и нежности до скуки, обиды, равнодушия и полного отсутствия интереса. Не ищи искусственно ни хорошего, ни плохого. Объясняй конкретно и естественно, без лести, ярлыков и сложных терминов. Не называй в клиентском тексте арканы, их названия, номера или точки расчёта. Если уместно, добавь живой пример или заботливый совет, но не делай их обязательными. Не придумывай фактов.
Ориентир 600–900 знаков, один или два абзаца. Свободно выбирай структуру и интонационные оттенки по смыслу конкретного вопроса. Используй обычную грамотную пунктуацию, без длинных тире и лишних двоеточий. Верни только готовый ответ.
PROMPT;
    return [['role'=>'system','content'=>$system],['role'=>'user','content'=>json_encode(
        ['вопрос'=>$title,'рассчитанные_показатели'=>momLoveQuestionData($id,$woman,$man,$asOf)],
        JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momLoveValidate(string $text,string $finish): string {
    if ($finish!=='stop') throw new RuntimeException('MOMENT_INCOMPLETE');
    $text=trim(str_replace(["\r\n","\r"],"\n",$text));
    $notice=niProviderNotice($text);
    if($notice!==null)throw new RuntimeException($notice);
    $text=trim(str_replace(['**','__'],'',$text));
    $text=preg_replace('/[ \\t]*[—–―][ \\t]*/u',' - ',$text)??$text;
    $length=mb_strlen($text,'UTF-8');
    $letters=preg_match_all('/\p{L}/u',$text);
    $russian=preg_match_all('/[а-яё]/iu',$text);
    if($length<250||$length>3500||!$letters||$russian<=$letters/2)
        throw new RuntimeException('MOMENT_FORMAT_INVALID');
    // Keep the editorial target in the prompt; review length and formatting manually in owner mode.
    return $text;
}
function momLoveGenerate(string $woman,string $man,string $asOf,string $id='love-001',string $title='Что он чувствует ко мне?'): string {
    return niCloudCall(momLoveMessages($woman,$man,$asOf,$id,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
