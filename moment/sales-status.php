<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
try{
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love-paid.php';
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/wallet-real.php';
    $live=naRealWalletGate(naRealWalletConfig())&&momPaidEnabled()&&count(momPaidQuestions())===25;
    naReply(200,['ok'=>true,'love'=>$live]);
}catch(Throwable $e){naReply(200,['ok'=>true,'love'=>false]);}
