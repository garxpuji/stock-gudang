#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

if (( $# < 4 || $# > 5 )); then
    echo 'Usage: backup-stock-gudang.sh APP_DIR LOCAL_BACKUP_DIR DATABASE OFFSITE_MOUNT [MARIADB_OPTION_FILE]' >&2
    exit 2
fi

app_dir=$(realpath -e -- "$1")
backup_dir=$(realpath -e -- "$2")
database=$3
offsite_dir=$(realpath -e -- "$4")

if [[ ! $database =~ ^[[:alnum:]_]+$ || ! -d "$app_dir/storage/app/private" || "$backup_dir" == "$offsite_dir" ]]; then
    echo 'Periksa nama database, direktori penyimpanan aplikasi, dan tujuan backup.' >&2
    exit 2
fi

if ! mountpoint -q -- "$offsite_dir"; then
    echo 'Lokasi backup terpisah belum terpasang.' >&2
    exit 1
fi

exec 9>"$backup_dir/.backup.lock"
flock -n 9

connection=()
if (( $# == 5 )); then
    connection+=("--defaults-extra-file=$(realpath -e -- "$5")")
fi

work_dir=$(mktemp -d -- "$backup_dir/.stock-gudang-work.XXXXXXXX")
offsite_tmp=''
cleanup() {
    rm -f -- "$work_dir/database.sql.gz" "$work_dir/storage-app.tar.gz" "$work_dir/SHA256SUMS" "$work_dir/backup.tar"
    rmdir -- "$work_dir"
    if [[ -n $offsite_tmp ]]; then rm -f -- "$offsite_tmp"; fi
}
trap cleanup EXIT

mariadb-dump "${connection[@]}" --single-transaction --quick --routines --triggers --events -- "$database" \
    | gzip -c > "$work_dir/database.sql.gz"
tar -czf "$work_dir/storage-app.tar.gz" -C "$app_dir/storage/app" .
gzip -t -- "$work_dir/database.sql.gz" "$work_dir/storage-app.tar.gz"

(
    cd "$work_dir"
    sha256sum database.sql.gz storage-app.tar.gz > SHA256SUMS
    tar -cf backup.tar database.sql.gz storage-app.tar.gz SHA256SUMS
)

archive="stock-gudang-$(date -u +%Y%m%dT%H%M%SZ)-${work_dir##*.}.tar"
mountpoint -q -- "$offsite_dir"
offsite_tmp=$(mktemp -- "$offsite_dir/.stock-gudang-copy.XXXXXXXX")
cp -- "$work_dir/backup.tar" "$offsite_tmp"
cmp -- "$work_dir/backup.tar" "$offsite_tmp"
mountpoint -q -- "$offsite_dir"
mv -- "$offsite_tmp" "$offsite_dir/$archive"
mv -- "$work_dir/backup.tar" "$backup_dir/$archive"

printf 'Backup terverifikasi: %s\n' "$archive"
