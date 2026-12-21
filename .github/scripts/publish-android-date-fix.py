import ftplib,ssl,os,io,hashlib,time
import re
from urllib.request import Request,urlopen
domain="xn--c1adkkdfjbp1a4l.online"
f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
f.connect("server172.hosting.reg.ru");f.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"]);f.prot_p()
home=f.pwd().rstrip("/");root=home+"/www/"+domain+"/";stamp=os.environ["GITHUB_RUN_ID"]+"-"+os.environ["GITHUB_RUN_ATTEMPT"]
def read(path):
 b=io.BytesIO();f.retrbinary("RETR "+path,b.write);return b.getvalue()
def write(path,data):
 f.storbinary("STOR "+path,io.BytesIO(data))
 if read(path)!=data:raise RuntimeError("READBACK_FAILED")
def atomic(path,data):
 temp=path+".release-"+stamp;write(temp,data);f.rename(temp,path)
 if read(path)!=data:raise RuntimeError("RENAME_FAILED")
paths=["assets/numi-date-mask-20261206.js","index.html"];before={};after={};touched=[]
try:
 for p in paths:before[p]=read(root+p)
 if hashlib.sha256(before[paths[0]]).hexdigest()!="aa2dd91a2e9538a9a3f72ad579e777043e20cbc0889cc29da27e9d53d8d8ab3f":raise RuntimeError("LIVE_MASK_CHANGED")
 pattern=rb'(/assets/numi-date-mask-20261206[.]js[?]v=)[^" ]+'
 if len(re.findall(pattern,before["index.html"]))!=1:raise RuntimeError("INDEX_TAG_CONFLICT")
 after[paths[0]]=open(paths[0],"rb").read();after["index.html"]=re.sub(pattern,lambda m:m.group(1)+b"android-date-20261221",before["index.html"],count=1)
 backup=home+"/private/numi-android-date-backup-"+stamp;f.mkd(backup)
 for p in paths:write(backup+"/"+p.replace("/","__")+".bak",before[p])
 for p in paths:
  if read(root+p)!=before[p]:raise RuntimeError("CONCURRENT_EDIT")
  touched.append(p);atomic(root+p,after[p])
 for p in paths:
  req=Request("https://"+domain+"/"+p+"?verify="+str(time.time_ns()),headers={"Cache-Control":"no-cache"})
  with urlopen(req,timeout=25) as r:
   if r.read()!=after[p]:raise RuntimeError("HTTPS_MISMATCH "+p)
 print("ANDROID_DATE_PUBLISHED_AND_VERIFIED")
except BaseException:
 for p in reversed(touched):
  try:atomic(root+p,before[p]);print("ROLLBACK_OK",p)
  except Exception:print("ROLLBACK_FAILED",p)
 raise
finally:
 try:f.quit()
 except Exception:f.close()
