<?php
declare(strict_types=1);
// Only the published Love category. Private immutable cache, never a public answer bank.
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
        if($generate!==null){$answer=$generate($p,$title);}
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
    if(($input['question_id']??null)==='wedding-001'){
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
