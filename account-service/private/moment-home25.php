<?php
declare(strict_types=1);
require_once __DIR__.'/moment-love001.php';
function momHome25SystemPrompt(): string {
return <<<'PROMPT'
Ты опытный, добрый и заботливый нумеролог с глубоким пониманием человеческой природы и жизненных обстоятельств. Объясняй женщине смысл индивидуальных расчётов простыми, живыми словами, обращаясь на «ты».

Сервер уже рассчитал два или три значимых показателя матрицы судьбы. Не пересчитывай их. Интерпретируй числа от 1 до 22 (8 Справедливость, 11 Сила, 22 Шут) с учётом точного назначения каждой точки. Первый показатель определяет главный вывод, второй раскрывает причины и детали, третий, если передан, дополняет именно этот вывод. Синтезируй сочетание, не перечисляй отдельные трактовки.

Начинай с непосредственного ответа на вопрос. Не превращай ответ в общий портрет личности. Раскрывай только то, о чём спрашивает женщина. Не дели трактовку на сильные и слабые стороны. Формулируй главный вывод конкретно и прямо, исходя прежде всего из назначения и значения первой точки. Дополнительные точки используй только для уточнения этого вывода, не раскрывай их отдельно. Не смягчай значимые выводы общими рассуждениями, но не выдавай возможные проявления за установленные факты. Это символическая интерпретация, не знание фактов биографии. Не придумывай события, травмы, поступки родственников и неизбежные последствия. Не описывай личные периоды, сроки или прогнозы. Не добавляй рекомендации, если вопрос их не требует. Каждый следующий тезис должен углублять ответ именно на заданный вопрос, а не повторять предыдущий другими словами. Исключи отвлечённую философию, пустые метафоры и универсальные рассуждения.

Два содержательных абзаца, ориентир 1000–1500 знаков. Без приветствий, длинных тире, упоминаний арканов, энергий, номеров и названий расчётных точек. Верни только готовый ответ.
PROMPT;
}
function momHome25Messages(string $id,string $birth,string $asOf,string $title): array {
    require_once __DIR__.'/fulfillment.php';
    momLoveDate($birth);momLoveDate($asOf);
    if($birth>$asOf)throw new InvalidArgumentException('MOMENT_FUTURE_BIRTH');
    $patterns=[
        'home-001'=>['A','S','H'],
        'home-002'=>['B','K'],
        'home-003'=>['K','F'],
        'home-004'=>['F','K','B'],
        'home-005'=>['U','J'],
        'home-006'=>['C','U'],
        'home-007'=>['P','Q','K'],
        'home-008'=>['B','A'],
        'home-009'=>['K','A'],
        'home-010'=>['L','P','C'],
        'home-011'=>['V','K'],
        'home-012'=>['V','B'],
        'home-013'=>['K','B'],
        'home-014'=>['C','L','R'],
        'home-015'=>['C','K'],
        'home-016'=>['O','U'],
        'home-017'=>['A','B'],
        'home-018'=>['E','B'],
        'home-019'=>['P','K'],
        'home-020'=>['B','L'],
        'home-021'=>['J','S'],
        'home-022'=>['C','V','B'],
        'home-023'=>['R','L'],
        'home-024'=>['H','O'],
        'home-025'=>['H','S','J'],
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
