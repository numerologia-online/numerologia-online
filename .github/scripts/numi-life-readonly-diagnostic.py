import ftplib,ssl,os,base64,hashlib
f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
f.connect("server172.hosting.reg.ru");f.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"]);f.prot_p()
root=f.pwd().rstrip("/")+"/www/xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/"
try:
 for path in ["assets/numi-date-mask-20261206.js","app.js"]:
  data=bytearray();f.retrbinary("RETR "+root+path,data.extend)
  print("PUBLIC_FILE",path,len(data),hashlib.sha256(data).hexdigest())
  if path.startswith("assets/"):print("PUBLIC_BASE64",base64.b64encode(data).decode())
finally:f.quit()
