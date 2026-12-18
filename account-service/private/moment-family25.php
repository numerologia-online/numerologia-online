<?php
declare(strict_types=1);
require_once __DIR__.'/moment-love001.php';
function momFamilyQuestions(): array {
    $data=<<<'JSON'
[
  {
    "id": "family-001",
    "category": "family",
    "title": "Подходим ли мы для семейной жизни?",
    "mode": "partner",
    "indicators": [
      "s:суть_пары",
      "w:bottom",
      "m:bottom",
      "s:эмоциональное_взаимодействие"
    ],
    "focus": "Семейная жизнь: сочетание пары, бытовая устойчивость обоих, контакт. Отличи совместимость в доме от романтического притяжения."
  },
  {
    "id": "family-002",
    "category": "family",
    "title": "Благоприятен ли момент для предложения?",
    "mode": "partner",
    "indicators": [
      "mp:личный_месяц",
      "wp:личный_год",
      "m:loveHeart",
      "s:притяжение"
    ],
    "focus": "Предложение: своевременность серьёзного шага, готовность обоих. Не утверждай, что предложение уже запланировано."
  },
  {
    "id": "family-003",
    "category": "family",
    "title": "Стоит ли нам съезжаться?",
    "mode": "partner",
    "indicators": [
      "w:center",
      "m:bottom",
      "s:конфликты",
      "wp:личный_месяц"
    ],
    "focus": "Съехаться: личный комфорт, бытовой уклад, риск трений и ближайший период."
  },
  {
    "id": "family-004",
    "category": "family",
    "title": "Готовы ли мы к общему бюджету?",
    "mode": "partner",
    "indicators": [
      "m:moneyPoint",
      "w:moneyPoint",
      "s:конфликты",
      "m:center"
    ],
    "focus": "Общий бюджет: денежный подход каждого, различия в правилах и финансовой самостоятельности. Не придумывай доходы."
  },
  {
    "id": "family-005",
    "category": "family",
    "title": "Какие сильные стороны у нашего союза?",
    "mode": "partner",
    "indicators": [
      "s:притяжение",
      "s:суть_пары",
      "w:topNear",
      "m:topNear"
    ],
    "focus": "Сильные стороны: что каждый привносит и как это усиливает союз, без двух отдельных портретов."
  },
  {
    "id": "family-006",
    "category": "family",
    "title": "Где мы чаще всего не совпадаем?",
    "mode": "partner",
    "indicators": [
      "s:конфликты",
      "w:left",
      "m:left",
      "s:эмоциональные_качели"
    ],
    "focus": "Несовпадения: способы реагировать, спорить, эмоциональные перепады. Назови конкретный тип расхождения."
  },
  {
    "id": "family-007",
    "category": "family",
    "title": "Как нам распределить обязанности?",
    "mode": "partner",
    "indicators": [
      "m:rightNear",
      "w:leftNear",
      "m:bottom",
      "w:rightCore"
    ],
    "focus": "Обязанности: склонности и способы реализации каждого, распределение быта по возможностям, без гендерных предписаний."
  },
  {
    "id": "family-008",
    "category": "family",
    "title": "Подходит ли время для свадьбы?",
    "mode": "partner",
    "indicators": [
      "wp:личный_год",
      "mp:личный_год",
      "s:суть_пары",
      "wp:личный_месяц",
      "m:loveHeart"
    ],
    "focus": "Время свадьбы: нынешние жизненные циклы и готовность пары. Отличи устойчивость решения от торжественной даты."
  },
  {
    "id": "family-009",
    "category": "family",
    "title": "Удачна ли выбранная дата свадьбы?",
    "mode": "partner",
    "indicators": [
      "wd:day",
      "md:day",
      "wp:личный_месяц",
      "mp:личный_месяц",
      "s:суть_пары"
    ],
    "focus": "Выбранная дата свадьбы: оцени именно переданную дату по личным дням и периодам обоих; не обещай счастливый брак из-за даты."
  },
  {
    "id": "family-010",
    "category": "family",
    "title": "Как изменится семейная жизнь в этом году?",
    "mode": "partner",
    "indicators": [
      "mp:личный_год",
      "wp:личный_год",
      "w:rightNear",
      "m:rightCore",
      "s:эмоциональное_взаимодействие"
    ],
    "focus": "Семейная жизнь в течение года: сопоставь циклы, изменения приоритетов и взаимодействие. Не выдумывай неизбежные события."
  },
  {
    "id": "family-011",
    "category": "family",
    "title": "Стоит ли обсуждать расширение семьи?",
    "mode": "partner",
    "indicators": [
      "w:wellbeing",
      "m:wellbeing",
      "wp:личный_год",
      "s:эмоциональное_взаимодействие"
    ],
    "focus": "Расширение семьи: готовность обсуждать желания, нагрузку, поддержку. Не прогнозируй зачатие, пол ребёнка или здоровье."
  },
  {
    "id": "family-012",
    "category": "family",
    "title": "Как преодолеть бытовые разногласия?",
    "mode": "partner",
    "indicators": [
      "s:эмоциональное_взаимодействие",
      "w:bottom",
      "m:leftNear",
      "w:tailFirst"
    ],
    "focus": "Бытовые разногласия: механизм ссор, уязвимости и конкретное правило для быта."
  },
  {
    "id": "family-013",
    "category": "family",
    "title": "Стоит ли нам покупать жильё вместе?",
    "mode": "partner",
    "indicators": [
      "w:moneyPoint",
      "m:rightCore",
      "m:moneyPoint",
      "wp:личный_месяц",
      "w:wellbeing"
    ],
    "focus": "Совместная покупка жилья: финансовые привычки, ресурс, ответственность и момент; учитывай реальные условия сделки."
  },
  {
    "id": "family-014",
    "category": "family",
    "title": "Какой подход к деньгам лучше для пары?",
    "mode": "partner",
    "indicators": [
      "w:rightCore",
      "m:moneyPoint",
      "w:moneyPoint",
      "s:суть_пары"
    ],
    "focus": "Подход к деньгам: устойчивые принципы общего и личного бюджета, не путай со временем покупки."
  },
  {
    "id": "family-015",
    "category": "family",
    "title": "Что поможет сохранить близость?",
    "mode": "partner",
    "indicators": [
      "w:loveHeart",
      "m:loveHeart",
      "s:притяжение",
      "m:leftNear"
    ],
    "focus": "Близость: потребности, способы проявлять нежность и поддерживать взаимность. Не выдумывай интимные факты."
  },
  {
    "id": "family-016",
    "category": "family",
    "title": "Подходящий ли сейчас период для примирения?",
    "mode": "partner",
    "indicators": [
      "wp:личный_месяц",
      "s:конфликты",
      "mp:личный_месяц",
      "s:эмоциональные_качели"
    ],
    "focus": "Примирение: когда уместен контакт, как начать разговор, не обещай ответ или восстановление отношений."
  },
  {
    "id": "family-017",
    "category": "family",
    "title": "Как поддержать друг друга в переменах?",
    "mode": "partner",
    "indicators": [
      "m:wellbeing",
      "w:topCore",
      "mp:личный_год",
      "w:rightNear"
    ],
    "focus": "Поддержка в переменах: ресурсы каждого, способы поддержать развитие, конкретные действия."
  },
  {
    "id": "family-018",
    "category": "family",
    "title": "Каковы перспективы совместного проекта?",
    "mode": "partner",
    "indicators": [
      "m:rightCore",
      "w:topNear",
      "w:moneyPoint",
      "m:topRight",
      "s:суть_пары"
    ],
    "focus": "Совместный проект: дополняющие способности, роли, монетизация и договорённости; без обещаний дохода."
  },
  {
    "id": "family-019",
    "category": "family",
    "title": "Что важно учесть перед браком?",
    "mode": "partner",
    "indicators": [
      "w:tailFirst",
      "m:tailSecond",
      "w:center",
      "s:суть_пары"
    ],
    "focus": "Перед браком: повторяющиеся сложности, личные потребности и темы, которые важно проговорить заранее."
  },
  {
    "id": "family-020",
    "category": "family",
    "title": "Сможем ли мы договориться о переезде?",
    "mode": "partner",
    "indicators": [
      "w:rightNear",
      "m:tailFirst",
      "s:конфликты",
      "mp:личный_год"
    ],
    "focus": "Переезд: что каждый хочет изменить, чего опасается, как согласовать решение. Не выдумывай места или обстоятельства."
  },
  {
    "id": "family-021",
    "category": "family",
    "title": "Подходит ли время для общего отпуска?",
    "mode": "partner",
    "indicators": [
      "md:day",
      "wd:day",
      "s:эмоциональные_качели",
      "w:wellbeing",
      "mp:личный_месяц"
    ],
    "focus": "Общий отпуск: совместный ритм, потребность в отдыхе, текущий период для обсуждения и планирования; не выдавай сегодняшний день за дату поездки."
  },
  {
    "id": "family-022",
    "category": "family",
    "title": "Что укрепит наши отношения сейчас?",
    "mode": "partner",
    "indicators": [
      "m:leftNear",
      "w:loveHeart",
      "wp:личный_месяц",
      "s:эмоциональное_взаимодействие"
    ],
    "focus": "Укрепление сейчас: один доступный шаг, учитывающий потребности и текущую обстановку."
  },
  {
    "id": "family-023",
    "category": "family",
    "title": "Стоит ли нам обращаться к общим планам?",
    "mode": "partner",
    "indicators": [
      "w:topCore",
      "m:rightNear",
      "s:суть_пары",
      "mp:личный_год"
    ],
    "focus": "Общие планы: согласованность целей, распределение инициативы, готовность к планированию."
  },
  {
    "id": "family-024",
    "category": "family",
    "title": "Какая тема требует внимания в паре?",
    "mode": "partner",
    "indicators": [
      "s:эмоциональные_качели",
      "w:tailSecond",
      "m:center",
      "s:конфликты"
    ],
    "focus": "Тема внимания: наиболее значимый повторяющийся узел пары, что обсудить, без приписывания поступков."
  },
  {
    "id": "family-025",
    "category": "family",
    "title": "Как складывается совместимость в этот момент?",
    "mode": "partner",
    "indicators": [
      "m:loveHeart",
      "wp:личный_месяц",
      "s:притяжение",
      "mp:личный_год",
      "w:center"
    ],
    "focus": "Совместимость сейчас: эмоциональная близость, личные периоды, взаимодействие в настоящий момент, а не постоянный портрет."
  }
]
JSON;
    return json_decode($data,true,32,JSON_THROW_ON_ERROR);
}
function momFamilyQuestionId(mixed $id): bool {
    return is_string($id)&&preg_match('/^family-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)===1;
}
function momFamilySaleIds(): array {
    $file=__DIR__.'/moment-family-sales-enabled.json';
    if(!is_file($file)||is_link($file)||filesize($file)>4096)return [];
    $ids=json_decode((string)file_get_contents($file),true);
    if(!is_array($ids)||!array_is_list($ids)||count($ids)>25||count(array_unique(array_filter($ids,'is_string')))!==count($ids))return [];
    foreach($ids as $id)if(!momFamilyQuestionId($id))return [];
    return $ids;
}
function momFamilyQuestionEnabled(string $id): bool {
    return momFamilyQuestionId($id)&&in_array($id,momFamilySaleIds(),true)&&is_file(__DIR__.'/intimacy-live-config.php');
}
function momFamilyQuestion(string $id): array {
    foreach(momFamilyQuestions() as $q)if($q['id']===$id)return $q;
    throw new InvalidArgumentException('MOMENT_FAMILY_QUESTION');
}
function momFamilyDay(string $birth,string $asOf): int {
    [,$bm,$bd]=momLoveDate($birth);
    [$y,$m,$d]=momLoveDate($asOf);
    $calendarYear=momLoveR9($bd+$bm+array_sum(array_map('intval',str_split((string)$y))));
    return momLoveR9(momLoveR9($calendarYear+$m)+$d);
}
function momFamilyMessages(string $woman,string $man,string $asOf,string $id): array {
    $q=momFamilyQuestion($id);
    $a=momLoveMatrix($woman);$b=momLoveMatrix($man);
    $groups=['w'=>$a,'m'=>$b,'s'=>momLovePair($a,$b),
       'wp'=>momLovePeriod($woman,$asOf),'mp'=>momLovePeriod($man,$asOf),
       'wd'=>['day'=>momFamilyDay($woman,$asOf)],'md'=>['day'=>momFamilyDay($man,$asOf)]];
    $subjects=['w'=>'матрица женщины','m'=>'матрица мужчины','s'=>'совместимость пары',
       'wp'=>'личный период женщины','mp'=>'личный период мужчины','wd'=>'личный день женщины','md'=>'личный день мужчины'];
    $labels=['left'=>'день рождения','top'=>'месяц рождения','right'=>'год рождения','center'=>'центр личности',
       'loveHeart'=>'точка любви','leftNear'=>'внутренняя точка слева','rightNear'=>'внутренняя точка справа',
       'tailFirst'=>'первая точка кармического хвоста','tailSecond'=>'вторая точка кармического хвоста',
       'bottom'=>'нижняя точка','moneyPoint'=>'денежная точка','wellbeing'=>'баланс ресурсов',
       'rightCore'=>'правая точка у центра','topNear'=>'внутренняя точка сверху','topCore'=>'верхняя точка у центра',
       'topRight'=>'верхняя правая диагональ','day'=>'личный день'];
    $indicators=[];
    foreach($q['indicators'] as $i=>$key){
       [$group,$point]=explode(':',$key,2);
       $v=$groups[$group][$point]??null;
       if(!is_int($v)||$v<1||$v>(in_array($group,['wp','mp','wd','md'],true)?9:22))throw new RuntimeException('FAMILY_INDICATOR '.$key);
       $indicators[]=['приоритет'=>$i+1,'источник'=>$subjects[$group],'показатель'=>$labels[$point]??str_replace('_',' ',$point),'число'=>$v];
    }
    $system=<<<'PROMPT'
Ты опытный нумеролог с глубоким пониманием человеческих отношений. Твоя задача — помочь женщине разобраться в вопросе брака, семейной жизни и совместимости. Честно рассказывай о благоприятных и сложных моментах, которые следуют из сочетания переданных чисел. Объясняй смысл расчёта живым, понятным языком, обращаясь к женщине на «ты». Начинай сразу с ответа на заданный вопрос.
Сервер уже рассчитал показатели матриц и совместимости по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и, где необходимо, личных периодов по системе 1–9. Не пересчитывай их. Учитывай назначение каждой точки и значение её числа. Интерпретируй все переданные показатели по их старшинству: первый определяет основной вывод, второй раскрывает причины и детали, каждый следующий уточняет и дополняет предыдущие. Не меняй порядок важности. Вспомогательные личные периоды уточняют основной вывод, а не заменяют его.
Свободно интерпретируй сочетания чисел в контексте вопроса. Дай содержательный ответ именно на заданный вопрос. Раскрывай только те особенности отношений, причины поведения и возможные сценарии, которые непосредственно помогают на него ответить. Следуй индивидуальному фокусу вопроса; первый абзац отвечает на вопрос и раскрывает причины, второй предлагает один конкретный шаг или условие, уместное именно сейчас. Если передана выбранная дата, интерпретируй именно её. Не выдумывай отсутствующие сведения о бюджете, недвижимости, здоровье, беременности и поступках. Не обещай будущие события и финансовые результаты; важные финансовые решения требуют проверки реальных условий. Не превращай ответ в общий психологический портрет мужчины, женщины, пары или описание их жизни. Не придумывай факты о чувствах, поступках или будущем.
Два содержательных абзаца, ориентир 1000–1500 знаков. Без приветствий, заголовков, списков, длинных тире, двоеточий, упоминаний ИИ, чисел расчёта, энергий, арканов, названий точек и личных периодов. Верни только готовый клиентский ответ.
PROMPT;
    return [['role'=>'system','content'=>$system],['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'фокус'=>$q['focus'],'расчетная_дата'=>$asOf,'показатели'=>$indicators],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}
function momFamilyGenerate(string $woman,string $man,string $asOf,string $id): string {
    return niCloudCall(momFamilyMessages($woman,$man,$asOf,$id),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
