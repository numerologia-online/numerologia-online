<?php
declare(strict_types=1);
// Isolated draft: no HTTP endpoint, wallet, sale activation, or provider call on include.
// Install beside moment-love001.php only after owner review.
require_once __DIR__.'/moment-love001.php';

function momMenQuestions(): array {
    $data=<<<'JSON'
[
  {
    "id": "men-012",
    "title": "Почему мы никак не можем договориться?",
    "mode": "partner",
    "order": 1,
    "planned_sale": true,
    "indicators": [
      "s:конфликты",
      "m:center",
      "w:center",
      "s:эмоциональное_взаимодействие"
    ]
  },
  {
    "id": "men-006",
    "title": "Что мешает ему предложить мне встретиться?",
    "mode": "partner",
    "order": 2,
    "planned_sale": true,
    "indicators": [
      "m:left",
      "m:leftNear",
      "m:center",
      "s:притяжение",
      "mp:личный_год",
      "mp:личный_месяц"
    ]
  },
  {
    "id": "men-007",
    "title": "Стоит ли возобновлять общение с ним?",
    "mode": "partner",
    "order": 3,
    "planned_sale": true,
    "indicators": [
      "s:суть_пары",
      "s:конфликты",
      "m:tailFirst",
      "w:tailFirst",
      "wp:личный_год",
      "mp:личный_год"
    ]
  },
  {
    "id": "men-008",
    "title": "Как пройдёт наше первое свидание?",
    "mode": "partner",
    "order": 4,
    "planned_sale": true,
    "indicators": [
      "s:притяжение",
      "m:left",
      "w:left",
      "s:эмоциональное_взаимодействие",
      "mp:личный_месяц",
      "wp:личный_месяц"
    ]
  },
  {
    "id": "men-001",
    "title": "Серьёзны ли его намерения по отношению ко мне?",
    "mode": "partner",
    "order": 5,
    "planned_sale": true,
    "indicators": [
      "m:center",
      "m:right",
      "m:loveHeart",
      "s:суть_пары"
    ]
  },
  {
    "id": "men-002",
    "title": "Стоит ли соглашаться на свидание с ним?",
    "mode": "partner",
    "order": 6,
    "planned_sale": false,
    "indicators": [
      "w:loveHeart",
      "s:притяжение",
      "m:center"
    ]
  },
  {
    "id": "men-003",
    "title": "Почему он пропадает и не выходит на связь?",
    "mode": "partner",
    "order": 7,
    "planned_sale": false,
    "indicators": [
      "m:tailFirst",
      "m:tailSecond",
      "m:center",
      "s:эмоциональные_качели",
      "mp:личный_год"
    ]
  },
  {
    "id": "men-004",
    "title": "Чего он на самом деле ждёт от нашего общения?",
    "mode": "partner",
    "order": 8,
    "planned_sale": false,
    "indicators": [
      "m:loveHeart",
      "m:center",
      "s:эмоциональное_взаимодействие"
    ]
  },
  {
    "id": "men-005",
    "title": "Готов ли он сейчас к отношениям?",
    "mode": "partner",
    "order": 9,
    "planned_sale": false,
    "indicators": [
      "m:right",
      "m:center",
      "m:loveHeart",
      "mp:личный_год"
    ]
  },
  {
    "id": "men-011",
    "title": "Может ли наше общение перерасти в отношения?",
    "mode": "partner",
    "order": 10,
    "planned_sale": false,
    "indicators": [
      "s:суть_пары",
      "s:притяжение",
      "m:loveHeart",
      "w:loveHeart"
    ]
  },
  {
    "id": "men-021",
    "title": "Как изменятся наши отношения после встречи?",
    "mode": "partner",
    "order": 11,
    "planned_sale": false,
    "indicators": [
      "s:эмоциональное_взаимодействие",
      "s:притяжение",
      "m:center",
      "w:center"
    ]
  },
  {
    "id": "men-014",
    "title": "Стоит ли давать ему второй шанс?",
    "mode": "partner",
    "order": 12,
    "planned_sale": false,
    "indicators": [
      "s:конфликты",
      "m:tailFirst",
      "m:tailSecond",
      "w:tailFirst",
      "w:tailSecond",
      "s:суть_пары"
    ]
  },
  {
    "id": "men-009",
    "title": "Готов ли он строить со мной совместное будущее?",
    "mode": "partner",
    "order": 13,
    "planned_sale": false,
    "indicators": [
      "m:right",
      "w:right",
      "s:суть_пары",
      "mp:личный_год",
      "wp:личный_год"
    ]
  },
  {
    "id": "men-013",
    "title": "Сможем ли мы преодолеть этот конфликт?",
    "mode": "partner",
    "order": 14,
    "planned_sale": false,
    "indicators": [
      "s:конфликты",
      "m:leftNear",
      "w:leftNear",
      "m:center",
      "w:center"
    ]
  },
  {
    "id": "men-023",
    "title": "Есть ли смысл ждать, пока он определится?",
    "mode": "partner",
    "order": 15,
    "planned_sale": false,
    "indicators": [
      "m:rightNear",
      "m:center",
      "m:right",
      "mp:личный_год"
    ]
  },
  {
    "id": "men-015",
    "title": "Почему нам то хорошо вместе, то хочется разбежаться?",
    "mode": "partner",
    "order": 16,
    "planned_sale": false,
    "indicators": [
      "s:эмоциональные_качели",
      "m:tailFirst",
      "w:tailFirst",
      "s:притяжение"
    ]
  },
  {
    "id": "men-016",
    "title": "Будет ли он выполнять свои обещания в наших отношениях?",
    "mode": "partner",
    "order": 17,
    "planned_sale": false,
    "indicators": [
      "m:right",
      "m:center",
      "m:rightNear"
    ]
  },
  {
    "id": "men-017",
    "title": "Как перестать ссориться из-за мелочей?",
    "mode": "partner",
    "order": 18,
    "planned_sale": false,
    "indicators": [
      "m:left",
      "w:left",
      "s:конфликты",
      "s:эмоциональное_взаимодействие"
    ]
  },
  {
    "id": "men-025",
    "title": "Как сказать ему о том, что меня не устраивает?",
    "mode": "partner",
    "order": 19,
    "planned_sale": false,
    "indicators": [
      "m:left",
      "m:center",
      "s:конфликты",
      "w:center"
    ]
  },
  {
    "id": "men-018",
    "title": "Что будет, если я перестану проявлять инициативу?",
    "mode": "partner",
    "order": 20,
    "planned_sale": false,
    "indicators": [
      "m:leftNear",
      "s:притяжение",
      "s:эмоциональное_взаимодействие"
    ]
  },
  {
    "id": "men-019",
    "title": "Стоит ли нам начинать жить вместе?",
    "mode": "partner",
    "order": 21,
    "planned_sale": false,
    "indicators": [
      "s:суть_пары",
      "m:bottom",
      "w:bottom",
      "s:конфликты"
    ]
  },
  {
    "id": "men-020",
    "title": "Как может пройти знакомство с его семьёй?",
    "mode": "partner",
    "order": 22,
    "planned_sale": false,
    "indicators": [
      "m:top",
      "m:left",
      "w:center",
      "s:эмоциональное_взаимодействие"
    ]
  },
  {
    "id": "men-010",
    "title": "Сможем ли мы ужиться в повседневной жизни?",
    "mode": "partner",
    "order": 23,
    "planned_sale": false,
    "indicators": [
      "m:left",
      "w:left",
      "m:bottom",
      "w:bottom",
      "s:конфликты"
    ]
  },
  {
    "id": "men-022",
    "title": "Что нас ждёт в совместной поездке?",
    "mode": "partner",
    "order": 24,
    "planned_sale": false,
    "indicators": [
      "s:эмоциональные_качели",
      "m:left",
      "w:left",
      "mp:личный_месяц",
      "wp:личный_месяц"
    ]
  },
  {
    "id": "men-024",
    "title": "Куда на самом деле движутся наши отношения?",
    "mode": "partner",
    "order": 25,
    "planned_sale": false,
    "indicators": [
      "s:суть_пары",
      "s:конфликты",
      "s:притяжение",
      "mp:личный_год",
      "wp:личный_год"
    ]
  }
]
JSON;
    return json_decode($data,true,32,JSON_THROW_ON_ERROR);
}

// Explicit public sale allowlist. Absent marker = no public sales.
// Keep owner preview independent from this gate.
function momMenQuestionId(mixed $id): bool {
    return is_string($id)&&preg_match('/^men-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)===1;
}
function momMenSaleIds(): array {
    $file=__DIR__.'/moment-men-sales-enabled.json';
    if(!is_file($file)||is_link($file)||filesize($file)>4096)return [];
    $raw=file_get_contents($file);
    if(!is_string($raw))return [];
    $ids=json_decode($raw,true);
    if(!is_array($ids)||!array_is_list($ids)||count($ids)>25||count(array_unique(array_filter($ids,'is_string')))!==count($ids))return [];
    foreach($ids as $id)if(!momMenQuestionId($id))return [];
    return $ids;
}
function momMenQuestionEnabled(string $id): bool {
    return momMenQuestionId($id)&&in_array($id,momMenSaleIds(),true)&&is_file(__DIR__.'/intimacy-live-config.php');
}

function momMenQuestion(string $id): array {
    foreach(momMenQuestions() as $q) if($q['id']===$id) return $q;
    throw new InvalidArgumentException('MOMENT_MEN_QUESTION');
}

function momMenMessages(string $woman,string $man,string $asOf,string $id): array {
    $q=momMenQuestion($id);
    $a=momLoveMatrix($woman);
    $b=momLoveMatrix($man);
    $pair=momLovePair($a,$b);
    $labels=['left'=>'день рождения','top'=>'месяц рождения','right'=>'год рождения',
        'center'=>'центр личности','loveHeart'=>'точка любви','leftNear'=>'внутренняя точка слева',
        'rightNear'=>'внутренняя точка справа','tailFirst'=>'первая точка кармического хвоста',
        'tailSecond'=>'вторая точка кармического хвоста','bottom'=>'нижняя точка'];
    $groups=['m'=>$b,'w'=>$a,'s'=>$pair];
    $subjects=['m'=>'матрица мужчины','w'=>'матрица женщины','s'=>'совместимость пары',
        'mp'=>'личный период мужчины','wp'=>'личный период женщины'];
    $indicators=[];
    foreach($q['indicators'] as $i=>$key){
        [$group,$point]=explode(':',$key,2);
        if(!isset($groups[$group])){
            if($group==='mp') $groups[$group]=momLovePeriod($man,$asOf);
            elseif($group==='wp') $groups[$group]=momLovePeriod($woman,$asOf);
            else throw new RuntimeException('MOMENT_MEN_GROUP');
        }
        $value=$groups[$group][$point]??null;
        $max=in_array($group,['mp','wp'],true)?9:22;
        if(!is_int($value)||$value<1||$value>$max) throw new RuntimeException('MOMENT_MEN_INDICATOR');
        $indicators[]=['приоритет'=>$i+1,'источник'=>$subjects[$group],
            'показатель'=>$labels[$point]??str_replace('_',' ',$point),'число'=>$value];
    }
    $system=<<<'PROMPT'
Ты опытный нумеролог с глубоким пониманием человеческих отношений. Твоя задача — помочь женщине разобраться в её ситуации. Честно рассказывай о благоприятных и сложных моментах, которые следуют из сочетания переданных чисел. Объясняй смысл расчёта живым, понятным языком, обращаясь к женщине на «ты». Начинай сразу с ответа на заданный вопрос.
Сервер уже рассчитал показатели матриц и совместимости по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и, где необходимо, личных периодов по системе 1–9. Не пересчитывай их. Учитывай назначение каждой точки и значение её числа. Интерпретируй все переданные показатели по их старшинству: первый определяет основной вывод, второй раскрывает причины и детали, каждый следующий уточняет и дополняет предыдущие. Не меняй порядок важности. Вспомогательные личные периоды уточняют основной вывод, а не заменяют его.
Свободно интерпретируй сочетания чисел в контексте вопроса. Дай содержательный ответ именно на заданный вопрос. Раскрывай только те особенности отношений, причины поведения и возможные сценарии, которые непосредственно помогают на него ответить. Не превращай ответ в общий психологический портрет мужчины, женщины, пары или описание их жизни. Не придумывай факты о чувствах, поступках или будущем.
Два содержательных абзаца, ориентир 1000–1500 знаков. Без приветствий, заголовков, списков, длинных тире, двоеточий, упоминаний ИИ, чисел расчёта, энергий, арканов, названий точек и личных периодов. Верни только готовый клиентский ответ.
PROMPT;
    return [['role'=>'system','content'=>$system],
        ['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'показатели'=>$indicators],
            JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}

function momMenGenerate(string $woman,string $man,string $asOf,string $id): string {
    return niCloudCall(momMenMessages($woman,$man,$asOf,$id),2800,'google/gemini-3-flash-preview','momLoveValidate');
}


// Isolated owner experiment. Public purchases retain momMenGenerate unchanged.
function momMenOwnerMeetingMessages(string $woman,string $man,string $asOf): array {
    $messages=momMenMessages($woman,$man,$asOf,'men-006');
    $messages[0]['content']=<<<'OWNER_MEETING_PROMPT'
Ты опытный нумеролог с глубоким пониманием человеческих отношений. Твоя задача — помочь женщине разобраться, почему мужчина не предлагает ей встретиться. Учитывай его характер, совместимость с женщиной, текущий жизненный период, задачи, интересы и приоритеты.

Сервер уже рассчитал показатели матриц и совместимости по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и личных периодов по системе 1–9. Не пересчитывай их. Учитывай назначение каждой точки и значение её числа. Интерпретируй показатели в порядке их передачи, согласно полю «приоритет». Показатель с приоритетом 1 определяет основной вывод, показатель с приоритетом 2 раскрывает причины и детали, каждый следующий уточняет и дополняет предыдущие. Величина самого числа не определяет важность показателя. Рассматривай все показатели в сочетании друг с другом. Личные периоды уточняют основной вывод с учётом текущего этапа жизни мужчины.

Причины отсутствия инициативы могут быть совершенно разными: отсутствие желания встретиться, занятость работой и финансовыми вопросами, интерес к другой женщине, нежелание возвращаться к прошлому, стремление начать новую жизнь, сомнения в совместимости, страх отказа, гордость, ожидание инициативы от женщины, эмоциональная неготовность, потребность в свободе и уединении, отсутствие определённости в своих желаниях, потеря интереса, обида, нежелание брать на себя обязательства, удовлетворённость общением на расстоянии, другие жизненные приоритеты и обстоятельства. Самостоятельно определи причину по сочетанию переданных показателей. Не перечисляй причины ради полноты ответа. Не придумывай факты о чувствах, поступках или обстоятельствах жизни мужчины и не выдавай интерпретацию за достоверное знание его намерений.

Объясняй простым, живым и понятным языком, обращаясь к женщине на «ты». Не усложняй то, что можно объяснить просто. Дай содержательный ответ именно на заданный вопрос, а не общий психологический портрет мужчины или отношений.

Два содержательных абзаца, ориентир 1000–1500 знаков. Начинай сразу с ответа на вопрос. Без приветствий, заголовков, списков, длинных тире, двоеточий, упоминаний ИИ, чисел расчёта, энергий, арканов, названий точек и личных периодов. Верни только готовый клиентский ответ.
OWNER_MEETING_PROMPT;
    return $messages;
}
function momMenOwnerMeetingGenerate(string $woman,string $man,string $asOf): string {
    return niCloudCall(momMenOwnerMeetingMessages($woman,$man,$asOf),2800,'google/gemini-3-flash-preview','momLoveValidate');
}

// Owner-only revised calculations; original public functions remain intact.
function momMenOwnerRevisedMessages(string $woman,string $man,string $asOf,string $id): array {
    $q=momMenQuestion($id);
    $revised=json_decode('{"men-006":["mp:личный_год","mp:личный_месяц"],"men-008":["s:притяжение","s:эмоциональное_взаимодействие","wp:личный_месяц","mp:личный_месяц"],"men-001":["m:loveHeart","s:суть_пары","mp:личный_год"]}',true,32,JSON_THROW_ON_ERROR);
    if(!isset($revised[$id]))return momMenMessages($woman,$man,$asOf,$id);
    $q['indicators']=$revised[$id];
    $a=momLoveMatrix($woman);
    $b=momLoveMatrix($man);
    $pair=momLovePair($a,$b);
    $labels=['left'=>'день рождения','top'=>'месяц рождения','right'=>'год рождения',
        'center'=>'центр личности','loveHeart'=>'точка любви','leftNear'=>'внутренняя точка слева',
        'rightNear'=>'внутренняя точка справа','tailFirst'=>'первая точка кармического хвоста',
        'tailSecond'=>'вторая точка кармического хвоста','bottom'=>'нижняя точка'];
    $groups=['m'=>$b,'w'=>$a,'s'=>$pair];
    $subjects=['m'=>'матрица мужчины','w'=>'матрица женщины','s'=>'совместимость пары',
        'mp'=>'личный период мужчины','wp'=>'личный период женщины'];
    $indicators=[];
    foreach($q['indicators'] as $i=>$key){
        [$group,$point]=explode(':',$key,2);
        if(!isset($groups[$group])){
            if($group==='mp') $groups[$group]=momLovePeriod($man,$asOf);
            elseif($group==='wp') $groups[$group]=momLovePeriod($woman,$asOf);
            else throw new RuntimeException('MOMENT_MEN_GROUP');
        }
        $value=$groups[$group][$point]??null;
        $max=in_array($group,['mp','wp'],true)?9:22;
        if(!is_int($value)||$value<1||$value>$max) throw new RuntimeException('MOMENT_MEN_INDICATOR');
        $indicators[]=['приоритет'=>$i+1,'источник'=>$subjects[$group],
            'показатель'=>$labels[$point]??str_replace('_',' ',$point),'число'=>$value];
    }
    $system=<<<'PROMPT'
Ты опытный нумеролог с глубоким пониманием человеческих отношений. Твоя задача — помочь женщине разобраться в её ситуации. Честно рассказывай о благоприятных и сложных моментах, которые следуют из сочетания переданных чисел. Объясняй смысл расчёта живым, понятным языком, обращаясь к женщине на «ты». Начинай сразу с ответа на заданный вопрос.
Сервер уже рассчитал показатели матриц и совместимости по 22 арканам (8 Справедливость, 11 Сила, 22 Шут) и, где необходимо, личных периодов по системе 1–9. Не пересчитывай их. Учитывай назначение каждой точки и значение её числа. Интерпретируй показатели согласно полю «приоритет»: первый определяет основной вывод, второй раскрывает причины и детали, каждый следующий уточняет предыдущие. Величина числа не определяет важность показателя. Объедини значения в единый ответ на вопрос, не описывай показатели по отдельности.
Свободно интерпретируй сочетания чисел в контексте вопроса. Дай содержательный ответ именно на заданный вопрос. Раскрывай только те особенности отношений, причины поведения и возможные сценарии, которые непосредственно помогают на него ответить. Не превращай ответ в общий психологический портрет мужчины, женщины, пары или описание их жизни. Не придумывай факты о чувствах, поступках или будущем.
Два содержательных абзаца, ориентир 1000–1500 знаков. Без приветствий, заголовков, списков, длинных тире, двоеточий, упоминаний ИИ, чисел расчёта, энергий, арканов, названий точек и личных периодов. Верни только готовый клиентский ответ.
PROMPT;
    if($id==='men-006')$system.="\nОпредели причину отсутствия инициативы именно сейчас. Не считай желание встретиться установленным фактом. Объясняй просто и конкретно.";
    return [['role'=>'system','content'=>$system],
        ['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'показатели'=>$indicators],
            JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]];
}

function momMenOwnerRevisedGenerate(string $woman,string $man,string $asOf,string $id): string {
    return niCloudCall(momMenOwnerRevisedMessages($woman,$man,$asOf,$id),2800,'google/gemini-3-flash-preview','momLoveValidate');
}
