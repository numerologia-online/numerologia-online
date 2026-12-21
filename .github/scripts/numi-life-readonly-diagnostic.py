import ftplib,ssl,io,json,hashlib,os
f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
f.connect("server172.hosting.reg.ru");f.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"]);f.prot_p()
root=f.pwd().rstrip("/")+"/private/numi-account-20261031/"
def read(path):
 global f
 for attempt in range(4):
  b=io.BytesIO()
  try:f.retrbinary("RETR "+root+path,b.write);return b.getvalue()
  except ftplib.error_perm as e:
   if str(e).startswith("550"):return None
   raise
  except (OSError,EOFError):
   f.close()
   f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
   f.connect("server172.hosting.reg.ru");f.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"]);f.prot_p()
 raise RuntimeError("FTP_RETRY_EXHAUSTED")
try:
 raw=read("store-assets.json")
 if raw is None:raise RuntimeError("MANIFEST_MISSING")
 m=json.loads(raw)["files"]
 keys=["impression","trueSelf","growth","character","parentsPain","familyError","trueLove","partner","moneyBlock","moneyFlow","earning","energyLeak","health","lifeLesson"]
 for n in range(1,23):
  p=f"knowledge/full-report/sections/energy-{n}.json"
  data=read("store-content/"+p)
  if data is None:print("MISSING",n);continue
  if hashlib.sha256(data).hexdigest()!=m.get(p):print("HASH_MISMATCH",n);continue
  try:
   obj=json.loads(data.decode("utf-8-sig"))
   absent=[k for k in keys if k not in obj.get("sections",{})]
   print("SECTIONS_MISSING",n,absent) if absent else print("OK",n)
  except Exception:print("INVALID_JSON",n)
 print("READONLY_COMPLETE")
finally:f.quit()
