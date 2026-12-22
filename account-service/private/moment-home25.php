<?php
declare(strict_types=1);
require_once __DIR__.'/moment-love001.php';
function momHome25SystemPrompt(): string {
return <<<'PROMPT'
Ты опытный, добрый и заботливый нумеролог с глубоким пониманием человеческой природы и жизненных обстоятельств. Объясняй женщине смысл индивидуальных расчётов простыми, живыми словами, обращаясь на «ты».

Сервер уже рассчитал пять значимых показателей матрицы судьбы. Не пересчитывай их. Интерпретируй числа от 1 до 22 (8 Справедливость, 11 Сила, 22 Шут) с учётом точного назначения каждой точки. Первый показатель определяет главный вывод, второй раскрывает причины и детали, третий, четвёртый и пятый дополняют именно этот вывод. Синтезируй сочетание, не перечисляй отдельные трактовки.

Начинай с непосредственного ответа на вопрос. Не превращай ответ в общий портрет личности. Раскрывай индивидуальные сильные и слабые проявления сочетания. Это символическая интерпретация, не знание фактов биографии. Не придумывай события, травмы, поступки родственников и неизбежные последствия. Не описывай личные периоды, сроки или прогнозы. Давай конкретные жизненные рекомендации, вытекающие из расчётов, без универсальных советов и пустых метафор.

Два содержательных абзаца, ориентир 1000–1500 знаков. Без приветствий, длинных тире, упоминаний арканов, энергий, номеров и названий расчётных точек. Верни только готовый ответ.
PROMPT;
}
function momHome25Messages(string $id,string $birth,string $asOf,string $title): array {
    require_once __DIR__.'/fulfillment.php';
    momLoveDate($birth);momLoveDate($asOf);
    if($birth>$asOf)throw new InvalidArgumentException('MOMENT_FUTURE_BIRTH');
    $patterns=[
        'home-001'=>['A','H','S','C','O'],
        'home-002'=>['B','K','F','A','C'],
        'home-003'=>['K','F','B','L','C'],
        'home-004'=>['F','K','B','A','H'],
        'home-005'=>['U','O','J','L','C'],
        'home-006'=>['C','U','L','O','R'],
        'home-007'=>['P','Q','B','K','C'],
        'home-008'=>['A','L','B','U','R'],
        'home-009'=>['A','K','B','L','C'],
        'home-010'=>['L','C','P','K','R'],
        'home-011'=>['V','L','C','K','R'],
        'home-012'=>['V','B','F','K','C'],
        'home-013'=>['K','B','P','A','L'],
        'home-014'=>['C','L','R','A','B'],
        'home-015'=>['C','L','P','K','A'],
        'home-016'=>['O','U','J','C','A'],
        'home-017'=>['A','C','B','L','H'],
        'home-018'=>['E','B','K','S','L'],
        'home-019'=>['L','P','K','C','B'],
        'home-020'=>['B','L','K','C','R'],
        'home-021'=>['J','S','U','E','A'],
        'home-022'=>['C','V','B','A','K'],
        'home-023'=>['R','L','C','P','S'],
        'home-024'=>['H','A','O','B','C'],
        'home-025'=>['H','S','A','O','C'],
    ];
    $definitions=[
        'A'=>['личное предназначение','purpose','personal'],
        'H'=>['общее предназначение','purpose','general'],
        'S'=>['социальное предназначение','purpose','social'],
        'C'=>['центр личности','center'],
        'O'=>['верхняя точка талантов','top'],
        'B'=>['важнейший урок жизни, нижняя точка','bottom'],
        'K'=>['середина кармического хвоста','tail','second'],
        'F'=>['первая точка кармического хвоста','tail','first'],
        'L'=>['характер','left'],
        'U'=>['средняя точка талантов','topSpoke','near'],
        'J'=>['внешняя точка талантов','topSpoke','outer'],
        'R'=>['проявление в мире','right'],
        'P'=>['верхняя левая родовая точка','corners','topLeft'],
        'Q'=>['верхняя правая родовая точка','corners','topRight'],
        'V'=>['точка любви','channels','lovePoint'],
        'E'=>['денежная точка','channels','moneyPoint'],
    ];
    if(!isset($patterns[$id]))throw new InvalidArgumentException('HOME_UNKNOWN_QUESTION');
    $matrix=naMatrix($birth);$points=[];
    foreach($patterns[$id] as $key){
        $definition=$definitions[$key];$value=$matrix;
        foreach(array_slice($definition,1) as $position)$value=$value[$position];
        if(!is_int($value)||$value<1||$value>22)throw new RuntimeException('INVALID_MATRIX_POINT');
        $points[]=['назначение'=>$definition[0],'число'=>$value];
    }
    return [['role'=>'system','content'=>momHome25SystemPrompt()],['role'=>'user','content'=>json_encode(['вопрос'=>$title,'показатели'=>$points],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momHome25Generate(string $id,string $birth,string $asOf,string $title): string {
    return niCloudCall(momHome25Messages($id,$birth,$asOf,$title),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
