#!/bin/sh
set -eu

database=${DB_DATABASE:-/data/database.sqlite}
backup_dir=${BACKUP_DIR:-/backups}
keep_days=${BACKUP_KEEP_DAYS:-14}
timestamp=$(date -u +%Y%m%d-%H%M%S)
destination="$backup_dir/database.sqlite.auto-$timestamp.bak"
mkdir -p "$backup_dir"
umask 0007
trap 'rm -f "$destination.partial" "$destination.xz.partial"' EXIT HUP INT TERM
sqlite3 "$database" ".timeout 10000" ".backup '$destination.partial'"
xz -T1 -1 -c "$destination.partial" > "$destination.xz.partial"
xz -t "$destination.xz.partial"
mv "$destination.xz.partial" "$destination.xz"
find "$backup_dir" -maxdepth 1 -type f \( -name 'database.sqlite.auto-*.bak' -o -name 'database.sqlite.auto-*.bak.gz' -o -name 'database.sqlite.auto-*.bak.xz' \) -mtime "+$keep_days" -delete
echo "Backup SQLite concluido: $(basename "$destination.xz")"
