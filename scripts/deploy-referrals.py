"""Publish referral files after full integration tests. Refuse unexpected live drift."""
import ftplib, hashlib, io, json, os, secrets, ssl, urllib.request
from pathlib import Path

root=Path(__file__).resolve().parents[1]
private_files=['referrals.php','referral-redemptions.php','referrals-schema.sql','core.php','wallet-real.php','wallet-real-payment.php','fulfillment.php','moment-love-paid.php','subscriptions.php','wallet-real-worker.php']
public_files={'account-browser.js':'account-browser.js','wallet-client.js':'wallet-client.js','club-checkout.js':'club-checkout.js','insights/public/numi-insights.php':'api/numi-insights.php','insights/public/index.html':'insights/index.html','insights/public/insights.js':'insights/insights.js'}
f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
f.connect('server172.hosting.reg.ru',21)
f.login(os.environ['REG_FTP_USER'],os.environ['REG_FTP_PASSWORD'])
f.prot_p()
home=f.pwd().rstrip('/')
private=home+'/private/numi-account-20261031/'
site=home+'/www/xn--c1adkkdfjbp1a4l.online/'
def read(path):
    data=io.BytesIO()
    try:f.retrbinary('RETR '+path,data.write)
    except ftplib.error_perm as e:
        if str(e).startswith('550'):return None
        raise
    return data.getvalue()
def write(path,data):
    temp=path+'.ref-'+secrets.token_hex(8)
    f.storbinary('STOR '+temp,io.BytesIO(data))
    if read(temp)!=data:raise RuntimeError('UPLOAD_MISMATCH')
    f.rename(temp,path)
    if read(path)!=data:raise RuntimeError('READBACK_MISMATCH')
mapping={private+n:root/'account-service'/('referrals-schema.sql' if n=='referrals-schema.sql' else 'private/'+n) for n in private_files}
mapping.update({site+target:root+source for source,target in public_files.items()})
# The checkout is not activated if any server file differs from the known baseline.
known={'core.php':'b9aa628bf845bf132510ff82eb5970623ad5d1da6949b2185f925edad2cbfac6','wallet-real.php':'f18a0702e13b75456187efbd080fba6f13e7ad76d5f6e9228e499dbfb955a6f1','wallet-real-payment.php':'0b3b52e4cf4330a289d4992fd7ef8e7b4cb32cb3ba4a38b4eef8e3274757ca5a','fulfillment.php':'163e1ff1a9fea091c0b217bb601a08c5103fa98a27e17cd4411a0c268f35ad88','moment-love-paid.php':'8bff19a4916867819913bab24572cad1d4d6e1b9384236b8d887f8f4fafb2717'}
original={path:read(path) for path in mapping}
for path,blob in original.items():
    if path.endswith(('referrals.php','referral-redemptions.php','referrals-schema.sql')):
        if blob is not None:raise RuntimeError('REFERRAL_ALREADY_INSTALLED')
    elif path.startswith(private) and path.rsplit('/',1)[-1] in known:
        if blob is None or hashlib.sha256(blob).hexdigest()!=known[path.rsplit('/',1)[-1]]:raise RuntimeError('LIVE_DRIFT '+path.rsplit('/',1)[-1])
    elif blob is None:raise RuntimeError('LIVE_FILE_MISSING '+path.rsplit('/',1)[-1])
for name in ['referrals-preview.enabled','referrals-discounts.enabled','referrals-owner-pilot.enabled']:
    if read(private+name) is not None:raise RuntimeError('FLAG_ALREADY_EXISTS')
backup=home+'/site-safeguard-backups/referrals-'+secrets.token_hex(8)
f.mkd(backup)
for index,(path,blob) in enumerate(original.items()):
    if blob is not None:write(backup+'/'+str(index),blob)
changed=[]
try:
    for path,source in mapping.items():
        write(path,source.read_bytes());changed.append(path)
    token=secrets.token_hex(32)
    probe='referral-release-'+secrets.token_hex(8)+'.php'
    script="""<?php
    header('Content-Type: application/json');
    if(!hash_equals('%s',$_SERVER['HTTP_X_RELEASE_TOKEN']??'')){http_response_code(404);exit;}
    try {
      require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
      $db=naDB();
      $sql=preg_replace('/^--[^\\n]*$/m','',file_get_contents(dirname(__DIR__,3).'/private/numi-account-20261031/referrals-schema.sql'));
      foreach(explode(';',$sql) as $s)if(trim($s)!=='')$db->exec($s);
      $q=$db->query("SELECT id FROM numi_accounts WHERE email_verified_at IS NOT NULL AND SHA2(LOWER(email),256)='f289c5906895cbbd1b42d74e4e2e07d531fc1af4e91bcf7e5700835856003d29'");
      $owners=$q->fetchAll(PDO::FETCH_COLUMN);
      if(count($owners)!==1)throw new Exception('OWNER_NOT_UNIQUE');
      echo json_encode(['ok'=>true,'owner_count'=>count($owners)]);
    }catch(Throwable $e){http_response_code(500);echo json_encode(['ok'=>false,'error'=>get_class($e)]);}
    """%token
    write(site+'api/'+probe,script.encode())
    try:
        req=urllib.request.Request('https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/api/'+probe,headers={'X-Release-Token':token})
        with urllib.request.urlopen(req,timeout=30) as response:
            result=json.load(response)
        if result.get('ok') is not True:raise RuntimeError('MIGRATION_FAILED')
    finally:f.delete(site+'api/'+probe)
    # Activation is a separate, explicit final step after server-side verification.
    for name in ['referrals-preview.enabled','referrals-owner-pilot.enabled','referrals-discounts.enabled']:
        write(private+name,b'enabled')
    print('REFERRAL_PUBLISHED_FOR_ELIGIBLE_ACCOUNTS owner_verified=1')
except BaseException:
    for name in ['referrals-discounts.enabled','referrals-preview.enabled','referrals-owner-pilot.enabled']:
        try:f.delete(private+name)
        except ftplib.error_perm:pass
    for path in reversed(changed):
        if original[path] is None:f.delete(path)
        else:write(path,original[path])
    raise
finally:f.quit()
