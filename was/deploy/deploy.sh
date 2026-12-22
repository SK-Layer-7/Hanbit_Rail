#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
release=$(cd "$(dirname "$0")" && pwd -P)
state="$HOME/.config/hanbit"
live=/var/www/hanbit
site=/etc/apache2/sites-available/hanbit-php.conf
revision=$(cat "$release/revision")
mode=${1:-deploy}
[[ $(hostname -s) == was-server && $(id -un) == was ]]
[[ $revision =~ ^[0-9a-f]{40}$ && $release == "$state/releases/${revision:0:8}" ]]
[[ $(realpath "$live") == "$live" && -f "$live/.env" && -d "$live/uploads" ]]
[[ -f "$site" && ! -L "$site" ]]
exec 9>"$state/deploy.lock"
flock -n 9 || { echo 'Another release is running.' >&2; exit 1; }

verify_live() {
    (cd "$live" && php -r 'require "db.php"; exit(check_db() ? 0 : 1);') || return 1
    local path code
    for path in / /member/login; do
        code=$(curl -sS --max-time 8 --retry 2 --retry-connrefused -o /dev/null -w '%{http_code}' "http://127.0.0.1:5000$path") || return 1
        [[ $code == 200 ]] || return 1
    done
}

# Runtime data stays on the VM, outside both the release and the code backup.
filters=(--exclude=/.env --exclude=/uploads/ --exclude=/logs/)
sync_app() {
    sudo rsync -ac --no-times --delete-delay --delay-updates --chown=was:www-data --chmod=D750,F640 "${filters[@]}" "$1/" "$live/"
}

apply() {
    sync_app "$1/app" || return 1
    if ! cmp -s "$1/apache.conf" "$site"; then
        sudo install -m 644 "$1/apache.conf" "$site" || return 1
    fi
    sudo apache2ctl configtest && sudo systemctl reload apache2 && verify_live
}

case "$mode" in
    check|deploy|--apache)
        (cd "$release" && sha256sum --quiet -c SHA256SUMS)
        [[ -z $(find "$release/app" ! -type f ! -type d -print -quit) ]]
        [[ $(find "$release/app" -type f | wc -l) == $(grep -c '  app/' "$release/SHA256SUMS") ]]
        find "$release/app" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
        verify_live
        echo "Verified $revision, PHP syntax, live DB and HTTP."
        if [[ $mode == check ]]; then
            rsync -rcni --delete "${filters[@]}" "$release/app/" "$live/"
            if ! cmp -s "$release/apache.conf" "$site"; then
                echo 'Apache configuration differs. Default deployment keeps the current configuration.'
            fi
            exit 0
        fi
        target="$release"
        ;;
    rollback)
        read -r current backup < "$state/current"
        [[ $current == "$revision" && $backup =~ ^backup\.[a-zA-Z0-9]+$ ]]
        target="$state/$backup"
        [[ -f "$target/app/index.php" && -f "$target/apache.conf" ]]
        ;;
    *) echo 'Usage: bash deploy.sh [check|--apache|rollback]' >&2; exit 2 ;;
esac

sudo -v
sudo apache2ctl configtest
if [[ $mode == deploy ]] && ! cmp -s "$release/apache.conf" "$site"; then
    echo 'Keeping current Apache settings. Use --apache after WEB header setup.'
fi
if [[ $mode != rollback && -f "$state/current" ]]; then
    read -r current _ < "$state/current"
    if [[ $current == "$revision" ]] && { [[ $mode == deploy ]] || cmp -s "$release/apache.conf" "$site"; }; then
        echo "Already deployed $revision"
        exit 0
    fi
fi

snapshot=$(mktemp -d "$state/backup.XXXXXXXX")
rsync -a --no-owner --no-group "${filters[@]}" "$live/" "$snapshot/app/"
cp "$site" "$snapshot/apache.conf"
if [[ -f "$state/current" ]]; then cp "$state/current" "$snapshot/previous"; fi
echo "Backup: $snapshot"

restore() {
    trap - EXIT
    if apply "$snapshot"; then
        echo 'Deployment failed. Restored the previous version.' >&2
    else
        echo "Restore failed. Inspect $snapshot and Apache." >&2
    fi
    exit 1
}

trap restore EXIT
trap 'exit 1' INT TERM HUP
if [[ $mode == deploy ]]; then
    sync_app "$release/app"
    sudo systemctl reload apache2
    verify_live
else
    apply "$target"
fi
if [[ $mode == rollback ]]; then
    if [[ -f "$target/previous" ]]; then
        cp "$target/previous" "$state/current.tmp"
        mv "$state/current.tmp" "$state/current"
    else
        rm -f "$state/current"
    fi
else
    printf '%s %s\n' "$revision" "${snapshot##*/}" > "$state/current.tmp"
    mv "$state/current.tmp" "$state/current"
fi
trap - EXIT INT TERM HUP
echo "Verified $mode for $revision"
