<?php
declare(strict_types=1);
// Only one calculated day entry is returned. The full bank is outside the web root.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function npdReply(int $status,array $body): never {
    http_response_code($status);
    echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit;
}
try {
    if (($_SERVER['REQUEST_METHOD']??'GET')!=='GET') npdReply(405,['ok'=>false]);
    $energy=$_GET['energy']??null;
    $position=$_GET['position']??null;
    if (!is_string($energy)||!preg_match('/^(?:[1-9]|1[0-9]|2[0-2])$/D',$energy)
        ||!is_string($position)||!preg_match('/^(?:[1-9]|[12][0-9]|3[01])$/D',$position))
        npdReply(400,['ok'=>false]);
    $path=dirname(__DIR__,3).'/private/numi-personal-day-v20261130/bank.json';
    $raw=file_get_contents($path);
    if (!is_string($raw)) npdReply(503,['ok'=>false]);
    $bank=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    $item=$bank[$energy][$position]??null;
    if (!is_array($item)||!is_string($item['text']??null)) npdReply(503,['ok'=>false]);
    npdReply(200,['ok'=>true,'text'=>$item['text'],'todayNeed'=>$item['todayNeed'],'todayAvoid'=>$item['todayAvoid']]);
} catch (Throwable $e) {
    error_log('NUMI_PERSONAL_DAY_LOCAL:'.get_class($e));
    npdReply(503,['ok'=>false]);
}
