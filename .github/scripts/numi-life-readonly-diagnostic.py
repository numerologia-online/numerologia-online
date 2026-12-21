import ftplib,ssl,os,base64,hashlib
f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
f.connect("server172.hosting.reg.ru");f.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"]);f.prot_p()
home=f.pwd().rstrip("/")
try:
 for domain in ["xn----8sbhhqijddjgdebdz2c2o.xn--p1ai","xn--c1adkkdfjbp1a4l.online"]:
  root=home+"/www/"+domain+"/"
  for path in ["index.html","assets/numi-date-mask-20261206.js","app.js"]:
   data=bytearray()
   try:f.retrbinary("RETR "+root+path,data.extend)
   except ftplib.error_perm as e:print("PUBLIC_MISSING",domain,path,str(e)[:3]);continue
   print("PUBLIC_FILE",domain,path,len(data),hashlib.sha256(data).hexdigest())
   if path.startswith("assets/"):print("PUBLIC_BASE64",base64.b64encode(data).decode())
finally:f.quit()
