"""Deploy only the reversible referral URL and its redirect; never touch accounts or payments."""
import base64, ftplib, io, os, re, secrets, ssl, subprocess, tempfile, urllib.request, urllib.error
from pathlib import Path
from urllib.parse import urlsplit, parse_qs

root = Path(__file__).resolve().parents[1]
old = b'refInput.value=location.origin+"/?ref="+data.code+"&account=1";'
source = (root/'account-browser.js').read_bytes()
new_lines = [l.strip() for l in source.splitlines() if b'refInput.value="https://' in l and b'/r/' in l]
assert len(new_lines) == 1
new = new_lines[0]
domain = 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai'
probe = bytes(range(12))
slug = base64.urlsafe_b64encode(probe).decode()
assert len(slug) == 16 and base64.urlsafe_b64decode(slug) == probe

f = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30)
f.connect('server172.hosting.reg.ru', 21)
f.login(os.environ['REG_FTP_USER'], os.environ['REG_FTP_PASSWORD'])
f.prot_p()
home = f.pwd().rstrip('/')
site = home+'/www/xn--c1adkkdfjbp1a4l.online/'
route = site+'r'
def read(path):
    b = io.BytesIO()
    f.retrbinary('RETR '+path, b.write)
    return b.getvalue()
def put(path, data):
    tmp = path+'.short-'+secrets.token_hex(8)
    try:
        f.storbinary('STOR '+tmp, io.BytesIO(data))
        assert read(tmp) == data
        f.rename(tmp, path)
        assert read(path) == data
    finally:
        try: f.delete(tmp)
        except ftplib.error_perm: pass
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs): return None
def check_redirect():
    opener = urllib.request.build_opener(NoRedirect)
    try:
        opener.open(urllib.request.Request(domain+'/r/'+slug, headers={'Cache-Control':'no-cache'}), timeout=30)
    except urllib.error.HTTPError as e:
        assert e.code == 302, 'Short route HTTP status '+str(e.code)
        loc = urlsplit(e.headers['Location'])
        assert loc.path == '/' and parse_qs(loc.query) == {'ref':[probe.hex()], 'account':['1']}
    else:
        raise RuntimeError('Expected HTTP 302')
    try:
        opener.open(domain+'/r/index.php?c=bad', timeout=30)
    except urllib.error.HTTPError as e:
        assert e.code == 404, 'Invalid code should be rejected'
    else:
        raise RuntimeError('Invalid code accepted')

old_js = read(site+'account-browser.js')
old_index = read(site+'index.html')
assert old_js.count(old) == 1 and b'referral_status' in old_js, 'Live referral script drift'
new_js = old_js.replace(old, new)
new_index, count = re.subn(rb'(<script\s+[^>]*src=["\x27])(?:\./|/)?account-browser\.js(?:\?[^"\x27]*)?(["\x27])', rb'\1account-browser.js?v=referral-short-20261130\2', old_index)
assert count == 1 and new_index != old_index
with tempfile.TemporaryDirectory() as d:
    p = Path(d)/'account-browser.js'
    p.write_bytes(new_js)
    subprocess.run(['node','--check',str(p)],check=True)
# Refuse to overwrite any existing route directory.
backup = home+'/site-safeguard-backups/referral-short-'+secrets.token_hex(8)
f.mkd(backup)
put(backup+'/account-browser.js', old_js)
put(backup+'/index.html', old_index)
made_route = False
changed_js = False
changed_index = False
try:
    f.mkd(route)
    made_route = True
    put(route+'/.htaccess', (root/'r/.htaccess').read_bytes())
    put(route+'/index.php', (root/'r/index.php').read_bytes())
    check_redirect()
    changed_js = True
    put(site+'account-browser.js', new_js)
    changed_index = True
    put(site+'index.html', new_index)
    with urllib.request.urlopen(urllib.request.Request(domain+'/account-browser.js?v=referral-short-20261130', headers={'Cache-Control':'no-cache'}), timeout=30) as resp:
        assert new in resp.read(), 'Public JS not refreshed'
    with urllib.request.urlopen(urllib.request.Request(domain+'/?short_check='+secrets.token_hex(8), headers={'Cache-Control':'no-cache'}), timeout=30) as resp:
        assert b'account-browser.js?v=referral-short-20261130' in resp.read(), 'Public HTML not refreshed'
    check_redirect()
    print('SHORT_REFERRAL_URL_PUBLISHED_AND_HTTP_VERIFIED')
except BaseException:
    if changed_index: put(site+'index.html',old_index)
    if changed_js: put(site+'account-browser.js',old_js)
    if made_route:
        for name in ['index.php','.htaccess']:
            try: f.delete(route+'/'+name)
            except ftplib.error_perm: pass
        f.rmd(route)
    raise
finally:
    f.quit()
