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

HOST = 'server172.hosting.reg.ru'
PUBLIC = 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai'
EXPECTED = {
    'wallet-real.php': '96993f6f569fd5dfe1f6b7b8d64e79b6631992322e24c0daad78019b5a011f85',
    'wallet-real-payment.php': '7d5752499a7a356f416b3fbeea09c8b189f4cb1cab657aa42b1b7969365c6096',
    'account-browser.js': '2d58ed222b3575e49a8d559a1bd4b9abcffe5e8068105f596e9a0ca6f9622523',
}
ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30)
ftp.connect(HOST, 21)
ftp.login(os.environ['REG_FTP_USER'], os.environ['REG_FTP_PASSWORD'])
ftp.prot_p()
ftp.set_pasv(True)
home = ftp.pwd().rstrip('/')
private = home + '/private/numi-account-20261031'
public = home + '/www/xn--c1adkkdfjbp1a4l.online'
targets = {'wallet-real.php': private + '/wallet-real.php',
           'wallet-real-payment.php': private + '/wallet-real-payment.php',
           'account-browser.js': public + '/account-browser.js',
           'index.html': public + '/index.html'}

def read(path):
    output = io.BytesIO()
    ftp.retrbinary('RETR ' + path, output.write)
    return output.getvalue()

def put(path, data):
    ftp.storbinary('STOR ' + path, io.BytesIO(data))
    if read(path) != data:
        raise RuntimeError('FTP verification failed')

try:
    originals = {name: read(path) for name, path in targets.items()}
    for name, expected in EXPECTED.items():
        if hashlib.sha256(originals[name]).hexdigest() != expected:
            raise RuntimeError('Live source changed: ' + name)
    with tempfile.TemporaryDirectory() as temp:
        folder = Path(temp)
        for name, data in originals.items():
            (folder / name).write_bytes(data)
        for name, patch in [('wallet-real.php', '.github/payment-saved-wallet.patch'),
                            ('wallet-real-payment.php', '.github/payment-saved-payment.patch'),
                            ('account-browser.js', '.github/payment-saved-ui.patch')]:
            subprocess.run(['patch', '--batch', str(folder / name), str(Path(patch).resolve())], check=True)
        for name in ('wallet-real.php', 'wallet-real-payment.php'):
            subprocess.run(['php', '-l', str(folder / name)], check=True)
        subprocess.run(['node', '--check', str(folder / 'account-browser.js')], check=True)
        page = (folder / 'index.html').read_text()
        page, count = re.subn(r'(src=["\']account-browser\.js)(?:\?[^"\']*)?(["\'])',
                              r'\1?v=saved-card-20261201\2', page)
        if count != 1:
            raise RuntimeError('Account script tag changed')
        (folder / 'index.html').write_text(page)
        desired = {name: (folder / name).read_bytes() for name in targets}
    stamp = str(time.time_ns())
    backup = home + '/site-safeguard-backups/saved-payment-' + stamp
    ftp.mkd(backup)
    ftp.sendcmd('SITE CHMOD 700 ' + backup)
    for name, data in originals.items():
        put(backup + '/' + name, data)
        ftp.sendcmd('SITE CHMOD 600 ' + backup + '/' + name)
    staged = {}
    installed = []
    try:
        for name, target in targets.items():
            staged[name] = target + '.new-' + stamp
            put(staged[name], desired[name])
        for name, target in targets.items():
            if read(target) != originals[name]:
                raise RuntimeError('Concurrent edit: ' + name)
            ftp.rename(staged[name], target)
            installed.append(name)
        for name, target in targets.items():
            if read(target) != desired[name]:
                raise RuntimeError('Published file mismatch: ' + name)
        for name in ('index.html', 'account-browser.js'):
            url = PUBLIC + '/' + name + '?verify=saved-card-20261201'
            with urlopen(Request(url, headers={'Cache-Control': 'no-cache'}), timeout=30) as response:
                if response.status != 200 or response.read() != desired[name]:
                    raise RuntimeError('HTTP verification failed: ' + name)
    except Exception:
        for name in reversed(installed):
            target = targets[name]
            if read(target) == desired[name]:
                rollback = target + '.rollback-' + stamp
                put(rollback, originals[name])
                ftp.rename(rollback, target)
        raise
    finally:
        for name, target in staged.items():
            if name not in installed:
                try:
                    ftp.delete(target)
                except ftplib.error_perm:
                    pass
    print('SAVED_PAYMENT_FILES_VERIFIED, backup', backup)
finally:
    ftp.quit()
