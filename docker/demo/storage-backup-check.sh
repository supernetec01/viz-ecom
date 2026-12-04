#!/bin/sh
set -eu
cd /var/www/html/storage/app
mkdir -p public candidate-files
work=$(mktemp -d /var/www/html/storage/app/.demo-backup-check.XXXXXX)
marker=''
cleanup() {
    case "$marker" in public/.demo-backup-probe.*) rm -f -- "$marker";; esac
    case "$work" in /var/www/html/storage/app/.demo-backup-check.*) rm -rf -- "$work";; esac
}
trap cleanup EXIT INT TERM
marker=$(mktemp public/.demo-backup-probe.XXXXXX)
mkdir -p "$work/restored"
printf 'Synthetic demo backup probe; no personal data.\n' > "$marker"
if [ -n "$(find public candidate-files -type l -print -quit)" ]; then
    echo 'Refusing to snapshot storage containing symlinks.' >&2
    exit 1
fi
tar -cf "$work/storage.tar" candidate-files public
tar -xf "$work/storage.tar" -C "$work/restored"
find candidate-files public -type f -print0 > "$work/original.list"
xargs -0 -r sha256sum < "$work/original.list" > "$work/original.unsorted"
sort "$work/original.unsorted" > "$work/original.sha"
(cd "$work/restored" && find candidate-files public -type f -print0 > "$work/restored.list" && xargs -0 -r sha256sum < "$work/restored.list" > "$work/restored.unsorted")
sort "$work/restored.unsorted" > "$work/restored.sha"
cmp -s "$work/original.sha" "$work/restored.sha"
echo '{"storage_restore":"passed","live_storage_replaced":false,"restored_storage_served":false}'
