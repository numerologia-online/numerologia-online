"""Publish only the approved Red Flag price pairs, preserving unrelated live edits."""
import ftplib, io, os, re, ssl, subprocess, tempfile, time, json
from urllib.request import Request, urlopen
from urllib.error import HTTPError

DOMAIN="xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
HOST="server172.hosting.reg.ru"
OLD="[10=>[2000,1000],29=>[3900,1900],49=>[7900,3900]]"
NEW="[10=>[4000,1900],29=>[6000,2900],49=>[7900,3900]]"
VERSION="redflag-prices-20261214"
PATCHES={
 "account-service/private/core.php":[(OLD,NEW)],
 "redflag-feature.js":[("10: { regular: 20, subscription: 10 }","10: { regular: 40, subscription: 19 }"),("29: { regular: 39, subscription: 19 }","29: { regular: 60, subscription: 29 }")],
 "index.html":[("20 / 39 / ","40 / 60 / "),("10 / 19 / ","19 / 29 / ")],
 "prices.html":[("20 / 39 / ","40 / 60 / "),("10 / 19 / ","19 / 29 / ")],
 "pro/index.html":[("20 / 39 / ","40 / 60 / "),("10 / 19 / ","19 / 29 / ")],
 "shared-offer.js":[("20–79 ₽","40 / 60 / 79 ₽")],
 "app.js":[],
}
VERSIONS={"index.html":"app.js","app.js":"redflag-feature.js"}
LIMIT=4000000
def http(path):
    req=Request("https://"+DOMAIN+"/"+path+"?rf_price_check="+str(time.time_ns()),headers={"Cache-Control":"no-cache","User-Agent":"Numi release verification"})
    with urlopen(req,timeout=25) as response:
        if response.status!=200:raise RuntimeError("HTTP_STATUS "+path)
        data=response.read(LIMIT+1)
        if len(data)>LIMIT:raise RuntimeError("HTTP_LIMIT "+path)
        return data
def syntax(path,data):
    if path.endswith(".js"):
        subprocess.run(["node","--input-type=module","--check"],input=data,check=True)
    elif path.endswith(".php"):
        with tempfile.NamedTemporaryFile(suffix=".php") as f:
            f.write(data);f.flush()
            subprocess.run(["php","-l",f.name],check=True)
def patch(path,raw):
    crlf=b"\r\n" in raw
    if crlf and raw.count(b"\r\n")!=raw.count(b"\n"):raise RuntimeError("MIXED_LINE_ENDINGS "+path)
    s=raw.decode("utf-8").replace("\r\n","\n")
    for old,new in PATCHES[path]:
        if s.count(new)==1 and old not in s:continue
        if s.count(old)!=1 or new in s:raise RuntimeError("LIVE_PRICE_MARKER_CONFLICT "+path)
        s=s.replace(old,new,1)
    if path in VERSIONS:
        asset=VERSIONS[path]
        pattern=re.escape(asset)+r"\?v=[^\"'\s<>]+"
        s,count=re.subn(pattern,lambda _:asset+"?v="+VERSION,s)
        if count!=1:raise RuntimeError("LIVE_ASSET_VERSION_CONFLICT "+path)
    return (s.replace("\n","\r\n") if crlf else s).encode("utf-8")
def verify_public(path,data):
    s=data.decode("utf-8").replace("\r\n","\n")
    for old,new in PATCHES[path]:
        if s.count(new)!=1 or old in s:raise RuntimeError("PUBLIC_PRICE_MISMATCH "+path)
    if path in VERSIONS and VERSIONS[path]+"?v="+VERSION not in s:raise RuntimeError("PUBLIC_VERSION_MISMATCH "+path)
def main():
    ftp=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
    ftp.connect(HOST,21)
    ftp.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"])
    ftp.prot_p();ftp.set_pasv(True)
    home=ftp.pwd().rstrip("/")
    def read(path):
        b=io.BytesIO()
        def chunk(data):
            if b.tell()+len(data)>LIMIT:raise RuntimeError("FTP_LIMIT")
            b.write(data)
        ftp.retrbinary("RETR "+path,chunk)
        return b.getvalue()
    def write(path,data):
        ftp.storbinary("STOR "+path,io.BytesIO(data))
        if read(path)!=data:raise RuntimeError("FTP_READBACK")
    before={};after={};targets={};touched=[]
    try:
        # Match the actual new-domain public file to its FTP webroot before changing anything.
        live=http("index.html")
        root=None
        for candidate in (DOMAIN,"xn--c1adkkdfjbp1a4l.online"):
            test=home+"/www/"+candidate+"/"
            try:
                if read(test+"index.html")==live:root=test;break
            except ftplib.error_perm:pass
        if root is None:raise RuntimeError("DOMAIN_WEBROOT_NOT_VERIFIED")
        for path in PATCHES:
            target=home+"/private/numi-account-20261031/core.php" if path.endswith("/core.php") else root+path
            targets[path]=target;before[path]=read(target)
            after[path]=patch(path,before[path]);syntax(path,after[path])
            if not path.endswith("/core.php"):verify_public(path,after[path])
            print("PREFLIGHT_OK",path,flush=True)
        backup=home+"/private/numi-redflag-price-backup-"+os.environ["GITHUB_RUN_ID"]+"-"+os.environ.get("GITHUB_RUN_ATTEMPT","1")
        ftp.mkd(backup)
        for path in before:
            write(backup+"/"+path.replace("/","__")+".bak",before[path])
        print("ALL_BACKUPS_VERIFIED",flush=True)
        # Backend first prevents a stale page from being charged a higher amount: existing
        # server-side expected-price check rejects an outdated quote.
        for path in PATCHES:
            if read(targets[path])!=before[path]:raise RuntimeError("CONCURRENT_EDIT "+path)
            if before[path]==after[path]:continue
            touched.append(path);write(targets[path],after[path])
            print("FTP_VERIFIED",path,flush=True)
        for path in PATCHES:
            if read(targets[path])!=after[path]:raise RuntimeError("FINAL_FTP_MISMATCH "+path)
            if not path.endswith("/core.php"):verify_public(path,http(path))
        req=Request("https://"+DOMAIN+"/api/numi-account.php",data=b'{"action":"health"}',headers={"Origin":"https://"+DOMAIN,"Content-Type":"application/json","Cache-Control":"no-cache"})
        with urlopen(req,timeout=25) as res:
            body=json.loads(res.read(16000))
            if res.status!=200 or body.get("database") is not True:raise RuntimeError("API_HEALTH_FAILED")
        print("RED_FLAG_PRICES_PRODUCTION_VERIFIED",flush=True)
    except BaseException:
        for path in reversed(touched):
            try:write(targets[path],before[path]);print("ROLLBACK_VERIFIED",path,flush=True)
            except Exception:print("ROLLBACK_FAILED",path,flush=True)
        raise
    finally:
        try:ftp.quit()
        except Exception:ftp.close()
if __name__=="__main__":main()
