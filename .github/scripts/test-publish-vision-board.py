"""Regression tests for vision-board deployment version checks."""
import importlib.util
import os
import pathlib
import subprocess
import tempfile
import unittest

spec = importlib.util.spec_from_file_location(
    "publisher", pathlib.Path(__file__).with_name("publish-vision-board.py"))
publisher = importlib.util.module_from_spec(spec)
spec.loader.exec_module(publisher)


class VersionChecks(unittest.TestCase):
    def setUp(self):
        self.original = os.getcwd()
        self.temp = tempfile.TemporaryDirectory()
        os.chdir(self.temp.name)
        self.git("init", "-q")
        self.git("config", "user.email", "test@example.org")
        self.git("config", "user.name", "test")
        pathlib.Path("vision-board").mkdir()
        self.path = "vision-board/index.php"
        self.a = self.commit(b"A")
        self.b = self.commit(b"B")
        self.c = self.commit(b"C")

    def tearDown(self):
        os.chdir(self.original)
        self.temp.cleanup()

    def git(self, *args):
        return subprocess.check_output(["git", *args], stderr=subprocess.DEVNULL).decode().strip()

    def commit(self, content):
        pathlib.Path(self.path).write_bytes(content)
        self.git("add", ".")
        self.git("commit", "-qm", content.decode())
        return self.git("rev-parse", "HEAD")

    def test_multiple_unpublished_commits(self):
        publisher.verify_live(self.path, b"A", b"C", self.a)

    def test_bootstrap_from_older_revision(self):
        publisher.verify_live(self.path, b"A", b"C", None)

    def test_already_published(self):
        publisher.verify_live(self.path, b"C", b"C", self.a)

    def test_unknown_server_change_is_rejected(self):
        for state in (None, self.a):
            with self.assertRaises(RuntimeError):
                publisher.verify_live(self.path, b"external", b"C", state)

    def test_missing_page_is_rejected(self):
        with self.assertRaises(RuntimeError):
            publisher.verify_live(self.path, None, b"C", self.a)

    def test_injected_api_key_comparison(self):
        pathlib.Path("vision-board/designer-api.php").write_bytes(b"api TOKEN")
        self.git("add", ".")
        self.git("commit", "-qm", "api")
        revision = self.git("rev-parse", "HEAD")
        transform = lambda data: data.replace(b"TOKEN", b"secret")
        publisher.verify_live("vision-board/designer-api.php", b"api secret",
                              b"new api secret", revision, transform)


if __name__ == "__main__":
    unittest.main()
