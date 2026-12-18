"""Package the remote main WAS tree and stage it over an existing SSH route."""

import argparse
import hashlib
import io
from pathlib import Path
import subprocess
import tarfile

DEPLOY = Path(__file__).resolve().parent
ROOT = DEPLOY.parents[1]


def git(*args):
    return subprocess.check_output(["git", *args], cwd=ROOT)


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
    parser.add_argument("host", help="SSH alias for was@10.0.30.10")
    parser.add_argument("--config", help="SSH config file including the bastion")
    args = parser.parse_args()
    git("fetch", "origin", "refs/heads/main:refs/remotes/origin/main")
    revision = git("rev-parse", "origin/main").decode().strip()
    ssh = ["ssh", "-o", "BatchMode=yes", "-o", "StrictHostKeyChecking=yes"]
    if args.config:
        ssh.extend(["-F", args.config])
    subprocess.run(
        [*ssh, "--", args.host, "short=" + revision[:8] + "\n" + STAGE],
        input=package(revision), check=True,
    )


if __name__ == "__main__":
    main()
