<?php
declare(strict_types=1);
// Prepared work engine; no public routes, no billing or publication side effects.
// Deployment requires validating live dependencies and point interpretation against the approved method.
require_once __DIR__.'/moment-love001.php';

function momWorkQuestions(): array {
    $data=<<<'JSON'
[
  {
    "id": "work-001",
    "category": "work",
    "title": "Стоит ли мне менять работу?",
    "mode": "self",
    "indicators": [
      "year",
      "right",
      "moneyPoint",
      "center",
      "month"
    ],
    "window": null
  },
  {
    "id": "work-002",
    "category": "work",
    "title": "Благоприятен ли день для собеседования?",
    "mode": "self",
    "indicators": [
      "day",
      "left",
      "topNear",
      "month"
    ],
    "window": null
  },
  {
    "id": "work-003",
    "category": "work",
    "title": "Когда лучше отправить резюме?",
    "mode": "self",
    "indicators": [
      "month",
      "topCore",
      "leftNear",
      "day"
    ],
    "window": "days"
  },
  {
    "id": "work-004",
    "category": "work",
    "title": "Стоит ли принимать предложение о работе?",
    "mode": "self",
    "indicators": [
      "wellbeing",
      "right",
      "leftNear",
      "month"
    ],
    "window": null
  },
  {
    "id": "work-005",
    "category": "work",
    "title": "Как пройдёт рабочая встреча?",
    "mode": "self",
    "indicators": [
      "left",
      "day",
      "topLeft",
      "center"
    ],
    "window": null
  },
  {
    "id": "work-006",
    "category": "work",
    "title": "Стоит ли начинать новый проект?",
    "mode": "self",
    "indicators": [
      "rightCore",
      "year",
      "topNear",
      "month"
    ],
    "window": null
  },
  {
    "id": "work-007",
    "category": "work",
    "title": "Какой шаг поможет продвинуть дело?",
    "mode": "self",
    "indicators": [
      "leftCore",
      "rightNear",
      "day",
      "moneyPoint"
    ],
    "window": null
  },
  {
    "id": "work-008",
    "category": "work",
    "title": "Подходящий ли момент для смены профессии?",
    "mode": "self",
    "indicators": [
      "topNear",
      "year",
      "topCore",
      "center"
    ],
    "window": null
  },
  {
    "id": "work-009",
    "category": "work",
    "title": "Стоит ли открывать своё дело?",
    "mode": "self",
    "indicators": [
      "moneyPoint",
      "rightCore",
      "leftNear",
      "wellbeing",
      "year"
    ],
    "window": null
  },
  {
    "id": "work-010",
    "category": "work",
    "title": "Когда лучше запускать продукт?",
    "mode": "self",
    "indicators": [
      "month",
      "day",
      "moneyPoint",
      "rightCore"
    ],
    "window": "days"
  },
  {
    "id": "work-011",
    "category": "work",
    "title": "Благоприятен ли день для переговоров?",
    "mode": "self",
    "indicators": [
      "day",
      "topRight",
      "center",
      "leftNear"
    ],
    "window": null
  },
  {
    "id": "work-012",
    "category": "work",
    "title": "Стоит ли возвращаться к старому проекту?",
    "mode": "self",
    "indicators": [
      "tailFirst",
      "year",
      "rightNear",
      "month"
    ],
    "window": null
  },
  {
    "id": "work-013",
    "category": "work",
    "title": "Какой период подходит для обучения?",
    "mode": "self",
    "indicators": [
      "topCore",
      "month",
      "top",
      "year"
    ],
    "window": "months"
  },
  {
    "id": "work-014",
    "category": "work",
    "title": "Стоит ли менять команду?",
    "mode": "self",
    "indicators": [
      "center",
      "topLeft",
      "bottomLeft",
      "month"
    ],
    "window": null
  },
  {
    "id": "work-015",
    "category": "work",
    "title": "Благоприятен ли момент для партнёрства?",
    "mode": "self",
    "indicators": [
      "topRight",
      "right",
      "wellbeing",
      "year"
    ],
    "window": null
  },
  {
    "id": "work-016",
    "category": "work",
    "title": "Как пройдёт презентация идеи?",
    "mode": "self",
    "indicators": [
      "topNear",
      "topCore",
      "day",
      "leftCore"
    ],
    "window": null
  },
  {
    "id": "work-017",
    "category": "work",
    "title": "Стоит ли обсуждать новые обязанности?",
    "mode": "self",
    "indicators": [
      "rightNear",
      "rightCore",
      "center",
      "topRight"
    ],
    "window": null
  },
  {
    "id": "work-018",
    "category": "work",
    "title": "Что учитывать перед увольнением?",
    "mode": "self",
    "indicators": [
      "tailSecond",
      "wellbeing",
      "bottom",
      "year"
    ],
    "window": null
  },
  {
    "id": "work-019",
    "category": "work",
    "title": "Когда лучше заявить о своих целях?",
    "mode": "self",
    "indicators": [
      "top",
      "leftCore",
      "month",
      "day"
    ],
    "window": "days"
  },
  {
    "id": "work-020",
    "category": "work",
    "title": "Благоприятен ли день для заключения контракта?",
    "mode": "self",
    "indicators": [
      "day",
      "right",
      "wellbeing",
      "rightNear"
    ],
    "window": null
  },
  {
    "id": "work-021",
    "category": "work",
    "title": "Стоит ли пробовать новую нишу?",
    "mode": "self",
    "indicators": [
      "rightOuter",
      "moneyPoint",
      "topNear",
      "leftNear"
    ],
    "window": null
  },
  {
    "id": "work-022",
    "category": "work",
    "title": "Какой следующий шаг в карьере?",
    "mode": "self",
    "indicators": [
      "rightNear",
      "year",
      "rightCore",
      "leftCore"
    ],
    "window": null
  },
  {
    "id": "work-023",
    "category": "work",
    "title": "Подходит ли время для расширения бизнеса?",
    "mode": "self",
    "indicators": [
      "year",
      "moneyPoint",
      "month",
      "rightOuter",
      "leftCore"
    ],
    "window": null
  },
  {
    "id": "work-024",
    "category": "work",
    "title": "Стоит ли принимать сложный заказ?",
    "mode": "self",
    "indicators": [
      "tailFirst",
      "rightCore",
      "day",
      "wellbeing"
    ],
    "window": null
  },
  {
    "id": "work-025",
    "category": "work",
    "title": "Что поможет выбрать из двух рабочих направлений?",
    "mode": "self",
    "indicators": [
      "top",
      "right",
      "moneyPoint",
      "center",
      "topCore"
    ],
    "window": null
  }
]
JSON;
    return json_decode($data,true,32,JSON_THROW_ON_ERROR);
}

function momWorkQuestionId(mixed $id): bool {
    return is_string($id)&&preg_match('/^work-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)===1;
}

function momWorkEnabled(): bool {
    return is_file(__DIR__.'/moment-work25-sales-enabled') && trim((string)file_get_contents(__DIR__.'/moment-work25-sales-enabled'))==='work25-v1' && is_file(__DIR__.'/intimacy-live-config.php');
}

function momWorkQuestion(string $id): array {
    foreach(momWorkQuestions() as $q)if($q['id']===$id)return $q;
    throw new InvalidArgumentException('MOMENT_WORK_QUESTION');
}

function momWorkLabels(): array {
    return json_decode(<<<'JSON'
{"year":"личный год","month":"личный месяц","day":"личный день","left":"день рождения","top":"месяц рождения","right":"год рождения","center":"центр личности","topNear":"внутренняя верхняя точка","topCore":"верхняя точка у центра","leftNear":"внутренняя точка слева","leftCore":"левая точка у центра","rightNear":"внутренняя точка справа","rightCore":"правая точка у центра","rightOuter":"внешняя точка справа","topLeft":"верхняя левая диагональ","topRight":"верхняя правая диагональ","bottomLeft":"нижняя левая диагональ","bottom":"нижняя точка","tailFirst":"первая точка кармического хвоста","tailSecond":"вторая точка кармического хвоста","wellbeing":"баланс ресурсов","moneyPoint":"денежная точка"}
JSON,true,16,JSON_THROW_ON_ERROR);
}

function momWorkAudit(): void {
    $rows=momWorkQuestions();$labels=momWorkLabels();
    if(count($rows)!==25)throw new RuntimeException('WORK_CATALOG');
    $seen=[];
    foreach($rows as $i=>$q){
        $a=$q['indicators'];
        if(!momWorkQuestionId($q['id'])||isset($seen[$q['id']])||count($a)<3||count($a)>6||count(array_unique($a))!==count($a))throw new RuntimeException('WORK_POINTS');
        $seen[$q['id']]=true;
        foreach($a as $k)if(!isset($labels[$k]))throw new RuntimeException('WORK_POINT_UNKNOWN');
        for($j=0;$j<$i;$j++){
            $b=$rows[$j]['indicators'];
            $a3=array_slice($a,0,3);$b3=array_slice($b,0,3);sort($a3);sort($b3);
            $n=count(array_intersect($a,$b));
            if(array_slice($a,0,2)===array_slice($b,0,2)||$a3===$b3||($n===count($a)&&$n===count($b))||($n>=3&&$n/min(count($a),count($b))>=0.75))
                throw new RuntimeException('WORK_POINTS_OVERLAP '.$q['id'].' '.$rows[$j]['id']);
        }
    }
}

function momWorkPeriods(string $birth,string $asOf): array {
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

function momWorkMessages(string $id,string $birth,string $asOf,bool $hasEventDate=false): array {
    $q=momWorkQuestion($id);
    $matrix=momLoveMatrix($birth);
    $period=momWorkPeriods($birth,$asOf);
    $labels=momWorkLabels();$indicators=[];
    foreach($q['indicators'] as $i=>$k){
        if($k==='day'&&!$hasEventDate)continue;
        $isPeriod=array_key_exists($k,$period);
        $v=$isPeriod?$period[$k]:($matrix[$k]??null);
        if(!is_int($v)||$v<1||$v>($isPeriod?9:22))throw new RuntimeException('WORK_INDICATOR '.$k);
        $indicators[]=['приоритет'=>count($indicators)+1,'источник'=>$isPeriod?'личный цикл 1–9':'матрица 22','показатель'=>$labels[$k],'число'=>$v];
    }
    $data=['вопрос'=>$q['title'],'расчетная_дата'=>$asOf,'показатели'=>$indicators];
    $data['режим_даты']=$hasEventDate?'выбранная дата события':'текущий период';
    // For ordinary current-period questions, include the rolling two-month horizon.
    // Keep the original question indicators and their priorities unchanged.
    if(!$hasEventDate && $q['window']===null && in_array('month',$q['indicators'],true)){
        $start=new DateTimeImmutable($asOf,new DateTimeZone('UTC'));
        $end=$start->modify('+2 months');
        $months=[];
        for($cursor=$start;$cursor<$end;$cursor=$cursor->modify('+1 day')){
            $date=$cursor->format('Y-m-d');
            $p=momWorkPeriods($birth,$date);
            $key=substr($date,0,7).':'.$p['year'].':'.$p['month'];
            if(!isset($months[$key]))$months[$key]=['с'=>$date,'по'=>$date,'личный_год'=>$p['year'],'личный_месяц'=>$p['month']];
            else $months[$key]['по']=$date;
        }
        $data['ближайший_период']=['с'=>$asOf,'по'=>$end->modify('-1 day')->format('Y-m-d'),'месячные_циклы'=>array_values($months)];
    }
    if($q['window']!==null){
        $start=new DateTimeImmutable($asOf,new DateTimeZone('UTC'));
        $dates=[];
        if($q['window']==='days'){
            for($i=0;$i<14;$i++){
                $date=$start->modify('+'.$i.' days')->format('Y-m-d');
                $dates[$date]=momWorkPeriods($birth,$date);
            }
        }else{
            for($i=0;$i<90;$i++){
                $date=$start->modify('+'.$i.' days')->format('Y-m-d');
                $p=momWorkPeriods($birth,$date);
                $k=substr($date,0,7).':'.$p['year'].':'.$p['month'];
                if(!isset($dates[$k]))$dates[$k]=['с'=>$date,'по'=>$date,'год'=>$p['year'],'месяц'=>$p['month']];
                else $dates[$k]['по']=$date;
            }
            $dates=array_values($dates);
        }
        $data['периоды_для_сравнения']=$dates;
    }
    $system=<<<'PROMPT'
Ты опытный нумеролог. Отвечай на конкретный вопрос о работе или бизнесе, обращаясь на «ты». Начинай сразу с содержательного ответа. Сервер уже передал рассчитанные значения по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и личным циклам 1–9. Не пересчитывай и не придумывай отсутствующие показатели. Первый показатель с приоритетом 1 определяет основной вывод, второй раскрывает причину или условия, остальные уточняют и дополняют. Соблюдай эту иерархию при интерпретации, не подменяй значение первой точки общими рекомендациями из формулировки вопроса. Учитывай сочетание всех переданных показателей, не своди разные вопросы к одной трактовке. Учитывай назначение точки и смысл конкретного вопроса. В первом абзаце ответь и объясни причины, во втором дай конкретный следующий шаг и объясни, почему он уместен сейчас. Не превращай ответ в общий портрет человека. При режиме «текущий период» не оценивай сегодняшний или иной отдельный день, если пользователь не выбирал дату события. При анализе текущего периода описывай его особенности, возможности и рекомендуемые действия без крайних сроков для принятия решений и без искусственной срочности. Если передан ближайший_период, учитывай его месячные циклы как дополнительный контекст к основным показателям и приоритетам, но отвечай на сам вопрос цельно: не перечисляй месяцы по очереди, не превращай ответ в календарный прогноз и не навязывай переход между месяцами как срок для действий. При режиме «текущий период» не называй календарные даты, названия месяцев и годы; описывай сроки относительно даты обращения: «сейчас», «в ближайшие недели», «в течение следующего месяца», «в ближайшие два месяца». Не устанавливай искусственных сроков для завершения действий. В режиме выбранной даты события и при вопросах о сравнении рассчитанных дат сохраняй конкретные даты, когда они необходимы. Конкретные даты называй только тогда, когда вопрос предполагает выбор даты или сравнение рассчитанных периодов. Никогда не рекомендуй даты или периоды раньше расчетной даты; если период уже начался, называй только его оставшуюся часть или будущий период. Если предоставлены периоды для сравнения, используй только эти рассчитанные даты и обозначь подходящее окно, а не абстрактное «скоро». Если не хватает фактов о вакансии, условиях договора, заказе, нише или партнёре, не выдумывай их. Нумерологическая интерпретация не гарантирует событий, дохода, трудоустройства или надёжности сделки. При существенных денежных или юридических рисках не заменяй проверку фактов нумерологией. Два содержательных абзаца, ориентир 1000–1500 знаков, без приветствий, заголовков, списков, длинных тире, двоеточий, упоминаний ИИ, чисел расчёта, названий точек, энергий, арканов и названий личных периодов. Календарные даты разрешены. Верни только готовый клиентский ответ.
PROMPT;
    return [['role'=>'system','content'=>$system],['role'=>'user','content'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}

function momWorkGenerate(string $id,string $birth,string $asOf,bool $hasEventDate=false): string {
    return niCloudCall(momWorkMessages($id,$birth,$asOf,$hasEventDate),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
