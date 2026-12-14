"""Guarded REG.RU release. Merge only reviewed changes; enable new plans last."""
import ftplib, io, json, os, pathlib, ssl, subprocess, tempfile, time
from urllib.request import Request,urlopen
DOMAIN="xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
HOST="server172.hosting.reg.ru"
BASE="ccea1083129f851338dd0613d532dd064fa4c0cd"
PRIVATE=["club-plans.php","core.php","referral-redemptions.php","subscriptions.php","wallet-real.php","wallet-real-payment.php"]
PUBLIC=["club-plans.js","account-browser.js","club-checkout.js","index.html","prices.html","offer.html"]
PATHS=["account-service/private/"+p for p in PRIVATE]+PUBLIC
NEW={"account-service/private/club-plans.php","club-plans.js"}
LIMIT=4000000
def health():
    req=Request("https://"+DOMAIN+"/api/numi-account.php",data=b'{"action":"health"}',headers={"Origin":"https://"+DOMAIN,"Content-Type":"application/json","Cache-Control":"no-cache"})
    with urlopen(req,timeout=25) as r:
        j=json.loads(r.read(16000))
        if r.status!=200 or j.get("database") is not True:raise RuntimeError("API_HEALTH_FAILED")
        return j
def http(p):
    req=Request("https://"+DOMAIN+"/"+p+"?club_release="+str(time.time_ns()),headers={"Cache-Control":"no-cache","User-Agent":"Numi release verification"})
    with urlopen(req,timeout=25) as r:
        if r.status!=200:raise RuntimeError("HTTP_STATUS "+p)
        return r.read(LIMIT+1)
def patch_core(live,baseline,desired):
    # This file has unrelated production edits. Apply the three exact reviewed changes,
    # leaving every other byte of the live account service in place.
    crlf=b"\r\n" in live
    if crlf and live.count(b"\r\n")!=live.count(b"\n"):raise RuntimeError("MIXED_LINE_ENDINGS core.php")
    text=live.decode("utf-8").replace("\r\n","\n")
    old=baseline.decode("utf-8").replace("\r\n","\n")
    new=desired.decode("utf-8").replace("\r\n","\n")
    edits=[
        ("const NUMI_ACCOUNT_COOKIE", "require_once __DIR__.'/club-plans.php';\n\nconst NUMI_ACCOUNT_COOKIE"),
        ("$resource='club';$price=49000;$kind='subscription';","$resource='club';$price=naClubPlan($input['club_plan']??'month')['price_kopeks'];$kind='subscription';"),
        ("if ($action==='health') naReply(200,['ok'=>true,'service'=>'numi-account','database'=>true]);",
         "if ($action==='health') {\n            require_once __DIR__.'/wallet-real.php';\n            $clubConfig=naRealWalletConfig();\n            naReply(200,['ok'=>true,'service'=>'numi-account','database'=>true,\n                'club_plans_ready'=>naLiveRecurringAllowed($clubConfig),\n                'club_plans_enabled'=>naClubPlansEnabled($clubConfig)]);\n        }")
    ]
    for i,(before,after) in enumerate(edits):
        if before not in old or after not in new:raise RuntimeError("CORE_SOURCE_PATCH_INVALID "+str(i))
        if text.count(after)==1:continue
        if text.count(before)!=1:raise RuntimeError("CORE_LIVE_ANCHOR_CONFLICT "+str(i))
        text=text.replace(before,after,1)
    if "[10=>[4000,1900],29=>[6000,2900],49=>[7900,3900]]" not in text:raise RuntimeError("LIVE_REDFLAG_PRICE_REGRESSION")
    return (text.replace("\n","\r\n") if crlf else text).encode("utf-8")
def merge(path,live):
    desired=pathlib.Path(path).read_bytes()
    if path in NEW:
        if live is not None and live!=desired:raise RuntimeError("NEW_FILE_EXISTS "+path)
        return desired
    if live is None:raise RuntimeError("LIVE_FILE_MISSING "+path)
    baseline=subprocess.check_output(["git","show",BASE+":"+path])
    if live==baseline or live==desired:return desired
    if path=="account-service/private/core.php":return patch_core(live,baseline,desired)
    # Preserve unrelated REG.RU edits, reject overlaps rather than overwriting.
    crlf=b"\r\n" in live
    if crlf and live.count(b"\r\n")!=live.count(b"\n"):raise RuntimeError("MIXED_LINE_ENDINGS "+path)
    with tempfile.TemporaryDirectory() as td:
        paths=[pathlib.Path(td)/x for x in ("live","base","desired")]
        for f,b in zip(paths,(live,baseline,desired)):f.write_bytes(b.replace(b"\r\n",b"\n"))
        proc=subprocess.run(["git","merge-file","-p","-q",*map(str,paths)],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
        if proc.returncode!=0:raise RuntimeError("LIVE_MERGE_CONFLICT "+path)
        result=proc.stdout
    return result.replace(b"\n",b"\r\n") if crlf else result
def lint(path,data):
    if path.endswith(".js"):subprocess.run(["node","--input-type=module","--check"],input=data,check=True)
    if path.endswith(".php"):
        with tempfile.NamedTemporaryFile(suffix=".php") as f:
            f.write(data);f.flush();subprocess.run(["php","-l",f.name],check=True)
def main():
    health()
    ftp=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
    ftp.connect(HOST,21);ftp.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"])
    ftp.prot_p();ftp.set_pasv(True)
    home=ftp.pwd().rstrip("/");private=home+"/private/numi-account-20261031/"
    flag=private+"club-plans.enabled";stamp=os.environ["GITHUB_RUN_ID"]+"-"+os.environ.get("GITHUB_RUN_ATTEMPT","1")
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
    before={};after={};targets={};touched=[];enabled_now=False;previous_flag=None
    try:
        index=http("index.html");root=None
        for candidate in (DOMAIN,"xn--c1adkkdfjbp1a4l.online"):
            test=home+"/www/"+candidate+"/"
            try:
                if read(test+"index.html")==index:root=test;break
            except ftplib.error_perm:pass
        if root is None:raise RuntimeError("DOMAIN_WEBROOT_NOT_VERIFIED")
        previous_flag=read(flag,True)
        if previous_flag is not None:raise RuntimeError("CLUB_PLANS_ALREADY_ENABLED_REVIEW_REQUIRED")
        for path in PATHS:
            target=private+path.split("/")[-1] if path.startswith("account-service/private/") else root+path
            targets[path]=target;before[path]=read(target,path in NEW);after[path]=merge(path,before[path]);lint(path,after[path])
            print("PREFLIGHT_OK",path,flush=True)
        # Test the actual merged private code, not just repository snapshots.
        with tempfile.TemporaryDirectory() as td:
            import shutil
            tmp=pathlib.Path(td)/"account-service"
            shutil.copytree("account-service/private",tmp/"private")
            (tmp/"tests").mkdir()
            shutil.copyfile("account-service/tests/club-three-plans-integration.php",tmp/"tests/club-three-plans-integration.php")
            for path,data in after.items():
                if path.startswith("account-service/private/"):(tmp/"private"/path.split("/")[-1]).write_bytes(data)
            # The live core includes additional private source files not tracked in Git.
            # Copy only literal sibling PHP dependencies missing from the test checkout.
            # Never copy configs, credentials, data or customer records.
            import re
            pending=[tmp/"private"/p for p in PRIVATE]
            scanned=set()
            while pending:
                dep=pending.pop()
                if dep.name in scanned:continue
                scanned.add(dep.name)
                source=dep.read_text(encoding="utf-8")
                for name in re.findall(r"__DIR__\s*\.\s*['\"]/([a-zA-Z0-9_-]+\.php)['\"]",source):
                    target=tmp/"private"/name
                    if not target.is_file():
                        if any(word in name.lower() for word in ("config","secret","credential","password")):raise RuntimeError("PRIVATE_CONFIG_DEPENDENCY_REFUSED")
                        data=read(private+name)
                        lint(name,data);target.write_bytes(data)
                        print("LIVE_TEST_DEPENDENCY",name,flush=True)
                        pending.append(target)
            env={k:v for k,v in os.environ.items() if not k.startswith("REG_FTP_")}
            env["NUMI_TEST_MYSQL_DSN"]="mysql:host=127.0.0.1;port=3306;dbname=numi_club_merge_test;charset=utf8mb4"
            subprocess.run(["php",str(tmp/"tests/club-three-plans-integration.php")],env=env,check=True)
        backup=home+"/private/numi-club-three-plans-backup-"+stamp;ftp.mkd(backup)
        for path,data in before.items():
            if data is not None:write(backup+"/"+path.replace("/","__")+".bak",data)
        print("ALL_BACKUPS_VERIFIED",flush=True)
        for path in PATHS:
            if read(targets[path],path in NEW)!=before[path]:raise RuntimeError("CONCURRENT_EDIT "+path)
            if before[path]==after[path]:continue
            touched.append(path);atomic(targets[path],after[path]);print("FTP_VERIFIED",path,flush=True)
        for path in PATHS:
            if read(targets[path])!=after[path]:raise RuntimeError("FINAL_FTP_MISMATCH "+path)
            if path in PUBLIC and http(path)!=after[path]:raise RuntimeError("PUBLIC_HTTPS_MISMATCH "+path)
        # Verify PHP actually loaded new code before enabling new sales.
        for _ in range(5):
            status=health()
            if status.get("club_plans_ready") is True and status.get("club_plans_enabled") is False:break
            time.sleep(3)
        else:raise RuntimeError("LIVE_CLUB_PAYMENT_GATE_NOT_READY")
        atomic(flag,b"club plans release enabled\n");enabled_now=True
        for _ in range(5):
            if health().get("club_plans_enabled") is True:break
            time.sleep(3)
        else:raise RuntimeError("LIVE_CLUB_FLAG_NOT_CONFIRMED")
        print("CLUB_THREE_PLANS_PRODUCTION_VERIFIED",flush=True)
    except BaseException:
        if enabled_now:
            # New orders may now exist. Keep settlement support, disable new sales.
            try:ftp.delete(flag);print("NEW_SALES_DISABLED",flush=True)
            except Exception:print("FLAG_REMOVAL_FAILED",flush=True)
            rollback=[p for p in touched if p in PUBLIC]
        else:rollback=touched
        for path in reversed(rollback):
            try:
                if before[path] is None:ftp.delete(targets[path])
                else:atomic(targets[path],before[path])
                print("ROLLBACK_VERIFIED",path,flush=True)
            except Exception:print("ROLLBACK_FAILED",path,flush=True)
        raise
    finally:
        try:ftp.quit()
        except Exception:ftp.close()
if __name__=="__main__":main()
