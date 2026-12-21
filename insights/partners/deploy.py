"""Independent partners release. No browser, no payment or existing account changes."""
import ftplib, ssl, os, io, pathlib, re, secrets, json, time, base64, urllib.request, urllib.error
ROOT = pathlib.Path(__file__).resolve().parent
DOMAIN = "xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
def http(path, data=None, headers=None):
    req=urllib.request.Request("https://"+DOMAIN+"/"+path, data=data,
        headers={"Cache-Control":"no-cache", **(headers or {})})
    try:
        with urllib.request.urlopen(req,timeout=25) as r: return r.status,r.read(1000000)
    except urllib.error.HTTPError as e: return e.code,e.read(100000)
def main():
    ftp=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=35)
    ftp.connect("server172.hosting.reg.ru",21)
    ftp.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"])
    ftp.prot_p(); ftp.set_pasv(True)
    home=ftp.pwd().rstrip("/"); site=None
    def read(path,optional=False):
        b=io.BytesIO()
        try: ftp.retrbinary("RETR "+path,b.write)
        except ftplib.error_perm as e:
            if optional and str(e).startswith("550"): return None
            raise
        return b.getvalue()
    def mkdir(path):
        try: ftp.mkd(path)
        except ftplib.error_perm: ftp.cwd(path)
    def write(path,data):
        ftp.storbinary("STOR "+path,io.BytesIO(data))
        if read(path)!=data: raise RuntimeError("FTPS read-back failed")
    touched=[]; snapshots={}
    try:
        # The current domain can be an alias of the old REG.RU webroot.
        status,live=http("index.html?partners_root_check="+str(time.time_ns()))
        if status!=200: raise RuntimeError("Canonical homepage unavailable for webroot verification")
        for candidate in (DOMAIN,"xn--c1adkkdfjbp1a4l.online"):
            test=home+"/www/"+candidate
            if read(test+"/index.html",True)==live:
                site=test
                break
        if site is None: raise RuntimeError("DOMAIN_WEBROOT_NOT_VERIFIED")
        for path in ["/api","/assets","/insights"]:
            ftp.cwd(site+path)
        if b"naDB" not in read(home+"/private/numi-account-20261031/core.php"): raise RuntimeError("Account backend not found")
        guard=read(site+"/.htaccess")
        desired={
            "api/numi-partners.php":(ROOT/"numi-partners.php").read_bytes(),
            "insights/partners/index.html":(ROOT/"index.html").read_bytes(),
            "insights/partners/partners.js":(ROOT/"partners.js").read_bytes(),
            "assets/numi-partner-referral.js":(ROOT/"referral-client.js").read_bytes(),
            "insights/partners/view.html":(ROOT/"view.html").read_bytes(),
            "insights/partners/view.js":(ROOT/"view.js").read_bytes(),
        }
        mkdir(site+"/insights/partners")
        index=read(site+"/index.html")
        script=b'<script defer src="/assets/numi-partner-referral.js?v=3"></script>'
        previous=b'/assets/numi-partner-referral.js?v=2'
        if index.count(previous)==1:
            desired["index.html"]=index.replace(previous,b'/assets/numi-partner-referral.js?v=3',1)
        elif index.count(b'/assets/numi-partner-referral.js?v=3')==1:
            pass
        elif b"numi-partner-referral.js" not in index:
            if index.lower().count(b"</body>")!=1: raise RuntimeError("Ambiguous home insertion")
            desired["index.html"]=re.sub(b"</body>",lambda m:script+b"\n"+m.group(),index,count=1,flags=re.I)
        else:
            raise RuntimeError("Unknown or duplicated partner script hook")
        browser=read(site+"/account-browser.js")
        if b"numi_partner_hint=1" not in browser:
            anchor=b"    return json;\n  }"
            if browser.count(anchor)!=1: raise RuntimeError("Auth hook anchor changed; no overwrite")
            hook=b"    if(['register','login','telegram'].includes(action) && document.cookie.includes('numi_partner_hint=1')) {\n      fetch('/api/numi-partners.php?action=bind',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:'{}'}).catch(()=>{});\n    }\n"
            desired["account-browser.js"]=browser.replace(anchor,hook+anchor,1)
        # Back up all replaced files outside the public directory before writes.
        mkdir(home+"/site-safeguard-backups")
        backup=home+"/site-safeguard-backups/partners-"+secrets.token_hex(8)
        mkdir(backup)
        for p,new in desired.items():
            old=read(site+"/"+p,True); snapshots[p]=old
            if p=="index.html" and old!=index: raise RuntimeError("Homepage changed during planning")
            if p=="account-browser.js" and old!=browser: raise RuntimeError("Account browser code changed during planning")
            if old is not None: write(backup+"/"+p.replace("/","__")+".bak",old)
            if p=="api/numi-partners.php" and old is not None and b"function npReport" not in old: raise RuntimeError("Unknown existing API")
            if p=="insights/partners/index.html" and old is not None and b"partner-rate" not in old: raise RuntimeError("Unknown existing dashboard")
            if p=="insights/partners/partners.js" and old is not None and b"numi-partners.php" not in old: raise RuntimeError("Unknown existing dashboard JS")
            if p=="assets/numi-partner-referral.js" and old is not None and b"NumiPartnerReferralLoaded" not in old: raise RuntimeError("Unknown existing referral JS")
        print("PARTNERS backups verified",flush=True)
        # Additive schema only, using the existing authenticated one-time installation pattern.
        token=secrets.token_urlsafe(36)
        probe="api/partners-install-"+secrets.token_hex(16)+".php"
        sql=base64.b64encode((ROOT/"schema.sql").read_bytes()).decode()
        code="""<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Content-Type: application/json');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!hash_equals('__TOKEN__',$_SERVER['HTTP_X_NUMI_INSTALL']??'')){http_response_code(404);exit;}
try{
require dirname(__DIR__,3).'/private/db.php';
$db=getDB(); $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec("SET time_zone='+00:00'");
$db->query("SELECT id,created_at FROM numi_accounts LIMIT 0");
$db->query("SELECT id,account_id,amount_kopeks,provider,status,verified_at,created_at,currency FROM numi_orders LIMIT 0");
$expected=['numi_partner_codes','numi_partner_tokens','numi_partner_clicks','numi_partner_accounts','numi_partner_view_keys','numi_partner_payouts'];
$sql=base64_decode('__SQL__',true);
$statements=array_values(array_filter(array_map('trim',explode(';',$sql))));
if(count($statements)!==6)throw new RuntimeException('SCHEMA');
foreach($statements as $i=>$s){
 if(!preg_match('/CREATE TABLE IF NOT EXISTS '.$expected[$i].'/i',$s))throw new RuntimeException('SCHEMA');
 $db->exec($s);
}
foreach($expected as $table)$db->query('SELECT 1 FROM '.$table.' LIMIT 0');
// Verify the schema without creating, changing or depending on any specific partner.
$db->query("SELECT partner_id,view_key FROM numi_partner_view_keys LIMIT 0");
$db->query("SELECT partner_id,amount_kopeks,request_key,recorded_at FROM numi_partner_payouts LIMIT 0");
echo json_encode(['ok'=>true,'tables'=>6]);
}catch(Throwable $e){http_response_code(503);echo json_encode(['ok'=>false,'error'=>get_class($e)]);}
""".replace("__TOKEN__",token).replace("__SQL__",sql)
        try:
            write(site+"/"+probe,code.encode())
            status,body=http(probe,b"{}",{"Content-Type":"application/json","X-Numi-Install":token})
            if status!=200 or json.loads(body).get("tables")!=6: raise RuntimeError("Isolated schema installation failed")

        finally:
            ftp.delete(site+"/"+probe)
        print("PARTNERS isolated schema ready; existing tables unchanged",flush=True)
        try:
            for p,new in desired.items():
                target=site+"/"+p
                if read(target,True)!=snapshots[p]: raise RuntimeError("Concurrent live change: "+p)
                if snapshots[p]==new: continue
                touched.append(p)
                write(target,new)
            status,body=http("api/numi-partners.php?action=partners")
            if status!=401 or json.loads(body).get("error")!="OWNER_LOGIN_REQUIRED": raise RuntimeError("Owner protection failed")
            status,body=http("api/numi-partners.php?action=visit",b'{"code":"nonexistent-'+secrets.token_hex(12).encode()+b'"}',{"Content-Type":"application/json","Origin":"https://"+DOMAIN})
            if status!=404 or json.loads(body).get("error")!="UNKNOWN_PARTNER": raise RuntimeError("Referral API unavailable")
            status,body=http("api/numi-partners.php?action=visit",b'{"id":"000001"}',{"Content-Type":"application/json","Origin":"https://"+DOMAIN})
            if status!=400: raise RuntimeError("Invalid numeric identifier accepted")
            headers={"Content-Type":"application/json","Origin":"https://"+DOMAIN}
            status,body=http("api/numi-partners.php?action=view_link",b'{"code":"nonexistent"}',headers)
            if status!=401: raise RuntimeError("Private link creation not protected")
            status,body=http("api/numi-partners.php?action=partner_view",json.dumps({"key":secrets.token_hex(32)}).encode(),headers)
            if status!=404: raise RuntimeError("Invalid key not rejected")
            status,body=http("api/numi-partners.php?action=record_payout",b'{"code":"nonexistent","amount_kopeks":100,"request_key":"00000000000000000000000000000000"}',headers)
            if status!=401 or json.loads(body).get("error")!="OWNER_LOGIN_REQUIRED": raise RuntimeError("Manual payouts not owner-protected")
            status,body=http("api/numi-partners.php?action=payout_history",b'{"code":"nonexistent"}',headers)
            if status!=401: raise RuntimeError("Owner payout history not protected")
            print("PARTNERS payout mutation and owner history require owner session",flush=True)
            print("PARTNERS read-only dashboard rejects invalid keys and unauthorized issuance",flush=True)
            for p in ["insights/partners/index.html","insights/partners/partners.js","assets/numi-partner-referral.js","insights/partners/view.html","insights/partners/view.js"]:
                status,body=http(p+"?release="+str(time.time_ns()))
                if status!=200 or body!=desired[p]: raise RuntimeError("Public asset check failed: "+p)
            status,body=http("index.html?partners_hook="+str(time.time_ns()))
            if status!=200 or body.count(b'/assets/numi-partner-referral.js?v=3')!=1: raise RuntimeError("Numeric referral hook not live")
            if read(site+"/.htaccess")!=guard: raise RuntimeError("Security baseline changed")
            print("PARTNERS success=true owner_protected=true api_verified=true",flush=True)
        except BaseException:
            for p in reversed(touched):
                try:
                    if snapshots[p] is None: ftp.delete(site+"/"+p)
                    else: write(site+"/"+p,snapshots[p])
                except Exception: print("PARTNERS rollback_failed="+p,flush=True)
            raise
    finally:
        try: ftp.quit()
        except Exception: ftp.close()
if __name__=="__main__": main()
