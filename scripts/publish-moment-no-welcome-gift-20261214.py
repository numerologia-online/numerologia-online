import ftplib,io,os,ssl,pathlib,subprocess,time,json,re
from urllib.request import Request,urlopen
DOMAIN="xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
PRIVATE="account-service/private/moment-love-paid.php"
PATHS=[PRIVATE,"wallet-client.js","moment/moment.js","moment/index.html","index.html","prices.html","offer.html","pro/index.html"]
GIFT=re.compile(r"(?:5|пять)\s*(?:бесплатных\s+|подарочных\s+)?вопрос(?:ов|а)?\s+в\s+подарок|(?:5|пять)\s+бесплатных\s+вопросов|При\s+первом\s+(?:оплаченном\s+)?вступлении\s+в\s+Клуб\s*[—–-]?\s*5\s+вопросов",re.I)
def http(path):
    with urlopen(Request("https://"+DOMAIN+"/"+path+"?no_club_gift="+str(time.time_ns()),headers={"Cache-Control":"no-cache","User-Agent":"Numi release verification"}),timeout=25) as r:
        if r.status!=200:raise RuntimeError("HTTP_STATUS "+path)
        return r.read(4000001)
def normalize(b):return b.decode("utf-8").replace("\r\n","\n")
def patch(p,raw):
    s=normalize(raw)
    if p==PRIVATE:
        desired=pathlib.Path(p).read_text(encoding="utf-8")
        start="function momClubGiftLimit("
        stop="function momPaidPurchase("
        a,b=s.index(start),s.index(stop)
        d,e=desired.index(start),desired.index(stop)
        names=re.findall(r"^function (\w+)\(",s[a:b],re.M)
        if names!=["momClubGiftLimit","momClubGiftRemaining","momClubGiftQuote","momClubGiftRequestId","momClubGiftRedeem"]:
            raise RuntimeError("LIVE_GIFT_FUNCTIONS_CONFLICT")
        s=s[:a]+desired[d:e]+s[b:]
        # Ensure zero-cost welcome redemption cannot invoke generation, even on stale clients.
        if "$gift=$confirmed===0;" in s:
            s=s.replace("$gift=$confirmed===0;","if($confirmed===0)throw new RuntimeException('REAL_PRICE_CHANGED');\n        $gift=false;",1)
    elif p=="wallet-client.js":
        if "  const giftLimit=" in s:
            a=s.index("  const giftLimit=");b=s.index("  const availableBonus=",a)
            s=s[:a]+'  if(!Number.isSafeInteger(amount)||amount<=0){unavailable("Не удалось проверить стоимость.");return;}\n'+s[b:]
            for old,new in [
                ('isGift?"Подарок от Клуба. Осталось бесплатных вопросов: "+quote.club_gift_remaining+" из "+giftLimit+".":isClubDeal','isClubDeal'),
                ('isGift?"Получить бесплатный ответ":quote.kind','quote.kind'),
                ('isGift?"Готовим подарочный ответ…":"Открываем оплаченный ответ…"','"Открываем оплаченный ответ…"')]:
                if old not in s:raise RuntimeError("LIVE_GIFT_CLIENT_CONFLICT")
                s=s.replace(old,new,1)
        if re.search(r"\bisGift\b|\bgiftLimit\b|club_gift_remaining",s):raise RuntimeError("LIVE_GIFT_CLIENT_REMAINS")
    elif p=="moment/moment.js":
        # The old availability description is presentation only; individual topic badges remain.
        s=re.sub(r"(?m)^[ \t]*if\s*\(\s*note\s*\)\s*note\.textContent\s*=[^;]*Цена за ответ[^;]*;[ \t]*\n?","",s)
        # Some live builds generate the welcome notice programmatically.
        # Remove only a full, standalone gift-note statement, not catalogue or checkout logic.
        s=re.sub(r"(?m)^[ \t]*(?:if\s*\([^\n]*\)\s*)?(?:[A-Za-z_$][\w$]*\.textContent\s*=\s*|[A-Za-z_$][\w$]*\.(?:append|prepend)\()[^\n;]*При первом оплаченном вступлении в Клуб[^\n;]*;[ \t]*\n?","",s)
        if "Цена за ответ" in s or GIFT.search(s):raise RuntimeError("LIVE_MOMENT_COPY_CONFLICT")
    else:
        if p=="moment/index.html":
            # Remove the old descriptive line regardless of the live wording.
            s=re.sub(r'<p\b[^>]*class=["\'][^"\']*\bmoment-preview-status\b[^"\']*["\'][^>]*>[\s\S]*?</p\s*>',"",s,flags=re.I)
            # The entire gift box is a dedicated leaf element.
            s=re.sub(r'<(p|div|aside)\b[^>]*>(?:(?!</?(?:p|div|aside)\b).)*?При первом оплаченном вступлении в Клуб(?:(?!</?(?:p|div|aside)\b).)*?</\1\s*>',"",s,flags=re.I|re.S)
            desired=pathlib.Path(p).read_text(encoding="utf-8")
            intro=re.search(r'<p class="moment-calculation-intro"[^>]*>[^<]+</p>',desired).group(0)
            s=re.sub(r'<p class="moment-calculation-intro"[^>]*>[^<]+</p>',"",s)
            # Place the approved paragraph immediately below the price comparison.
            anchor=re.search(r'<dl\b[^>]*class=["\'][^"\']*moment-launch-prices[^"\']*["\'][^>]*>[\s\S]*?</dl>',s)
            if not anchor:raise RuntimeError("LIVE_MOMENT_PRICE_ANCHOR")
            s=s[:anchor.end()]+"\n      "+intro+s[anchor.end():]
            s,n=re.subn(r'(\./moment\.js)(?:\?[^"\']*)?(?=["\'])',r'\1?v=calculation-intro-20261214',s)
            if n!=1:raise RuntimeError("LIVE_MOMENT_VERSION")
        # Remove only exact legacy offer copy, preserving all other terms.
        for old in [
            "При первом вступлении в Клуб предоставляются 5 бесплатных вопросов в разделе «300 вопросов обо всём». Использовать их можно до окончания первого оплаченного периода; при продлении или повторном вступлении они не начисляются. ",
            " При первом оформлении оплаченной подписки Клуба пользователь получает 5 бесплатных вопросов в разделе «300 вопросов обо всём». Бесплатные вопросы доступны до окончания первого оплаченного периода подписки. При продлении или повторном вступлении в Клуб этот подарок повторно не предоставляется. После использования подарочных вопросов действуют клубные цены.",
        ]:s=s.replace(old,"")
        s=re.sub(r'<(small|p|div|aside|span)\b[^>]*>\s*(?:При первом (?:оплаченном )?вступлении в Клуб\s*[—–-]?\s*5 вопросов в подарок\.?|5 вопросов в подарок при первом вступлении в Клуб\.?)\s*</\1\s*>',"",s,flags=re.I)
        # Version the common purchase client if this page imports it directly.
        s=re.sub(r'(wallet-client\.js)\?v=[^"\'\s<>]+',r'\1?v=no-welcome-gift-20261214',s)
        if GIFT.search(s) or (p=="moment/index.html" and "Цена за ответ" in s):raise RuntimeError("LIVE_GIFT_COPY_REMAINS "+p)
    return (s.replace("\n","\r\n") if b"\r\n" in raw else s).encode("utf-8")
def main():
    ftp=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=30)
    ftp.connect("server172.hosting.reg.ru",21);ftp.login(os.environ["REG_FTP_USER"],os.environ["REG_FTP_PASSWORD"])
    ftp.prot_p();ftp.set_pasv(True)
    home=ftp.pwd().rstrip("/");stamp=os.environ["GITHUB_RUN_ID"]+"-"+os.environ.get("GITHUB_RUN_ATTEMPT","1")
    def read(path):
        b=io.BytesIO();ftp.retrbinary("RETR "+path,b.write);return b.getvalue()
    def write(path,data):
        ftp.storbinary("STOR "+path,io.BytesIO(data))
        if read(path)!=data:raise RuntimeError("FTP_READBACK")
    def atomic(path,data):
        temp=path+".release-"+stamp;write(temp,data)
        try:ftp.rename(temp,path)
        except BaseException:
            try:ftp.delete(temp)
            except Exception:pass
            raise
        if read(path)!=data:raise RuntimeError("FTP_ATOMIC_READBACK")
    old={};new={};targets={};touched=[]
    try:
        index=http("index.html");root=None
        for candidate in (DOMAIN,"xn--c1adkkdfjbp1a4l.online"):
            test=home+"/www/"+candidate+"/"
            try:
                if read(test+"index.html")==index:root=test;break
            except ftplib.error_perm:pass
        if root is None:raise RuntimeError("DOMAIN_WEBROOT_NOT_VERIFIED")
        for p in PATHS:
            targets[p]=home+"/private/numi-account-20261031/moment-love-paid.php" if p==PRIVATE else root+p
            old[p]=read(targets[p]);new[p]=patch(p,old[p])
            if p.endswith(".js"):subprocess.run(["node","--input-type=module","--check"],input=new[p],check=True)
            if p==PRIVATE:
                import tempfile
                with tempfile.NamedTemporaryFile(suffix=".php") as tmp:
                    tmp.write(new[p]);tmp.flush();subprocess.run(["php","-l",tmp.name],check=True)
                    # Verify all 3 server gates from the actual merged PHP, without touching any database.
                    src=normalize(new[p])
                    assert re.search(r"function momClubGiftLimit[^\{]*\{\s*return 0;\s*\}",src)
                    assert re.search(r"function momClubGiftRemaining[^\{]*\{\s*return 0;\s*\}",src)
                    assert re.search(r"function momClubGiftRedeem[^\{]*\{\s*throw new RuntimeException\('REAL_PRICE_CHANGED'\);",src)
            print("PREFLIGHT_OK",p,flush=True)
        backup=home+"/private/numi-no-club-gift-backup-"+stamp;ftp.mkd(backup)
        for p in PATHS:write(backup+"/"+p.replace("/","__")+".bak",old[p])
        for p in PATHS:
            if read(targets[p])!=old[p]:raise RuntimeError("CONCURRENT_EDIT "+p)
            if old[p]==new[p]:continue
            touched.append(p);atomic(targets[p],new[p]);print("FTP_VERIFIED",p,flush=True)
        for p in PATHS:
            if read(targets[p])!=new[p]:raise RuntimeError("FTP_FINAL_MISMATCH "+p)
            if p!=PRIVATE and http(p)!=new[p]:raise RuntimeError("HTTPS_READBACK_MISMATCH "+p)
        request=Request("https://"+DOMAIN+"/api/numi-account.php",data=b'{"action":"health"}',headers={"Origin":"https://"+DOMAIN,"Content-Type":"application/json"})
        with urlopen(request,timeout=25) as r:
            health=json.loads(r.read(16000))
            if health.get("database") is not True or health.get("club_plans_enabled") is not True:raise RuntimeError("API_HEALTH_FAILED")
        print("MOMENT_INTRO_AND_GIFT_RETIREMENT_PRODUCTION_VERIFIED",flush=True)
    except BaseException:
        for p in reversed(touched):
            try:atomic(targets[p],old[p]);print("ROLLBACK_VERIFIED",p,flush=True)
            except Exception:print("ROLLBACK_FAILED",p,flush=True)
        raise
    finally:
        try:ftp.quit()
        except Exception:ftp.close()
if __name__=="__main__":main()
