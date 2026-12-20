"""Publish only the vision board over FTPS, with verified deployment state."""
import base64
import ftplib
import hashlib
import io
import json
import os
import pathlib
import re
import ssl
import subprocess
import urllib.error
import urllib.request


def git(*args):
    return subprocess.run(["git", *args], capture_output=True, check=True).stdout


def source(path):
    return pathlib.Path(path).read_bytes()


def digest(data):
    return None if data is None else hashlib.sha256(data).hexdigest()


def historical(path, transform=lambda data: data):
    # Only accept exact bytes from ancestors of the checked-out main revision.
    for sha in git("rev-list", "HEAD", "--", path).decode().splitlines():
        try:
            yield sha, transform(git("show", sha + ":" + path))
        except subprocess.CalledProcessError:
            continue


def verify_live(path, live, desired, deployed_sha, transform=lambda data: data):
    if live == desired:
        return
    if live is None:
        raise RuntimeError("LIVE_FILE_MISSING: " + path)
    if deployed_sha:
        previous = transform(git("show", deployed_sha + ":" + path))
        if live == previous:
            return
        raise RuntimeError("LIVE_FILE_DIFFERS_FROM_DEPLOYED: " + path +
                           " sha256=" + digest(live))
    for sha, previous in historical(path, transform):
        if live == previous:
            print("BOOTSTRAP_MATCH", path, sha, flush=True)
            return
    raise RuntimeError("LIVE_FILE_DIFFERS_FROM_GIT_HISTORY: " + path +
                       " sha256=" + digest(live))


def http_status(path):
    req = urllib.request.Request(
        "https://xn----8sbhhqijddjgdebdz2c2o.xn--p1ai/" + path,
        headers={"Cache-Control": "no-store"})
    try:
        with urllib.request.urlopen(req, timeout=35) as response:
            return response.status
    except urllib.error.HTTPError as error:
        return error.code


def main():
    revision = git("rev-parse", "HEAD").decode().strip()
    run_id = os.environ["GITHUB_RUN_ID"] + "-" + os.environ.get("GITHUB_RUN_ATTEMPT", "1")
    with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=65) as ftp:
        ftp.connect("server172.hosting.reg.ru", 21)
        ftp.login(os.environ["FTP_USER"], os.environ["FTP_PASSWORD"])
        ftp.prot_p()
        ftp.set_pasv(True)
        home = ftp.pwd().rstrip("/")
        root = home + "/www/xn--c1adkkdfjbp1a4l.online/"
        target = root + "vision-board/"
        state_path = home + "/private/numi-vision-deployed.json"

        def read(path):
            buffer = io.BytesIO()
            try:
                ftp.retrbinary("RETR " + path, buffer.write)
            except ftplib.error_perm as error:
                if str(error).startswith("550"):
                    return None
                raise
            return buffer.getvalue()

        def write(path, data):
            ftp.storbinary("STOR " + path, io.BytesIO(data))
            if read(path) != data:
                raise RuntimeError("FTP_READBACK_FAILED")

        def atomic_write(path, data):
            staged = path + ".upload-" + run_id
            write(staged, data)
            ftp.rename(staged, path)
            if read(path) != data:
                raise RuntimeError("PUBLISHED_READBACK_FAILED")

        key_source = read(root + "redflag-ai-lab/style-test-api.php")
        if not key_source:
            raise RuntimeError("KEY_SOURCE_MISSING")
        keys = re.findall(rb"base64_decode[(]'([A-Za-z0-9+/=]+)',true[)]", key_source)
        if len(keys) != 1 or len(base64.b64decode(keys[0], validate=True)) <= 12:
            raise RuntimeError("KEY_SOURCE_INVALID")
        marker = b"__CLOUDRU_KEY_BASE64__"

        def inject(data):
            if data.count(marker) != 1:
                raise RuntimeError("KEY_PLACEHOLDER_INVALID")
            return data.replace(marker, keys[0])

        api = inject(source("vision-board/designer-api.php"))
        if subprocess.run(["php", "-l"], input=api, capture_output=True).returncode:
            raise RuntimeError("PHP_KEY_INJECTION_INVALID")
        page = source("vision-board/index.php")
        oldpage = read(target + "index.php")
        oldapi = read(target + "designer-api.php")
        oldstate = read(state_path)
        deployed_sha = None
        if oldstate is not None:
            state = json.loads(oldstate)
            deployed_sha = state.get("revision")
            if not isinstance(deployed_sha, str) or not re.fullmatch(r"[0-9a-f]{40}", deployed_sha):
                raise RuntimeError("INVALID_DEPLOYMENT_STATE")
            # A stale job must never overwrite a later deployment.
            ancestor = subprocess.run(["git", "merge-base", "--is-ancestor", deployed_sha, revision])
            if ancestor.returncode != 0:
                raise RuntimeError("DEPLOYED_REVISION_NOT_ANCESTOR")
        verify_live("vision-board/index.php", oldpage, page, deployed_sha)
        verify_live("vision-board/designer-api.php", oldapi, api, deployed_sha, inject)
        if http_status("") != 200:
            raise RuntimeError("HOMEPAGE_UNAVAILABLE")

        photos = [f"photos/2027000{n}.jpg" for n in range(1, 10)]
        for group in range(1, 8):
            photos.extend(f"photos/20270{group}0{n}.jpg" for n in range(1, 7))
        files = [(name, source("vision-board/" + name)) for name in photos]
        files += [("designer-api.php", api), ("index.php", page)]
        changed = []
        try:
            for name, data in files:
                dest = target + name
                old = read(dest)
                if old == data:
                    continue
                if name == "index.php" and old != oldpage:
                    raise RuntimeError("CONCURRENT_PAGE_EDIT")
                if name == "designer-api.php" and old != oldapi:
                    raise RuntimeError("CONCURRENT_API_EDIT")
                # Existing images may only be replaced if present in Git history.
                if name.startswith("photos/") and old is not None:
                    if not any(previous == old for _, previous in historical("vision-board/" + name)):
                        raise RuntimeError("LIVE_PHOTO_DIFFERS_FROM_GIT_HISTORY: " + name)
                if old is not None:
                    backup = home + "/private/numi-vision-" + run_id + "-" + name.replace("/", "-")
                    write(backup, old)
                changed.append((dest, old, data))
                atomic_write(dest, data)
                print("PUBLISHED", name, flush=True)
            from datetime import datetime
            from zoneinfo import ZoneInfo
            preview = (b"2026-12-24 00:00:00" in page and
                       datetime.now(ZoneInfo("Europe/Moscow")) < datetime(2026, 12, 24, tzinfo=ZoneInfo("Europe/Moscow")))
            expected = (200,) if preview else (302, 403)
            if http_status("vision-board/") not in expected:
                raise RuntimeError("VISION_PAGE_ACCESS_CHECK_FAILED")
            if http_status("vision-board/designer-api.php") not in (403, 405, 410):
                raise RuntimeError("API_GUARD_FAILED")
            if http_status("") != 200:
                raise RuntimeError("HOMEPAGE_POSTCHECK_FAILED")
            if read(target + "index.php") != page or read(target + "designer-api.php") != api:
                raise RuntimeError("FINAL_CONTENT_MISMATCH")
            # Record state only after all checks pass. Preserve the previous record.
            if read(state_path) != oldstate:
                raise RuntimeError("CONCURRENT_STATE_EDIT")
            if oldstate is not None:
                write(home + "/private/numi-vision-" + run_id + "-state.json", oldstate)
            newstate = json.dumps({"revision": revision}, sort_keys=True).encode()
            changed.append((state_path, oldstate, newstate))
            atomic_write(state_path, newstate)
            print("VISION_DESIGNER_PUBLISHED", revision, flush=True)
        except BaseException:
            for dest, old, new in reversed(changed):
                try:
                    current = read(dest)
                    if current == old:
                        continue
                    if current != new:
                        raise RuntimeError("CONCURRENT_EDIT_DURING_ROLLBACK")
                    if old is None:
                        ftp.delete(dest)
                    else:
                        atomic_write(dest, old)
                    print("ROLLBACK_OK", flush=True)
                except BaseException:
                    print("ROLLBACK_FAILED", flush=True)
            raise


if __name__ == "__main__":
    main()
