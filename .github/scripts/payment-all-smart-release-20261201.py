import ftplib
import hashlib
import io
import os
from pathlib import Path
import ssl
import subprocess
import tempfile
import time

EXPECTED = '2b83b389fd0d5e362df48dbb4cda595ffd94fc6435fa2c8c062376ecbb539b4f'
ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30)
ftp.connect('server172.hosting.reg.ru', 21)
ftp.login(os.environ['REG_FTP_USER'], os.environ['REG_FTP_PASSWORD'])
ftp.prot_p()
ftp.set_pasv(True)
home = ftp.pwd().rstrip('/')
target = home + '/private/numi-account-20261031/wallet-real-payment.php'

def read(path):
    out = io.BytesIO()
    ftp.retrbinary('RETR ' + path, out.write)
    return out.getvalue()

def put(path, data):
    ftp.storbinary('STOR ' + path, io.BytesIO(data))
    if read(path) != data:
        raise RuntimeError('FTP verification failed')

try:
    original = read(target)
    if hashlib.sha256(original).hexdigest() != EXPECTED:
        raise RuntimeError('Deployed payment source changed since review')
    with tempfile.TemporaryDirectory() as directory:
        path = Path(directory) / 'wallet-real-payment.php'
        path.write_bytes(original)
        patch = Path('.github/payment-all-smart.patch').resolve()
        subprocess.run(['patch', '--batch', str(path), str(patch)], check=True)
        subprocess.run(['php', '-l', str(path)], check=True)
        updated = path.read_bytes()
    stamp = str(time.time_ns())
    backup = home + '/site-safeguard-backups/payment-all-smart-' + stamp
    ftp.mkd(backup)
    ftp.sendcmd('SITE CHMOD 700 ' + backup)
    put(backup + '/wallet-real-payment.php', original)
    ftp.sendcmd('SITE CHMOD 600 ' + backup + '/wallet-real-payment.php')
    staged = target + '.new-' + stamp
    put(staged, updated)
    installed = False
    try:
        if read(target) != original:
            raise RuntimeError('Concurrent payment edit')
        ftp.rename(staged, target)
        installed = True
        if read(target) != updated:
            raise RuntimeError('Published payment source mismatch')
    except Exception:
        if installed and read(target) == updated:
            rollback = target + '.rollback-' + stamp
            put(rollback, original)
            ftp.rename(rollback, target)
        raise
    finally:
        if not installed:
            try:
                ftp.delete(staged)
            except ftplib.error_perm:
                pass
    print('ALL_CUSTOMERS_SMART_CHECKOUT_VERIFIED', hashlib.sha256(updated).hexdigest())
finally:
    ftp.quit()
