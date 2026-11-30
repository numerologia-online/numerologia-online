"""Patch payment module imports on live entry pages without replacing unrelated work."""
import ftplib,ssl,io,os,re,secrets,hashlib,subprocess,json,urllib.request
from pathlib import Path
f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
f.connect('server172.hosting.reg.ru',21);f.login(os.environ['REG_FTP_USER'],os.environ['REG_FTP_PASSWORD']);f.prot_p()
home=f.pwd().rstrip('/');root=home+'/www/xn--c1adkkdfjbp1a4l.online/'
def read(p):
 b=io.BytesIO();f.retrbinary('RETR '+root+p,b.write);return b.getvalue()
def put(p,data):
 temp=p+'.report-'+secrets.token_hex(8)
 f.storbinary('STOR '+temp,io.BytesIO(data));b=io.BytesIO();f.retrbinary('RETR '+temp,b.write);assert b.getvalue()==data
 f.rename(temp,p);b=io.BytesIO();f.retrbinary('RETR '+p,b.write);assert b.getvalue()==data

def blob(data):return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()
expected={'store-entry.js':'b852140b237ed14663c0e700afb3bd738a41addb','shared-offer.js':'cf5b2f15850631760b72b3a374ee7352ee14b5d8','club-checkout.js':'6070f3482480abfdec30e7153ceed9570e17a24f','pro/pro.js':'b6b7ea5ab55a9a144861ea0687546844ccf62c38'}
js=['store-entry.js','shared-offer.js','club-checkout.js','pro/pro.js','wallet-client.js','account-browser.js','auth-profile.js','app.js','year-feature.js','compatibility-feature.js','redflag-feature.js','destiny-code-feature.js','child/child.js','moment/moment.js']
html=['index.html','pro/index.html','year/index.html','child/index.html','moment/index.html']
old={p:read(p) for p in js+html}
for p,sha in expected.items():assert blob(old[p])==sha,'LIVE_DRIFT '+p
names='|'.join(re.escape(p.rsplit('/',1)[-1]) for p in js)
pattern=re.compile(r'''(["'])([^"'\s?]*(?:'''+names+r'''))(?:\?[^"'\s]*)?\1''')
def refresh(s):return pattern.sub(lambda m:m[1]+m[2]+'?v=reports-bonus-20261130'+m[1],s)
new={}
for p in js+html:
 source=Path(p).read_text() if p in expected else old[p].decode()
 data=refresh(source).encode()
 if data!=old[p]:new[p]=data
# Syntax-check the exact bytes to be uploaded, including patched live modules.
import tempfile
with tempfile.TemporaryDirectory() as d:
 for p,data in new.items():
  if p.endswith('.js'):
   target=Path(d)/p.replace('/','__');target.write_bytes(data)
   subprocess.run(['node','--check',str(target)],check=True)
backup=home+'/site-safeguard-backups/report-bonus-'+secrets.token_hex(8);f.mkd(backup)
for p in new:put(backup+'/'+p.replace('/','__'),old[p])
changed=[];probe='report-club-check-'+secrets.token_hex(12)+'.php';token=secrets.token_hex(32)
try:
 # Dependencies first, then entry HTML. No account/order mutations.
 for p,data in new.items():put(root+p,data);changed.append(p)
 php="""<?php
 header('Content-Type: application/json');header('Cache-Control: no-store');
 if(!hash_equals('%s',$_SERVER['HTTP_X_VERIFY_TOKEN']??'')){http_response_code(404);exit;}
 require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
 require_once dirname(__DIR__,3).'/private/numi-account-20261031/wallet-real.php';
 $db=naDB();$a=naByIdentity($db,'telegram','8438426778');if(!$a){http_response_code(404);exit;}
 $active=naRealWalletHasAccess($db,$a,'club_month','club');
 $q=naRealWalletQuote($db,$a,['product_code'=>'life_full','birth_date'=>'1986-09-09'],static fn()=>true);
 echo json_encode(['club_active'=>$active,'report_price_kopeks'=>$q['price_kopeks'],'bonus_available_kopeks'=>$q['bonus_available_kopeks']]);
 """%token
 put(root+'api/'+probe,php.encode())
 origin='https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai'
 req=urllib.request.Request(origin+'/api/'+probe,headers={'X-Verify-Token':token})
 with urllib.request.urlopen(req,timeout=30) as r:result=json.load(r)
 assert result['club_active'] is True and result['report_price_kopeks']==49000,'Account Club not active'
 print('ACCOUNT_REPORT_PRICE_VERIFIED',json.dumps(result))
 # Verify fresh public modules and the standalone pages expose the new imports.
 for p in ['wallet-client.js','store-entry.js','shared-offer.js','club-checkout.js','redflag-feature.js','moment/moment.js','index.html','pro/index.html','year/index.html','child/index.html','moment/index.html']:
  req=urllib.request.Request(origin+'/'+p+'?v=reports-bonus-20261130&verify='+secrets.token_hex(5),headers={'Cache-Control':'no-cache'})
  with urllib.request.urlopen(req,timeout=30) as r:actual=r.read()
  assert actual==new.get(p,old[p]),'PUBLIC_MISMATCH '+p
 print('ALL_REPORT_BONUS_ENTRYPOINTS_PUBLISHED_AND_VERIFIED',len(new))
except BaseException:
 for p in reversed(changed):put(root+p,old[p])
 print('REPORT_UI_ROLLED_BACK');raise
finally:
 try:f.delete(root+'api/'+probe)
 except ftplib.error_perm:pass
 f.quit()
