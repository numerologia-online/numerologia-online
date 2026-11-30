"""Authenticated read-only production capability probe. Always removes the probe."""
import ftplib,ssl,os,io,secrets,json,urllib.request,hashlib,pathlib
f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=25)
f.connect('server172.hosting.reg.ru',21)
f.login(os.environ['REG_FTP_USER'],os.environ['REG_FTP_PASSWORD']);f.prot_p()
home=f.pwd().rstrip('/')
private=home+'/private/numi-account-20261031/'
root=home+'/www/xn--c1adkkdfjbp1a4l.online/'
token=secrets.token_hex(32);name='referral-check-'+secrets.token_hex(12)+'.php'
php="""<?php
header('Content-Type: application/json');header('Cache-Control: no-store');
if(!hash_equals('%s',$_SERVER['HTTP_X_CHECK_TOKEN']??'')){http_response_code(404);exit;}
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
$db=naDB();
$q=$db->query("SELECT COUNT(*) FROM numi_accounts WHERE email_verified_at IS NOT NULL AND SHA2(LOWER(email),256)='f289c5906895cbbd1b42d74e4e2e07d531fc1af4e91bcf7e5700835856003d29'");
$out=['php'=>PHP_VERSION,'db_version'=>$db->getAttribute(PDO::ATTR_SERVER_VERSION),'confirmed_owner_count'=>(int)$q->fetchColumn(),'tables'=>[]];
foreach(['numi_accounts','numi_orders','numi_entitlements','numi_real_wallet_spends','numi_referral_rewards'] as $table){$q=$db->query("SHOW TABLES LIKE '".$table."'");$out['tables'][$table]=(bool)$q->fetchColumn();}
echo json_encode($out);
"""%token
try:
    f.storbinary('STOR '+root+'api/'+name,io.BytesIO(php.encode()))
    req=urllib.request.Request('https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/api/'+name,headers={'X-Check-Token':token})
    print('SERVER_PREFLIGHT',json.load(urllib.request.urlopen(req,timeout=30)))
    for path in ['core.php','wallet-real.php','wallet-real-payment.php','fulfillment.php','moment-love-paid.php','subscriptions.php','wallet-real-worker.php']:
        b=io.BytesIO();f.retrbinary('RETR '+private+path,b.write)
        print('LIVE_SHA256',path,hashlib.sha256(b.getvalue()).hexdigest())
        target=pathlib.Path('live-code/account-service/private')/path;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(b.getvalue())
    for path,remote in [('account-browser.js','account-browser.js'),('wallet-client.js','wallet-client.js'),('club-checkout.js','club-checkout.js'),('insights/public/numi-insights.php','api/numi-insights.php'),('insights/public/index.html','insights/index.html'),('insights/public/insights.js','insights/insights.js')]:
        b=io.BytesIO();f.retrbinary('RETR '+root+remote,b.write)
        target=pathlib.Path('live-code')/path;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(b.getvalue())
finally:
    f.delete(root+'api/'+name);f.quit()
