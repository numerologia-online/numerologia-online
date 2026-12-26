import ftplib, hashlib, io, os, ssl, subprocess, urllib.error, urllib.request
LIVE_SHA = 'cdac0f738e4e4c0923f45cb5f19edce04d399b4a04cdcff7e53335bb18548743'
old = subprocess.check_output(['git', 'show', '7b8f4e5ebad8361c36e6517c91106ac6d8f0c688:vision-board/index.php']).decode()
new = open('vision-board/index.php', encoding='utf-8').read()
def section(s, a, b):
    start = s.index(a)
    return s[start:s.index(b, start)]
def once(s, oldpart, newpart):
    assert oldpart and s.count(oldpart) == 1, 'ANCHOR_MISMATCH'
    return s.replace(oldpart, newpart, 1)
def transform(s):
    anchor = "if (isset($_GET['board_upload'])) {"
    s = once(s, anchor, section(new, '// Send the finished map only', anchor) + anchor)
    oldbutton = '<button id="share" hidden>Поделиться / сохранить фото</button></div>'
    newbutton = '<button id="share" hidden>Поделиться / сохранить фото</button><button id="saveBot" type="button">Сохранить в бот</button></div>'
    s = once(s, oldbutton, newbutton)
    s = once(s, '#remove, #share, #download, #wish', '#remove, #share, #saveBot, #download, #wish')
    handler = "$('share').onclick=async()=>"
    s = once(s, handler, section(new, "$('saveBot').onclick=async()=>", handler) + handler)
    return s
assert transform(old).rstrip('\n') == new.rstrip('\n'), 'TESTED_SOURCE_MISMATCH'
run_id = os.environ['GITHUB_RUN_ID'] + '-' + os.environ.get('GITHUB_RUN_ATTEMPT', '1')
with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=65) as ftp:
    ftp.connect('server172.hosting.reg.ru', 21)
    ftp.login(os.environ['FTP_USER'], os.environ['FTP_PASSWORD'])
    ftp.prot_p(); ftp.set_pasv(True)
    home = ftp.pwd().rstrip('/')
    target = home + '/www/xn--c1adkkdfjbp1a4l.online/vision-board/index.php'
    stage = home + '/private/numi-vision-bot-stage-' + run_id
    backup = home + '/private/numi-vision-bot-backup-' + run_id
    def read(path):
        buf = io.BytesIO(); ftp.retrbinary('RETR ' + path, buf.write); return buf.getvalue()
    def put(path, data):
        ftp.storbinary('STOR ' + path, io.BytesIO(data)); assert read(path) == data, 'READBACK_FAILED'
    live = read(target)
    assert hashlib.sha256(live).hexdigest() == LIVE_SHA, 'LIVE_CHANGED_STOP'
    result = transform(live.decode('utf-8')).encode('utf-8')
    subprocess.run(['php', '-l'], input=result, stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=True)
    put(backup, live); put(stage, result)
    assert read(target) == live, 'CONCURRENT_EDIT'
    promoted = False
    try:
        ftp.rename(stage, target); promoted = True
        assert read(target) == result, 'PUBLISHED_READBACK_FAILED'
        url = 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/vision-board/?board_bot=1'
        try:
            urllib.request.urlopen(url, timeout=30)
            raise RuntimeError('GET_ENDPOINT_NOT_PROTECTED')
        except urllib.error.HTTPError as error:
            assert error.code == 403, 'GET_ENDPOINT_UNEXPECTED_STATUS'
        print('BOT_BUTTON_PUBLISHED', hashlib.sha256(result).hexdigest(), flush=True)
    except BaseException:
        if promoted:
            assert read(target) == result, 'CONCURRENT_EDIT_DURING_ROLLBACK'
            put(stage, live); ftp.rename(stage, target)
            assert read(target) == live, 'ROLLBACK_FAILED'
            print('ROLLBACK_OK', flush=True)
        raise
