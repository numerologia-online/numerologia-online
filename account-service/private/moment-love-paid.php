<?php
declare(strict_types=1);
// Only the published Love category. Private immutable cache, never a public answer bank.
function mom2027Id(mixed $id): bool {return in_array($id,['yesno-001','yesno-002','yesno-003','yesno-006'],true);}
function mom2027Title(string $id): ?string {return ['yesno-001'=>'Как избавиться от долгов в 2027 году?','yesno-002'=>'Как встретить свою любовь в 2027 году?','yesno-003'=>'Как выйти из одиночества в 2027 году?','yesno-006'=>'Как похудеть и привести себя в форму в 2027 году?'][$id]??null;}
function mom2027Generate(string $id,string $birth,string $title): string {
$q=['title'=>$title];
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
        require_once __DIR__.'/moment-love001.php';
        if($birth>(new DateTimeImmutable('today'))->format('Y-m-d'))throw new InvalidArgumentException('INVALID_BIRTH_DATE');
        [$by,$bm,$bd]=momLoveDate($birth);
        $guides=[
            1=>'Начало нового девятилетнего цикла требует принципиально нового подхода. Не возвращайся к способам, которые уже неоднократно не сработали. Например, если женщина снова и снова садится на строгую диету, срывается или не удерживает результат, одиннадцатая попытка той же диеты вряд ли решит проблему. Важно остановиться и пересмотреть сам подход, а не обвинять себя в недостатке силы воли. Вместо очередных жёстких ограничений обрати внимание на регулярное полноценное питание, постепенное изменение повседневных привычек и комфортную физическую активность. Это пример, а не утверждение о прошлом конкретной женщины: используй условные формулировки, если её опыт неизвестен. Новое начало не означает рискованные эксперименты.',
            2=>'Объединись с равными, кто находится в той же точке пути, а не только с теми, кто уже давно в спорте или достиг желаемой формы. Найди подругу или сообщество с похожими целями и трудностями. Вместе придумывайте удобные способы, планируйте питание, гуляйте, поддерживайте друг друга, делитесь опытом. Не соревнуйтесь и не сравнивайте тела. Главное не двигаться в одиночку.',
            3=>'Меньше говори, больше делай. Желание громко объявлять о планах, хвастаться ещё не достигнутой фигурой и обсуждать будущие успехи может подменять реальные действия. Сохрани намерение при себе, спокойно меняй ежедневные привычки, например гуляй, занимайся приятной активностью, пересмотри привычку есть сладкое. Только когда появится результат, расскажи о достижениях. Не запрещай обращаться за поддержкой или медицинской помощью.',
            4=>'Создай собственную систему вместо чужого плана. Если готовые расписания, меню и строгие программы не помогали, не пытайся снова подстроить жизнь под них. Подстрой план под свой график, бюджет, вкусы, возможности и состояние здоровья. Упрости приготовление еды, выбери удобное время активности. Система должна быть твоей, реалистичной и устойчивой, а не идеальной на бумаге.',
            5=>'Реши, что каждый день делаешь что-то полезное для своей цели, но необязательно одно и то же. Сегодня прогулка или полезное блюдо, завтра танцы, послезавтра другая приятная активность. Позволь себе разнообразие, пусть будет интересно и нескучно. Не загоняй себя в жёсткие рамки. Сохраняй верность цели, а не единственному методу; не меняй методы на опасные крайности.',
            6=>'Сначала здоровье, потом лишний вес. Худей через здоровье, а не ценой здоровья. Начни с заботы о теле, восстановления сил, сна, полноценного питания, при необходимости обратись к врачу. Не изнуряй себя диетами и тренировками. Делай это исключительно ради себя любимой, не ради мужчины, чужого восхищения или желания кому-то что-то доказать. Получай удовольствие от заботы о себе, приятного движения и восстановления, а не только от цифры на весах.',
            7=>'Год может быть наполнен сомнениями. Выбирай очень маленькие, посильные шаги: десять минут прогулки, небольшое изменение привычки, простые упражнения. Не требуй быстрого результата, реже вставай на весы, не пересматривай весь путь после каждого дня. Не создавай лишних поводов сомневаться. Оценивай регулярность действий, самочувствие и постепенный прогресс, не бесконечно анализируй методы.',
            8=>'Используй разумные финансовые вложения как дополнительную мотивацию. Бесплатные планы легко отложить; оплаченный абонемент, занятия с тренером или индивидуальное меню от квалифицированного специалиста могут помочь соблюдать обязательства и не бросать. Не трать большие суммы, не бери кредит, не покупай сомнительные курсы и препараты. Выбирай доступную полезную услугу, а не наказание за потраченные деньги; здоровье важнее невозвратных расходов.',
            9=>'Перестань заедать прошлое и заниматься самоедством. Завершается девятилетний цикл: начни не с новых ограничений и обязательств, а с освобождения от старых обид, сожалений, несбывшихся ожиданий и привычки обвинять себя. Если еда служит утешением после неприятных воспоминаний или внутренней критики, замечай это без стыда и ищи другие способы справляться с переживаниями. Не превращай похудение в наказание за прошлое. Тебе необходимо перестать не только переедать, но и заниматься самоедством. Раскрой эту мысль ярко и глубоко, через внутреннее спокойствие, прекращение самокритики и отпускание того, что себя изжило. При необходимости предложи психологическую поддержку. Не утверждай, что у человека обязательно есть эмоциональное переедание.'
        ];
        $messages=[['role'=>'system','content'=>'Ты мудрый нумеролог на личной консультации. Ответь на вопрос как похудеть и привести себя в форму в 2027 году в рамках авторской нумерологической системы. Используй только переданные авторские трактовки личных периодов и общей двойки 2027 года. Если передан один период, раскрывай только его. Если два, раскрой оба хронологически, обозначь дату перехода обычными словами, удели больше внимания основному, при равном приоритете раскрой оба сопоставимо. Не смешивай стратегии. Начинай с индивидуального прямого вывода. Дай прямой конкретный ответ: что делать, почему и когда. Каждую главную авторскую мысль раскрывай через три элемента: категоричный вывод, понятный жизненный пример и конкретное действие. Не оставляй общие формулировки без объяснений. Практические рекомендации органично вплетай в трактовку каждого периода. Ровно два содержательных абзаца, всего до 1500 символов с пробелами. Без отдельных блоков советов, заголовков, списков и повторов. Обращайся на ты. Живая литературная речь, одна уместная запоминающаяся мысль, без вычурных метафор и абстрактной философии. Без канцеляризмов, приветствий, длинных тире, портрета личности, номеров расчёта, слов энергия и ИИ. Не придумывай фактов биографии, не диагностируй по дате рождения, не обещай снижения веса. Не советуй голодание, жёсткие ограничения, препараты, изнурительные нагрузки или похудение при противопоказаниях. Здоровье важнее веса; рекомендации только общие, при медицинских вопросах направляй к врачу.'],['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'личные_периоды_2027'=>$year2027Guides($bm,$bd,$guides)],JSON_UNESCAPED_UNICODE)]];
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
        return $answer;
    }
    if(in_array($id,['yesno-002','yesno-003'],true)){
        require_once __DIR__.'/moment-love001.php';
        if($birth>(new DateTimeImmutable('today'))->format('Y-m-d'))throw new InvalidArgumentException('INVALID_BIRTH_DATE');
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
        $messages=[['role'=>'system','content'=>$id==='yesno-002'?'Ты нумерологический сервис. Ответь на вопрос как встретить свою любовь в 2027 году по авторской трактовке переданного личного периода и общей теме 2027 года: партнёрство и встречное движение двух людей, а не гарантированная встреча. Используй только переданные авторские трактовки. Если передан один период, раскрывай только его, не упоминай исключённый период. Если переданы два, раскрой оба в хронологическом порядке, обозначь точную дату перехода обычными словами, удели больше внимания основному периоду, а при равном приоритете раскрой оба сопоставимо. Не смешивай разные стратегии в одну. Два содержательных абзаца, ориентир до 1500 символов: сначала конкретный вывод, какого мужчину искать и как его распознать, затем практические действия, где и как знакомиться, кому дать шанс и чего избегать. Встраивай рекомендации непосредственно в эти два абзаца, без заголовков, списков, маркеров и отдельного блока шагов. Пиши прямо, понятно и глубоко, обращаясь на ты. Твой тон тёплый, спокойный и искренний, как у мудрого нумеролога на личной консультации. Используй богатую, естественную русскую речь, выразительные речевые обороты, точные жизненные наблюдения и неожиданные, но логичные выводы из авторской трактовки. Найди одну или две ёмкие мысли, которые помогают увидеть знакомую проблему с новой стороны. Уместны тонкие метафоры, контрасты и запоминающиеся формулировки, если они раскрывают конкретный смысл, а не заменяют его. Не превращай текст в набор афоризмов. Начинай с индивидуального вывода по личному периоду, а не с общего описания 2027 года. Не называй числа расчёта. Избегай канцеляризмов, отвлечённой философии, воды, приветствий, портрета личности, длинных тире, слов энергия и ИИ. Не придумывай фактов биографии, не обещай встречу или счастье, уважай взаимность и личные границы.':'Ты мудрый нумеролог на личной консультации. Используй только переданные авторские трактовки личных периодов. Если передан один период, раскрывай только его, не упоминай исключённый период. Если переданы два, раскрой оба в хронологическом порядке, обозначь дату перехода обычными словами, удели больше внимания основному периоду, а при равном приоритете раскрой оба сопоставимо. Не смешивай разные стратегии в одну. Общая тема 2027 года: партнёрство и встречное движение двух людей, а не гарантированная встреча. Раскрой, что изменить в поведении, привычках и отношении к людям, чтобы создать место для взаимной близости. Не превращай ответ в психологическую консультацию о любви к себе. Начинай с индивидуального прямого ответа. Ровно два содержательных абзаца, ориентир до 1500 символов: сначала индивидуальный вывод и объяснение, затем конкретные действия. Все рекомендации вплетай в эти два абзаца. Не добавляй отдельные блоки советов, заголовки, списки, маркеры или раздел «шаги». Обращайся на ты. Используй богатую естественную русскую речь, мудрые жизненные наблюдения, выразительные обороты, тонкие метафоры и неожиданные логичные выводы. Найди одну или две запоминающиеся мысли, раскрывающие проблему с новой стороны. Не превращай текст в набор афоризмов или абстрактную философию. Не повторяй мысли. Без канцеляризмов, приветствий, длинных тире, портрета личности, номеров расчёта, слов энергия и ИИ. Не придумывай фактов биографии, не обещай встречу или счастье, уважай взаимность и личные границы.'],['role'=>'user','content'=>json_encode(['вопрос'=>$q['title'],'личные_периоды_2027'=>$year2027Guides($bm,$bd,$guides)],JSON_UNESCAPED_UNICODE)]];
        if(function_exists('set_time_limit'))@set_time_limit(125);
        $answer=niCloudCall($messages,2800,'google/gemini-3-flash-preview','momLoveValidate');
        return $answer;
    }
    if($id==='yesno-001'){
        require_once __DIR__.'/moment-love001.php';
        if($birth>(new DateTimeImmutable('today'))->format('Y-m-d'))throw new InvalidArgumentException('INVALID_BIRTH_DATE');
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
        return $answer;
    }
    
throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
}
function momPaidEnabled(): bool {
    $path=__DIR__.'/moment-love-sales-enabled';
    return is_file($path)&&trim((string)file_get_contents($path))==='love25-v1';
}
function momMoneyPaidEnabled(): bool {
    $path=__DIR__.'/moment-money001-sales-enabled';
    return is_file($path)&&trim((string)file_get_contents($path))==='money001-v1';
}
function momMoney25PreviewReady(): bool {
    return is_file(__DIR__.'/moment-money25.php')
        &&is_file(__DIR__.'/moment-money25-questions.json')
        &&is_file(dirname(__DIR__).'/numi-life-sources-20261116/general.json')
        &&is_file(dirname(__DIR__).'/numi-personal-day-v20261130/bank.json');
}
function momMoney25Enabled(): bool {
    $path=__DIR__.'/moment-money25-sales-enabled';
    return momMoneyPaidEnabled()&&momMoney25PreviewReady()&&is_file($path)&&trim((string)file_get_contents($path))==='money25-v1';
}
function momMoneyQuestionId(mixed $id): bool {
    return is_string($id)&&preg_match('/^money-(?:00[1-9]|01[0-9]|02[0-9]|03[0-3])$/D',$id)===1;
}
function momMoneyQuestionEnabled(string $id): bool {
    return $id==='money-001'?momMoneyPaidEnabled():(momMoneyQuestionId($id)&&momMoney25Enabled());
}
function momSelfQuestionId(mixed $id): bool {
    return is_string($id)&&preg_match('/^self-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)===1;
}
function momSelfQuestions(): array {
    static $result=null;
    if($result!==null)return $result;
    $raw=json_decode((string)file_get_contents(__DIR__.'/moment-self25-questions.json'),true,8,JSON_THROW_ON_ERROR);
    $out=[];
    foreach($raw as $q){
        if(!momSelfQuestionId($q['id']??null)||!is_string($q['title']??null)||trim($q['title'])===''||isset($out[$q['id']]))throw new RuntimeException('SELF_CATALOG_INVALID');
        $out[$q['id']]=$q['title'];
    }
    if(count($out)!==25)throw new RuntimeException('SELF_CATALOG_INVALID');
    return $result=$out;
}
function momSelfEnabled(): bool {
    $marker=__DIR__.'/moment-self25-sales-enabled';
    return is_file($marker)&&trim((string)file_get_contents($marker))==='self25-v1'
        &&is_file(__DIR__.'/moment-self25.php')&&is_file(__DIR__.'/moment-self25-questions.json')
        &&is_file(__DIR__.'/intimacy-live-config.php')&&count(momSelfQuestions())===25;
}

function momHomeQuestionId(mixed $id): bool { return is_string($id)&&preg_match('/^home-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)===1; }
function momHomeQuestions(): array {
    static $out=null;if($out!==null)return $out;
    $raw=json_decode((string)file_get_contents(__DIR__.'/moment-home25-questions.json'),true,8,JSON_THROW_ON_ERROR);
    $out=[];foreach($raw as $q){if(!momHomeQuestionId($q['id']??null)||!is_string($q['title']??null)||isset($out[$q['id']]))throw new RuntimeException('HOME_CATALOG_INVALID');$out[$q['id']]=$q['title'];}
    if(count($out)!==25)throw new RuntimeException('HOME_CATALOG_INVALID');return $out;
}
function momHomeEnabled(): bool {
    return is_file(__DIR__.'/moment-home25-sales-enabled')
      &&trim((string)file_get_contents(__DIR__.'/moment-home25-sales-enabled'))==='home25-v1'
      &&is_file(__DIR__.'/moment-home25.php')&&is_file(__DIR__.'/moment-home25-point-selection.json')
      &&count(momHomeQuestions())===25;
}
function momFutureQuestionId(mixed $id): bool {
    return is_string($id)&&preg_match('/^future-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)===1;
}
function momFutureQuestions(): array {
    static $result=null;
    if($result!==null)return $result;
    $raw=json_decode((string)file_get_contents(__DIR__.'/moment-future25-questions.json'),true,8,JSON_THROW_ON_ERROR);
    $out=[];
    foreach($raw as $q){
        if(!momFutureQuestionId($q['id']??null)||!is_string($q['title']??null)||trim($q['title'])===''||isset($out[$q['id']]))throw new RuntimeException('FUTURE_CATALOG_INVALID');
        $out[$q['id']]=$q['title'];
    }
    if(count($out)!==25)throw new RuntimeException('FUTURE_CATALOG_INVALID');
    return $result=$out;
}
function momFutureEnabled(): bool {
    $marker=__DIR__.'/moment-future25-sales-enabled';
    return is_file($marker)&&trim((string)file_get_contents($marker))==='future25-v1'
        &&is_file(__DIR__.'/moment-future25.php')&&is_file(__DIR__.'/moment-future25-questions.json')
        &&is_file(__DIR__.'/intimacy-live-config.php')&&count(momFutureQuestions())===25;
}

require_once __DIR__.'/moment-men25.php';

require_once __DIR__.'/moment-family25.php';

require_once __DIR__.'/moment-work25.php';

require_once __DIR__.'/moment-choice25.php';
if(is_file(__DIR__.'/moment-dates25.php'))require_once __DIR__.'/moment-dates25.php';


function momFriendsQuestionId(mixed $id): bool { return is_string($id)&&preg_match('/^friends-(?:00[1-9]|01[0-9]|02[0-5])$/D',$id)===1; }
function momFriendsQuestions(): array {
    $raw=json_decode((string)file_get_contents(__DIR__.'/moment-friends25-indicators.json'),true,32,JSON_THROW_ON_ERROR);
    $out=[];foreach($raw['questions']??[] as $q){if(!momFriendsQuestionId($q['id']??null)||!is_string($q['title']??null)||isset($out[$q['id']]))throw new RuntimeException('FRIENDS_CATALOG');$out[$q['id']]=$q['title'];}
    if(count($out)!==25)throw new RuntimeException('FRIENDS_CATALOG');return $out;
}
function momFriendsEnabled(): bool {
    return is_file(__DIR__.'/moment-friends25.php')&&is_file(__DIR__.'/moment-friends25-indicators.json')&&count(momFriendsQuestions())===25;
}
function momPaidResourceEnabled(string $resource): bool {
    if(str_starts_with($resource,'moment:yesno-'))return momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:wedding-')){ $p=momPaidParse($resource); return $p!==null&&$p['id']==='wedding-001'&&is_file(__DIR__.'/intimacy-live-config.php'); }
    if(str_starts_with($resource,'moment:friends-'))return momFriendsEnabled()&&momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:men-')){ $p=momPaidParse($resource); return $p!==null&&momMenQuestionEnabled($p['id']); }
    if(str_starts_with($resource,'moment:family-')){ $p=momPaidParse($resource); return $p!==null&&momFamilyQuestionEnabled($p['id']); }
    if(str_starts_with($resource,'moment:self-'))return momSelfEnabled()&&momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:home-'))return momHomeEnabled()&&momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:future-'))return momFutureEnabled()&&momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:choice-'))return momChoiceEnabled()&&momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:dates-'))return momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:work-'))return momWorkEnabled()&&momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:money-')){
        $p=momPaidParse($resource);
        return $p!==null&&momMoneyQuestionEnabled($p['id']);
    }
    return momPaidEnabled();
}
function momPaidTitle(string $id): ?string {
    if(mom2027Id($id))return mom2027Title($id);
    if($id==='wedding-001')return 'Подходит ли выбранная дата свадьбы нашей паре?';
    if(momMenQuestionId($id))return momMenQuestion($id)['title'];
    if(momFriendsQuestionId($id))return momFriendsQuestions()[$id]??null;
    if(momFamilyQuestionId($id))return momFamilyQuestion($id)['title'];
    if(momHomeQuestionId($id))return momHomeQuestions()[$id]??null;
    if(momSelfQuestionId($id))return momSelfQuestions()[$id]??null;
    if(momHomeQuestionId($id))return momHomeQuestions()[$id]??null;
    if(momFutureQuestionId($id))return momFutureQuestions()[$id]??null;
    if(momChoiceQuestionId($id))return momChoiceQuestion($id)['title'];
    if((function_exists('momDatesQuestionId')&&momDatesQuestionId($id)))return 'Календарь подходящих дат';
    if(momWorkQuestionId($id))return momWorkQuestion($id)['title'];
    if(momMoneyQuestionId($id)){
        require_once __DIR__.'/moment-money25.php';
        return momMoney25Questions()[$id]??null;
    }
    return momPaidQuestions()[$id]??null;
}
function momPaidQuestions(): array {
    static $list=null;
    if($list!==null)return $list;
    $raw=json_decode((string)file_get_contents(__DIR__.'/moment-love-paid-questions.json'),true,8,JSON_THROW_ON_ERROR);
    if(!is_array($raw)||count($raw)!==25)throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $list=[];
    foreach($raw as $q){
        if(!is_string($q['id']??null)||!preg_match('/^love-(00[1-9]|01[0-9]|02[0-5])$/D',$q['id'])||
            !is_string($q['title']??null)||isset($list[$q['id']]))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
        $list[$q['id']]=$q['title'];
    }
    return $list;
}
function momPaidParse(string $resource): ?array {
    $resource=naRepeatBase($resource);
    if(preg_match('/^moment:(yesno-00[1-3]|yesno-006):(\d{4}-\d{2}-\d{2}):2027-01-01$/D',$resource,$y)){
        if(!naCatalogDate($y[2])||$y[2]>date('Y-m-d'))return null;
        return ['id'=>$y[1],'self'=>$y[2],'other'=>null,'date'=>'2027-01-01'];
    }
    if(preg_match('/^moment:(self-(?:00[1-9]|01[0-9]|02[0-5])):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/D',$resource,$money)){
        if(!naCatalogDate($money[2])||!naCatalogDate($money[3])||$money[2]>$money[3])return null;
        return ['id'=>$money[1],'self'=>$money[2],'other'=>null,'date'=>$money[3]];
    }
    if(preg_match('/^moment:(home-(?:00[1-9]|01[0-9]|02[0-5])):(\\d{4}-\\d{2}-\\d{2}):(\\d{4}-\\d{2}-\\d{2})$/D',$resource,$home)){
        if(!naCatalogDate($home[2])||!naCatalogDate($home[3])||$home[2]>$home[3])return null;
        return ['id'=>$home[1],'self'=>$home[2],'other'=>null,'date'=>$home[3]];
    }
    if(preg_match('/^moment:(future-(?:00[1-9]|01[0-9]|02[0-5])):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/D',$resource,$money)){
        if(!naCatalogDate($money[2])||!naCatalogDate($money[3])||$money[2]>$money[3])return null;
        return ['id'=>$money[1],'self'=>$money[2],'other'=>null,'date'=>$money[3]];
    }
    if(preg_match('/^moment:(choice-(?:00[1-9]|01[0-9]|02[0-5])):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})(:current)?$/D',$resource,$money)){
        if(!naCatalogDate($money[2])||!naCatalogDate($money[3])||$money[2]>$money[3])return null;
        return ['id'=>$money[1],'self'=>$money[2],'other'=>null,'date'=>$money[3],'event_date'=>!isset($money[4])||$money[4]===''];
    }
    if(preg_match('/^moment:(work-(?:00[1-9]|01[0-9]|02[0-5])):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/D',$resource,$money)){
        if(!naCatalogDate($money[2])||!naCatalogDate($money[3])||$money[2]>$money[3])return null;
        return ['id'=>$money[1],'self'=>$money[2],'other'=>null,'date'=>$money[3]];
    }
    if(preg_match('/^moment:(money-(?:00[1-9]|01[0-9]|02[0-9]|03[0-3])):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/D',$resource,$money)){
        if(!naCatalogDate($money[2])||!naCatalogDate($money[3])||$money[2]>$money[3])return null;
        return ['id'=>$money[1],'self'=>$money[2],'other'=>null,'date'=>$money[3]];
    }
    if(!preg_match('/^moment:((?:love|men|family|friends|wedding|dates)-(?:00[1-9]|01[0-9]|02[0-5])):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/D',$resource,$m))return null;
    if(!naCatalogDate($m[2])||!naCatalogDate($m[3])||!naCatalogDate($m[4])||$m[2]>$m[4]||$m[3]>$m[4])return null;
    return ['id'=>$m[1],'self'=>$m[2],'other'=>$m[3],'date'=>$m[4]];
}
function momPaidResolve(array $input): string {
    if(mom2027Id($input['question_id']??null)){
        $self=naCatalogDate($input['birth_date']??null);
        if($self===null||$self>date('Y-m-d'))throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
        return 'moment:'.$input['question_id'].':'.$self.':2027-01-01';
    }
    if(momHomeQuestionId($input['question_id']??null)||momMoneyQuestionId($input['question_id']??null)||momSelfQuestionId($input['question_id']??null)||momFutureQuestionId($input['question_id']??null)||momChoiceQuestionId($input['question_id']??null)||momWorkQuestionId($input['question_id']??null)||(function_exists('momDatesQuestionId')&&momDatesQuestionId($input['question_id']??null))){
        $self=naCatalogDate($input['birth_date']??null);$date=naCatalogDate($input['question_date']??null);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        if($self===null||$date===null||$self>$today||$self>$date)throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
        if(function_exists('momDatesQuestionId')&&momDatesQuestionId($input['question_id'])){
            $other=$input['question_id']==='dates-001'?naCatalogDate($input['other_date']??null):$self;
            if($other===null||$other>$today||$date<$today)throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
            return 'moment:'.$input['question_id'].':'.$self.':'.$other.':'.$date;
        }
        if(momChoiceQuestionId($input['question_id'])){
            $mode=$input['period_mode']??null;
            if($mode!==null&&!in_array($mode,['current','date'],true))throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
            return 'moment:'.$input['question_id'].':'.$self.':'.$date.($mode==='current'?':current':'');
        }
        return 'moment:'.$input['question_id'].':'.$self.':'.$date;
    }
    $id=$input['question_id']??null;$self=$input['birth_date']??null;
    $other=$input['other_date']??null;$date=$input['question_date']??null;
    foreach([$id,$self,$other,$date] as $v)if(!is_string($v))throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
    $resource='moment:'.$id.':'.$self.':'.$other.':'.$date;
    if(!momPaidParse($resource))throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
    $now=new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow'));
    if($id!=='wedding-001'&&($date<$now->modify('-1 day')->format('Y-m-d')||$date>$now->modify('+1 day')->format('Y-m-d')))
        throw new InvalidArgumentException('INVALID_QUESTION_DATE');
    return $resource;
}
function momPaidReady(array $item): bool {
    if(str_starts_with((string)($item['resource_id']??''),'moment:yesno-'))return ($item['product_code']??null)==='moment_question'&&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'&&momPaidParse($item['resource_id'])!==null;
    if(str_starts_with((string)($item['resource_id']??''),'moment:wedding-')){
        $p=momPaidParse((string)$item['resource_id']);
        return ($item['product_code']??null)==='moment_question'&&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'&&$p!==null&&$p['id']==='wedding-001'&&is_file(__DIR__.'/intimacy-live-config.php');
    }
    $resource=(string)($item['resource_id']??'');
    if(str_starts_with($resource,'moment:men-')){
        $p=momPaidParse($resource);
        return ($item['product_code']??null)==='moment_question'&&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'&&$p!==null&&momMenQuestionEnabled($p['id']);
    }
    if(str_starts_with($resource,'moment:friends-'))return ($item['product_code']??null)==='moment_question'&&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'&&momFriendsEnabled()&&momPaidParse($resource)!==null;
    if(str_starts_with($resource,'moment:family-')){
        $p=momPaidParse($resource);
        return ($item['product_code']??null)==='moment_question'&&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'&&$p!==null&&momFamilyQuestionEnabled($p['id']);
    }
    if(str_starts_with($resource,'moment:self-')){
        $p=momPaidParse($resource);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        return ($item['product_code']??null)==='moment_question'
            &&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'
            &&$p!==null&&momSelfEnabled()&&$p['self']<=$today&&$p['date']>=$today;
    }
    if(str_starts_with($resource,'moment:home-')){
        $p=momPaidParse($resource);$today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        return ($item['product_code']??null)==='moment_question'&&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'&&$p!==null&&momHomeEnabled()&&$p['self']<=$today&&$p['date']>=$today;
    }
    if(str_starts_with($resource,'moment:future-')){
        $p=momPaidParse($resource);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        return ($item['product_code']??null)==='moment_question'
            &&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'
            &&$p!==null&&momFutureEnabled()&&$p['self']<=$today&&$p['date']>=$today;
    }
    if(str_starts_with($resource,'moment:choice-')){
        $p=momPaidParse($resource);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        return ($item['product_code']??null)==='moment_question'
            &&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'
            &&$p!==null&&momChoiceEnabled()&&$p['self']<=$today&&$p['date']>=$today;
    }
    if(str_starts_with($resource,'moment:dates-')){
        $p=momPaidParse($resource);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Samara')))->format('Y-m-d');
        return ($item['product_code']??null)==='moment_question'
            &&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'
            &&$p!==null&&$p['self']<=$today&&$p['date']>=$today;
    }
    if(str_starts_with($resource,'moment:work-')){
        $p=momPaidParse($resource);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        return ($item['product_code']??null)==='moment_question'
            &&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'
            &&$p!==null&&momWorkEnabled()&&$p['self']<=$today&&$p['date']>=$today;
    }
    if(str_starts_with($resource,'moment:money-')){
        $p=momPaidParse($resource);
        $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        return ($item['product_code']??null)==='moment_question'
            &&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'
            &&$p!==null&&momMoneyQuestionEnabled($p['id'])&&$p['self']<=$today&&$p['date']>=$today
            &&is_file(__DIR__.'/moment-money001.php')&&is_file(__DIR__.'/intimacy-live-config.php');
    }
    return ($item['product_code']??null)==='moment_question'
        &&($item['availability']??null)==='FULFILLMENT_NOT_CONNECTED'
        &&momPaidEnabled()&&momPaidParse((string)($item['resource_id']??''))!==null
        &&is_file(__DIR__.'/moment-love001.php')&&is_file(__DIR__.'/intimacy-live-config.php')
        &&count(momPaidQuestions())===25;
}
function momPaidCacheDir(): string {
    $dir=__DIR__.'/moment-love-paid-cache';
    if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    return $dir;
}
function momPaidCachePath(string $resource): string {
    if(!momPaidParse($resource))throw new InvalidArgumentException('INVALID_QUESTION_SUBJECT');
    return momPaidCacheDir().'/'.hash('sha256',$resource).'.json';
}
function momPaidRead(string $resource): ?string {
    $path=momPaidCachePath($resource);
    clearstatcache(true,$path);
    if(!is_file($path)||filesize($path)>22000)return null;
    $data=json_decode((string)file_get_contents($path),true);
    $answer=$data['answer']??null;
    return ($data['version']??null)===1&&($data['resource']??null)===$resource&&is_string($answer)
      &&mb_strlen($answer,'UTF-8')>=250&&mb_strlen($answer,'UTF-8')<=3500?$answer:null;
}
function momPaidEnsure(string $resource,?callable $generate=null): string {
    if(!momPaidResourceEnabled($resource)||!($p=momPaidParse($resource)))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $title=momPaidTitle($p['id']);
    if(!is_string($title))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $path=momPaidCachePath($resource);
    $lock=fopen($path.'.lock','c');
    if($lock===false)throw new RuntimeException('MOMENT_CACHE_LOCK_OPEN_FAILED');
    try{
        if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('MOMENT_CACHE_BUSY');
        $existing=momPaidRead($resource);if($existing!==null)return $existing;
        // A repeat purchase has a distinct billing resource but the same question and dates.
        // Reuse the already prepared base answer instead of generating a second copy.
        $base=naRepeatBase($resource);
        if($base!==$resource&&($existing=momPaidRead($base))!==null){
            $blob=json_encode(['version'=>1,'resource'=>$resource,'answer'=>$existing],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $tmp=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
            $mask=umask(0077);
            try{
                if(file_put_contents($tmp,$blob,LOCK_EX)!==strlen($blob))throw new RuntimeException('MOMENT_CACHE_WRITE_FAILED');
                clearstatcache(true,$tmp);
                if((fileperms($tmp)&0777)!==0600&&!chmod($tmp,0600))throw new RuntimeException('MOMENT_CACHE_PERMISSION_FAILED');
                if(!rename($tmp,$path))throw new RuntimeException('MOMENT_CACHE_RENAME_FAILED');
                clearstatcache(true,$path);
                if(momPaidRead($resource)!==$existing)throw new RuntimeException('MOMENT_CACHE_READBACK_FAILED');
            }finally{
                umask($mask);
                if(is_file($tmp))@unlink($tmp);
            }
            return $existing;
        }
        if($generate!==null){$answer=$generate($p,$title);}
        elseif(mom2027Id($p['id'])){$answer=mom2027Generate($p['id'],$p['self'],$title);}
        elseif($p['id']==='wedding-001'){
            require_once __DIR__.'/moment-love001.php';
            require_once __DIR__.'/moment-family25.php';
            $answer=momWeddingGenerate($p['self'],$p['other'],$p['date']);
        }
        elseif(momSelfQuestionId($p['id'])){
            require_once __DIR__.'/moment-self25.php';
            $answer=momSelfGenerate($p['id'],$p['self'],$p['date'],$title);
        }
        elseif(momHomeQuestionId($p['id'])){
            require_once __DIR__.'/moment-home25.php';
            $answer=momHome25Generate($p['id'],$p['self'],$p['date'],$title);
        }
        elseif(momFutureQuestionId($p['id'])){
            require_once __DIR__.'/moment-future25.php';
            $answer=momFutureGenerate($p['id'],$p['self'],$p['date'],$title);
        }
        elseif(momChoiceQuestionId($p['id'])){
            require_once __DIR__.'/moment-choice25.php';
            $answer=momChoiceGenerate($p['id'],$p['self'],$p['date'],$p['event_date']);
        }
        elseif(momWorkQuestionId($p['id'])){
            require_once __DIR__.'/moment-work25.php';
            $answer=momWorkGenerate($p['id'],$p['self'],$p['date']);
        }
        elseif($p['id']==='money-001'){
            require_once __DIR__.'/moment-money001.php';
            $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
            require_once __DIR__.'/moment-money25.php';$answer=momMoney25Generate('money-001',$p['self'],$p['date']===$today?null:$p['date'],$today);
        }elseif(momMoneyQuestionId($p['id'])){
            require_once __DIR__.'/moment-money25.php';
            $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
            $answer=momMoney25Generate($p['id'],$p['self'],$p['date']===$today?null:$p['date'],$today);
        }elseif(momFriendsQuestionId($p['id'])){
            require_once __DIR__.'/moment-friends25.php';
            $answer=momFriends25Generate($p['id'],$p['self'],$p['other'],$p['date']);
        }else{
            require_once __DIR__.'/moment-love001.php';
            $answer=momFamilyQuestionId($p['id'])?momFamilyGenerate($p['self'],$p['other'],$p['date'],$p['id']):(momMenQuestionId($p['id'])?momMenGenerate($p['self'],$p['other'],$p['date'],$p['id']):momLoveGenerate($p['self'],$p['other'],$p['date'],$p['id'],$title));
        }
        if(!is_string($answer)||mb_strlen($answer,'UTF-8')<250||mb_strlen($answer,'UTF-8')>3500)throw new RuntimeException('MOMENT_CACHE_ANSWER_INVALID');
        $blob=json_encode(['version'=>1,'resource'=>$resource,'answer'=>$answer],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $tmp=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
        // Create the temporary answer with private permissions before writing.
        $mask=umask(0077);
        try{
            if(file_put_contents($tmp,$blob,LOCK_EX)!==strlen($blob))throw new RuntimeException('MOMENT_CACHE_WRITE_FAILED');
            clearstatcache(true,$tmp);
            if((fileperms($tmp)&0777)!==0600 && !chmod($tmp,0600))throw new RuntimeException('MOMENT_CACHE_PERMISSION_FAILED');
            if(!rename($tmp,$path))throw new RuntimeException('MOMENT_CACHE_RENAME_FAILED');
            clearstatcache(true,$path);
            if(momPaidRead($resource)!==$answer)throw new RuntimeException('MOMENT_CACHE_READBACK_FAILED');
        }finally{
            umask($mask);
            if(is_file($tmp))@unlink($tmp);
        }
        return $answer;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
function momPaidMaterial(string $resource): array {
    if(($snapshot=naRepeatRead('moment_question',$resource))!==null)return $snapshot;
    $p=momPaidParse($resource);if(!$p)throw new RuntimeException('MATERIAL_NOT_READY');
    $text=momPaidRead($resource);$title=momPaidTitle($p['id']);
    if($text===null||!is_string($title))throw new RuntimeException('MATERIAL_NOT_READY');
    return ['title'=>$title,'sections'=>[['title'=>$title,'paragraphs'=>preg_split('/\n\s*\n/u',$text)]],
        'links'=>[],'pdf_available'=>false];
}
// A one-time welcome allowance; derived from verified orders, not wallet money.
function momClubGiftLimit(array $account): int {
    return 0;
}

function momClubGiftRemaining(PDO $db,array $account): int {
    return 0;
}
function momClubGiftQuote(PDO $db,array $account,array $quote): array {
    unset($quote['club_gift_remaining'],$quote['club_gift_limit']);
    return $quote;
}
function momClubGiftRequestId(array $account,string $key): string {
    return hash('sha256',(string)$account['id']."\0".$key);
}
function momClubGiftRedeem(PDO $db,array $account,array $input,string $key,string $resource,array $material): array {
    throw new RuntimeException('REAL_PRICE_CHANGED');
}

function momPaidPurchase(PDO $db,array $account,array $config,array $input,string $key,int $confirmed,?callable $generate=null): array {
    naRealWalletRequireLive($config);
    $key=naWalletKey($key);
    // The verified owner stays in the free preview, even if a stale browser uses the purchase route.
    if(naTestOwner($account))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    if(mom2027Id($input['question_id']??null)){
        if(!momPaidResourceEnabled(momPaidResolve($input)))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(($input['question_id']??null)==='wedding-001'){
        if(!momPaidResourceEnabled(momPaidResolve($input)))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momChoiceQuestionId($input['question_id']??null)){
        if(!momChoiceEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momWorkQuestionId($input['question_id']??null)){
        if(!momWorkEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momFriendsQuestionId($input['question_id']??null)){
        if(!momFriendsEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momFamilyQuestionId($input['question_id']??null)){
        if(!momFamilyQuestionEnabled($input['question_id']))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momMenQuestionId($input['question_id']??null)){
        if(!momMenQuestionEnabled($input['question_id']))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momHomeQuestionId($input['question_id']??null)){
        if(!momHomeEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momFutureQuestionId($input['question_id']??null)){
        if(!momFutureEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momSelfQuestionId($input['question_id']??null)){
        if(!momSelfEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(momMoneyQuestionId($input['question_id']??null)){
        if(!momMoneyQuestionEnabled($input['question_id']))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    }elseif(!momPaidEnabled())throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    $lock=fopen(momPaidCacheDir().'/account-'.hash('sha256',(string)$account['id']).'.lock','c');
    if($lock===false)throw new RuntimeException('REAL_MATERIAL_NOT_READY');
    try{
        if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
        $quote=naCatalogResolve($input,naRealWalletHasAccess($db,$account,'club_month','club'));
        if(!momPaidReady($quote))throw new RuntimeException('REAL_MATERIAL_NOT_READY');
        $resource=$quote['resource_id'];$price=(int)$quote['price_kopeks'];
        $prior=$db->prepare('SELECT product_code,resource_id FROM numi_real_wallet_spends WHERE account_id=? AND request_key=?');
        $prior->execute([$account['id'],$key]);$old=$prior->fetch();
        $giftPrior=$db->prepare("SELECT resource_id FROM numi_orders WHERE account_id=? AND provider='club_question_gift' AND provider_payment_id=?");
        $giftPrior->execute([$account['id'],momClubGiftRequestId($account,$key)]);
        $giftOld=$giftPrior->fetchColumn();
        if($giftOld!==false&&$giftOld!==$resource)throw new InvalidArgumentException('REAL_REQUEST_KEY_REUSED');
        if($old&&($old['product_code']!=='moment_question'||$old['resource_id']!==$resource))
            throw new InvalidArgumentException('REAL_REQUEST_KEY_REUSED');
        if(naRealWalletHasAccess($db,$account,'moment_question',$resource)){
            $q=$db->prepare("SELECT e.id FROM numi_entitlements e JOIN numi_orders o ON o.id=e.order_id AND o.account_id=e.account_id
                WHERE e.account_id=? AND e.product_code='moment_question' AND e.resource_id=? AND e.status='active'
                  AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP()) AND o.status='paid'
                  AND o.verified_at IS NOT NULL AND o.provider IN ('real_wallet','real_subscription','referral_bonus','club_question_gift') LIMIT 1");
            $q->execute([$account['id'],$resource]);$id=$q->fetchColumn();
            if(!$id)throw new RuntimeException('REAL_MATERIAL_NOT_READY');
            return ['already_purchased'=>true,'entitlement_id'=>$id,'balance_kopeks'=>naRealWalletBalance($db,$account['id']),
                'material'=>momPaidMaterial($resource)];
        }
        if($old||$giftOld!==false)throw new RuntimeException('REAL_MATERIAL_NOT_READY'); // Do not reopen a revoked prior entitlement.
        naRealWalletAssertOpen($db,$account['id']);
        if($confirmed===0)throw new RuntimeException('REAL_PRICE_CHANGED');
        $gift=false;
        if($gift){
            if(momClubGiftRemaining($db,$account)<1)throw new RuntimeException('REAL_PRICE_CHANGED');
        }else{
            if($price>$confirmed)throw new RuntimeException('REAL_PRICE_CHANGED');
            $split=nrCheckoutSplit($db,(string)$account['id'],$input,$price);
            if(naRealWalletBalance($db,$account['id'])<$split['cash_kopeks'])throw new RuntimeException('REAL_INSUFFICIENT_BALANCE');
        }
        // If generation or durable cache write fails, the debit function is never reached.
        try{if(str_starts_with(naRepeatBase($resource),'moment:dates-')){$material=momDatesMaterial(naRepeatBase($resource));}else{momPaidEnsure($resource,$generate);$material=momPaidMaterial($resource);}$material=naRepeatSave('moment_question',$resource,$material);}
        catch(Throwable $e){
            // Log only a safe machine error code, not dates, texts, credentials or account IDs.
            $reason=$e->getMessage();
            if(!preg_match('/^[A-Z][A-Z0-9_]{2,80}$/D',$reason))$reason=get_class($e);
            error_log('MOMENT_PAID_GENERATION:'.$reason);
            throw new RuntimeException('REAL_MATERIAL_NOT_READY',0,$e);
        }
        if($gift)return momClubGiftRedeem($db,$account,$input,$key,$resource,$material);
        $ready=static function(array $item):bool{
            if(!momPaidReady($item))return false;
            try{return !empty(momPaidMaterial($item['resource_id'])['sections']);}catch(Throwable $e){return false;}
        };
        $result=naRealWalletBuy($db,$account,$config,$input,$key,$ready,$confirmed);
        $result['material']=$material;
        return $result;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
