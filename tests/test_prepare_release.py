"""Run with python -m unittest discover -s tests -p test_prepare_release.py."""

import contextlib
import io
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "was" / "deploy"))
import prepare_release as release


def git(repo, *args):
    return subprocess.check_output(
        ["git", "-c", "user.name=Release Test", "-c", "user.email=test@example.org",
         "-c", "commit.gpgsign=false", "-c", "core.autocrlf=false", *args],
        cwd=repo,
    ).decode().strip()


class ReleaseTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        tmp = tempfile.TemporaryDirectory()
        cls.addClassCleanup(tmp.cleanup)
        origin = Path(tmp.name) / "origin"
        cls.repo = Path(tmp.name) / "client"
        origin.mkdir()
        git(origin, "init", "-q", "-b", "main")
        app = origin / "was"
        (app / "deploy").mkdir(parents=True)
        for name in (".htaccess", "db.php", "index.php", ".env", "deploy/hanbit-php.conf"):
            (app / name).write_bytes(b"v1")
        git(origin, "add", "-f", "was")
        git(origin, "commit", "-qm", "v1")
        cls.first = git(origin, "rev-parse", "HEAD")
        git(origin, "branch", "feature/demo")
        git(origin, "clone", "-q", str(origin), str(cls.repo))
        (app / "index.php").write_bytes(b"v2")
        git(origin, "commit", "-qam", "v2")
        cls.latest = git(origin, "rev-parse", "HEAD")
        (cls.repo / "was/index.php").write_bytes(b"local")
        git(cls.repo, "commit", "-qam", "unpublished")
        cls.local = git(cls.repo, "rev-parse", "HEAD")
        override = patch.object(release, "ROOT", cls.repo)
        override.start()
        cls.addClassCleanup(override.stop)

    def test_latest_main_ignores_local_checkout(self):
        with patch.object(sys, "argv", ["prepare_release.py", "--dry-run"]), \
             contextlib.redirect_stdout(io.StringIO()) as output:
            release.main()
        self.assertIn(self.latest, output.getvalue())
        self.assertEqual(git(self.repo, "rev-parse", "HEAD"), self.local)

    def test_named_branch_packages_its_own_tree(self):
        revision = release.resolve_revision("feature/demo", None)
        self.assertEqual(revision, self.first)
        with tarfile.open(fileobj=io.BytesIO(release.package(revision))) as tar:
            self.assertEqual(tar.extractfile("app/index.php").read(), b"v1")
            self.assertEqual(tar.extractfile("revision").read().decode().strip(), self.first)
            self.assertNotIn("app/.env", tar.getnames())

    def test_pinned_commits(self):
        for commit, expected in ((self.first, self.first), (self.first[:7], self.first),
                                 (self.latest[:8].upper(), self.latest)):
            with self.subTest(commit=commit):
                self.assertEqual(release.resolve_revision(None, commit), expected)

    def test_ssh_receives_resolved_revision_and_matching_app(self):
        argv = ["prepare_release.py", "--branch", "feature/demo", "--config", "config", "hanbit-was"]
        with patch.object(sys, "argv", argv), contextlib.redirect_stdout(io.StringIO()), \
             patch.object(release, "subprocess") as commands:
            commands.check_output = subprocess.check_output
            commands.CalledProcessError = subprocess.CalledProcessError
            release.main()
        commands.run.assert_called_once()
        call = commands.run.call_args
        self.assertEqual(call.args[0][-4:-1], ["config", "--", "hanbit-was"])
        self.assertTrue(call.args[0][-1].startswith("short=" + self.first[:8] + "\n"))
        with tarfile.open(fileobj=io.BytesIO(call.kwargs["input"])) as tar:
            self.assertEqual(tar.extractfile("revision").read().decode().strip(), self.first)
            self.assertEqual(tar.extractfile("app/index.php").read(), b"v1")

    def test_ambiguous_prefix_is_rejected(self):
        real_git = release.git

        def ambiguous(*args):
            if args[0] == "rev-parse" and args[1].startswith("--disambiguate="):
                return b"abcdef1234\nabcdef1235\n"
            return real_git(*args)

        with patch.object(release, "git", side_effect=ambiguous), self.assertRaisesRegex(ValueError, "ambiguous"):
            release.resolve_revision(None, "abcdef1")

    def test_rejects_unpublished_invalid_and_non_commit_objects(self):
        tree = git(self.repo, "rev-parse", "HEAD^{tree}")
        for value in (self.local, tree, "HEAD", "main~1", "123456", "0" * 40):
            with self.subTest(value=value), self.assertRaises(ValueError):
                release.resolve_revision(None, value)

    def test_invalid_selectors_stop_before_packaging(self):
        for args in (["--branch", "main", "--commit", self.first],
                     ["--branch", "main:other"], ["--branch", "missing"]):
            with self.subTest(args=args), patch.object(sys, "argv", ["prepare_release.py", "host", *args]), \
                 patch.object(release, "package") as package, contextlib.redirect_stderr(io.StringIO()), \
                 self.assertRaises(SystemExit) as error:
                release.main()
            self.assertEqual(error.exception.code, 2)
            package.assert_not_called()
