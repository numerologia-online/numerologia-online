"""Install the seven classical-school snapshots used by the existing owner gate."""
import hashlib
import json
from pathlib import Path
import re
import runpy
import time
from urllib.error import HTTPError
from urllib.parse import quote
from urllib.request import Request, urlopen

SITE = 'https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai'
COURSE = 'pro/schools/classic/'
MANIFEST = COURSE + 'manifest.json'
# Install the compatible data and modules first, then their HTML entry points.
FILES = [COURSE + name for name in ('manifest.json', 'classic-core.js', 'classic.js', 'lesson/lesson.js', 'classic.css', 'lesson/index.html', 'index.html')]
transport = runpy.run_path(str(Path(__file__).with_name('reg-local-private-content-publish.py')))
read, put, digest = (transport[key] for key in ('read', 'put', 'digest'))


def verify_guest():
    for path in (COURSE, COURSE + 'lesson/?id=hello', 'api/numi-school.php?file=' + quote(MANIFEST, safe='')):
        request = Request(SITE + '/' + path, headers={'Cache-Control': 'no-cache'})
        try:
            response = urlopen(request, timeout=25)
        except HTTPError as error:
            response = error
        with response:
            if path.startswith('api/'):
                if response.status not in (401, 403):
                    raise RuntimeError('Guest workbook gate check failed')
            elif response.status != 200 or '<h1 id="school-subscription-title">В разработке</h1>'.encode() not in response.read(100_000):
                raise RuntimeError('Guest development notice check failed')


def main():
    release = json.loads(Path('.github/classic-workbook-release.json').read_text())
    expected = release['previous_sha256']
    if set(expected) != set(FILES) or not all(re.fullmatch('[a-f0-9]{64}', value) for value in expected.values()):
        raise RuntimeError('Invalid school release baseline')
    if not re.fullmatch('[a-f0-9]{40}', release['private_revision']) or not re.fullmatch('[a-f0-9]{64}', release['workbook_sha256']):
        raise RuntimeError('Invalid private curriculum revision')
    desired = {name: Path(name).read_bytes() for name in FILES}
    catalog = json.loads(desired[MANIFEST])
    verify_guest()
    with transport['connect']() as ftp:
        home = ftp.pwd().rstrip('/')
        private = home + '/private/numi-school-owner-20261103'
        if not set(FILES).issubset(json.loads(read(ftp, private + '/allowlist.json'))):
            raise RuntimeError('One of the reviewed files is outside the protected school')
        canonical = json.loads(read(ftp, home + '/private/numi-content-reg-20261031/manifest.json'))
        if MANIFEST in canonical['files']:
            raise RuntimeError('The course index has moved to a different content store')
        source = transport['private_source_reader'](ftp, home)
        workbook = source('site/' + MANIFEST, release['private_revision'])
        if digest(workbook) != release['workbook_sha256']:
            raise RuntimeError('Protected exercises do not match the reviewed revision')
        combined = json.loads(workbook)
        guide = combined.pop('guide')
        numbers = {str(number) for number in (*range(1, 10), 11, 22, 33)}
        if set(guide['entries']) != numbers:
            raise RuntimeError('Incomplete classical number guide')
        for key, entry in guide['entries'].items():
            case = entry['case']
            if (len(entry['paragraphs']) < 2 or set(entry['positions']) != {'path', 'expression', 'heart', 'personality'}
                    or str(entry['compare']['number']) not in numbers or str(entry['compare']['number']) == key
                    or not 0 <= case['answer'] < len(case['choices']) or len(case['reasons']) != len(case['choices'])):
                raise RuntimeError('Incomplete guide exercise: ' + key)
        if not combined['lessons'][-1]['workbook'].get('writing'):
            raise RuntimeError('Final written assignment missing')
        for lesson in combined['lessons']:
            unit = lesson.pop('workbook')
            if not (unit['rows'] and unit['exercises'] and unit['rule'] and unit['text']):
                raise RuntimeError('Missing required exercise material')
        if combined != catalog:
            raise RuntimeError('Protected and public curriculum indexes differ')
        desired[MANIFEST] = workbook
        targets = {name: private + '/sources/' + hashlib.sha256(name.encode()).hexdigest() for name in FILES}
        originals = {name: read(ftp, target) for name, target in targets.items()}
        for name, value in originals.items():
            if digest(value) != expected[name] and value != desired[name]:
                raise RuntimeError('Protected source changed before release: ' + name)
        changed = [name for name in FILES if desired[name] != originals[name]]
        if not changed:
            print('All seven owner snapshots already match the approved release.'); return
        stamp = str(time.time_ns())
        backup = home + '/site-safeguard-backups/classic-workbook-' + stamp
        ftp.mkd(backup)
        def stage(target, data):
            temporary = target + '.new-' + stamp
            put(ftp, temporary, data)
            ftp.sendcmd('SITE CHMOD 600 ' + temporary)
            return temporary
        prepared = {}
        installed = []
        try:
            for name in changed:
                put(ftp, backup + '/' + targets[name].rsplit('/', 1)[-1], originals[name])
                prepared[name] = stage(targets[name], desired[name])
            for name in changed:
                target = targets[name]
                if read(ftp, target) != originals[name]:
                    raise RuntimeError('Concurrent school edit: ' + name)
                ftp.rename(prepared[name], target)
                installed.append(name)
            for name in FILES:
                if read(ftp, targets[name]) != desired[name]:
                    raise RuntimeError('Installed snapshot differs: ' + name)
            verify_guest()
        except Exception:
            for name in reversed(installed):
                target = targets[name]
                if read(ftp, target) == desired[name]:
                    ftp.rename(stage(target, originals[name]), target)
            raise
        finally:
            for name in prepared.keys() - set(installed):
                try: ftp.delete(prepared[name])
                except Exception: pass
    print('Verified all seven installed owner snapshots, twelve lessons and the live guest development notice.')


if __name__ == '__main__':
    main()
