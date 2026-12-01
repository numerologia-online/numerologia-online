import ftplib
import hashlib
import io
import os
from pathlib import Path
import re
import ssl
import subprocess
import tempfile
import time
from urllib.request import Request, urlopen

ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30)
ftp.connect('server172.hosting.reg.ru', 21)
ftp.login(os.environ['REG_FTP_USER'], os.environ['REG_FTP_PASSWORD'])
ftp.prot_p()
ftp.set_pasv(True)
home = ftp.pwd().rstrip('/')
public = home + '/www/xn--c1adkkdfjbp1a4l.online'
targets = {'account-browser.js': public + '/account-browser.js', 'index.html': public + '/index.html'}

def read(path):
    out = io.BytesIO()
    ftp.retrbinary('RETR ' + path, out.write)
    return out.getvalue()

def put(path, data):
    ftp.storbinary('STOR ' + path, io.BytesIO(data))
    if read(path) != data:
        raise RuntimeError('FTP verification failed')

try:
    original = {name: read(path) for name, path in targets.items()}
    if hashlib.sha256(original['account-browser.js']).hexdigest() != '65bca229df6ab5a7f6981195191875d24b95894462fd259164429d72179f9c9e':
        raise RuntimeError('Account script changed')
    with tempfile.TemporaryDirectory() as temp:
        path = Path(temp) / 'account-browser.js'
        path.write_bytes(original['account-browser.js'])
        subprocess.run(['patch', '--batch', str(path), str(Path('.github/payment-saved-confirm.patch').resolve())], check=True)
        subprocess.run(['node', '--check', str(path)], check=True)
        page = original['index.html'].decode()
        page, count = re.subn(r'(src=["\']account-browser\.js)(?:\?[^"\']*)?(["\'])',
                              r'\1?v=saved-card-confirm-20261201\2', page)
        if count != 1:
            raise RuntimeError('Account script tag changed')
        desired = {'account-browser.js': path.read_bytes(), 'index.html': page.encode()}
    stamp = str(time.time_ns())
    backup = home + '/site-safeguard-backups/saved-confirm-' + stamp
    ftp.mkd(backup)
    ftp.sendcmd('SITE CHMOD 700 ' + backup)
    for name in targets:
        put(backup + '/' + name, original[name])
        ftp.sendcmd('SITE CHMOD 600 ' + backup + '/' + name)
    staged = {}
    installed = []
    try:
        for name, target in targets.items():
            staged[name] = target + '.new-' + stamp
            put(staged[name], desired[name])
        for name, target in targets.items():
            if read(target) != original[name]:
                raise RuntimeError('Concurrent edit: ' + name)
            ftp.rename(staged[name], target)
            installed.append(name)
        for name, target in targets.items():
            if read(target) != desired[name]:
                raise RuntimeError('Published file mismatch: ' + name)
            with urlopen(Request('https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/' + name + '?verify=saved-confirm',
                                 headers={'Cache-Control': 'no-cache'}), timeout=30) as response:
                if response.status != 200 or response.read() != desired[name]:
                    raise RuntimeError('HTTP verification failed: ' + name)
    except Exception:
        for name in reversed(installed):
            target = targets[name]
            if read(target) == desired[name]:
                rollback = target + '.rollback-' + stamp
                put(rollback, original[name])
                ftp.rename(rollback, target)
        raise
    finally:
        for name, target in staged.items():
            if name not in installed:
                try:
                    ftp.delete(target)
                except ftplib.error_perm:
                    pass
    print('SAVED_PAYMENT_CONFIRMATION_VERIFIED')
finally:
    ftp.quit()
