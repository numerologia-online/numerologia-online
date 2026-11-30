"""Publish the reviewed directory rule without transferring customer data or changing PHP."""

import argparse
import concurrent.futures
import contextlib
import ftplib
import io
import os
from pathlib import Path
import shutil
import socket
import ssl
import subprocess
import tempfile
import time
import urllib.error
import urllib.request
from urllib.parse import urlsplit

PRIMARY = "xn----8sbhhqijddjgdebdz2c2o.xn--p1ai"
LEGACY = "xn--c1adkkdfjbp1a4l.online"
RULE_PATH = Path(".github/regru-redflag-editor.htaccess")
BEGIN = b"# BEGIN NUMI RED FLAG EDITOR DATA"
END = b"# END NUMI RED FLAG EDITOR DATA"
SOURCES = (
    "intimacy-knowledge-v1.json", "infidelity-knowledge-v1.json",
    "sexuality-knowledge-v1.json", "intimacy-knowledge-prompt-v1.md",
    "catalog.json", "banks/care-or-control.json", "banks/unified-question-answers-v1.json",
)
PUBLIC = ("/", "/redflag-feature.js", "/data/redflag/banks/profile-period-notes.json")
EDITOR = "/redflag-ai-lab/style-test.php"


def merged(old):
    rule = RULE_PATH.read_bytes().strip() + b"\n"
    if not rule.startswith(BEGIN + b"\n") or not rule.endswith(END + b"\n"):
        raise ValueError("Invalid rule markers")
    original = old or b""
    if b"\x00" in original:
        raise ValueError("Binary Apache configuration")
    if BEGIN not in original and END not in original:
        return original + (b"\n" if original and not original.endswith(b"\n") else b"") + rule
    if original.count(BEGIN) != 1 or original.count(END) != 1:
        raise ValueError("Ambiguous existing rule markers")
    prefix, rest = original.split(BEGIN)
    if END not in rest:
        raise ValueError("Out-of-order existing rule markers")
    _, suffix = rest.split(END)
    return prefix + rule.rstrip(b"\n") + suffix


class SiteRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        target = urlsplit(newurl)
        if target.scheme != "https" or target.netloc not in (PRIMARY, LEGACY):
            return None
        return urllib.request.Request(newurl, method="HEAD", headers={"Cache-Control": "no-cache"})


def head(url):
    handlers = [SiteRedirect]
    if urlsplit(url).hostname == "127.0.0.1":
        handlers.append(urllib.request.ProxyHandler({}))
    opener = urllib.request.build_opener(*handlers)
    req = urllib.request.Request(url, method="HEAD", headers={"Cache-Control": "no-cache"})
    try:
        with opener.open(req, timeout=10) as response:
            return response.status
    except urllib.error.HTTPError as exc:
        exc.close()
        return exc.code
    except (OSError, urllib.error.URLError):
        return 0


def statuses(domain, paths):
    with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:
        return dict(zip(paths, pool.map(lambda p: head("https://" + domain + p), paths)))


def editor_closed(domain):
    paths = ["/redflag-ai-lab/" + name for name in SOURCES]
    for delay in (0, 2, 4):
        time.sleep(delay)
        result = statuses(domain, paths)
        if all(s in (401, 403, 404, 410) for s in result.values()):
            print(domain, "editorial files closed:", len(result), flush=True)
            return True
    print(domain, "editorial check statuses:", sorted(result.values()), flush=True)
    return False


@contextlib.contextmanager
def connection():
    with contextlib.closing(ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=35)) as ftp:
        ftp.connect("server172.hosting.reg.ru", 21)
        ftp.login(os.environ["REG_FTP_USER"], os.environ["REG_FTP_PASSWORD"])
        ftp.prot_p()
        yield ftp


def read_rule(ftp, path, optional=False):
    buffer = io.BytesIO()

    def append(block):
        if buffer.tell() + len(block) > 250_000:
            raise ValueError("Unexpected configuration size")
        buffer.write(block)

    try:
        ftp.retrbinary("RETR " + path, append)
    except ftplib.error_perm as exc:
        if not optional or not str(exc).startswith("550"):
            raise
        parent, name = path.rsplit("/", 1)
        if name in dict(ftp.mlsd(parent)):
            raise RuntimeError("Existing configuration cannot be read") from exc
        return None
    return buffer.getvalue()


def put(ftp, path, data):
    ftp.storbinary("STOR " + path, io.BytesIO(data))
    if read_rule(ftp, path) != data:
        raise RuntimeError("Mismatch after configuration upload")


def publish():
    baseline = statuses(PRIMARY, (*PUBLIC, EDITOR))
    if any(baseline[p] != 200 for p in PUBLIC) or baseline[EDITOR] not in (200, 401, 403, 404, 405):
        raise RuntimeError("Primary public section baseline unavailable: " + str(list(baseline.values())))
    secondary_before = head("https://" + LEGACY + "/")
    changes = []
    try:
        with connection() as ftp:
            home = ftp.pwd().rstrip("/")
            safeguard = home + "/site-safeguard-backups"
            try:
                ftp.mkd(safeguard)
            except ftplib.error_perm:
                ftp.cwd(safeguard)
            backup = safeguard + "/redflag-editor-" + os.environ["GITHUB_RUN_ID"] + "-" + os.environ["GITHUB_RUN_ATTEMPT"]
            ftp.mkd(backup)
            found = 0
            for domain in (LEGACY, PRIMARY):
                directory = home + "/www/" + domain + "/redflag-ai-lab"
                try:
                    names = dict(ftp.mlsd(directory))
                except ftplib.error_perm as exc:
                    if str(exc).startswith("550"):
                        continue
                    raise
                if not {"intimacy-knowledge-v1.json", "infidelity-knowledge-v1.json"}.intersection(names):
                    continue
                found += 1
                target = directory + "/.htaccess"
                old = read_rule(ftp, target, optional=True)
                new = merged(old)
                if new == old:
                    continue
                before = backup + "/" + domain + (".absent" if old is None else ".before")
                put(ftp, before, b"" if old is None else old)
                staged = backup + "/" + domain + ".new"
                put(ftp, staged, new)
                if read_rule(ftp, target, optional=True) != old:
                    raise RuntimeError("Directory rule changed concurrently; publication stopped")
                changes.append((domain, target, before, old, new))
                ftp.rename(staged, target)
                if read_rule(ftp, target) != new:
                    raise RuntimeError("Activated directory rule could not be verified")
            if not found:
                raise RuntimeError("No verified Red Flag editor directory")
            print("Hosting backup outside the public directories:", backup.split("/")[-1], flush=True)
        after = statuses(PRIMARY, (*PUBLIC, EDITOR))
        if after != baseline:
            raise RuntimeError("Customer entry or editor status changed: " + str(list(after.values())))
        if not editor_closed(PRIMARY):
            raise RuntimeError("Primary source protection was not confirmed")
        if secondary_before == 200:
            if not editor_closed(LEGACY):
                raise RuntimeError("Secondary source protection was not confirmed")
        elif secondary_before == 0:
            print("Secondary host unreachable at baseline; no external verification there", flush=True)
        else:
            print("Secondary host baseline HTTP", secondary_before, flush=True)
        print("Verified primary section, application module and required startup data", flush=True)
    except BaseException:
        if changes:
            with connection() as ftp:
                for domain, target, before, old, new in reversed(changes):
                    current = read_rule(ftp, target, optional=True)
                    if current == old:
                        continue
                    if current != new:
                        raise RuntimeError("Rollback stopped to preserve a concurrent edit")
                    if old is None:
                        ftp.delete(target)
                    else:
                        temporary = before + ".restore"
                        put(ftp, temporary, read_rule(ftp, before))
                        ftp.rename(temporary, target)
                    if read_rule(ftp, target, optional=True) != old:
                        raise RuntimeError("Rollback readback failed")
                    print("Restored original editor configuration for", domain, flush=True)
        raise


def fixture_test():
    original = b"# unrelated pre-existing directory rule\r\n"
    assert merged(merged(original)) == merged(original) and merged(original).startswith(original)
    assert merged(merged(None)) == merged(None)
    apache = shutil.which("apache2") or "/usr/sbin/apache2"
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        root.chmod(0o755)
        web = root / "www"
        lab = web / "redflag-ai-lab"
        (lab / "banks").mkdir(parents=True)
        for name in SOURCES:
            (lab / name).write_text("synthetic fixture", encoding="utf-8")
        for f in (lab / "editor.html", web / "catalog.json"):
            f.write_text("public fixture", encoding="utf-8")
        (lab / ".htaccess").write_bytes(merged(original))
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        conf = root / "httpd.conf"
        conf.write_text(f'''ServerRoot "{root}"
DefaultRuntimeDir "{root}"
PidFile "{root}/apache.pid"
Listen 127.0.0.1:{port}
ServerName localhost
LoadModule mpm_event_module /usr/lib/apache2/modules/mod_mpm_event.so
LoadModule authz_core_module /usr/lib/apache2/modules/mod_authz_core.so
User www-data
Group www-data
ErrorLog "{root}/apache.log"
DocumentRoot "{web}"
<Directory "{web}">
    AllowOverride AuthConfig
    Require all granted
</Directory>
''', encoding="utf-8")
        with subprocess.Popen([apache, "-f", str(conf), "-DFOREGROUND"]) as proc:
            try:
                base = f"http://127.0.0.1:{port}"
                for _ in range(50):
                    if proc.poll() is not None:
                        raise RuntimeError("Fixture server stopped")
                    if head(base + "/catalog.json") == 200:
                        break
                    time.sleep(0.1)
                assert head(base + "/catalog.json") == 200
                assert head(base + "/redflag-ai-lab/editor.html") == 200
                for name in SOURCES:
                    assert head(base + "/redflag-ai-lab/" + name) == 403, name
                    assert (lab / name).read_text() == "synthetic fixture"
            finally:
                proc.terminate()
    print("Apache fixtures passed, including nested sources, local reads and other public catalogs")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    mode = parser.add_mutually_exclusive_group(required=True)
    mode.add_argument("--test", action="store_true")
    mode.add_argument("--publish", action="store_true")
    args = parser.parse_args()
    if args.test:
        fixture_test()
    else:
        publish()
