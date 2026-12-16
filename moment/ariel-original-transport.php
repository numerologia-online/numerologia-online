<?php
declare(strict_types=1);
// Isolated transport for Ariel. The original consultation engine still selects
// messages, safety routes and validators. No fallback model or cached answers.
function nsArielTransport(array $messages,int $tokens,string $model,?callable $validator=null): string {
    if($model!=='google/gemini-3-flash-preview'||$tokens!==2800||$validator===null)
        throw new RuntimeException('ARIEL_TRANSPORT_PARAMETERS');
    if(count($messages)!==2||($messages[0]['role']??null)!=='system'||($messages[1]['role']??null)!=='user'
        ||!is_string($messages[0]['content']??null)||!is_string($messages[1]['content']??null))
        throw new RuntimeException('ARIEL_TRANSPORT_MESSAGES');
    $cfg=require dirname(__DIR__,3).'/private/numi-account-20261031/intimacy-live-config.php';
    $key=$cfg['cloudru_key']??null;
    unset($cfg);
    if(!is_string($key)||$key==='')throw new RuntimeException('KEY_NOT_CONFIGURED');
    $payload=json_encode(['model'=>$model,'messages'=>$messages,'max_tokens'=>$tokens,'stream'=>false],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $requestId=null;
    $handle=curl_init('https://foundation-models.api.cloud.ru/v1/chat/completions');
    if($handle===false)niCloudFailure('PROVIDER_NETWORK_ERROR',$model,0);
    try {
        $ok=curl_setopt_array($handle,[
            CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>95,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$key],
            CURLOPT_POSTFIELDS=>$payload,
            CURLOPT_HEADERFUNCTION=>static function($h,string $line)use(&$requestId):int {
                if(strncasecmp($line,'x-request-id:',13)===0)$requestId=niProviderTag(trim(substr($line,13)));
                return strlen($line);
            }
        ]);
        if(!$ok)throw new RuntimeException('ARIEL_TRANSPORT_SETUP');
        unset($key);
        $body=curl_exec($handle);
        $status=(int)curl_getinfo($handle,CURLINFO_HTTP_CODE);
        $errno=curl_errno($handle);
    } finally {curl_close($handle);}
    if($errno===28)niCloudFailure('PROVIDER_TIMEOUT',$model,$status,[],$requestId);
    if($errno!==0||$body===false)niCloudFailure('PROVIDER_NETWORK_ERROR',$model,$status,[],$requestId);
    // Keep the original refusal checks, response decoding and selected validator.
    return niCloudAnswer($body,$status,$model,$requestId,$validator);
}
