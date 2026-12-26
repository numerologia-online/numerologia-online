import ftplib
import hashlib
import io
import os
import ssl
import subprocess
import urllib.error
import urllib.request

LIVE_SHA = '63ed425ba48e9a4e1f648a4825478ae778feca106cab8d17cb79c08ab0caf810'
BASE = '47be0879fb2b53b38fed864511d87be804f88497:vision-board/index.php'
old = subprocess.check_output(['git', 'show', BASE]).decode()
new = open('vision-board/index.php', encoding='utf-8').read()

def section(s, a, b):
    start = s.index(a)
    return s[start:s.index(b, start)]

def single_replace(s, a, b):
    if not a or s.count(a) != 1:
        raise RuntimeError('SCOPED_ANCHOR_MISMATCH')
    return s.replace(a, b, 1)

def transform(live):
    live = single_replace(live, '// Vision board access\n', section(new, '// Short-lived download bridge', '// Vision board access\n') + '// Vision board access\n')
    live = single_replace(live, "if (isset($_GET['access_check'])) {", section(new, "if (isset($_GET['board_upload'])) {", "if (isset($_GET['access_check'])) {") + "if (isset($_GET['access_check'])) {")
    live = single_replace(live, '<script>\n', '<script src="/assets/telegram-web-app-20261102.js"></script>\n<script>\n')
    live = single_replace(live, "$('output').src=exportURL;$('download').href=exportURL;try{", "$('output').src=exportURL;$('download').href=exportURL;beginStage(exportFile);try{")
    original_handler = section(old, 'function tryBoardDownload(){', "$('share').onclick=")
    new_handler = section(new, '// Stage a real HTTPS file', "$('share').onclick=")
    live = single_replace(live, original_handler, new_handler)
    return live

# The scoped transform must reproduce the tested GitHub source exactly.
assert transform(old).rstrip('\n') == new.rstrip('\n'), 'TESTED_SOURCE_MISMATCH'
run_id = os.environ['GITHUB_RUN_ID'] + '-' + os.environ.get('GITHUB_RUN_ATTEMPT', '1')
with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=65) as ftp:
    ftp.connect('server172.hosting.reg.ru', 21)
    ftp.login(os.environ['FTP_USER'], os.environ['FTP_PASSWORD'])
    ftp.prot_p(); ftp.set_pasv(True)
    home = ftp.pwd().rstrip('/')
    target = home + '/www/xn--c1adkkdfjbp1a4l.online/vision-board/index.php'
    stage = home + '/private/numi-vision-telegram-stage-' + run_id
    backup = home + '/private/numi-vision-telegram-backup-' + run_id
    def read(path):
        buf = io.BytesIO(); ftp.retrbinary('RETR ' + path, buf.write); return buf.getvalue()
    def put(path, data):
        ftp.storbinary('STOR ' + path, io.BytesIO(data))
        assert read(path) == data, 'READBACK_FAILED'
    live = read(target)
    assert hashlib.sha256(live).hexdigest() == LIVE_SHA, 'LIVE_CHANGED_STOP'
    result = transform(live.decode('utf-8')).encode('utf-8')
    subprocess.run(['php', '-l'], input=result, stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=True)
    put(backup, live)
    put(stage, result)
    assert read(target) == live, 'CONCURRENT_EDIT'
    promoted = False
    try:
        ftp.rename(stage, target); promoted = True
        assert read(target) == result, 'PUBLISHED_READBACK_FAILED'
        url = 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/vision-board/?board_cleanup=1'
        with urllib.request.urlopen(url, timeout=30) as resp:
            assert resp.status == 204, 'TEMP_CLEANUP_UNAVAILABLE'
        print('SCOPED_PUBLISH_OK', hashlib.sha256(result).hexdigest(), flush=True)
    except BaseException:
        if promoted:
            assert read(target) == result, 'CONCURRENT_EDIT_DURING_ROLLBACK'
            put(stage, live); ftp.rename(stage, target)
            assert read(target) == live, 'ROLLBACK_FAILED'
            print('ROLLBACK_OK', flush=True)
        raise
