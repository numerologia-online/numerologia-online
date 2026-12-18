<?php
declare(strict_types=1);
// Prepared work engine; no public routes, no billing or publication side effects.
// Deployment requires validating live dependencies and point interpretation against the approved method.
require_once __DIR__.'/moment-love001.php';

function momChoiceQuestions(): array {
    $data=<<<'JSON'
[
  {
    "id": "choice-001",
    "category": "choice",
    "title": "Стоит ли соглашаться на предложение?",
    "mode": "self",
    "indicators": [
      "wellbeing",
      "year",
      "rightNear",
      "center"
    ],
    "focus": "Предложение: оценить, соответствует ли оно собственным ресурсам, потребностям и текущему направлению. Не выдумывать содержание предложения.",
    "window": null
  },
  {
    "id": "choice-002",
    "category": "choice",
    "title": "Делать первый шаг или подождать?",
    "mode": "self",
    "indicators": [
      "month",
      "leftCore",
      "year",
      "topRight"
    ],
    "focus": "Первый шаг: готовность проявиться, своевременность инициативы, как отличить полезное ожидание от откладывания.",
    "window": null
  },
  {
    "id": "choice-003",
    "category": "choice",
    "title": "Продолжать начатое или менять направление?",
    "mode": "self",
    "indicators": [
      "year",
      "rightCore",
      "tailFirst",
      "topNear",
      "moneyPoint"
    ],
    "focus": "Продолжать или менять направление: оценить перспективу выбранного пути, повторяющиеся трудности, потенциал развития и монетизации, если это уместно.",
    "window": null
  },
  {
    "id": "choice-004",
    "category": "choice",
    "title": "Сказать правду сейчас или позже?",
    "mode": "self",
    "indicators": [
      "left",
      "year",
      "tailSecond",
      "center"
    ],
    "focus": "Сказать правду: подход к открытости, возможная реакция в общении и своевременность. Не приписывать собеседнику чувства.",
    "window": null
  },
  {
    "id": "choice-005",
    "category": "choice",
    "title": "Стоит ли давать ещё один шанс?",
    "mode": "self",
    "indicators": [
      "tailFirst",
      "loveHeart",
      "month",
      "bottom"
    ],
    "focus": "Ещё один шанс: повторяющиеся сценарии, потребности и границы, условия, при которых шанс имеет смысл. Не считать, что речь обязательно о романе.",
    "window": null
  },
  {
    "id": "choice-006",
    "category": "choice",
    "title": "Начинать дело сегодня или завтра?",
    "mode": "self",
    "indicators": [
      "day",
      "month",
      "year"
    ],
    "focus": "Сравнить рассчитанные личные дни для даты начала и следующего календарного дня, с учётом личного месяца и года; дать ясную рекомендацию, какой из двух дней подходит лучше.",
    "window": "two_days"
  },
  {
    "id": "choice-007",
    "category": "choice",
    "title": "Принять приглашение или отказаться?",
    "mode": "self",
    "indicators": [
      "topLeft",
      "month",
      "wellbeing",
      "leftNear"
    ],
    "focus": "Приглашение: социальная открытость, готовность к контакту, личный комфорт. Не выдумывать мероприятие.",
    "window": null
  },
  {
    "id": "choice-008",
    "category": "choice",
    "title": "Стоит ли менять привычный распорядок?",
    "mode": "self",
    "indicators": [
      "bottom",
      "center",
      "tailSecond",
      "month"
    ],
    "focus": "Распорядок: привычки, устойчивость, какие изменения помогут и с чего начать.",
    "window": null
  },
  {
    "id": "choice-009",
    "category": "choice",
    "title": "Важный разговор — сейчас или позже?",
    "mode": "self",
    "indicators": [
      "month",
      "topRight",
      "center",
      "leftNear"
    ],
    "focus": "Важный разговор: своевременность, способ подать мысль, темп и условия разговора. Не предполагать, о чём он.",
    "window": null
  },
  {
    "id": "choice-010",
    "category": "choice",
    "title": "Участвовать в конкурсе или пропустить?",
    "mode": "self",
    "indicators": [
      "topNear",
      "leftCore",
      "year",
      "rightNear"
    ],
    "focus": "Конкурс: проявление способностей, самопрезентация, актуальный момент; не гарантировать победу.",
    "window": null
  },
  {
    "id": "choice-011",
    "category": "choice",
    "title": "Стоит ли подавать заявку?",
    "mode": "self",
    "indicators": [
      "rightNear",
      "month",
      "topCore",
      "left"
    ],
    "focus": "Заявка: готовность заявить о себе, подготовка, шанс сделать полезный шаг, не обещать одобрение.",
    "window": null
  },
  {
    "id": "choice-012",
    "category": "choice",
    "title": "Возвращаться к прошлому решению?",
    "mode": "self",
    "indicators": [
      "tailSecond",
      "right",
      "year",
      "leftNear"
    ],
    "focus": "Возвращение к решению: отличить изменившиеся обстоятельства от повторения старых ошибок.",
    "window": null
  },
  {
    "id": "choice-013",
    "category": "choice",
    "title": "Принимать помощь или справляться самой?",
    "mode": "self",
    "indicators": [
      "center",
      "bottomLeft",
      "topRight",
      "wellbeing"
    ],
    "focus": "Помощь: личные границы, сотрудничество, распределение нагрузки, конкретный способ принять или запросить помощь.",
    "window": null
  },
  {
    "id": "choice-014",
    "category": "choice",
    "title": "Стоит ли брать дополнительную нагрузку?",
    "mode": "self",
    "indicators": [
      "wellbeing",
      "rightCore",
      "bottom",
      "month"
    ],
    "focus": "Дополнительная нагрузка: запас сил, обязательства, устойчивость и текущая нагрузка, без утверждений о здоровье.",
    "window": null
  },
  {
    "id": "choice-015",
    "category": "choice",
    "title": "Довериться идее или проверить детали?",
    "mode": "self",
    "indicators": [
      "topCore",
      "tailFirst",
      "rightOuter",
      "left"
    ],
    "focus": "Идея или проверка: анализ, уязвимости и практическое воплощение; отличить интуицию от проверки предположений.",
    "window": null
  },
  {
    "id": "choice-016",
    "category": "choice",
    "title": "Сделать покупку или подождать?",
    "mode": "self",
    "indicators": [
      "moneyPoint",
      "month",
      "wellbeing",
      "right"
    ],
    "focus": "Покупка: потребность, денежные приоритеты, своевременность и реальные условия бюджета. Не обещать выгоду или будущую цену.",
    "window": null
  },
  {
    "id": "choice-017",
    "category": "choice",
    "title": "Начинать обучение или отложить?",
    "mode": "self",
    "indicators": [
      "top",
      "year",
      "topNear",
      "tailSecond"
    ],
    "focus": "Обучение: готовность освоить новое, способности, долгосрочная польза, как выбрать формат.",
    "window": null
  },
  {
    "id": "choice-018",
    "category": "choice",
    "title": "Стоит ли идти на встречу?",
    "mode": "self",
    "indicators": [
      "loveHeart",
      "leftNear",
      "month",
      "top"
    ],
    "focus": "Встреча: комфорт общения, уместность контакта, личные ожидания. Не обещать исход встречи.",
    "window": null
  },
  {
    "id": "choice-019",
    "category": "choice",
    "title": "Менять маршрут или оставить прежний?",
    "mode": "self",
    "indicators": [
      "rightOuter",
      "month",
      "bottom",
      "leftCore"
    ],
    "focus": "Маршрут: гибкость, привычки и темп. Если речь о дороге, оценивать безопасность только по реальным условиям.",
    "window": null
  },
  {
    "id": "choice-020",
    "category": "choice",
    "title": "Соглашаться на сотрудничество?",
    "mode": "self",
    "indicators": [
      "topRight",
      "moneyPoint",
      "rightCore",
      "center"
    ],
    "focus": "Сотрудничество: способ договариваться, взаимная польза, роли, ресурсы, без выдумки о другом человеке.",
    "window": null
  },
  {
    "id": "choice-021",
    "category": "choice",
    "title": "Отказаться от предложения или попробовать?",
    "mode": "self",
    "indicators": [
      "right",
      "month",
      "tailFirst",
      "topCore"
    ],
    "focus": "Отказ или проба: оценка перспективы, ограниченный обратимый эксперимент вместо необоснованного риска.",
    "window": null
  },
  {
    "id": "choice-022",
    "category": "choice",
    "title": "Стоит ли делиться планами?",
    "mode": "self",
    "indicators": [
      "leftCore",
      "bottomLeft",
      "tailSecond",
      "top"
    ],
    "focus": "Делиться планами: подход к коммуникации, доверие, выбор объёма информации, не приписывать окружению намерения.",
    "window": null
  },
  {
    "id": "choice-023",
    "category": "choice",
    "title": "Какой из двух вариантов выбрать?",
    "mode": "self",
    "indicators": [
      "center",
      "topCore",
      "moneyPoint",
      "rightOuter"
    ],
    "focus": "Два варианта: критерии выбора, соответствие потребностям, ресурсам и осуществимости; без описания вариантов не выдумывать их.",
    "window": null
  },
  {
    "id": "choice-024",
    "category": "choice",
    "title": "Лучше действовать быстро или постепенно?",
    "mode": "self",
    "indicators": [
      "rightCore",
      "month",
      "year",
      "bottomLeft"
    ],
    "focus": "Быстро или постепенно: темп решения, устойчивость, долгосрочная цель, различить подготовку и действие.",
    "window": null
  },
  {
    "id": "choice-025",
    "category": "choice",
    "title": "Что учесть, прежде чем сказать «да»?",
    "mode": "self",
    "indicators": [
      "leftNear",
      "right",
      "topRight",
      "wellbeing"
    ],
    "focus": "Перед согласием: что проверить в условиях, обязательствах и личных границах; конкретный критерий согласия.",
    "window": null
  }
]
JSON;
    return json_decode($data,true,32,JSON_THROW_ON_ERROR);
}

function momChoiceQuestionId(mixed $id): bool {
    return is_string($id)&&preg_match('/^choice-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)===1;
}

function momChoiceEnabled(): bool {
    return is_file(__DIR__.'/moment-choice25-sales-enabled') && trim((string)file_get_contents(__DIR__.'/moment-choice25-sales-enabled'))==='choice25-v1' && is_file(__DIR__.'/intimacy-live-config.php');
}

function momChoiceQuestion(string $id): array {
    foreach(momChoiceQuestions() as $q)if($q['id']===$id)return $q;
    throw new InvalidArgumentException('MOMENT_CHOICE_QUESTION');
}

function momChoiceLabels(): array {
    return json_decode(<<<'JSON'
{"year":"личный год","month":"личный месяц","day":"личный день","left":"день рождения","top":"месяц рождения","right":"год рождения","center":"центр личности","topNear":"внутренняя верхняя точка","topCore":"верхняя точка у центра","leftNear":"внутренняя точка слева","leftCore":"левая точка у центра","rightNear":"внутренняя точка справа","rightCore":"правая точка у центра","rightOuter":"внешняя точка справа","topLeft":"верхняя левая диагональ","topRight":"верхняя правая диагональ","bottomLeft":"нижняя левая диагональ","bottom":"нижняя точка","tailFirst":"первая точка кармического хвоста","tailSecond":"вторая точка кармического хвоста","wellbeing":"баланс ресурсов","moneyPoint":"денежная точка","loveHeart":"точка любви"}
JSON,true,16,JSON_THROW_ON_ERROR);
}

function momChoiceAudit(): void {
    $rows=momChoiceQuestions();$labels=momChoiceLabels();
    if(count($rows)!==25)throw new RuntimeException('CHOICE_CATALOG');
    $seen=[];
    foreach($rows as $i=>$q){
        $a=$q['indicators'];
        if(!momChoiceQuestionId($q['id'])||isset($seen[$q['id']])||count($a)<3||count($a)>6||count(array_unique($a))!==count($a))throw new RuntimeException('CHOICE_POINTS');
        $seen[$q['id']]=true;
        foreach($a as $k)if(!isset($labels[$k]))throw new RuntimeException('CHOICE_POINT_UNKNOWN');
        for($j=0;$j<$i;$j++){
            $b=$rows[$j]['indicators'];
            $a3=array_slice($a,0,3);$b3=array_slice($b,0,3);sort($a3);sort($b3);
            $n=count(array_intersect($a,$b));
            if(array_slice($a,0,2)===array_slice($b,0,2)||$a3===$b3||($n===count($a)&&$n===count($b))||($n>=3&&$n/min(count($a),count($b))>=0.75))
                throw new RuntimeException('CHOICE_POINTS_OVERLAP '.$q['id'].' '.$rows[$j]['id']);
        }
    }
}

function momChoicePeriods(string $birth,string $asOf): array {
    $p=momLovePeriod($birth,$asOf);
    [,$bm,$bd]=momLoveDate($birth);
    [$y,$m,$d]=momLoveDate($asOf);
    // Existing 300 questions year/month use the birthday-based cycle.
    // The existing personal-day-feature.js uses a calendar-year base for its 1–9 day.
    // Reproduce that intermediate personalDayNumber; do not confuse it with the
    // separate published 22-arcana energy or the 31-value personalNumber.
    $calendarYear=momLoveR9($bd+$bm+array_sum(array_map('intval',str_split((string)$y))));
    $calendarMonth=momLoveR9($calendarYear+$m);
    return ['year'=>$p['личный_год'],'month'=>$p['личный_месяц'],'day'=>momLoveR9($calendarMonth+$d)];
}

function momChoiceMessages(string $id,string $birth,string $asOf,bool $eventDate=false): array {
    $q=momChoiceQuestion($id);
    $matrix=momLoveMatrix($birth);
    $period=momChoicePeriods($birth,$asOf);
    $labels=momChoiceLabels();$indicators=[];
    $keys=$q['indicators'];
    if($id==='choice-006'){
        $nextDate=(new DateTimeImmutable($asOf,new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
        $tomorrow=momChoicePeriods($birth,$nextDate);
        $indicators=[
            ['приоритет'=>1,'источник'=>'личный цикл 1–9','показатель'=>'личный день первой даты','дата'=>$asOf,'число'=>$period['day']],
            ['приоритет'=>2,'источник'=>'личный цикл 1–9','показатель'=>'личный день следующей даты','дата'=>$nextDate,'число'=>$tomorrow['day']],
            ['приоритет'=>3,'источник'=>'личный цикл 1–9','показатель'=>'личный месяц','число'=>$period['month']],
            ['приоритет'=>4,'источник'=>'личный цикл 1–9','показатель'=>'личный год','число'=>$period['year']],
        ];
    }else foreach($keys as $i=>$k){
        $isPeriod=array_key_exists($k,$period);
        $v=$isPeriod?$period[$k]:($matrix[$k]??null);
        if(!is_int($v)||$v<1||$v>($isPeriod?9:22))throw new RuntimeException('CHOICE_INDICATOR '.$k);
        $indicators[]=['приоритет'=>$i+1,'источник'=>$isPeriod?'личный цикл 1–9':'матрица 22','показатель'=>$labels[$k],'число'=>$v];
    }
    $data=['вопрос'=>$q['title'],'фокус'=>$q['focus'],'показатели'=>$indicators];
    if($eventDate)$data['дата_события']=$asOf;
    if($id==='choice-006'){
        $data['периоды_для_сравнения']=[
            ['дата'=>$asOf,'день'=>$period['day']],
            ['дата'=>$nextDate,'день'=>$tomorrow['day']],
        ];
    }else if($q['window']!==null){
        $start=new DateTimeImmutable($eventDate?$asOf:substr($asOf,0,7).'-01',new DateTimeZone('UTC'));
        $dates=[];
        if($eventDate&&($q['window']==='days'||$q['window']==='two_days')){
            for($i=0;$i<($q['window']==='two_days'?2:14);$i++){
                $date=$start->modify('+'.$i.' days')->format('Y-m-d');
                $dates[$date]=momChoicePeriods($birth,$date);
            }
        }else{
            for($i=0;$i<90;$i++){
                $date=$start->modify('+'.$i.' days')->format('Y-m-d');
                $p=momChoicePeriods($birth,$date);
                $k=substr($date,0,7).':'.$p['year'].':'.$p['month'];
                if(!isset($dates[$k]))$dates[$k]=['с'=>$date,'по'=>$date,'год'=>$p['year'],'месяц'=>$p['month']];
                else $dates[$k]['по']=$date;
            }
            $dates=array_values($dates);
        }
        $data['периоды_для_сравнения']=$dates;
    }
    $system=<<<'PROMPT'
Ты опытный нумеролог. Отвечай на конкретный вопрос о выборе или жизненном решении, обращаясь на «ты». Начинай сразу с содержательного ответа. Сервер уже передал рассчитанные значения по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и личным циклам 1–9. Не пересчитывай и не придумывай отсутствующие показатели. Выбирай основной вывод по смыслу конкретного вопроса и сочетанию переданных показателей, не своди разные вопросы к одной трактовке. Учитывай назначение точки, сочетания и фокус именно данного вопроса. В первом абзаце дай прямой ответ на поставленный вопрос и объясни его по релевантным точкам, во втором предложи конкретный следующий шаг и объясни его уместность. Не начинай ответ с календарного месяца или даты, если вопрос не требует назвать срок. Не превращай ответ в общий портрет человека. Если предоставлены периоды для сравнения, используй только эти рассчитанные даты и обозначь подходящее окно, а не абстрактное «скоро». Если не хватает фактов о предложении, вариантах выбора, отношениях или обстоятельствах, не выдумывай их. Не считай предложение деловым, юридическим или финансовым без указания пользователя. Отвечай по существу, не подменяй решение общим психологическим портретом. Если не переданы описания двух вариантов, предложи критерий выбора, а не угадывай сами варианты. Слова «личный год», «личный месяц», «личный день», «энергия» и их формы запрещены в клиентском ответе. Не обещай неизбежных событий, дохода, результата или надёжности сделки. При существенных денежных или юридических рисках не заменяй проверку фактов нумерологией. Два содержательных абзаца, ориентир 1000–1500 знаков, без приветствий, заголовков, списков, длинных тире, двоеточий, упоминаний ИИ, чисел расчёта, названий точек, энергий, арканов и названий личных периодов. Календарные даты разрешены. Верни только готовый клиентский ответ.
PROMPT;
    return [['role'=>'system','content'=>$system],['role'=>'user','content'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}

function momChoiceGenerate(string $id,string $birth,string $asOf,bool $eventDate=false): string {
    return niCloudCall(momChoiceMessages($id,$birth,$asOf,$eventDate),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
