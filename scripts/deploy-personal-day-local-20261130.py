import os,ftplib,ssl,socket,re,io,json,pathlib,subprocess,tempfile,time,urllib.request,urllib.error
BASE='aad9a4ac4b8809c3bf25928336059e7362ae09bd'
TAG='day-local-20261130'
API='account-service/public/numi-personal-day.php'
paths=['personal-day-feature.js','app.js','day.html','index.html']
def source(p):return pathlib.Path(p).read_bytes()
def previous(p):return subprocess.check_output(['git','show',BASE+':'+p])
bank={}
for energy in range(1,23):
    general=json.loads(source(f'data/day/general/general-day-{energy:02d}.json'))['entries']
    practical=json.loads(source(f'data/day/practical/practical-day-{energy:02d}.json'))['entries']
    def entry(data,n):return data.get(str(n),data.get(f'{energy}-{n}'))
    bank[str(energy)]={}
    for n in range(1,32):
        g=entry(general,n);p=entry(practical,n)
        assert isinstance(g,dict) and isinstance(g.get('text'),str) and g['text'].strip(),(energy,n)
        assert isinstance(p,dict) and all(isinstance(p.get(k),list) and all(isinstance(v,str) for v in p[k]) for k in ('todayNeed','todayAvoid')),(energy,n)
        bank[str(energy)][str(n)]={'text':g['text'],'todayNeed':p['todayNeed'],'todayAvoid':p['todayAvoid']}
assert sum(map(len,bank.values()))==682
blob=json.dumps(bank,ensure_ascii=False,separators=(',',':')).encode()
subprocess.run(['php','-l',API],check=True)
old_day=previous(paths[0]); new_day=source(paths[0])
start=old_day.index(b'    const response = await fetch(`https://numerologia-online.github.io/')
end=old_day.index(b'\n  } catch {}',start)
old_segment=old_day[start:end]
start=new_day.index(b'    const response = await fetch("/api/numi-personal-day.php')
end=new_day.index(b'\n  } catch {}',start)
new_segment=new_day[start:end]
assert old_day.replace(old_segment,new_segment,1)==new_day
host=os.environ['REG_FTP_HOST'].strip()
socket.inet_aton(host)
ptr=socket.gethostbyaddr(host)[0].rstrip('.').lower()
assert re.fullmatch(r'[a-z0-9.-]+\.hosting\.reg\.ru',ptr)
assert host in {x[4][0] for x in socket.getaddrinfo(ptr,21,type=socket.SOCK_STREAM)}
ftp=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=20)
ftp.connect(ptr,21);ftp.login(os.environ['REG_FTP_USER'],os.environ['REG_FTP_PASSWORD']);ftp.prot_p();ftp.set_pasv(True)
home=ftp.pwd().rstrip('/')
root=home+'/www/xn--c1adkkdfjbp1a4l.online/'
backup=home+'/site-safeguard-backups'
runid=os.environ['GITHUB_RUN_ID']+'-'+os.environ['GITHUB_RUN_ATTEMPT']
private=home+'/private/numi-personal-day-v20261130'
api_path=root+'api/numi-personal-day.php'
origin='https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai'
def read(p,optional=False):
    b=io.BytesIO()
    try:ftp.retrbinary('RETR '+p,b.write)
    except ftplib.error_perm as e:
        if optional and str(e).startswith('550'):return None
        raise
    return b.getvalue()
def put(p,b):
    ftp.storbinary('STOR '+p,io.BytesIO(b))
    assert read(p)==b
def mkdir(p):
    try:ftp.mkd(p)
    except ftplib.error_perm:ftp.cwd(p)
def replace(p,b,n):
    tmp=backup+'/day-local-'+runid+'-'+str(n)+'.tmp'
    put(tmp,b);ftp.rename(tmp,p)
    assert read(p)==b
def http(p):
    req=urllib.request.Request(origin+p,headers={'User-Agent':'Mozilla/5.0','Cache-Control':'no-cache'})
    with urllib.request.urlopen(req,timeout=20) as res:return res.read()
try:
    before=[read(root+p) for p in paths]
    assert b'personal-day-feature.js' in before[1] and b'app.js?v=' in before[3]
    assert before[0].count(old_segment)==1 or before[0].count(new_segment)==1
    after=[before[0].replace(old_segment,new_segment,1)]
    for i in (1,2,3):
        name=b'personal-day-feature.js' if i!=3 else b'app.js'
        pattern=rb'('+re.escape(name)+rb'\?v=)[a-zA-Z0-9_-]+'
        result,n=re.subn(pattern,lambda m:m.group(1)+TAG.encode(),before[i])
        assert n==1,paths[i]
        after.append(result)
    with tempfile.TemporaryDirectory() as d:
        for i in (0,1):
            p=pathlib.Path(d)/(paths[i]+'.mjs');p.write_bytes(after[i]);subprocess.run(['node','--check',str(p)],check=True)
    mkdir(backup);mkdir(private)
    old_bank=read(private+'/bank.json',True)
    old_api=read(api_path,True)
    assert old_bank is None or old_bank==blob,'Existing private bank differs'
    assert old_api is None or old_api==source(API),'Existing API differs'
    for i,b in enumerate(before):
        p=backup+'/day-local-'+runid+'-'+str(i)+'.bak';put(p,b);ftp.sendcmd('SITE CHMOD 600 '+p)
    touched=[]
    bank_new=old_bank is None; api_new=old_api is None
    try:
        if bank_new:
            put(private+'/bank.json',blob);ftp.sendcmd('SITE CHMOD 600 '+private+'/bank.json')
        if api_new:replace(api_path,source(API),4)
        for e,n in [(1,1),(19,23),(22,31)]:
            answer=json.loads(http(f'/api/numi-personal-day.php?energy={e}&position={n}'))
            assert answer==dict(ok=True,**bank[str(e)][str(n)])
        try:
            http('/api/numi-personal-day.php?energy=23&position=1')
            raise RuntimeError('Invalid input accepted')
        except urllib.error.HTTPError as e:assert e.code==400
        for i,p in enumerate(paths):
            assert read(root+p)==before[i],'Concurrent edit: '+p
            if after[i]!=before[i]:
                touched.append(i);replace(root+p,after[i],i)
        for i,p in enumerate(paths):
            assert read(root+p)==after[i]
        for attempt in range(3):
            try:
                for p in paths:
                    assert http('/'+p+'?verify='+runid+'-'+str(attempt))==after[paths.index(p)]
                break
            except Exception:
                if attempt==2:raise
                time.sleep(2)
        print('VERIFIED: 682 local readings, three live API checks, unchanged calculation, no Telegram sender changes')
    except BaseException:
        for i in reversed(touched):replace(root+paths[i],before[i],i)
        if api_new:
            try:ftp.delete(api_path)
            except ftplib.error_perm:pass
        if bank_new:
            try:ftp.delete(private+'/bank.json')
            except ftplib.error_perm:pass
        raise
finally:ftp.quit()
