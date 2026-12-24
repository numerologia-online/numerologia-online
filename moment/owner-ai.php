<?php
declare(strict_types=1);
/* Owner-only demo for 300 Moment questions. No wallet, orders, other reports. */
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
function omReply(int $status,array $data): never {
    http_response_code($status);
    echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit;
}
function omDate(mixed $value): bool {
    if(!is_string($value)||!preg_match('/^(19|20)\d\d-\d\d-\d\d$/D',$value))return false;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    return $date instanceof DateTimeImmutable&&$date->format('Y-m-d')===$value;
}
try{
    $db=naDB();$account=naCurrent($db);
    if(!naTestOwner($account))omReply(403,['ok'=>false,'error'=>'OWNER_LOGIN_REQUIRED']);
    $catalog=json_decode((string)file_get_contents(__DIR__.'/questions.json'),true,20,JSON_THROW_ON_ERROR);
    if(!isset($catalog['questions'])||count($catalog['questions'])!==300)omReply(503,['ok'=>false,'error'=>'CATALOG_NOT_READY']);
    if($_SERVER['REQUEST_METHOD']==='GET')omReply(200,['ok'=>true,'owner'=>true,'question_count'=>300,'mode'=>'test_only']);
    if($_SERVER['REQUEST_METHOD']!=='POST')omReply(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
    if(!in_array((string)($_SERVER['HTTP_ORIGIN']??''),naAllowedOrigins(),true))
        omReply(403,['ok'=>false,'error'=>'ORIGIN_DENIED']);
    $raw=file_get_contents('php://input',false,null,0,2049);
    if(!is_string($raw)||strlen($raw)>2048)omReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $body=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($body))omReply(400,['ok'=>false,'error'=>'INVALID_REQUEST']);
    $id=$body['question_id']??null;
    if(!is_string($id)||!preg_match('/^[a-z]+-\d{3}$/D',$id))omReply(400,['ok'=>false,'error'=>'INVALID_QUESTION']);
    $q=null;foreach($catalog['questions'] as $item)if(($item['id']??null)===$id){$q=$item;break;}
    if(!$q)omReply(400,['ok'=>false,'error'=>'UNKNOWN_QUESTION']);
    $birth=$body['birth_date']??null;$other=$body['other_date']??null;
    if(!omDate($birth))omReply(400,['ok'=>false,'error'=>'BIRTH_DATE_REQUIRED']);
    if($q['mode']==='partner'&&!omDate($other))omReply(400,['ok'=>false,'error'=>'OTHER_DATE_REQUIRED']);
    if($other!==null&&$other!==''&&!omDate($other))omReply(400,['ok'=>false,'error'=>'INVALID_OTHER_DATE']);
    $moment=$body['moment']??null;
    if($moment!==null&&$moment!==''&&(!is_string($moment)||!preg_match('/^\d{4}-\d\d-\d\dT(?:[01]\d|2[0-3]):[0-5]\d$/D',$moment)))
        omReply(400,['ok'=>false,'error'=>'INVALID_MOMENT']);
    if(($q['category']??null)==='dates'){
        if(!is_string($moment)||!omDate(substr($moment,0,10)))omReply(400,['ok'=>false,'error'=>'EVENT_DATE_REQUIRED']);
        $asOf=substr($moment,0,10);
        if($birth>$asOf||($id==='dates-001'&&(!omDate($other)||$other>$asOf)))omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Samara')))->format('Y-m-d');
        if($asOf<$today||$birth>$today||($other!==null&&$other!==''&&$other>$today))omReply(400,['ok'=>false,'error'=>'INVALID_DATE']);
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-work25.php';
        $goodSets=[[1,3,6,8],[1,7],[4,8],[2,8],[5,7],[2,6],[1,3],[1,8],[1,8],[4,9],[1,6],[2,3],[2,6],[4,8],[4,8],[5,7],[1,4],[3,6],[6,9],[2,8],[1,3],[1,8],[1,7],[1,4],[4,7]];
        $badSets=[[5,7,9],[5,9],[5,9],[5,7],[4,9],[5,9],[2,7],[5,9],[2,9],[5,6],[3,5],[1,8],[5,7],[3,5],[3,5],[3,9],[5,9],[7,9],[1,8],[1,9],[4,5],[2,7],[5,9],[3,5],[5,9]];
        $index=(int)substr($id,-3)-1;
        if(!isset($goodSets[$index],$badSets[$index]))throw new RuntimeException('DATE_THEME');
        $first=new DateTimeImmutable(substr($asOf,0,7).'-01',new DateTimeZone('Europe/Samara'));
        $days=[];
        for($d=$first;$d->format('Y-m')===$first->format('Y-m');$d=$d->modify('+1 day')){
            $status='past';
            if($d->format('Y-m-d')>=$today){
                $iso=$d->format('Y-m-d');
                $personal=momWorkPeriods($birth,$iso)['day'];
                $general=momLoveR9(array_sum(array_map('intval',str_split($d->format('Ymd')))));
                $status=in_array($personal,$goodSets[$index],true)&&in_array($general,$goodSets[$index],true)?'good':(in_array($personal,$badSets[$index],true)&&in_array($general,$badSets[$index],true)?'bad':'neutral');
                if($id==='dates-001'){
                    $nums=[momWorkPeriods($birth,$d->format('Y-m-d'))['day'],momWorkPeriods($other,$d->format('Y-m-d'))['day'],momLoveR9(array_sum(array_map('intval',str_split($d->format('Ymd')))))];
                    $good=count(array_intersect($nums,[1,3,6,8]));
                    $bad=count(array_intersect($nums,[5,7,9]));
                    $status=$good===3?'good':($bad===3?'bad':'neutral');
                }
            }
            $days[]=['day'=>(int)$d->format('j'),'weekday'=>(int)$d->format('N'),'status'=>$status];
        }
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'local','question_id'=>$id,'month'=>$first->format('Y-m'),'days'=>$days]);

    }
    if(($q['category']??null)==='men'&&($q['mode']??null)==='partner'){
        // Keep the existing owner and origin checks above. Only the Love category changes provider.
        if($moment!==null&&$moment!==''&&!omDate(substr($moment,0,10)))
            omReply(400,['ok'=>false,'error'=>'INVALID_MOMENT']);
        $asOf=$moment!==null&&$moment!==''?substr($moment,0,10):(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        if($birth>$asOf||$other>$asOf)omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        if(function_exists('set_time_limit'))@set_time_limit(125);
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-men25.php';
        $answer=momMenGenerate($birth,$other,$asOf,$id);
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview',
          'question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
    }
    if(($q['category']??null)==='family'&&($q['mode']??null)==='partner'){
        // Keep the existing owner and origin checks above. Only the Love category changes provider.
        if($moment!==null&&$moment!==''&&!omDate(substr($moment,0,10)))
            omReply(400,['ok'=>false,'error'=>'INVALID_MOMENT']);
        $asOf=$moment!==null&&$moment!==''?substr($moment,0,10):(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        if($birth>$asOf||$other>$asOf)omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        if(function_exists('set_time_limit'))@set_time_limit(125);
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-family25.php';
        $answer=momFamilyGenerate($birth,$other,$asOf,$id);
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview',
          'question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
    }
    if(($q['category']??null)==='love'&&($q['mode']??null)==='partner'){
        // Keep the existing owner and origin checks above. Only the Love category changes provider.
        if($moment!==null&&$moment!==''&&!omDate(substr($moment,0,10)))
            omReply(400,['ok'=>false,'error'=>'INVALID_MOMENT']);
        $asOf=$moment!==null&&$moment!==''?substr($moment,0,10):(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        if($birth>$asOf||$other>$asOf)omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        if(function_exists('set_time_limit'))@set_time_limit(125);
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love001.php';
        $answer=momLoveGenerate($birth,$other,$asOf,$id,(string)$q['title']);
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview',
          'question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
    }
    // Shared birthday-based period selection, exclusively for the 2027 questions.
    $year2027Guides=static function($bm,$bd,$guides){
        $start=new DateTimeImmutable('2027-01-01');
        $end=new DateTimeImmutable('2028-01-01');
        $transition=$start->setDate(2027,$bm,min($bd,cal_days_in_month(CAL_GREGORIAN,$bm,2027)));
        $previous=momLoveR9($bd+$bm+10);
        $next=momLoveR9($bd+$bm+11);
        $parts=[];
        if($transition >= $start->modify('+3 months')){
            $parts[]=['число'=>$previous,'с'=>$start->format('Y-m-d'),'по'=>$transition->modify('-1 day')->format('Y-m-d'),'дней'=>(int)$start->diff($transition)->days,'трактовка'=>$guides[$previous]];
        }
        if($transition <= $end->modify('-3 months')){
            $parts[]=['число'=>$next,'с'=>$transition->format('Y-m-d'),'по'=>$end->modify('-1 day')->format('Y-m-d'),'дней'=>(int)$transition->diff($end)->days,'трактовка'=>$guides[$next]];
        }
        $max=max(array_column($parts,'дней'));
        foreach($parts as &$part)$part['приоритет']=count($parts)===1||$max-$part['дней']<=7?'основной':'дополнительный';
        unset($part);
        return $parts;
    };
    if($id==='yesno-006'){
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love001.php';
        if($birth>(new DateTimeImmutable('today'))->format('Y-m-d'))omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        [$by,$bm,$bd]=momLoveDate($birth);
        $guides=[
            1=>'Начало нового девятилетнего цикла требует принципиально нового подхода. Не повторяй способы, которые уже не сработали. Прошлые попытки не поражение, а опыт: ты узнала, какие пути тебе не подходят. Подумай, какой результат хочешь получить и какой путь комфортен именно тебе. Если пробовала строгие диеты, но не обычное сбалансированное регулярное питание, попробуй его; если не пробовала приятную физическую активность, найди её. Новизна обязательна именно как начало цикла, но не означает рискованные эксперименты.',
            2=>'Объединись с равными, кто находится в той же точке пути, а не только с теми, кто уже давно в спорте или достиг желаемой формы. Найди подругу или сообщество с похожими целями и трудностями. Вместе придумывайте удобные способы, планируйте питание, гуляйте, поддерживайте друг друга, делитесь опытом. Не соревнуйтесь и не сравнивайте тела. Главное не двигаться в одиночку.',
            3=>'Меньше говори, больше делай. Желание громко объявлять о планах, хвастаться ещё не достигнутой фигурой и обсуждать будущие успехи может подменять реальные действия. Сохрани намерение при себе, спокойно меняй ежедневные привычки, например гуляй, занимайся приятной активностью, пересмотри привычку есть сладкое. Только когда появится результат, расскажи о достижениях. Не запрещай обращаться за поддержкой или медицинской помощью.',
            4=>'Создай собственную систему вместо чужого плана. Если готовые расписания, меню и строгие программы не помогали, не пытайся снова подстроить жизнь под них. Подстрой план под свой график, бюджет, вкусы, возможности и состояние здоровья. Упрости приготовление еды, выбери удобное время активности. Система должна быть твоей, реалистичной и устойчивой, а не идеальной на бумаге.',
            5=>'Реши, что каждый день делаешь что-то полезное для своей цели, но необязательно одно и то же. Сегодня прогулка или полезное блюдо, завтра танцы, послезавтра другая приятная активность. Позволь себе разнообразие, пусть будет интересно и нескучно. Не загоняй себя в жёсткие рамки. Сохраняй верность цели, а не единственному методу; не меняй методы на опасные крайности.',
            6=>'Сначала здоровье, потом лишний вес. Худей через здоровье, а не ценой здоровья. Начни с заботы о теле, восстановления сил, сна, полноценного питания, при необходимости обратись к врачу. Не изнуряй себя диетами и тренировками. Делай это исключительно ради себя любимой, не ради мужчины, чужого восхищения или желания кому-то что-то доказать. Получай удовольствие от заботы о себе, приятного движения и восстановления, а не только от цифры на весах.',
            7=>'Год может быть наполнен сомнениями. Выбирай очень маленькие, посильные шаги: десять минут прогулки, небольшое изменение привычки, простые упражнения. Не требуй быстрого результата, реже вставай на весы, не пересматривай весь путь после каждого дня. Не создавай лишних поводов сомневаться. Оценивай регулярность действий, самочувствие и постепенный прогресс, не бесконечно анализируй методы.',
            8=>'Используй разумные финансовые вложения как дополнительную мотивацию. Бесплатные планы легко отложить; оплаченный абонемент, занятия с тренером или индивидуальное меню от квалифицированного специалиста могут помочь соблюдать обязательства и не бросать. Не трать большие суммы, не бери кредит, не покупай сомнительные курсы и препараты. Выбирай доступную полезную услугу, а не наказание за потраченные деньги; здоровье важнее невозвратных расходов.',
            9=>'Перестань заедать прошлое и заниматься самоедством. Завершается девятилетний цикл: начни не с новых ограничений и обязательств, а с освобождения от старых обид, сожалений, несбывшихся ожиданий и привычки обвинять себя. Если еда служит утешением после неприятных воспоминаний или внутренней критики, замечай это без стыда и ищи другие способы справляться с переживаниями. Не превращай похудение в наказание за прошлое. Тебе необходимо перестать не только переедать, но и заниматься самоедством. Раскрой эту мысль ярко и глубоко, через внутреннее спокойствие, прекращение самокритики и отпускание того, что себя изжило. При необходимости предложи психологическую поддержку. Не утверждай, что у человека обязательно есть эмоциональное переедание.'
        ];
        $messages=[['role'=>'system','content'=>'Ты мудрый нумеролог на личной консультации. Ответь на вопрос как похудеть и привести себя в форму в 2027 году в рамках авторской нумерологической системы. Используй только переданные авторские трактовки личных периодов и общей двойки 2027 года. Если передан один период, раскрывай только его. Если два, раскрой оба хронологически, обозначь дату перехода обычными словами, удели больше внимания основному, при равном приоритете раскрой оба сопоставимо. Не смешивай стратегии. Начинай с индивидуального прямого вывода. Два глубоких содержательных абзаца: вывод и объяснение, затем конкретные действия. Обращайся на ты. Тон тёплый, спокойный, искренний. Используй богатую естественную русскую речь, мудрые жизненные наблюдения, выразительные речевые обороты, тонкие метафоры и неожиданные логичные выводы. Найди одну или две запоминающиеся мысли, раскрывающие проблему с новой стороны. Не превращай текст в набор афоризмов или абстрактную философию. Не повторяй мысли. Без канцеляризмов, приветствий, длинных тире, портрета личности, номеров расчёта, слов энергия и ИИ. Не придумывай фактов биографии, не диагностируй по дате рождения, не обещай снижения веса. Не советуй голодание, жёсткие ограничения, препараты, изнурительные нагрузки или похудение при противопоказаниях. Здоровье важнее веса; рекомендации только общие, при медицинских вопросах направляй к врачу.'],['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'личные_периоды_2027'=>$year2027Guides($bm,$bd,$guides)],JSON_UNESCAPED_UNICODE)]];
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
        header('X-Numi-Moment-AI: gemini');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','model'=>'google/gemini-3-flash-preview','question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
    }
    if(in_array($id,['yesno-002','yesno-003'],true)){
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love001.php';
        if($birth>(new DateTimeImmutable('today'))->format('Y-m-d'))omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        [$by,$bm,$bd]=momLoveDate($birth);
        $guides=$id==='yesno-002'?[1=>'Выбирай спокойного, скромного мужчину, который не стремится доминировать или решать за тебя, способен поддерживать твои идеи и стать надёжной правой рукой. Не путай отсутствие демонстративного лидерства со слабостью. Дай шанс тому, кто помогает тебе реализовывать собственные цели.',
2=>'Выбирай душой, а не глазами. Присмотрись к нынешнему окружению, к мужчине, с которым легко говорить часами. Не отбрасывай его из-за внешности, статуса, машины или дохода. Душевная близость важнее внешних атрибутов; учитывай также уважение и поступки.',
3=>'Ищи за пределами привычного окружения: новые мероприятия, приглашения, профессиональные и культурные среды. Мужчина может отличаться происхождением, верой или образом жизни. Не ограничивай поиск знакомыми местами.',
4=>'Обрати внимание на практичного мужчину, который предпочитает полезную помощь эффектным жестам. Например, предлагает решить бытовую проблему вместо дорогого букета. Отличай рассудительную экономность и готовность вкладываться в семью от настоящей скупости. Не требуй мгновенной страсти.',
5=>'Дай шанс мужчине вне привычного типажа и жёстких критериев возраста, статуса, профессии или сообщества. Не подгоняй человека под собственное подобие. Сохраняй требования уважения, безопасности и совместимости.',
6=>'Не следуй исключительно силе собственных чувств. Не добивайся равнодушного мужчины, не заслуживай расположение заботой и подарками. Смотри на реальные встречные действия, приглашения, инициативу. Дай шанс тому, с кем приятно общаться, даже если сильных чувств пока нет.',
7=>'Выбирай интеллектуально интересного мужчину, который думает, строит планы и действует. Он может переживать трудности, но должен хотеть двигаться дальше. Не становись спасателем человека, поглощённого страданиями. Ищи собеседника, помогающего увидеть следующий шаг.',
8=>'Выбирай равного по материальным возможностям и амбициям, включая семейные цели. Не ищи спасителя от долгов и не бери партнёра на содержание. Если есть материальный интерес, честно признавай его. Равный союз позволяет развиваться вместе.',
9=>'Выбирай принципиально новую историю, не возвращайся к бывшим и не повторяй разрушительные модели. Ищи мужчину, отличающегося поведением и отношением к тебе. Не считай совпадение имени или даты рождения доказательством опасности; оцени реальные поступки.']:[1=>'Не доводи самостоятельность до отрицания потребности в близости. Позволяй другому участвовать в твоей жизни, принимай помощь, не требуй от партнёра превосходства. Не обязательно идти за мужчиной: можно идти рядом.',
2=>'Не обесценивай уже существующую душевную близость из-за отсутствия романтической формы. Удели внимание людям, с которыми хорошо, дай дружбе возможность перерасти во взаимные отношения. Не оценивай каждое общение только по образу идеального мужчины.',
3=>'Измени привычные маршруты и обстоятельства повседневности. Если вокруг одни и те же люди, создай возможности для новых знакомств: мероприятия, приглашения, новые сообщества. Не обязательно искать мужчину на каждом шагу.',
4=>'Пересмотри ожидания от начала отношений. Не отвергай приятное общение из-за отсутствия фейерверка, дорогих подарков или мгновенной страсти. Дай близости развиваться постепенно, оценивай надёжность и полезные поступки, не оправдывая скупость.',
5=>'Пересмотри собственные жёсткие рамки выбора, особенно если прежние критерии годами не дают результата. Допусти непривычный сценарий, не отказываясь от важных границ. Не ограничивай возможность близости заранее придуманным образом.',
6=>'Освободи внимание от односторонней привязанности. Не путай спасательство, ожидание и страдания с любовью. Не заслуживай расположение равнодушного человека; учись принимать встречную заботу и инициативу. Не соглашайся на нежелательные отношения.',
7=>'Не замыкайся в переживаниях и не объединяйся с людьми исключительно на почве несчастий. Ищи общение, пробуждающее интерес к жизни, новые мысли и планы. Не бери ответственность за чужое восстановление. Общие трудности не мешают близости, если оба готовы двигаться вперёд.',
8=>'Не воспринимай отношения как социальный лифт или возможность спасти другого. Не отбрасывай достойного равного мужчину из-за отсутствия материального превосходства. Строй взаимность, самостоятельность и общие цели, честно признавай материальные интересы.',
9=>'Освободи место для новых отношений: прекрати ненужные эмоциональные связи с бывшими, бесконечные разговоры, надежды и возвращения к обидам. Не переноси прошлый опыт на каждого нового мужчину. Выбирай новый способ строить близость.'];
        $focus=$id==='yesno-002'?'Раскрой, какого мужчину искать, как его распознать и кому дать шанс.':'Раскрой, что изменить в поведении, привычках и отношении к людям, чтобы создать место для взаимной близости. Не превращай ответ в психологическую консультацию о любви к себе.';
        $messages=[['role'=>'system','content'=>'Ты мудрый нумеролог на личной консультации. Используй только переданные авторские трактовки личных периодов. Если передан один период, раскрывай только его, не упоминай исключённый период. Если переданы два, раскрой оба в хронологическом порядке, обозначь дату перехода обычными словами, удели больше внимания основному периоду, а при равном приоритете раскрой оба сопоставимо. Не смешивай разные стратегии в одну.  Общая тема 2027 года: партнёрство и встречное движение двух людей, а не гарантированная встреча. '.$focus.' Начинай с индивидуального прямого ответа. Два глубоких содержательных абзаца: вывод и объяснение, затем конкретные действия. Обращайся на ты. Используй богатую естественную русскую речь, мудрые жизненные наблюдения, выразительные обороты, тонкие метафоры и неожиданные логичные выводы. Найди одну или две запоминающиеся мысли, раскрывающие проблему с новой стороны. Не превращай текст в набор афоризмов или абстрактную философию. Не повторяй мысли. Без канцеляризмов, приветствий, длинных тире, портрета личности, номеров расчёта, слов энергия и ИИ. Не придумывай фактов биографии, не обещай встречу или счастье, уважай взаимность и личные границы.'],['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'личные_периоды_2027'=>$year2027Guides($bm,$bd,$guides)],JSON_UNESCAPED_UNICODE)]];
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','question_id'=>$id,'answer'=>$answer]);
    }
    if($id==='yesno-001'){
        require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love001.php';
        if($birth>(new DateTimeImmutable('today'))->format('Y-m-d'))omReply(400,['ok'=>false,'error'=>'INVALID_BIRTH_DATE']);
        [$by,$bm,$bd]=momLoveDate($birth);
        $guides=[
          1=>'Перестань быть единственным человеком, на котором всё держится. Если ты работаешь за других, а долги растут, незаменимость не приносит финансовой выгоды. Ищи другую работу с ясными обязанностями и достойной оплатой, не увольняясь без альтернативы. В бизнесе оцени нагрузку, делегирование и прибыль. Если доход уже растёт и долги сокращаются, сохраняй работающую стратегию.',
          2=>'Ищи возможности среди людей, которые сейчас рядом: родные, друзья, соседи, нынешние коллеги. Не отвергай автоматически их предложения работы, подработки, рекомендации и знакомства с клиентами. Открыто сообщи, что ищешь заработок. Помощь должна вести к собственному доходу, а не перекладыванию долгов на близких.',
          3=>'Твои деньги находятся у тебя во рту: продажи, консультации, переговоры, посредничество, обучение, презентация услуг. На фоне сомнений и нерешительности 2027 года способность первой заговорить, предложить услугу и назвать цену становится преимуществом. Если уже работаешь в продажах, не бросай направление из-за временного спада: проверь новые способы привлечения клиентов. Не жди, пока тебя заметят, монетизируй знания и умение объяснять.',
          4=>'Перестань финансировать жизнь, которая больше не по карману. Проверь аренду, автомобиль, ремонт в долг, убыточный бизнес, подписки и мелкие регулярные расходы. Не воспринимай временное снижение уровня потребления как поражение. Приведи расходы в соответствие с доходом; остановка роста задолженности уже важный результат.',
          5=>'Нужен второй регулярный источник дохода, а не очередная великая бизнес-идея или новые вложения в неокупаемую рекламу. Сохрани имеющийся стабильный заработок, даже если работа не мечта. Найди совместительство, заказы, частичную занятость или услугу на основе существующего навыка без крупных вложений. Даже небольшие регулярные деньги уменьшают дефицит. Не жди одного большого успеха.',
          6=>'Возобнови контакты с людьми из прошлого, а не только с нынешним окружением: бывшие работодатели, коллеги, клиенты, партнёры, старые знакомые. Напиши им сама, предложи услуги, спроси о работе. Возвращение к прежнему работодателю не обязательно шаг назад. Старые связи могут стать основой долгосрочного сотрудничества.',
          7=>'Перестань готовиться к тому, что давно пора сделать. Сомнения и бесконечная подготовка могут стать оправданием бездействия. Не бросай работу и не рискуй финансовой подушкой: параллельно отправь резюме, размести объявление, предложи услугу, найди первого клиента, проверь идею без крупных затрат. Не жди полной уверенности; она формируется через опыт.',
          8=>'Перестань бороться с теми, с кем давно пора договориться. Проверь, не мешают ли гордость, обида и желание доказать правоту переговорам с кредиторами, работодателями и клиентами. Обсуди реструктуризацию, график платежей, оплату труда, стоимость услуг и взаимовыгодные условия. Не соглашайся на заведомо невыгодные условия. Цель не победа в споре, а улучшение финансов.',
          9=>'Перестань спасать то, что разрушает благополучие: убыточный бизнес, чужие обязательства, проекты, в которые уже вложено много денег. Не продолжай финансирование только из-за прошлых затрат. Особенно опасно вовлекать родственников и партнёров в спасение неокупаемого дела. Прекращай необязательные убытки законным способом, не отказываясь от исполнения обязательств и законного взыскания долгов.'
        ];
        $messages=[['role'=>'system','content'=>'Ты нумерологический сервис. Ответь на вопрос как избавиться от долгов в 2027 году по авторской трактовке переданного личного периода и общего числа 2 через 11: сомнения, риск упорно повторять неработающие действия. Используй только переданные авторские трактовки. Если передан один период, раскрывай только его, не упоминай исключённый период. Если переданы два, раскрой оба в хронологическом порядке, обозначь дату перехода обычными словами, удели больше внимания основному периоду, а при равном приоритете раскрой оба сопоставимо. Не смешивай разные стратегии в одну.  Два содержательных абзаца: сначала конкретный вывод и объяснение, затем практические действия. Пиши прямо, понятно и глубоко, обращаясь на ты. Твой тон тёплый, спокойный и искренний, как у мудрого нумеролога на личной консультации. Используй богатую, естественную русскую речь, выразительные речевые обороты, точные жизненные наблюдения и неожиданные, но логичные выводы из авторской трактовки. Найди одну или две ёмкие мысли, которые помогают увидеть знакомую проблему с новой стороны. Уместны тонкие метафоры, контрасты и запоминающиеся формулировки, если они раскрывают конкретный смысл, а не заменяют его. Не превращай текст в набор афоризмов. Начинай с индивидуального вывода по личному периоду, а не с общего описания 2027 года. Не называй числа расчёта. Избегай канцеляризмов, финансового жаргона, отвлечённой философии, воды, приветствий, портрета личности, длинных тире, слов энергия и ИИ. Не утверждай, что знаешь причину долгов или реальные обстоятельства. Не обещай гарантированного погашения, не советуй новые кредиты или риск последними деньгами.'],['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'личные_периоды_2027'=>$year2027Guides($bm,$bd,$guides)],JSON_UNESCAPED_UNICODE)]];
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
        omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudru','question_id'=>$id,'answer'=>$answer]);
    }
    $configPath=dirname(__DIR__,3).'/private/numi-moment-groq/config.local.php';
    if(!is_file($configPath))omReply(503,['ok'=>false,'error'=>'GROQ_CONFIG_NOT_READY']);
    $config=require $configPath;$key=is_array($config)?($config['groq_api_key']??null):null;
    if(!is_string($key)||!str_starts_with($key,'gsk_'))omReply(503,['ok'=>false,'error'=>'GROQ_CONFIG_NOT_READY']);
    // Connect only the authenticated owner's 300-question test to the separate
    // Cloudflare Worker. The original Groq key never leaves the REG.RU server.
    $proof=hash_hmac('sha256','numi-moment-cloudflare-bridge-v1',$key);
    $payload=[
      'question_id'=>$id,
      'title'=>(string)$q['title'],
      'birth_date'=>$birth,
      'other_date'=>(is_string($other)&&$other!=='')?$other:null,
      'moment'=>(is_string($moment)&&$moment!=='')?$moment:null
    ];
    $encoded=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $worker='https://numerologia-300-ai.tankraft431.workers.dev/v1/owner-preview';
    $curl=curl_init($worker);
    if($curl===false)omReply(503,['ok'=>false,'error'=>'WORKER_CONNECT_FAILED']);
    curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,
      CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>85,
      CURLOPT_MAXREDIRS=>0,CURLOPT_HTTPHEADER=>[
        'Content-Type: application/json','Accept: application/json',
        'X-Numi-Moment-Proof: '.$proof,
        'User-Agent: NumiMomentOwnerPreview/2.0'
      ],CURLOPT_POSTFIELDS=>$encoded]);
    $response=curl_exec($curl);
    $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    $curlError=curl_errno($curl);
    curl_close($curl);
    if(!is_string($response)||$status!==200||strlen($response)>40000){
      error_log('MOMENT_WORKERS_AI_STATUS:'.($status?:'network').';curl:'.$curlError);
      omReply(503,['ok'=>false,'error'=>'WORKER_MODEL_UNAVAILABLE']);
    }
    $parsed=json_decode($response,true,20,JSON_THROW_ON_ERROR);
    $answer=is_array($parsed)?($parsed['answer']??null):null;
    if(($parsed['ok']??false)!==true||!is_string($answer)||mb_strlen(trim($answer))<70||mb_strlen($answer)>5000)
      omReply(503,['ok'=>false,'error'=>'WORKER_MODEL_OUTPUT_NOT_READY']);
    $answer=str_replace('—',':',trim($answer));
    header('X-Numi-Moment-AI: cloudflare');
    omReply(200,['ok'=>true,'test'=>true,'provider'=>'cloudflare',
      'question_id'=>$id,'question'=>$q['title'],'answer'=>$answer]);
}catch(Throwable $e){
    error_log('MOMENT_OWNER_PREVIEW:'.get_class($e));
    omReply(503,['ok'=>false,'error'=>'TEMPORARILY_UNAVAILABLE']);
}
