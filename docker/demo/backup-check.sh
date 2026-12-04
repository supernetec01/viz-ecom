#!/bin/sh
set -eu
if [ "${PGHOST:-}" != database ] || [ "${PGDATABASE:-}" != viz_ecom_demo ] || [ "${PGUSER:-}" != viz_ecom_demo ]; then
    echo 'Backup rehearsal is restricted to the isolated demo database.' >&2
    exit 2
fi
work=$(mktemp -d /tmp/viz-demo-backup.XXXXXX)
restored="viz_ecom_restore_check_$$"
created=false
cleanup() {
    if [ "$created" = true ]; then dropdb --if-exists "$restored" >/dev/null; fi
    case "$work" in /tmp/viz-demo-backup.*) rm -rf -- "$work";; esac
}
trap cleanup EXIT INT TERM
pg_dump --format=custom --file="$work/database.dump" "$PGDATABASE"
createdb "$restored"
created=true
if ! pg_restore --exit-on-error --dbname="$restored" "$work/database.dump" > "$work/restore.log" 2>&1; then
    echo 'The isolated database restoration check failed.' >&2
    exit 1
fi
# Compare data, not the noncanonical ordering of schema objects in SQL dumps.
# These comparison dumps are never restored; the full archive above retained constraints.
pg_dump --data-only --no-owner --no-privileges --file="$work/original.sql" "$PGDATABASE" 2> "$work/original.log"
pg_dump --data-only --no-owner --no-privileges --file="$work/restored.sql" "$restored" 2> "$work/restored.log"
sed '/^\\restrict /d; /^\\unrestrict /d' "$work/original.sql" > "$work/original.normalized"
sed '/^\\restrict /d; /^\\unrestrict /d' "$work/restored.sql" > "$work/restored.normalized"
cmp -s "$work/original.normalized" "$work/restored.normalized"
echo '{"database_restore":"passed","live_database_replaced":false,"restored_database_served":false}'
