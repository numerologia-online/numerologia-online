<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
http_response_code(410);
exit;

const VISION_DESIGN_PROMPT = 'Создай профессиональную дизайнерскую карту желаний в вертикальном формате 9:16. Сохрани строго девять секторов, их расположение, все фотографии, внешность человека в центральном секторе, желания на русском языке и денежный код без изменений. Создай дорогое, эстетичное, гармоничное оформление с красивой типографикой, изящными границами секторов и декоративными деталями. Избегай примитивной таблицы и хаотичного коллажа. Не добавляй посторонние фотографии и надписи';
const VISION_CLOUD_KEY = '__CLOUDRU_KEY_BASE64__';
function visionError(int $status,string $message): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error'=>$message],JSON_UNESCAPED_UNICODE);
    exit;
}
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') visionError(405,'Метод не поддерживается.');
$origin=$_SERVER['HTTP_ORIGIN']??'';
$host=$_SERVER['HTTP_HOST']??'';
if (!$host || $origin!=='https://'.$host || (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin')) visionError(403,'Доступ закрыт.');
try {
    if (!naTestOwner(naCurrent(naDB()))) visionError(403,'Доступ закрыт.');
} catch (Throwable $e) { visionError(403,'Доступ закрыт.'); }
if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='image/jpeg') visionError(415,'Нужна карта в формате JPEG.');
if ((int)($_SERVER['CONTENT_LENGTH']??0)>8000000) visionError(413,'Карта слишком большая.');
$bytes=file_get_contents('php://input',false,null,0,8000001);
if ($bytes===false || strlen($bytes)>8000000) visionError(413,'Карта слишком большая.');
$info=@getimagesizefromstring($bytes);
if (!$info || $info[2]!==IMAGETYPE_JPEG || $info[0]!==1080 || $info[1]!==1920) visionError(400,'Неверный размер карты.');
$key=base64_decode(VISION_CLOUD_KEY,true);
if (!$key || str_contains(VISION_CLOUD_KEY,'__CLOUDRU')) visionError(503,'Ключ сервиса не настроен.');
$lock=@fopen(sys_get_temp_dir().'/numi-vision-'.hash('sha256',__DIR__).'.lock','c+');
if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) visionError(429,'Генерация уже выполняется. Подождите.');
$last=(int)stream_get_contents($lock);
if ($last && time()-$last<15) { flock($lock,LOCK_UN); fclose($lock); visionError(429,'Подождите немного перед новой генерацией.'); }
ftruncate($lock,0); rewind($lock); fwrite($lock,(string)time()); fflush($lock);
$uri='data:image/jpeg;base64,'.base64_encode($bytes);
$body=json_encode(['model'=>'google/gemini-2.5-flash-image','messages'=>[['role'=>'user','content'=>[['type'=>'text','text'=>VISION_DESIGN_PROMPT],['type'=>'image_url','image_url'=>['url'=>$uri]]]]],'stream'=>false],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$ch=curl_init('https://foundation-models.api.cloud.ru/v1/chat/completions');
curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>240,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$key]]);
$response=curl_exec($ch);
$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
curl_close($ch);
flock($lock,LOCK_UN); fclose($lock);
if (!is_string($response) || $status!==200) visionError(502,'Cloud.ru не смог создать карту. Попробуйте позже.');
$result=json_decode($response,true);
function visionImage(mixed $value): ?string {
    if (is_string($value) && preg_match('~^data:image/(?:png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$~D',$value,$m)) {
        $raw=base64_decode($m[1],true);
        if ($raw!==false && strlen($raw)<=18000000 && @getimagesizefromstring($raw)) return $raw;
    }
    if (is_array($value)) foreach ($value as $child) { $found=visionImage($child); if ($found!==null) return $found; }
    return null;
}
$image=visionImage($result['choices']??[]);
if ($image===null) visionError(502,'Сервис не вернул изображение.');
header('Content-Type: application/octet-stream');
echo $image;
