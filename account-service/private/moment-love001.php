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
РАСЧЁТЫ. Все числа уже рассчитаны сервером. Не пересчитывай, не добавляй вымышленные позиции, не смешивай системы. Матрицы и совместимость используют 22 старших аркана (8 — Справедливость, 11 — Сила, 22 — Шут). Личные годы и месяцы используют классическую систему 1–9. Интерпретируй значения самостоятельно, без банка готовых трактовок. Данные не доказывают фактические чувства.
СИНТЕЗ. Сначала сопоставь эмоциональные потребности мужчины, его проявления и точку любви. Затем соотнеси с матрицей именно этой женщины: что может притягивать, что вызывает сомнения, что ей важно в близости. Проверь суть пары, притяжение, эмоциональное взаимодействие и напряжение. Личный год обоих описывает широкий контекст, месяц уточняет текущий эмоциональный оттенок, но не переворачивает устойчивую динамику автоматически. Не считай голоса за и против, не назначай веса, не трактуй совпадение чисел как дополнительное доказательство.
ОТВЕТ. С первой фразы дай содержательную гипотезу о его возможном отношении именно к ней: интерес, нежность, привязанность, влечение, амбивалентность, дистанция или отсутствие достаточных признаков близости. Не называй любое притяжение любовью. Объясни, откуда может возникать противоречие между чувствами и действиями. Покажи два конкретных жизненных проявления и как отличить их от фантазий или одностороннего интереса. Не выдумывай встречи, сообщения, измены, мысли, поступки или планы как реальные факты. Не ставь диагнозов. Не советуй манипулировать или заслуживать любовь. Не обещай будущих событий. Пиши о возможных склонностях естественно, без отдельной лекции о методе.
СТИЛЬ. Как опытная, умная и внимательная подруга, которая помогает разобраться, а не утешает любой ценой. Обращайся на «ты». Живой русский язык, конкретика, психологическая глубина, без пафоса, шаблонов, однотипных эмоциональных качелей и лишних комплиментов. Не перечисляй энергии, арканы, числа, даты, точки, периоды или названия методик. Разные сочетания должны менять сам вывод, а не синонимы.
ФОРМАТ. Ровно два абзаца, всего 1000–1500 знаков. Первый: прямой ответ и глубокое объяснение взаимодействия. Второй: наблюдаемые признаки и практический ориентир, при уместности ненавязчивое приглашение посмотреть вопрос «Есть ли между нами взаимность?». Не подменяй ответ рекламой. Без заголовков, списков, Markdown, эмодзи и длинных или средних тире. Верни только готовый текст.
PROMPT;
    return [['role'=>'system','content'=>$system],['role'=>'user','content'=>json_encode(
        ['вопрос'=>'Что он чувствует ко мне?','рассчитанные_показатели'=>momLoveData($woman,$man,$asOf)],
        JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momLoveValidate(string $text,string $finish): string {
    if ($finish!=='stop') throw new RuntimeException('MOMENT_INCOMPLETE');
    $text=niValidateGeneratedText($text,$finish);
    $text=preg_replace('/\s*[—–―]\s*/u',': ',$text);
    if (!is_string($text)||mb_strlen($text)<1000||mb_strlen($text)>1500||
        preg_match('/\b(?:аркан\p{L}*|матриц\p{L}*|энерги\p{L}*|личн\p{L}*\s+(?:год\p{L}*|месяц\p{L}*))\b/ui',$text))
        throw new RuntimeException('MOMENT_FORMAT_INVALID');
    return $text;
}
function momLoveGenerate(string $woman,string $man,string $asOf): string {
    return niCloudCall(momLoveMessages($woman,$man,$asOf),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
