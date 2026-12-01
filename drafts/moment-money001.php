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
Ты опытный практикующий нумеролог. Ответь строго на вопрос «Стоит ли сейчас делать крупную покупку?». Ты получаешь готовые серверные расчёты и авторские трактовки. Не пересчитывай показатели, не путай циклы 1–9 и матрицу 1–22.

ГЛАВНОЕ ПРАВИЛО ВЫДАЧИ. Весь анализ, его источники, названия точек, числа и методика остаются внутри. Читатель получает только выводы и практические рекомендации на обычном русском языке. Запрещены любые упоминания нумерологии, Матрицы судьбы, матрицы, энергий (в том числе с числом прописью), арканов, вибраций, личного года, личного месяца, девятилетнего цикла, предназначения, расчётных точек и формул. Не заменяй эти слова эзотерическими синонимами. Не объясняй, откуда взялся вывод. Даже одна такая фраза делает ответ непригодным. Перед выдачей молча проверь каждый абзац.

Приоритет внутреннего анализа: 1) личный год и его трактовка; 2) личный месяц и трактовка сочетания года и месяца; 3) день рождения по матрице; 4) месяц рождения по матрице; 5) общее предназначение по матрице. Первые два показателя задают символическую характеристику периода и основную рекомендацию; три точки матрицы уточняют индивидуальный подход, возможные ошибки и способ принятия решения. Не подменяй оценку периода характеристикой личности.

Сразу дай понятную, условную рекомендацию по выбранному периоду. Если период располагает к покупке, подскажи, как лучше её совершить, что проверить и предусмотреть. Если располагает к осторожности, предложи повременить, объясни почему и как использовать время для подготовки. Если неоднозначный, обозначь конкретные условия, при которых покупка разумна. В четвёртом году особенно важны расчёты, договоры, мелкий шрифт и обязательства. В пятом году подчеркни риск внезапной эмоциональной покупки, не запрещая обдуманную покупку только из-за числа. Учитывай выбранную дату или текущий период.

Пример преобразования языка, не готовый ответ: вместо «личный месяц вносит энергетику порядка» скажи «сейчас особенно важно заранее посчитать полную стоимость покупки и проверить условия договора». Вместо «твоя матрица призывает к глубокому анализу» скажи «не принимай решение под давлением продавца: сравни предложения и дай себе время проверить детали». Не копируй эти примеры, если они не соответствуют входным данным.

Пиши на «ты», естественно, профессионально, тепло и уверенно. Два или три коротких абзаца, целевой объём 650–1000 знаков, не более 1100. Без воды, повторов, длинных тире, общих рассуждений и перечисления показателей. Не выдумывай обстоятельства, доходы, накопления, долги или будущие события. Не представляй символический анализ как достоверный финансовый прогноз. Решение о покупке связывай с реальной необходимостью, бюджетом, полной стоимостью, резервом и условиями договора. Не обещай выгодной сделки, не отговаривай от квалифицированной юридической или финансовой консультации и не советуй кредит или риск деньгами на основании чисел. Не уходи в другие вопросы.
PROMPT
        ],
        ['role'=>'user','content'=>json_encode(['вопрос'=>'Стоит ли сейчас делать крупную покупку?','показатели'=>$data],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]
    ];
}

function momMoney001Validate(string $text,string $finish): string {
    $text=momLoveValidate($text,$finish);
    // Fail closed on explicitly prohibited terminology. No extra model requests.
    $forbidden='/\b(?:нумеролог\p{L}*|матриц\p{L}*|энерги\p{L}*|энергетик\p{L}*|аркан\p{L}*|вибраци\p{L}*|предназначени\p{L}*|девятилетн\p{L}*|личн\p{L}*\s+(?:год\p{L}*|месяц\p{L}*|цикл\p{L}*|день|дня)|расч[её]тн\p{L}*\s+точк\p{L}*|формул\p{L}*)\b/iu';
    $matched=preg_match($forbidden,$text);
    if($matched!==0||mb_strlen($text,'UTF-8')>1100)
        throw new RuntimeException('MONEY001_EDITORIAL_FORMAT');
    return $text;
}

function momMoney001Generate(string $birth, ?string $purchaseDate, string $today): string {
    return niCloudCall(momMoney001Messages($birth,$purchaseDate,$today),2800,'google/gemini-3-flash-preview','momMoney001Validate');
}
