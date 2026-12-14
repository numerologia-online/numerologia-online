import ftplib,io,os,ssl,pathlib,subprocess,time,json
from urllib.request import Request,urlopen
DOMAIN="xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
BASE="9739f253876a453dd166850398579a1c46b029ed"
PATHS=["club-plans.js","account-browser.js","index.html"]
VERSION={"account-browser.js":("club-plans.js?v=20261214-6","club-plans.js?v=20261214-7"),"index.html":("account-browser.js?v=club-compact-payment-20261214","account-browser.js?v=club-receipt-email-20261214")}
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
            old[p]=read(root+p)
            desired=pathlib.Path(p).read_bytes()
            if p=="club-plans.js":
                baseline=subprocess.check_output(["git","show",BASE+":"+p])
                if old[p].replace(b"\r\n",b"\n") not in (baseline.replace(b"\r\n",b"\n"),desired.replace(b"\r\n",b"\n")):raise RuntimeError("LIVE_CLUB_MODULE_CONFLICT")
                new[p]=desired
            else:
                a,b=(x.encode() for x in VERSION[p])
                if old[p].count(b)==1:new[p]=old[p]
                elif old[p].count(a)==1:new[p]=old[p].replace(a,b,1)
                else:raise RuntimeError("LIVE_VERSION_CONFLICT "+p)
            if p=="account-browser.js":
                a="m.renderClubPlans(response,{request,accountId:planAccount,onPaid:async()=>{".encode()
                b="m.renderClubPlans(response?{...response,linked_receipt_email:current?.email_verified===true?current.email:null,saved_receipt_email:savedReceipt(planAccount)}:response,{request,accountId:planAccount,onPaid:async()=>{".encode()
                if new[p].count(b)==1:pass
                elif new[p].count(a)==1:new[p]=new[p].replace(a,b,1)
                else:raise RuntimeError("LIVE_RECEIPT_EMAIL_ANCHOR")
            if p.endswith(".js"):subprocess.run(["node","--input-type=module","--check"],input=new[p],check=True)
            print("PREFLIGHT_OK",p,flush=True)
        backup=home+"/private/numi-club-grid-backup-"+stamp;ftp.mkd(backup)
        for p in PATHS:write(backup+"/"+p+".bak",old[p])
        for p in PATHS:
            if read(root+p)!=old[p]:raise RuntimeError("CONCURRENT_EDIT "+p)
            if old[p]==new[p]:continue
            touched.append(p);atomic(root+p,new[p]);print("FTP_VERIFIED",p,flush=True)
        for p in PATHS:
            if http(p)!=new[p]:raise RuntimeError("HTTPS_READBACK_MISMATCH "+p)
        request=Request("https://"+DOMAIN+"/api/numi-account.php",data=b'{"action":"health"}',headers={"Origin":"https://"+DOMAIN,"Content-Type":"application/json"})
        with urlopen(request,timeout=25) as r:
            if json.loads(r.read(16000)).get("club_plans_enabled") is not True:raise RuntimeError("CLUB_PLANS_NOT_ENABLED")
        print("CLUB_GRID_PRODUCTION_VERIFIED",flush=True)
    except BaseException:
        for p in reversed(touched):
            try:atomic(root+p,old[p]);print("ROLLBACK_VERIFIED",p,flush=True)
            except Exception:print("ROLLBACK_FAILED",p,flush=True)
        raise
    finally:
        try:ftp.quit()
        except Exception:ftp.close()
if __name__=="__main__":main()
