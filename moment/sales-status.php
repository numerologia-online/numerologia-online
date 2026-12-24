<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
naHeaders();
try{
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/moment-love-paid.php';
    require_once dirname(__DIR__,3).'/private/numi-account-20261031/wallet-real.php';
    $live=naRealWalletGate(naRealWalletConfig())&&momPaidEnabled()&&count(momPaidQuestions())===25;
    $money=naRealWalletGate(naRealWalletConfig())&&function_exists("momMoneyPaidEnabled")&&momMoneyPaidEnabled()&&is_file(dirname(__DIR__,3).'/private/numi-account-20261031/moment-money001.php');
    $money25=naRealWalletGate(naRealWalletConfig())&&function_exists('momMoney25Enabled')&&momMoney25Enabled();
    $self25=naRealWalletGate(naRealWalletConfig())&&momSelfEnabled();
    $home25=naRealWalletGate(naRealWalletConfig())&&momHomeEnabled();
    $future25=naRealWalletGate(naRealWalletConfig())&&momFutureEnabled();
    naReply(200,['ok'=>true,'love'=>$live,'money'=>$money,'money25'=>$money25,'self25'=>$self25,'future25'=>$future25,'home25'=>$home25,'year2027'=>(naRealWalletGate(naRealWalletConfig())&&function_exists('mom2027Generate')),'dates25'=>(naRealWalletGate(naRealWalletConfig())&&function_exists('momDatesGenerate')&&momPaidResourceEnabled('moment:dates-002:1986-09-09:1986-09-09:2027-01-01')),'friends25'=>(naRealWalletGate(naRealWalletConfig())&&momFriendsEnabled()),'men_ids'=>(naRealWalletGate(naRealWalletConfig())?momMenSaleIds():[]),'family_ids'=>(naRealWalletGate(naRealWalletConfig())?momFamilySaleIds():[]),'choice25'=>(naRealWalletGate(naRealWalletConfig())&&momChoiceEnabled()),'work25'=>(naRealWalletGate(naRealWalletConfig())&&momWorkEnabled())]);
}catch(Throwable $e){naReply(200,['ok'=>true,'love'=>false,'money'=>false]);}
