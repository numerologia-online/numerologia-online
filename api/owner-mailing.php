<?php
/**
 * Numerologia Online: isolated owner-initiated broadcast service.
 * Location: ~/www/<SITE>/api/owner-mailing.php
 * Separate from the working morning-forecast PHP and its cron.
 * One additional CRON: php /ABSOLUTE/PATH/TO/api/owner-mailing.php --run
 * Telegram webhook posts are forwarded only for /owner, /broadcast,
 * /news_on, /news_off, admin preview callbacks and ForceReply drafts.
 * PHP 8.1+, PDO MySQL and cURL. No database credentials or bot tokens here.
 */
declare(strict_types=1);

const BROADCAST_SETUP_SHA256 = 'af98ada2b6497ed3443e129c40ddf3671db87453d4de4ecf0793b617f459effc';
const BOT_ID = '8814989076';
const SITE_URL = 'https://xn--c1adkkdfjbp1a4l.online/';
const QUESTION_CATALOG_URL = 'https://numerologia-online.github.io/numerologia-online/';
const MAX_TEXT_CHARS = 950;
const MAX_PER_RUN = 80;
const LOCK_NAME = 'numerologia_owner_mailing_2026';
const PROMPT = '📣 Напиши текст рассылки одним сообщением:';

function privatePath(string $name): string { return dirname(__DIR__, 3) . '/private/' . $name; }
function token(): string {
    $p = privatePath('bot-config.php');
    if (!is_file($p)) throw new RuntimeException('CONFIG_NOT_FOUND');
    $c = require $p;
    $t = is_array($c) ? ($c['token'] ?? '') : '';
    if (!is_string($t) || !preg_match('/^'.BOT_ID.':[A-Za-z0-9_-]{30,100}$/D', $t)) throw new RuntimeException('BOT_INVALID');
    return $t;
}
function db(): PDO {
    $p = privatePath('db.php');
    if (!is_file($p)) throw new RuntimeException('DB_CONFIG_NOT_FOUND');
    require_once $p;
    if (!function_exists('getDB')) throw new RuntimeException('DB_NOT_CONFIGURED');
    $db = getDB();
    if (!$db instanceof PDO) throw new RuntimeException('DB_UNAVAILABLE');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}
function respond(array $payload, int $status=200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function message(int $chat, string $text, ?array $markup=null): array {
    $r=['method'=>'sendMessage','chat_id'=>$chat,'text'=>$text,'disable_web_page_preview'=>true];
    if ($markup) $r['reply_markup']=$markup;
    return $r;
}
function telegramAPI(string $method, array $payload): array {
    $c=curl_init('https://api.telegram.org/bot'.token().'/'.$method);
    curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>($method==='answerCallbackQuery'?3:12),CURLOPT_FOLLOWLOCATION=>false]);
    $s=curl_exec($c);$code=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
    $data=is_string($s)?json_decode($s,true):null;
    return ['ok'=>$code===200 && is_array($data) && ($data['ok']??false)===true,'status'=>$code,'retry_after'=>(int)($data['parameters']['retry_after']??0)];
}
function acknowledge(string $callbackId): void {
    if ($callbackId!=='') { try {telegramAPI('answerCallbackQuery',['callback_query_id'=>$callbackId]);} catch(Throwable $e) {} }
}
function tables(PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS mailing_owner (slot TINYINT UNSIGNED NOT NULL PRIMARY KEY,telegram_id BIGINT UNSIGNED NOT NULL,claimed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS mailing_subscribers (telegram_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,subscribed TINYINT UNSIGNED NOT NULL DEFAULT 1,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS mailing_campaigns (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,owner_id BIGINT UNSIGNED NOT NULL,body TEXT NOT NULL,route VARCHAR(100) NOT NULL DEFAULT \'site\',state VARCHAR(16) NOT NULL DEFAULT \'DRAFT\',created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,submitted_at TIMESTAMP NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Existing installations used VARCHAR(16), too short for a question identifier.
    // Migrate this column once, without creating extra tables or PHP copies.
    $column=$db->query("SHOW COLUMNS FROM mailing_campaigns LIKE 'route'")->fetch(PDO::FETCH_ASSOC);
    if ($column && preg_match('/^varchar\((\d+)\)$/i',(string)$column['Type'],$match) && (int)$match[1]<100) {
        $db->exec("ALTER TABLE mailing_campaigns MODIFY route VARCHAR(100) NOT NULL DEFAULT 'site'");
    }
    $db->exec('CREATE TABLE IF NOT EXISTS mailing_delivery (campaign_id BIGINT UNSIGNED NOT NULL,telegram_id BIGINT UNSIGNED NOT NULL,status VARCHAR(16) NOT NULL DEFAULT \'PENDING\',attempts INT UNSIGNED NOT NULL DEFAULT 0,retry_after DATETIME NULL,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,PRIMARY KEY(campaign_id,telegram_id),KEY waiting (status,retry_after)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
function ownerId(PDO $db): ?int {
    $v=$db->query('SELECT telegram_id FROM mailing_owner WHERE slot=1')->fetchColumn();
    return $v===false?null:(int)$v;
}
function isOwner(PDO $db,int $id): bool {return ownerId($db)===$id;}
// The site owns the question catalogue, so new question titles do not require
// editing this PHP file or uploading another copy for every content change.
function mailingMomentCatalog(): array {
    static $catalog=null;
    if($catalog!==null)return $catalog;
    $raw=@file_get_contents(dirname(__DIR__).'/moment/questions.json');
    if(!is_string($raw)||strlen($raw)>1000000)return $catalog=[];
    $data=json_decode($raw,true);
    if(!is_array($data)||!is_array($data['categories']??null)||!is_array($data['questions']??null))return $catalog=[];
    return $catalog=$data;
}
function categoryNames(): array {
    $names=[
        'money'=>'💰 Деньги и щедрость',
        'love'=>'❤️ Любовь и отношения',
        'flags'=>'🚩 Красные флаги',
        'infidelity'=>'💔 Измены и флирт',
        'intimacy'=>'💕 Секс и близость',
        'family'=>'🏡 Семья и быт',
        'language'=>'💌 Язык любви мужчины',
        'verdict'=>'🔎 Итоговый вердикт',
    ];
    $data=mailingMomentCatalog();
    foreach($data['categories']??[] as $c){
        $key=(string)($c['id']??'');$title=(string)($c['title']??'');
        if(preg_match('/^[a-z0-9-]{1,18}$/D',$key)&&$title!=='')
            $names['m-'.$key]='300 вопросов · '.$title;
    }
    return $names;
}
function mailingRedFlagCatalog(): array {
    static $catalog=null;
    if($catalog!==null)return $catalog;
    $raw=@file_get_contents(dirname(__DIR__).'/redflag-public-catalog.js');
    if(!is_string($raw)||strlen($raw)>4000000)return $catalog=[];
    if(!preg_match('/\bexport\s+const\s+PUBLIC_QUESTIONS\s*=\s*(\{.*\})\s*;\s*$/sD',$raw,$m))return $catalog=[];
    $data=json_decode($m[1],true);
    return $catalog=is_array($data)?$data:[];
}
function questionsFor(string $category): array {
    if (!array_key_exists($category,categoryNames())) return [];
    if(str_starts_with($category,'m-')){
        $answers=[];$data=mailingMomentCatalog();$topic=substr($category,2);
        foreach($data['questions']??[] as $q){
            if(($q['category']??null)!==$topic)continue;
            $key=(string)($q['id']??'');$title=(string)($q['title']??'');
            if(preg_match('/^[a-z0-9-]{1,45}$/D',$key)&&$title!=='')$answers[$key]=$title;
        }
        return $answers;
    }
    $data=mailingRedFlagCatalog();
    if(!is_array($data[$category]??null))return [];
    $answers=[];
    foreach($data[$category] as $question){
        if(!is_array($question))continue;
        $id=(string)($question['id']??'');$title=(string)($question['title']??'');
        if(preg_match('/^[a-z0-9-]{1,45}$/D',$id)&&$title!==''&&mb_strlen($title,'UTF-8')<=125)
            $answers[$id]=$title;
    }
    return $answers;
}
function routeParts(string $route): ?array {
    if(!preg_match('/^q:([a-z0-9-]{1,20}):([a-z0-9-]{1,45})$/D',$route,$match))return null;
    if(!array_key_exists($match[1],categoryNames()))return null;
    return [$match[1],$match[2]];
}
function blockRoutes(): array {
    $routes=[];
    foreach(categoryNames() as $category=>$title){
        $route='block'.str_replace('-','',$category);
        if(!preg_match('/^[a-z]{1,20}$/D',$route))continue;
        if($category==='intimacy')$title='💕 Секс и близость';
        $url=str_starts_with($category,'m-')
            ? 'moment/?category='.rawurlencode(substr($category,2))
            : '?view=redflag&question='.rawurlencode($category.':all');
        $routes[$route]=[$title,$url];
    }
    return $routes;
}
function blockPicker(int $chat,int $id): array {
    $rows=[];
    foreach(blockRoutes() as $route=>$section){
        $rows[]=[['text'=>$section[0],'callback_data'=>'bc:r:'.$route.':'.$id]];
    }
    $rows[]=[['text'=>'↩️ Назад к сообщению','callback_data'=>'bc:p:'.$id]];
    return message($chat,'Выбери блок вопросов:',['inline_keyboard'=>$rows]);
}
function sectionRoutes(): array {
    $routes=[
        'site'=>['🌐 Открыть сайт',''],
        'day'=>['☀️ Личный расчёт дня','?view=day'],
        'year'=>['📅 Разбор года','?view=year'],
        'redflag'=>['🔎 Мужчина или Red Flag','?view=redflag'],
        'compatibility'=>['❤️ Совместимость и любовь','?view=compatibility'],
        'full'=>['✨ Полный разбор жизни','pro/'],
        'wealth'=>['💰 Код богатства и ритуалы','?view=wealth'],
        'children'=>['👩‍👧 Для мам — всё о ребёнке','child/'],
        'horary'=>['❓ 300 вопросов обо всём','moment/'],
        'school'=>['📚 Самоучитель по нумерологии','pro/schools/'],
        'appointment'=>['📝 Записаться на личный расчёт','?view=appointment'],
        'journal'=>['📖 Нумерологический журнал','guide/'],
    ];
    return $routes+blockRoutes();
}
function urlForRoute(string $route): string {
    $parts=routeParts($route);
    if($parts&&str_starts_with($parts[0],'m-'))return SITE_URL.'moment/?category='.rawurlencode(substr($parts[0],2)).'&question='.rawurlencode($parts[1]);
    if($parts)return SITE_URL.'?view=redflag&question='.rawurlencode($parts[0].':'.$parts[1]);
    return SITE_URL.(sectionRoutes()[$route][1]??'');
}
function labelForRoute(string $route): string {
    $parts=routeParts($route);
    if($parts&&str_starts_with($parts[0],'m-'))return '❓ Получить ответ';
    if($parts)return '🔎 Проверить мужчину';
    return sectionRoutes()[$route][0]??'🌐 Открыть сайт';
}
function sectionPicker(int $chat,int $id): array {
    $rows=[];
    foreach(sectionRoutes() as $route=>$section){
        if(str_starts_with($route,'block'))continue;
        $rows[]=[['text'=>$section[0],'callback_data'=>'bc:r:'.$route.':'.$id]];
    }
    $rows[]=[['text'=>'↩️ Назад к сообщению','callback_data'=>'bc:p:'.$id]];
    return message($chat,'Выбери раздел сайта. Его кнопка появится под сообщением для подписчиков:',['inline_keyboard'=>$rows]);
}
function preview(int $chat,int $id,string $body,string $route,?string $questionTitle=null): array {
    $extra=$questionTitle ? "\nВопрос: ".$questionTitle : '';
    return message($chat,"📣 Предпросмотр сообщения:\n\n".$body."\n\nКнопка для получателя: ".labelForRoute($route).$extra,[
        'inline_keyboard'=>[
            [['text'=>'📂 Выбрать раздел сайта','callback_data'=>'bc:l:'.$id]],
            [['text'=>'🎯 Выбрать конкретный вопрос','callback_data'=>'bc:c:'.$id]],
            [['text'=>'📚 Выбрать блок вопросов','callback_data'=>'bc:b:'.$id]],
            [['text'=>'🌐 Открыть сайт вместо вопроса','callback_data'=>'bc:r:site:'.$id]],
            [['text'=>'✅ Отправить всем подписчикам','callback_data'=>'bc:s:'.$id]],
            [['text'=>'❌ Отмена','callback_data'=>'bc:x:'.$id]],
        ]
    ]);
}
function recipientKeyboard(string $route): array {
    // Inline web_app (not url) opens inside Telegram with signed initData.
    // A recipient always sees exactly ONE button.
    return ['inline_keyboard'=>[[['text'=>labelForRoute($route),'web_app'=>['url'=>urlForRoute($route)]]]]];
}
function categoryPicker(int $chat,int $id): array {
    $rows=[];
    foreach(categoryNames() as $category=>$title){
        $rows[]=[['text'=>$title,'callback_data'=>'bc:k:'.$category.':'.$id]];
    }
    $rows[]=[['text'=>'↩️ Назад к сообщению','callback_data'=>'bc:p:'.$id]];
    return message($chat,'Выбери тему. Затем выберешь один конкретный вопрос:',['inline_keyboard'=>$rows]);
}
function questionPicker(int $chat,int $id,string $category): array {
    $questions=questionsFor($category);
    if(!$questions)return message($chat,'Не удалось загрузить список вопросов с сайта. Попробуй ещё раз, не создавая новую рассылку.');
    $rows=[];
    foreach($questions as $key=>$title){
        $rows[]=[['text'=>mb_substr($title,0,60,'UTF-8'),'callback_data'=>'bc:q:'.$category.':'.$key.':'.$id]];
    }
    $rows[]=[['text'=>'↩️ К темам','callback_data'=>'bc:c:'.$id]];
    return message($chat,'Выбери один вопрос из раздела «'.categoryNames()[$category].'»:', ['inline_keyboard'=>$rows]);
}
function handleMessage(PDO $db,int $id,string $text,bool $isReply): array {
    if (preg_match('~^/news_(on|off)(?:@\w+)?$~iu',$text,$m)) {
        $enabled=$m[1]==='on'?1:0;
        $s=$db->prepare('INSERT INTO mailing_subscribers (telegram_id,subscribed) VALUES (?,?) ON DUPLICATE KEY UPDATE subscribed=VALUES(subscribed)');
        $s->execute([$id,$enabled]);
        return message($id,$enabled?'Включила новости и новые вопросы 🫶 Отключить можно командой /news_off.':'Новости отключены. Утренний личный прогноз не изменился. 🫶');
    }
    if (preg_match('~^/owner\s+([A-Za-z0-9_\-]{20,80})$~D',$text,$m)) {
        if (!hash_equals(BROADCAST_SETUP_SHA256,hash('sha256',$m[1]))) return message($id,'Код подключения не подошёл.');
        $db->prepare('INSERT IGNORE INTO mailing_owner (slot,telegram_id) VALUES (1,?)')->execute([$id]);
        if (!isOwner($db,$id)) return message($id,'Владелец уже назначен.');
        return message($id,'📣 Управление рассылками включено! Чтобы создать сообщение, напиши /broadcast. Отправка всем подписчикам прогноза, кроме отключивших новости.',[
            'inline_keyboard'=>[[['text'=>'📣 Новая рассылка','callback_data'=>'bc:n:0']]]]);
    }
    if (preg_match('~^/broadcast(?:@\w+)?(?:\s|$)~u',$text) || $isReply) {
        if (!isOwner($db,$id)) return message($id,'Команда недоступна.');
        $body=$isReply?$text:trim(preg_replace('~^/broadcast(?:@\w+)?\s*~u','',$text));
        if ($body==='' || $body==='/broadcast') return message($id,PROMPT,['force_reply'=>true,'selective'=>true,'input_field_placeholder'=>'Текст сообщения']);
        $len=mb_strlen($body,'UTF-8');
        if ($len<8 || $len>MAX_TEXT_CHARS) return message($id,'Нужно от 8 до '.MAX_TEXT_CHARS.' символов. Напиши /broadcast и пришли короткий текст.');
        $s=$db->prepare("INSERT INTO mailing_campaigns (owner_id,body,route,state) VALUES (?,?,'site','DRAFT')");
        $s->execute([$id,$body]);
        return preview($id,(int)$db->lastInsertId(),$body,'site');
    }
    return message($id,'Для новой рассылки напиши /broadcast.');
}
function handleCallback(PDO $db,int $id,array $callback): array {
    $chat=(int)($callback['message']['chat']['id']??0);
    if ($chat!==$id || !isOwner($db,$id)) return message($id,'Команда недоступна.');
    $data=(string)($callback['data']??'');
    if ($data==='bc:n:0') return message($id,PROMPT,['force_reply'=>true,'selective'=>true,'input_field_placeholder'=>'Текст сообщения']);

    if(preg_match('~^bc:l:(\d{1,18})$~D',$data,$m)){
        $cid=(int)$m[1];
        if(!ownsDraft($db,$cid,$id))return message($id,'Черновик закрыт. Напиши /broadcast.');
        return sectionPicker($chat,$cid);
    }
    if(preg_match('~^bc:b:(\d{1,18})$~D',$data,$m)){
        $cid=(int)$m[1];
        if(!ownsDraft($db,$cid,$id))return message($id,'Черновик закрыт. Напиши /broadcast.');
        return blockPicker($chat,$cid);
    }
    if(preg_match('~^bc:c:(\d{1,18})$~D',$data,$m)){
        $cid=(int)$m[1];
        if(!ownsDraft($db,$cid,$id))return message($id,'Черновик закрыт. Напиши /broadcast.');
        return categoryPicker($chat,$cid);
    }
    if(preg_match('~^bc:k:([a-z0-9-]{1,20}):(\d{1,18})$~D',$data,$m)){
        $cid=(int)$m[2];
        if(!ownsDraft($db,$cid,$id))return message($id,'Черновик закрыт.');
        return questionPicker($chat,$cid,$m[1]);
    }
    if(preg_match('~^bc:q:([a-z0-9-]{1,20}):([a-z0-9-]{1,45}):(\d{1,18})$~D',$data,$m)){
        $cid=(int)$m[3];
        if(!ownsDraft($db,$cid,$id))return message($id,'Черновик закрыт.');
        $questions=questionsFor($m[1]);
        if(!isset($questions[$m[2]]))return message($id,'Вопрос пока недоступен. Попробуй выбрать его ещё раз.');
        $route='q:'.$m[1].':'.$m[2];
        $db->prepare("UPDATE mailing_campaigns SET route=? WHERE id=? AND owner_id=? AND state='DRAFT'")->execute([$route,$cid,$id]);
        $q=$db->prepare('SELECT body FROM mailing_campaigns WHERE id=? AND owner_id=?');$q->execute([$cid,$id]);
        return preview($chat,$cid,(string)$q->fetchColumn(),$route,$questions[$m[2]]);
    }
    if(preg_match('~^bc:p:(\d{1,18})$~D',$data,$m)){
        $cid=(int)$m[1];$q=$db->prepare("SELECT body,route FROM mailing_campaigns WHERE id=? AND owner_id=? AND state='DRAFT'");$q->execute([$cid,$id]);
        $row=$q->fetch(PDO::FETCH_ASSOC);
        return $row?preview($chat,$cid,$row['body'],$row['route']):message($id,'Черновик закрыт.');
    }
    if (!preg_match('~^bc:([rsx]):(?:([a-z]{1,20}):)?(\d{1,18})$~D',$data,$m)) return message($id,'Неизвестное действие.');
    $action=$m[1];$route=$m[2]??'';$campaign=(int)$m[3];
    $s=$db->prepare('SELECT body,route,state FROM mailing_campaigns WHERE id=? AND owner_id=? LIMIT 1');
    $s->execute([$campaign,$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['state']!=='DRAFT') return message($id,'Этот черновик уже закрыт. Создать новый: /broadcast');
    if ($action==='r') {
        if(!array_key_exists($route,sectionRoutes()))return message($id,'Неизвестный раздел сайта.');
        $db->prepare("UPDATE mailing_campaigns SET route=? WHERE id=? AND owner_id=? AND state='DRAFT'")->execute([$route,$campaign,$id]);
        return preview($id,$campaign,$row['body'],$route);
    }
    if ($action==='x') {
        $db->prepare("UPDATE mailing_campaigns SET state='CANCELLED' WHERE id=? AND owner_id=? AND state='DRAFT'")->execute([$campaign,$id]);
        return message($id,'Отменено. Никому не отправляла. 🫶');
    }
    // Lock the draft and automatically select the LATEST subscribers every time.
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT state FROM mailing_campaigns WHERE id=? AND owner_id=? FOR UPDATE');
        $q->execute([$campaign,$id]);
        if ($q->fetchColumn()!=='DRAFT') { $db->rollBack();return message($id,'Эта рассылка уже подтверждена.'); }
        $db->prepare("UPDATE mailing_campaigns SET state='QUEUED',submitted_at=NOW() WHERE id=? AND owner_id=?")->execute([$campaign,$id]);
        $enq=$db->prepare("INSERT IGNORE INTO mailing_delivery(campaign_id,telegram_id)
            SELECT ?,CAST(u.telegram_id AS UNSIGNED) FROM users u
            LEFT JOIN mailing_subscribers s ON s.telegram_id=CAST(u.telegram_id AS UNSIGNED)
            WHERE u.daily_enabled=1 AND (s.subscribed IS NULL OR s.subscribed=1)");
        $enq->execute([$campaign]);
        $n=(int)$db->query('SELECT COUNT(*) FROM mailing_delivery WHERE campaign_id='.$campaign)->fetchColumn();
        $db->commit();
        return message($id,$n>0?'✅ Рассылка №'.$campaign.' в очереди для '.$n.' подписчиков. Она отправится при ближайшем запуске задания.':'Нет активных подписчиков. Сообщение никому не отправлено.');
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function ownsDraft(PDO $db,int $campaign,int $owner): bool {
    $q=$db->prepare("SELECT 1 FROM mailing_campaigns WHERE id=? AND owner_id=? AND state='DRAFT'");
    $q->execute([$campaign,$owner]);return (bool)$q->fetchColumn();
}
function processQueue(PDO $db): void {
    $got=(int)$db->query("SELECT GET_LOCK('".LOCK_NAME."',0)")->fetchColumn();
    if ($got!==1) {echo "ALREADY_RUNNING\n";return;}
    $start=microtime(true);$sent=0;$failed=0;
    try {
        $db->exec("UPDATE mailing_delivery SET status='RETRY',retry_after=UTC_TIMESTAMP() WHERE status='SENDING' AND attempts<4 AND updated_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
        $db->exec("UPDATE mailing_delivery SET status='FAILED' WHERE status='SENDING' AND attempts>=4 AND updated_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
        $sql="SELECT d.campaign_id,d.telegram_id,d.attempts,c.body,c.route FROM mailing_delivery d INNER JOIN mailing_campaigns c ON c.id=d.campaign_id INNER JOIN users u ON CAST(u.telegram_id AS UNSIGNED)=d.telegram_id AND u.daily_enabled=1 LEFT JOIN mailing_subscribers s ON s.telegram_id=d.telegram_id WHERE (s.subscribed IS NULL OR s.subscribed=1) AND c.state='QUEUED' AND (d.status='PENDING' OR (d.status='RETRY' AND (d.retry_after IS NULL OR d.retry_after<=UTC_TIMESTAMP()))) AND d.attempts<4 ORDER BY d.campaign_id,d.telegram_id LIMIT ".MAX_PER_RUN;
        $rows=$db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $claim=$db->prepare("UPDATE mailing_delivery SET status='SENDING',attempts=attempts+1 WHERE campaign_id=? AND telegram_id=? AND status IN ('PENDING','RETRY')");
        $finish=$db->prepare('UPDATE mailing_delivery SET status=?,retry_after=? WHERE campaign_id=? AND telegram_id=?');
        $disable=$db->prepare('UPDATE mailing_subscribers SET subscribed=0 WHERE telegram_id=?');
        foreach ($rows as $row) {
            if(microtime(true)-$start>55) break;
            $cid=(int)$row['campaign_id'];$chat=(int)$row['telegram_id'];
            $claim->execute([$cid,$chat]);if($claim->rowCount()!==1)continue;
            $result=telegramAPI('sendMessage',['chat_id'=>$chat,'text'=>$row['body'],'reply_markup'=>recipientKeyboard($row['route']),'disable_web_page_preview'=>true]);
            if ($result['ok']) {$finish->execute(['SENT',null,$cid,$chat]);$sent++;}
            else {
                $status=(int)$result['status'];
                if ($status===403 || $status===400) {$finish->execute(['FAILED',null,$cid,$chat]);$disable->execute([$chat]);$failed++;}
                elseif ((int)$row['attempts']+1>=4) {$finish->execute(['FAILED',null,$cid,$chat]);$failed++;}
                else {$delay=max(180,min(3600,$result['retry_after']+5));$finish->execute(['RETRY',gmdate('Y-m-d H:i:s',time()+$delay),$cid,$chat]);}
            }
            usleep(350000);
        }
    } finally {$db->query("SELECT RELEASE_LOCK('".LOCK_NAME."')");}
    echo json_encode(['done'=>true,'sent'=>$sent,'failed'=>$failed],JSON_UNESCAPED_UNICODE)."\n";
}

if (PHP_SAPI==='cli') {
    $action=$argv[1]??'--check';
    if ($action==='--check') {echo "SYNTAX_READY\n";exit(0);}
    if ($action==='--selftest') {
        $link=urlForRoute('q:love:honest-or-disappear');
        $keyboard=recipientKeyboard('q:love:honest-or-disappear');
        $okay=str_contains($link,'question=love%3Ahonest-or-disappear')
            && count($keyboard['inline_keyboard'])===1
            && count($keyboard['inline_keyboard'][0])===1
            && isset($keyboard['inline_keyboard'][0][0]['web_app'])
            && !isset($keyboard['inline_keyboard'][0][0]['url']);
        echo $okay?"OWNER_MAILING_SELFTEST_OK\n":"OWNER_MAILING_SELFTEST_FAILED\n";exit($okay?0:1);
    }
    if ($action==='--run') {try{$database=db();tables($database);processQueue($database);}catch(Throwable $e){fwrite(STDERR,"BROADCAST_FAILED\n");exit(1);}exit(0);}
    fwrite(STDERR,"Use --check or --run\n");exit(2);
}
if ($_SERVER['REQUEST_METHOD']!=='POST') respond(['ok'=>false,'error'=>'NOT_FOUND'],404);
try {
    $auth=(string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'');
    if($auth==='' || !hash_equals(hash('sha256','numerologia-online:webhook:v1:'.token()),$auth)) respond(['ok'=>false,'error'=>'FORBIDDEN'],403);
    $raw=file_get_contents('php://input',false,null,0,16385);
    if(!is_string($raw)||strlen($raw)>16384)respond(['ok'=>false,'error'=>'INVALID_REQUEST'],400);
    $update=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($update))respond(['ok'=>false,'error'=>'INVALID_REQUEST'],400);
    $data=$update['callback_query']??$update['message']??null;
    $chatId=(int)($data['message']['chat']['id']??$data['chat']['id']??0);
    $sender=(int)($data['from']['id']??0);
    $type=$data['message']['chat']['type']??$data['chat']['type']??'';
    if($chatId<=0||$chatId!==$sender||$type!=='private')respond(['ok'=>true,'ignored'=>true]);
    $database=db();tables($database);
    if(isset($update['callback_query'])) {
        $reply=handleCallback($database,$chatId,$update['callback_query']);
        acknowledge((string)($data['id']??''));
        respond($reply);
    }
    $text=$data['text']??null;
    if(!is_string($text)||strlen($text)>4096)respond(['ok'=>true,'ignored'=>true]);
    $replied=(string)($data['reply_to_message']['text']??'');
    $isReply=str_starts_with($replied,PROMPT) && ($data['reply_to_message']['from']['is_bot']??false)===true;
    respond(handleMessage($database,$chatId,trim($text),$isReply));
} catch(Throwable $e) {
    error_log('NUMEROLOGIA_OWNER_MAILING_ERROR');
    respond(['ok'=>false,'error'=>'BROADCAST_UNAVAILABLE'],503);
}
