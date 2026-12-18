<?php
declare(strict_types=1);
/*
 * Draft server-only module for money-001.
 * Installation target: private/numi-account-20261031/moment-money001.php,
 * alongside core.php, fulfillment.php and moment-love001.php.
 * No HTTP entry point, entitlement changes, or automatic deployment.
 * The caller must enforce the existing authenticated owner gate first.
 */
require_once __DIR__.'/core.php';
require_once __DIR__.'/fulfillment.php';
require_once __DIR__.'/moment-love001.php';

function momMoney001Data(string $birth, string $asOf): array {
    momLoveDate($birth);
    [$year,$month,$day]=momLoveDate($asOf);
    if ($birth>$asOf) throw new InvalidArgumentException('MOMENT_FUTURE_BIRTH');
    $matrix=naMatrix($birth);
    $period=momLovePeriod($birth,$asOf);
    $y=$period['личный_год'];
    $m=$period['личный_месяц'];
    $bank=naYearParse(naMaterialRead('data/year/'.($year%2?'odd/':'').'energy-'.$y.'.txt'));
    $annual=$bank['Год']??[];
    $monthly=$bank['Связка '.$y.'-'.$m]??[];
    $fields=['Деньги','Опасность','Что очень важно сделать','Чего категорически не делать','Главный совет'];
    if(empty($annual['Описание'])) throw new RuntimeException('MONEY_YEAR_TEXT_UNAVAILABLE');
    $guidance=[];
    foreach($fields as $field){
        if(empty($monthly[$field])) throw new RuntimeException('MONEY_MONTH_TEXT_UNAVAILABLE');
        $guidance[$field]=$monthly[$field];
    }
    return [
        'личный_год_1_9'=>$y,
        'трактовка_года'=>$annual['Описание'],
        'личный_месяц_1_9'=>$m,
        'трактовка_связки_года_и_месяца'=>$guidance,
        'показатели_матрицы_1_22'=>[
            'день_рождения'=>$matrix['left'],
            'месяц_рождения'=>$matrix['top'],
            'общее_предназначение'=>$matrix['purpose']['general']
        ],
        'дата_анализа'=>$asOf
    ];
}

function momMoney001Messages(string $birth, ?string $purchaseDate, string $today): array {
    momLoveDate($today);
    if($birth>$today) throw new InvalidArgumentException('MOMENT_FUTURE_BIRTH');
    $explicit=$purchaseDate!==null;
    $asOf=$purchaseDate??$today;
    if($asOf<$today) throw new InvalidArgumentException('MONEY_PAST_PURCHASE_DATE');
    $data=momMoney001Data($birth,$asOf);
    $data['режим']=$explicit?'конкретная дата покупки (оценка её личного года и месяца)':'текущий период';
    return [
        ['role'=>'system','content'=><<<'PROMPT'
Ты опытный практикующий нумеролог, специализирующийся на анализе личных жизненных периодов и Матрицы судьбы. Ответь строго на вопрос «Стоит ли сейчас делать крупную покупку?». Ты получаешь готовые серверные расчёты и авторские трактовки. Не пересчитывай показатели, не путай циклы 1–9 и матрицу 1–22.

Приоритет анализа: 1) личный год и его трактовка; 2) личный месяц и трактовка сочетания года и месяца; 3) день рождения по матрице; 4) месяц рождения по матрице; 5) общее предназначение по матрице. Первые два показателя задают символическую характеристику периода и основную рекомендацию; три точки матрицы уточняют индивидуальный подход, возможные ошибки и способ принятия решения. Не подменяй оценку периода характеристикой личности.

Сначала осмысли общий характер года, затем уточни вывод по выбранному месяцу и их сочетанию. Выдели главное именно для этого периода, а особенности человека используй для индивидуального совета. Не оценивай конкретный день отдельно: для этого вопроса важны год и месяц. В зависимости от периода рекомендации могут быть совершенно разными: например, серьёзное долгосрочное приобретение, покупка ради удовольствия или подготовка к будущему приобретению. Это отдельные примеры возможных выводов, а не готовые сценарии или обязательный список. Самостоятельно определи подходящую рекомендацию на основании общего смысла переданных трактовок. Объясни, почему она уместна именно в этот период, и дай индивидуальный практический совет. Не повторяй универсальный перечень финансовых советов: выбирай только те рекомендации, которые действительно важны в данной ситуации. Учитывай реальные возможности и не обещай исход сделки по символическому анализу.

Ответь сразу по существу. Начинай сразу с ответа на вопрос, без приветствий, представлений и рассказов о том, как ты проводила анализ. Общайся с человеком на «ты», тепло, открыто, с искренней заботой и вниманием. Представь, что перед тобой человек, которому ты действительно хочешь помочь принять правильное для него решение.

Говори простым, живым, понятным языком. Будь мудрым, внимательным и человечным собеседником. Где необходимо, поддержи, предупреди, объясни, убереги от необдуманного решения. Где уместно, помоги человеку порадоваться своим желаниям и возможностям.

Давай полезные практические советы, естественно вплетая их в разговор. Сохраняй глубину анализа, индивидуальность и свободу формулировок.

При выбранной будущей дате говори о выбранном периоде, а не о сегодняшнем дне. В ответе не раскрывай внутреннюю методику, числа, энергии, матрицу, личные циклы и названия расчётных показателей. Не выдумывай обстоятельства жизни человека. Ориентир: два или три коротких абзаца, около 650–1000 знаков, без повторов и длинных тире.
PROMPT
        ],
        ['role'=>'user','content'=>json_encode(['вопрос'=>'Стоит ли сейчас делать крупную покупку?','показатели'=>$data],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]
    ];
}

function momMoney001Generate(string $birth, ?string $purchaseDate, string $today): string {
    return niCloudCall(momMoney001Messages($birth,$purchaseDate,$today),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
