"""Publish only the bonus lifecycle. Back up live files and preserve unrelated edits."""
import difflib, ftplib, io, json, os, pathlib, re, secrets, ssl, subprocess, tempfile, time
from urllib.request import Request, urlopen

DOMAIN="xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
HOST="server172.hosting.reg.ru"
PRIVATE=["bonus-lifecycle.php","referral-redemptions.php","referrals.php","wallet-real.php",
         "subscriptions.php","wallet-real-payment.php","core.php"]
PUBLIC=["bonus-ui.js","wallet-client.js","club-checkout.js","club-plans.js","account-browser.js","prices.html","index.html"]
PATHS=["account-service/private/"+p for p in PRIVATE]+PUBLIC
NEW={"account-service/private/bonus-lifecycle.php","bonus-ui.js"}
LIMIT=4000000

def http(path,body=None,token=None):
    headers={"Cache-Control":"no-cache","User-Agent":"Numi release verification","Origin":"https://"+DOMAIN,"Referer":"https://"+DOMAIN+"/"}
    if body is not None:headers["Content-Type"]="application/json"
    if token:headers["X-Numi-Migration"]=token
    req=Request("https://"+DOMAIN+"/"+path+("" if body is not None else "?v="+str(time.time_ns())),data=body,headers=headers)
    with urlopen(req,timeout=30) as r:
        if r.status!=200:raise RuntimeError("HTTP_STATUS "+path)
        return r.read(LIMIT+1)

def health():
    return json.loads(http("api/numi-account.php",b'{"action":"health"}'))

def merge(path,live):
    desired=pathlib.Path(path).read_bytes()
    if path in NEW:
        if live is not None and live!=desired:raise RuntimeError("NEW_FILE_EXISTS "+path)
        return desired
    if live is None:raise RuntimeError("LIVE_FILE_MISSING "+path)
    baseline=subprocess.check_output(["git","show","230d7d99e6ecaa3e8eaff8b84d7fc8ae3744d2c0:"+path])
    if live==baseline or live==desired:return desired
    # The live checkout splitter has an extra guard inside the function
    # replaced by this release. Keep all other live functions intact.
    if path=="account-service/private/referral-redemptions.php":
        marker=b"function nrCheckoutSplit("
        if live.count(marker)!=1 or baseline.count(marker)!=1:
            raise RuntimeError("CHECKOUT_ANCHOR_CONFLICT "+path)
        live_prefix,live_tail=live.split(marker,1)
        base_prefix,base_tail=baseline.split(marker,1)
        if live_prefix.replace(b"\r\n",b"\n")==base_prefix.replace(b"\r\n",b"\n"):
            live=base_prefix+marker+base_tail
    # Ignore differences consisting solely of trailing blank lines.
    if live.rstrip(b"\r\n")==baseline.rstrip(b"\r\n"):
        return desired
    if live.rstrip(b"\r\n")==desired.rstrip(b"\r\n"):
        return live
    crlf=b"\r\n" in live
    if crlf and live.count(b"\r\n")!=live.count(b"\n"):raise RuntimeError("MIXED_LINE_ENDINGS "+path)
    with tempfile.TemporaryDirectory() as td:
        files=[pathlib.Path(td)/x for x in ("live","base","desired")]
        for f,b in zip(files,(live,baseline,desired)):f.write_bytes(b.replace(b"\r\n",b"\n"))
        proc=subprocess.run(["git","merge-file","-p","-q",*map(str,files)],capture_output=True)
        if proc.returncode:
            base_lines=baseline.decode().replace("\r\n","\n").splitlines()
            def changes(data):
                lines=data.decode().replace("\r\n","\n").splitlines()
                result=[]
                for tag,a,b,c,d in difflib.SequenceMatcher(None,base_lines,lines,autojunk=False).get_opcodes():
                    if tag=="equal":continue
                    names=re.findall(r"^function (\w+)", "\n".join(base_lines[:a+1]),re.M)
                    result.append((tag,a+1,b,names[-1] if names else "header"))
                return result
            print("MERGE_DIAGNOSTIC",path,"live",changes(live),"desired",changes(desired),flush=True)
            raise RuntimeError("LIVE_MERGE_CONFLICT "+path)
    return proc.stdout.replace(b"\n",b"\r\n") if crlf else proc.stdout

def lint(path,data):
    if path.endswith(".js"):subprocess.run(["node","--input-type=module","--check"],input=data,check=True)
    if path.endswith(".php"):
        with tempfile.NamedTemporaryFile(suffix=".php") as f:
            f.write(data);f.flush();subprocess.run(["php","-l",f.name],check=True)

def main():
    if health().get("database") is not True:raise RuntimeError("API_UNAVAILABLE")
    ftp=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
    ftp.connect(HOST,21);ftp.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"]);ftp.prot_p();ftp.set_pasv(True)
    home=ftp.pwd().rstrip("/");private=home+"/private/numi-account-20261031/"
    stamp=os.environ["GITHUB_RUN_ID"]+"-"+os.environ.get("GITHUB_RUN_ATTEMPT","1")
    def read(path,optional=False):
        b=io.BytesIO()
        def chunk(data):
            if b.tell()+len(data)>LIMIT:raise RuntimeError("FTP_LIMIT")
            b.write(data)
        try:ftp.retrbinary("RETR "+path,chunk)
        except ftplib.error_perm as e:
            if optional and str(e).startswith("550"):return None
            raise
        return b.getvalue()
    def write(path,data):
        ftp.storbinary("STOR "+path,io.BytesIO(data))
        if read(path)!=data:raise RuntimeError("FTP_READBACK")
    def atomic(path,data):
        tmp=path+".release-"+stamp
        write(tmp,data)
        try:ftp.rename(tmp,path)
        except BaseException:
            try:ftp.delete(tmp)
            except Exception:pass
            raise
        if read(path)!=data:raise RuntimeError("FTP_ATOMIC_READBACK")
    before={};after={};targets={};touched=[];migration_path=None;token=None;root=None
    try:
        index=http("index.html");root=None
        for domain in (DOMAIN,"xn--c1adkkdfjbp1a4l.online"):
            candidate=home+"/www/"+domain+"/"
            try:
                if read(candidate+"index.html")==index:root=candidate;break
            except ftplib.error_perm:pass
        if root is None:raise RuntimeError("DOMAIN_WEBROOT_NOT_VERIFIED")
        conflicts=[]
        for path in PATHS:
            target=private+path.split("/")[-1] if path.startswith("account-service/private/") else root+path
            targets[path]=target;before[path]=read(target,path in NEW)
            try:after[path]=merge(path,before[path])
            except RuntimeError as e:
                conflicts.append(str(e));continue
            lint(path,after[path]);print("PREFLIGHT_OK",path,flush=True)
        if conflicts:raise RuntimeError("PREFLIGHT_CONFLICTS "+str(conflicts))
        backup=home+"/private/numi-bonus-backup-"+stamp;ftp.mkd(backup)
        for path,data in before.items():
            if data is not None:write(backup+"/"+path.replace("/","__")+".bak",data)
        print("ALL_BACKUPS_VERIFIED",flush=True)
        # One-use authenticated migration. No credentials or customer data leave the server.
        token=secrets.token_hex(32);name="numi-bonus-migrate-"+secrets.token_hex(16)+".php"
        migration=("""<?php
declare(strict_types=1);
if($_SERVER['REQUEST_METHOD']!=='POST' || !hash_equals('TOKEN_VALUE',$_SERVER['HTTP_X_NUMI_MIGRATION']??'')){http_response_code(404);exit;}
try {
require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';
$db=naDB();
$body=json_decode(file_get_contents('php://input'),true);
if(($body['action']??'')==='check'){
  $n=(int)$db->query('SELECT COALESCE(SUM(burned_kopeks),0) FROM numi_bonus_burn_totals')->fetchColumn();
  header('Content-Type: application/json');echo json_encode(['ok'=>true,'burned'=>$n]);exit;
}
$db->exec('CREATE TABLE IF NOT EXISTS numi_bonus_burn_totals (account_id VARCHAR(64) NOT NULL PRIMARY KEY,burned_kopeks BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB');
header('Content-Type: application/json');echo '{"ok":true}';
} catch(Throwable $e){http_response_code(500);echo '{"ok":false}';}
""").replace("TOKEN_VALUE",token).encode()
        # API files are in webroot/api. dirname(__DIR__,3) reaches the hosting home.
        migration_path=root+"api/"+name
        write(migration_path,migration)
        if json.loads(http("api/"+name,b"{}",token)).get("ok") is not True:raise RuntimeError("MIGRATION_FAILED")
        print("SCHEMA_READY",flush=True)
        for path in PATHS:
            if read(targets[path],path in NEW)!=before[path]:raise RuntimeError("CONCURRENT_EDIT "+path)
            if before[path]==after[path]:continue
            touched.append(path);atomic(targets[path],after[path]);print("FTP_VERIFIED",path,flush=True)
        for path in PATHS:
            if read(targets[path])!=after[path]:raise RuntimeError("FINAL_FTP_MISMATCH "+path)
            if path in PUBLIC and http(path)!=after[path]:raise RuntimeError("HTTPS_MISMATCH "+path)
        for _ in range(5):
            if health().get("bonus_lifecycle_ready") is True:break
            time.sleep(3)
        else:raise RuntimeError("LIVE_BONUS_HEALTH_FAILED")
        print("BONUS_LIFECYCLE_PRODUCTION_VERIFIED",flush=True)
    except BaseException:
        if touched:
            # Old code cannot account for irreversible burns. Roll back only
            # after checking the ledger through the authenticated migration endpoint.
            try:
                status=json.loads(http("api/"+name,b'{"action":"check"}',token))
                safe=status.get("ok") is True and status.get("burned")==0
            except Exception:safe=False
            if safe:
                for path in reversed(touched):
                    try:
                        if before[path] is None:ftp.delete(targets[path])
                        else:atomic(targets[path],before[path])
                        print("ROLLBACK_VERIFIED",path,flush=True)
                    except Exception:print("ROLLBACK_FAILED",path,flush=True)
            else:print("RELEASE_INCOMPLETE: accounting retained; inspect verified backups",flush=True)
        raise
    finally:
        if migration_path:
            try:ftp.delete(migration_path)
            except Exception:print("MIGRATION_ENDPOINT_REMOVAL_FAILED",flush=True)
        try:ftp.quit()
        except Exception:ftp.close()

if __name__=="__main__":main()
