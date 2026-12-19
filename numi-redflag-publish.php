<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
// Upload only to ~/www/<domain>/ and open once. Delete immediately after successful deployment.
$token = 'qbX1r7HHoaO3FFZhcUUBJA';
if (!hash_equals($token, (string)($_GET['key'] ?? ''))) { http_response_code(404); exit('Not found'); }
$files = [
 'app.js',
 'redflag-categories.js',
 'redflag-feature.js',
 'redflag-text-bank.js',
 'data/redflag/categories/money-questions.js',
];
$revision = '04585090a1e57948530653080adfb064af084075';
$root = __DIR__;
$backupRoot = dirname(__DIR__,2) . '/private/numi-publish-backup-' . gmdate('Ymd-His');
if (!is_dir($root . '/data/redflag/categories') || !is_file($root . '/app.js')) { http_response_code(409); exit('WRONG FOLDER: put file in website root, NOT api'); }
if (!function_exists('curl_init')) { http_response_code(500); exit('CURL unavailable'); }
$contents = [];
foreach ($files as $file) {
  $url = 'https://raw.githubusercontent.com/numerologia-online/numerologia-online/' . $revision . '/' . $file;
  $c = curl_init($url);
  curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_USERAGENT=>'Numi-Safe-Publish/1.0',CURLOPT_HTTPHEADER=>['Accept: text/plain']]);
  $body = curl_exec($c);
  $http = (int)curl_getinfo($c,CURLINFO_HTTP_CODE);
  curl_close($c);
  if ($http !== 200 || !is_string($body) || strlen($body)<100 || strlen($body)>400000 || !preg_match('/(?:import|const|function|export|let)\s/', $body)) { http_response_code(502); exit('DOWNLOAD_FAILED: ' . $file . ' HTTP ' . $http . '. NO CHANGES MADE'); }
  $contents[$file] = $body;
}
if (!mkdir($backupRoot,0700,true) && !is_dir($backupRoot)) { http_response_code(500); exit('BACKUP_FAILED. NO CHANGES MADE'); }
$old=[];
foreach($files as $file) {
  $target=$root.'/'.$file;
  if(!is_file($target) || is_link($target)) { http_response_code(409); exit('FILE_MISSING_OR_LINK: '.$file.'. NO CHANGES MADE'); }
  $data=file_get_contents($target);
  if(!is_string($data)){http_response_code(500);exit('BACKUP_READ_FAILED. NO CHANGES MADE');}
  $old[$file]=$data;
  $out=$backupRoot.'/'.$file;
  if(!is_dir(dirname($out)) && !mkdir(dirname($out),0700,true) && !is_dir(dirname($out))) {http_response_code(500);exit('BACKUP_DIR_FAILED. NO CHANGES MADE');}
  if(file_put_contents($out,$data,LOCK_EX)!==strlen($data)) {http_response_code(500);exit('BACKUP_WRITE_FAILED. NO CHANGES MADE');}
}
$done=[];
foreach($files as $file) {
  $target=$root.'/'.$file;
  $tmp=tempnam(dirname($target),'.numi-');
  if(!$tmp || file_put_contents($tmp,$contents[$file],LOCK_EX)!==strlen($contents[$file]) || !chmod($tmp,0644) || !rename($tmp,$target)) {
    if($tmp && is_file($tmp)) @unlink($tmp);
    foreach($done as $previous) file_put_contents($root.'/'.$previous,$old[$previous],LOCK_EX);
    http_response_code(500);exit('WRITE_FAILED: '.$file.'. Previous updated files rolled back.');
  }
  $done[]=$file;
}
echo "UPDATED_RED_FLAG_5_FILES\nBACKUP_SAVED_OUTSIDE_WWW\n";
echo "IMPORTANT: Delete numi-redflag-publish.php from the site root NOW.\n";
