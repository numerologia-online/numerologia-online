import ftplib,io,os,ssl,pathlib,subprocess,time,json,tempfile
from urllib.request import Request,urlopen
DOMAIN="xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
BASE="eb1cd8d35cedf5c987e5334796e8db0afc7cd353"
PATHS=["club-remaining.js","account-browser.js","club-checkout.js","index.html"]
VERSION={"account-browser.js":("club-plans.js?v=20261214-3","club-plans.js?v=20261214-4"),"index.html":("account-browser.js?v=club-plans-grid-20261214","account-browser.js?v=club-plans-buttons-20261214")}
def http(path):
    with urlopen(Request("https://"+DOMAIN+"/"+path+"?club_grid="+str(time.time_ns()),headers={"Cache-Control":"no-cache","User-Agent":"Numi release verification"}),timeout=25) as r:
        if r.status!=200:raise RuntimeError("HTTP_STATUS "+path)
        return r.read(4000001)
def main():
    ftp=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
    ftp.connect("server172.hosting.reg.ru",21);ftp.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"])
    ftp.prot_p();ftp.set_pasv(True)
    home=ftp.pwd().rstrip("/")
    stamp=os.environ["GITHUB_RUN_ID"]+"-"+os.environ.get("GITHUB_RUN_ATTEMPT","1")
    def read(path):
        b=io.BytesIO()
        ftp.retrbinary("RETR "+path,b.write)
        return b.getvalue()
    def write(path,data):
        ftp.storbinary("STOR "+path,io.BytesIO(data))
        if read(path)!=data:raise RuntimeError("FTP_READBACK")
    def atomic(path,data):
        temp=path+".release-"+stamp
        write(temp,data)
        try:ftp.rename(temp,path)
        except BaseException:
            try:ftp.delete(temp)
            except Exception:pass
            raise
        if read(path)!=data:raise RuntimeError("FTP_ATOMIC_READBACK")
    old={};new={};touched=[]
    try:
        index=http("index.html");root=None
        for candidate in (DOMAIN,"xn--c1adkkdfjbp1a4l.online"):
            test=home+"/www/"+candidate+"/"
            try:
                if read(test+"index.html")==index:root=test;break
            except ftplib.error_perm:pass
        if root is None:raise RuntimeError("DOMAIN_WEBROOT_NOT_VERIFIED")
        for p in PATHS:
            try:old[p]=read(root+p)
            except ftplib.error_perm as e:
                if p=="club-remaining.js" and str(e).startswith("550"):old[p]=None
                else:raise
            desired=pathlib.Path(p).read_bytes()
            if p=="club-remaining.js":
                if old[p] is not None and old[p]!=desired:raise RuntimeError("NEW_FILE_CONFLICT")
                new[p]=desired
            else:
                baseline=subprocess.check_output(["git","show",BASE+":"+p])
                if old[p]==baseline or old[p]==desired:new[p]=desired
                else:
                    crlf=b"\r\n" in old[p]
                    with tempfile.TemporaryDirectory() as td:
                        paths=[pathlib.Path(td)/name for name in ("live","base","desired")]
                        for path,data in zip(paths,(old[p],baseline,desired)):path.write_bytes(data.replace(b"\r\n",b"\n"))
                        result=subprocess.run(["git","merge-file","-p","-q",*map(str,paths)],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
                        if result.returncode!=0:raise RuntimeError("LIVE_MERGE_CONFLICT "+p)
                        new[p]=result.stdout.replace(b"\n",b"\r\n") if crlf else result.stdout
            if p.endswith(".js"):subprocess.run(["node","--input-type=module","--check"],input=new[p],check=True)
            print("PREFLIGHT_OK",p,flush=True)
        backup=home+"/private/numi-club-remaining-backup-"+stamp;ftp.mkd(backup)
        for p in PATHS:
            if old[p] is not None:write(backup+"/"+p+".bak",old[p])
        for p in PATHS:
            try:current=read(root+p)
            except ftplib.error_perm as e:
                if old[p] is None and str(e).startswith("550"):current=None
                else:raise
            if current!=old[p]:raise RuntimeError("CONCURRENT_EDIT "+p)
            if old[p]==new[p]:continue
            touched.append(p);atomic(root+p,new[p]);print("FTP_VERIFIED",p,flush=True)
        for p in PATHS:
            if http(p)!=new[p]:raise RuntimeError("HTTPS_READBACK_MISMATCH "+p)
        request=Request("https://"+DOMAIN+"/api/numi-account.php",data=b'{"action":"health"}',headers={"Origin":"https://"+DOMAIN,"Content-Type":"application/json"})
        with urlopen(request,timeout=25) as r:
            if json.loads(r.read(16000)).get("club_plans_enabled") is not True:raise RuntimeError("CLUB_PLANS_NOT_ENABLED")
        print("CLUB_REMAINING_PRODUCTION_VERIFIED",flush=True)
    except BaseException:
        for p in reversed(touched):
            try:
                if old[p] is None:ftp.delete(root+p)
                else:atomic(root+p,old[p])
                print("ROLLBACK_VERIFIED",p,flush=True)
            except Exception:print("ROLLBACK_FAILED",p,flush=True)
        raise
    finally:
        try:ftp.quit()
        except Exception:ftp.close()
if __name__=="__main__":main()
