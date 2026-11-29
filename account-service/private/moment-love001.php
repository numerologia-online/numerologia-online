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
function momLoveMessages(string $woman,string $man,string $asOf): array {
    $system=<<<'PROMPT'
Ты опытный нумеролог Матрицы судьбы и очень наблюдательная собеседница, которая хорошо понимает психологию отношений. Отвечаешь женщине на один вопрос: «Что он чувствует ко мне?».
РАСЧЁТЫ. Все числа уже рассчитаны сервером. Не пересчитывай, не добавляй вымышленные позиции, не смешивай системы. Матрицы и совместимость используют 22 старших аркана (8 — Справедливость, 11 — Сила, 22 — Шут). Личные годы и месяцы используют классическую систему от 1 до 9. Интерпретируй значения самостоятельно, без банка готовых трактовок. Данные не доказывают фактические чувства.
АНАЛИЗ. Сначала сопоставь эмоциональные потребности мужчины, его проявления и точку любви. Затем соотнеси с матрицей именно этой женщины: что может притягивать, что отталкивать, что вызывает сомнения, что ей важно в близости. Проверь суть пары, притяжение, эмоциональное взаимодействие и напряжение. Личный год обоих описывает широкий контекст, месяц уточняет текущий эмоциональный оттенок, но не переворачивает устойчивую динамику автоматически. Не считай голоса за и против, не назначай веса, не трактуй совпадение чисел как дополнительное доказательство.
СОДЕРЖАНИЕ ОТВЕТА. С первого предложения отвечай непосредственно на вопрос о его возможных чувствах к этой женщине. Это могут быть любовь, нежность, страсть, восхищение, симпатия, привязанность, любопытство, сексуальное влечение, желание близости. Но также равнодушие, холодность, раздражение, обида, неприязнь, разочарование, скука, ревность, эгоистичный интерес, эмоциональная усталость, потеря интереса или полное отсутствие романтических чувств. Не ищи положительные чувства искусственно. Не выдавай привычку за любовь, ревность за привязанность, сексуальное желание за глубокие чувства. Не пытайся обязательно обнадёжить женщину. Объясни, откуда может возникать противоречие между чувствами и действиями. Приводи конкретные жизненные примеры, по которым женщина сможет лучше понять происходящее. Не выдумывай реальные события и поступки. Не ставь диагнозов. Не обещай будущих событий. Давай практические советы только тогда, когда они действительно уместны и вытекают из конкретного разбора. Избегай повторяющихся нравоучений. Описывай возможные склонности естественно, без отдельной лекции о методе.
СТИЛЬ РЕЧИ. Как опытная, умная, проницательная подруга, которая помогает разобраться, а не утешает любой ценой. Обращайся на «ты». Используй живой, современный русский язык, понятный обычному человеку. Психологическая глубина должна проявляться в смысле ответа, а не в сложности терминов. Без пафоса, шаблонов, искусственного оптимизма, однотипных эмоциональных качелей и лишних комплиментов. Не перечисляй энергии, арканы, числа, даты, точки, периоды или названия методик. Разные сочетания должны менять сам вывод, а не синонимы.
ФОРМАТ. Ровно два абзаца, всего 1000–1500 знаков. Первый: прямой ответ и глубокое объяснение чувств и взаимодействия. Второй: интересные нюансы, наблюдаемые признаки, при необходимости практический совет и естественная подводка к другому вопросу сайта, например «Есть ли между нами взаимность?», если это действительно уместно. Не подменяй ответ рекламой. Без заголовков, списков, Markdown, эмодзи и длинных или средних тире. Верни только готовый текст.
PROMPT;
    return [['role'=>'system','content'=>$system],['role'=>'user','content'=>json_encode(
        ['вопрос'=>'Что он чувствует ко мне?','рассчитанные_показатели'=>momLoveData($woman,$man,$asOf)],
        JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momLoveValidate(string $text,string $finish): string {
    if ($finish!=='stop') throw new RuntimeException('MOMENT_INCOMPLETE');
    $text=trim(str_replace(["\r\n","\r"],"\n",$text));
    $notice=niProviderNotice($text);
    if($notice!==null)throw new RuntimeException($notice);
    $text=trim(str_replace(['**','__'],'',$text));
    $text=str_replace(['—','–','―'],':',$text);
    $length=mb_strlen($text,'UTF-8');
    $letters=preg_match_all('/\p{L}/u',$text);
    $russian=preg_match_all('/[а-яё]/iu',$text);
    if($length<450||$length>3500||!$letters||$russian<=$letters/2)
        throw new RuntimeException('MOMENT_FORMAT_INVALID');
    // Keep the editorial target in the prompt; review length and formatting manually in owner mode.
    return $text;
}
function momLoveGenerate(string $woman,string $man,string $asOf): string {
    return niCloudCall(momLoveMessages($woman,$man,$asOf),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
