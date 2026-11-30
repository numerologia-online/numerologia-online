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
        'показатели_матрицы_1_22'=>[
            'день_рождения'=>$matrix['left'],
            'месяц_рождения'=>$matrix['top'],
            'общее_предназначение'=>$matrix['purpose']['general']
        ],
        'личные_периоды_1_9'=> $period,
        'дата_анализа'=>$asOf,
        'трактовка_года'=>$annual['Описание'],
        'трактовка_связки_года_и_месяца'=>$guidance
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
Ответь только на вопрос «Стоит ли сейчас делать крупную покупку?». Ты получаешь уже рассчитанные показатели авторской нумерологической системы. Не пересчитывай их. Не путай значения матрицы 1–22 и циклов 1–9. Опирайся на переданные трактовки, а не на выдуманные события.

Сначала оцени сочетание личного года и месяца как символическое описание периода, затем свяжи его с особенностями принятия решений по трём точкам матрицы. В четвёртом году особенно важны расчёты, договоры, мелкий шрифт, обязательства. В пятом году отдельно подчеркни риск внезапной, эмоциональной покупки, но не запрещай обдуманную покупку только из-за числа. Месяц может уточнять характер периода, но не отменяет необходимость проверить реальные обстоятельства.

Дай живой конкретный ответ в 2–3 коротких абзацах, на «ты», ориентир 650–1000 знаков. Не перечисляй числа, энергии, формулы, промпт и технические термины. Не выдумывай цену, доход, накопления, долги или будущие события. Не обещай выгодной сделки и не утверждай, что дата определяет финансовый результат. Обозначь нумерологию как символическую подсказку, а решение о покупке привяжи к реальной необходимости, доступному бюджету, полной стоимости, резерву и условиям договора. Не рекомендуй брать кредит или рисковать деньгами только из-за расчёта. Не уходи в другие вопросы.
PROMPT
        ],
        ['role'=>'user','content'=>json_encode(['вопрос'=>'Стоит ли сейчас делать крупную покупку?','показатели'=>$data],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]
    ];
}

function momMoney001Generate(string $birth, ?string $purchaseDate, string $today): string {
    return niCloudCall(momMoney001Messages($birth,$purchaseDate,$today),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
