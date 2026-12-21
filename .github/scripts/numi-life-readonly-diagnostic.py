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
 import tempfile,pathlib,subprocess
 with tempfile.TemporaryDirectory() as td:
  base=pathlib.Path(td)
  (base/"fulfillment.php").write_bytes(read("fulfillment.php"))
  (base/"store-assets.json").write_bytes(raw)
  for n in range(1,23):
   path=f"knowledge/full-report/sections/energy-{n}.json"
   out=base/"store-content"/path;out.parent.mkdir(parents=True,exist_ok=True)
   out.write_bytes(read("store-content/"+path))
  code="""function naRepeatProduct($code){return false;} function naCatalogDate($s){if(!is_string($s)||!preg_match('/^(19|20)\\\\d\\\\d-\\\\d\\\\d-\\\\d\\\\d$/D',$s))return null;[$y,$m,$d]=array_map('intval',explode('-',$s));return checkdate($m,$d,$y)?$s:null;}
require $argv[1].'/fulfillment.php';
$ok=0;$bad=0;
for($m=1;$m<=12;$m++)for($d=1;$d<=31;$d++)for($y=1980;$y<=1981;$y++){
 if(!checkdate($m,$d,$y))continue;
 $date=sprintf('%04d-%02d-%02d',$y,$m,$d);
 try{$doc=naMaterialBuild('life_full','life:'.$date,$argv[1].'/store-content');if(count($doc['sections'])!==14)throw new Exception('SECTION_COUNT');$ok++;}
 catch(Throwable $e){$bad++;if($bad<=10)echo 'BUILD_FAIL '.$date.' '.get_class($e).' '.$e->getMessage()."\\n";}
}
echo "BUILD_OK $ok BUILD_FAILED $bad\\n";if($bad)exit(1);"""
  (base/"test.php").write_text("<?php "+code)
  subprocess.run(["php",str(base/"test.php"),td],check=True)
 for name in ["core.php","fulfillment.php","question-repeat.php"]:
  data=read(name)
  if data is None:print("DEPENDENCY_MISSING",name);continue
  lines=data.decode().splitlines()
  for i,line in enumerate(lines):
   if "naRepeatProduct" in line or ("question-repeat.php" in line):
    print("DEPENDENCY",name,i+1,line.strip()[:220])
 print("READONLY_COMPLETE")
finally:f.quit()
