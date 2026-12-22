"""Package a WAS release from origin and stage it over an existing SSH route."""

import argparse
import hashlib
import io
from pathlib import Path
import re
import subprocess
import tarfile

DEPLOY = Path(__file__).resolve().parent
ROOT = DEPLOY.parents[1]


def git(*args):
    return subprocess.check_output(["git", *args], cwd=ROOT)


def resolve_revision(branch, commit):
    if commit is not None and not re.fullmatch(r"[0-9a-fA-F]{7,40}", commit):
        raise ValueError("--commit requires a 7-40 digit hexadecimal commit ID")

    # Pin the advertised tips without changing the checkout, tracking refs or FETCH_HEAD.
    heads = {}
    for line in git("ls-remote", "--heads", "origin").decode().splitlines():
        sha, ref = line.split("\t", 1)
        heads[ref] = sha
    fetch = ("fetch", "--no-tags", "--no-write-fetch-head", "--no-recurse-submodules", "origin")
    if commit is None:
        revision = heads.get(f"refs/heads/{branch}")
        if not revision:
            raise ValueError(f"Unknown branch on origin: {branch!r}")
        git(*fetch, revision)
        return revision

    if not heads:
        raise ValueError("No branches on origin")
    tips = sorted(set(heads.values()))
    git(*fetch, *tips)
    matches = git("rev-parse", "--disambiguate=" + commit.lower()).decode().splitlines()
    if len(matches) != 1:
        raise ValueError(f"Unknown or ambiguous commit ID: {commit}")
    revision = matches[0]
    if git("cat-file", "-t", revision).strip() != b"commit":
        raise ValueError(f"Not a commit: {commit}")
    # A commit reachable from origin leaves no history after excluding all remote tips.
    if git("rev-list", "-1", revision, "--not", *tips):
        raise ValueError(f"Commit is not on any origin branch: {commit}")
    return revision


def package(revision):
    archive = git("-c", "core.autocrlf=false", "archive", "--format=tar", revision, "was/")
    files = {
        "revision": (revision + "\n").encode(),
        "deploy.sh": (DEPLOY / "deploy.sh").read_bytes().replace(b"\r\n", b"\n"),
    }
    with tarfile.open(fileobj=io.BytesIO(archive)) as source:
        for entry in source:
            name = entry.name.removeprefix("was/")
            if entry.isdir():
                continue
            if not entry.isfile() or name.startswith("/") or ".." in name.split("/"):
                raise ValueError(f"Unsupported release entry: {name}")
            if name == "deploy/hanbit-php.conf":
                files["apache.conf"] = source.extractfile(entry).read().replace(b"__PORT__", b"5000")
            elif name.split("/")[0] not in {"deploy", "uploads", "logs", "db"}:
                if Path(name).name not in {".env", ".gitignore"} and not name.endswith(".md"):
                    files["app/" + name] = source.extractfile(entry).read()
    required = {"app/index.php", "app/.htaccess", "app/db.php", "apache.conf"}
    if not required.issubset(files):
        raise ValueError("Incomplete WAS release")
    files["SHA256SUMS"] = "".join(
        f"{hashlib.sha256(data).hexdigest()}  {name}\n" for name, data in files.items()
    ).encode()
    output = io.BytesIO()
    with tarfile.open(fileobj=output, mode="w:gz") as bundle:
        for name, data in files.items():
            entry = tarfile.TarInfo(name)
            entry.size = len(data)
            bundle.addfile(entry, io.BytesIO(data))
    return output.getvalue()


STAGE = """
set -eu
umask 077
test "$(hostname -s)" = was-server
test "$(id -un)" = was
root="$HOME/.config/hanbit/releases"
mkdir -p "$root"
tmp=$(mktemp -d "$root/.incoming.XXXXXXXX")
trap 'rm -rf -- "$tmp"' EXIT
tar -xzf - -C "$tmp"
(cd "$tmp" && sha256sum -c --quiet SHA256SUMS)
dest="$root/$short"
if test -e "$dest"; then
    diff -qr "$tmp" "$dest"
else
    mv -T "$tmp" "$dest"
fi
bash "$dest/deploy.sh" check
echo "bash $dest/deploy.sh"
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("host", nargs="?", help="SSH alias for was@10.0.30.10")
    parser.add_argument("--config", help="SSH config file including the bastion")
    source = parser.add_mutually_exclusive_group()
    source.add_argument("--branch", default="main", help="Branch on origin (default: main)")
    source.add_argument("--commit", help="Full or unique short commit ID on origin (7-40 hex digits)")
    parser.add_argument("--dry-run", action="store_true", help="Build the package without connecting to the WAS")
    args = parser.parse_args()
    if not args.host and not args.dry_run:
        parser.error("host is required unless --dry-run is used")
    try:
        revision = resolve_revision(args.branch, args.commit)
        bundle = package(revision)
    except (ValueError, subprocess.CalledProcessError) as error:
        parser.error(str(error))

    target = args.commit or f"origin/{args.branch}"
    print(f"{target} -> {revision} ({len(bundle)} bytes)", flush=True)
    if args.dry_run:
        return

    ssh = ["ssh", "-o", "BatchMode=yes", "-o", "StrictHostKeyChecking=yes"]
    if args.config:
        ssh.extend(["-F", args.config])
    subprocess.run(
        [*ssh, "--", args.host, "short=" + revision[:8] + "\n" + STAGE],
        input=bundle, check=True,
    )


if __name__ == "__main__":
    main()
