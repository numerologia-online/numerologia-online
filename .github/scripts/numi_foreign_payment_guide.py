"""Surgical release: guide + one cabinet link + cache version. No browser."""
import ftplib,ssl,io,os,pathlib,re,subprocess,time,tempfile
from urllib.request import Request,urlopen
ROOT=pathlib.Path(__file__).resolve().parents[2]
DOMAIN="xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
GUIDE="foreign-card-payment.html"
ANCHOR=b'  walletMain.append(walletText,topupToggle);'
PATCH='''  const foreignPaymentLink=document.createElement("a");
  foreignPaymentLink.className="numi-wallet-foreign-payment-link";
  foreignPaymentLink.href="/foreign-card-payment.html";
  foreignPaymentLink.target="_blank";
  foreignPaymentLink.rel="noopener noreferrer";
  foreignPaymentLink.textContent="Как оплатить иностранной картой?";
  foreignPaymentLink.style.cssText="color:#24533f;font:600 12px/1.3 system-ui;text-decoration:underline;text-underline-offset:3px;max-width:175px;flex:0 1 155px;text-align:right;overflow-wrap:normal";
  foreignPaymentLink.addEventListener("click",event=>{
    const mini=window.Telegram?.WebApp;
    if(mini?.openLink&&mini.platform&&mini.platform!=="unknown"){
      try{mini.openLink(foreignPaymentLink.href);event.preventDefault();}catch(_){}
    }
  });
  const walletActions=document.createElement("div");
  walletActions.style.cssText="display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;flex-wrap:nowrap";
  walletActions.append(topupToggle,foreignPaymentLink);
  walletMain.append(walletText,walletActions);'''.encode()
TAG=re.compile(rb'(<script\b[^>]*\bsrc=["\'](?:/)?account-browser\.js)(?:\?[^"\']*)?(["\'])',re.I)
VERSION=b'?v=foreign-payment-guide-20261221'
def patch_js(old):
    if old.count(PATCH)==1:return old
    if b'numi-wallet-foreign-payment-link' in old or old.count(ANCHOR)!=1:raise RuntimeError('CABINET_ANCHOR_CHANGED')
    return old.replace(ANCHOR,PATCH,1)
def patch_index(old):
    new,n=TAG.subn(lambda m:m.group(1)+VERSION+m.group(2),old)
    if n!=1:raise RuntimeError('ACCOUNT_SCRIPT_TAG_AMBIGUOUS')
    return new
def http(p):
    with urlopen(Request("https://"+DOMAIN+"/"+p+"?release="+str(time.time_ns()),headers={"Cache-Control":"no-cache"}),timeout=30) as r:return r.read()
def validate_js(data):
    with tempfile.NamedTemporaryFile(suffix=".js") as f:
        f.write(data);f.flush();subprocess.run(["node","--check",f.name],check=True)
def main():
    guide=(ROOT/GUIDE).read_bytes()
    assert guide.count(b'https://yoomoney.ru/')==4 and guide.count(b'<li>')==4
    local_js=patch_js((ROOT/"account-browser.js").read_bytes())
    local_index=patch_index((ROOT/"index.html").read_bytes())
    validate_js(local_js)
    with ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=45) as ftp:
        ftp.connect("server172.hosting.reg.ru",21)
        ftp.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"])
        ftp.prot_p();ftp.set_pasv(True)
        home=ftp.pwd().rstrip("/")+"/"
        def read(p,optional=False):
            b=io.BytesIO()
            try:ftp.retrbinary("RETR "+p,b.write)
            except ftplib.error_perm as e:
                if optional and str(e).startswith("550"):return None
                raise
            return b.getvalue()
        def put(p,data):
            ftp.storbinary("STOR "+p,io.BytesIO(data))
            if read(p)!=data:raise RuntimeError("FTPS_READBACK")
        live_index=http("index.html")
        root=None
        for candidate in (DOMAIN,"xn--c1adkkdfjbp1a4l.online"):
            test=home+"www/"+candidate+"/"
            if read(test+"index.html",True)==live_index:root=test;break
        if not root:raise RuntimeError("DOMAIN_WEBROOT_NOT_VERIFIED")
        original={p:read(root+p,p==GUIDE) for p in (GUIDE,"account-browser.js","index.html")}
        if http("account-browser.js")!=original["account-browser.js"]:raise RuntimeError("ACCOUNT_SOURCE_MISMATCH")
        if original[GUIDE] not in (None,guide):raise RuntimeError("GUIDE_PATH_ALREADY_OCCUPIED")
        desired={GUIDE:guide,"account-browser.js":patch_js(original["account-browser.js"]),"index.html":patch_index(original["index.html"])}
        validate_js(desired["account-browser.js"])
        stamp=os.environ["GITHUB_RUN_ID"]+"-"+os.environ.get("GITHUB_RUN_ATTEMPT","1")
        backup=home+"private/numi-foreign-payment-backup-"+stamp
        ftp.mkd(backup)
        for p,old in original.items():
            if old is not None:put(backup+"/"+p+".bak",old)
        staged={};promoted=[]
        try:
            for p,new in desired.items():
                if original[p]==new:continue
                stage=root+p+".stage-"+stamp;staged[p]=stage
                put(stage,new)
            for p in staged:
                if read(root+p,p==GUIDE)!=original[p]:raise RuntimeError("CONCURRENT_EDIT "+p)
            for p,stage in staged.items():
                ftp.rename(stage,root+p);promoted.append(p)
                if read(root+p)!=desired[p]:raise RuntimeError("READBACK "+p)
            for p,new in desired.items():
                if http(p)!=new:raise RuntimeError("HTTPS_MISMATCH "+p)
            print("FOREIGN_PAYMENT_GUIDE_PUBLISHED",flush=True)
        except BaseException:
            for p in reversed(promoted):
                if original[p] is None:ftp.delete(root+p)
                else:
                    restore=root+p+".restore-"+stamp;put(restore,original[p]);ftp.rename(restore,root+p)
                    if read(root+p)!=original[p]:raise RuntimeError("ROLLBACK_FAILED "+p)
            raise
        finally:
            for stage in staged.values():
                try:ftp.delete(stage)
                except ftplib.error_perm:pass
        # Apply the same surgical changes to repository sources without importing unrelated live drift.
        (ROOT/"account-browser.js").write_bytes(local_js)
        (ROOT/"index.html").write_bytes(local_index)
        if local_js!=desired["account-browser.js"] or local_index!=desired["index.html"]:
            print("Existing unrelated live/repository drift preserved; only requested patch synchronized.",flush=True)
if __name__=="__main__":main()
