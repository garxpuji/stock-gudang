#!/usr/bin/env bash
# Encrypted backup of the database and uploaded files, sent to Telegram.
#   stock-gudang-backup-telegram          run a backup
#   stock-gudang-backup-telegram --setup  choose the password and destination, then run a backup
#   stock-gudang-backup-telegram --local  run a backup without sending it
set -Eeuo pipefail
umask 077

app_dir=${APP_DIR:-/var/www/stock-gudang/current}
database=${DATABASE:-stock_gudang}
config_dir=${CONFIG_DIR:-/etc/stock-gudang-backup}
backup_dir=${BACKUP_DIR:-/var/backups/stock-gudang/daily}
web_user=${WEB_USER:-www-data}
keep_days=14
part_size=${PART_SIZE:-45M} # Telegram bots can upload at most 50 MB per file.
passphrase_file=$config_dir/passphrase
chat_file=$config_dir/chat-id
mode=${1:-}

if [[ ! $mode =~ ^(--setup|--local)?$ || $# -gt 1 ]]; then
    echo 'Pilihan: --setup atau --local.' >&2
    exit 2
fi

if [[ $mode == --setup ]]; then
    echo 'Password ini mengunci semua file backup. Simpan di password manager:'
    echo 'tanpa password ini, backup TIDAK BISA dibuka, termasuk oleh admin server.'
    if [[ -s $passphrase_file ]]; then
        echo 'Backup lama tetap memakai password lama.'
    fi
    read -rsp 'Password backup (minimal 12 karakter): ' passphrase; echo
    read -rsp 'Ulangi password: ' confirmation; echo
    if [[ $passphrase != "$confirmation" || ${#passphrase} -lt 12 ]]; then
        echo 'Password tidak sama atau kurang dari 12 karakter. Tidak ada yang diubah.' >&2
        exit 1
    fi
    read -rp 'ID chat Telegram tujuan (kosongkan untuk grup notifikasi gudang): ' chat
    if [[ -n $chat && ! $chat =~ ^-?[1-9][0-9]{1,19}$ ]]; then
        echo 'ID chat harus berupa angka. Tidak ada yang diubah.' >&2
        exit 1
    fi
    install -d -m 0700 "$config_dir"
    printf '%s' "$passphrase" > "$passphrase_file"
    printf '%s' "$chat" > "$chat_file"
    unset passphrase confirmation
fi

if [[ ! -s $passphrase_file ]]; then
    echo 'Password backup belum dibuat. Jalankan: stock-gudang-backup-telegram --setup' >&2
    exit 1
fi

install -d -m 0700 "$backup_dir"
exec 9>"$backup_dir/.lock"
flock -n 9 || { echo 'Backup lain masih berjalan.' >&2; exit 1; }

work=$(mktemp -d /var/tmp/stock-gudang-backup.XXXXXXXX)
outbox=$(mktemp -d /var/tmp/stock-gudang-outbox.XXXXXXXX)
trap 'rm -rf -- "$work" "$outbox"' EXIT

encrypt() {
    gpg --homedir "$work/gnupg" --batch --quiet --pinentry-mode loopback --passphrase-file "$passphrase_file" "$@"
}
mkdir "$work/gnupg" "$work/check"

# Login sessions and cache are left out: they are temporary and useless after a restore.
mariadb-dump --single-transaction --quick --routines --triggers --events \
    --ignore-table-data="$database.sessions" --ignore-table-data="$database.cache" \
    --ignore-table-data="$database.cache_locks" -- "$database" | gzip > "$work/database.sql.gz"
tar -czf "$work/storage-app.tar.gz" -C "$app_dir/storage/app" .
(cd "$work" && sha256sum database.sql.gz storage-app.tar.gz > SHA256SUMS)

name="stock-gudang-$(date +%Y%m%d-%H%M%S).tar.gpg"
tar -cf - -C "$work" database.sql.gz storage-app.tar.gz SHA256SUMS \
    | encrypt --symmetric --cipher-algo AES256 --compress-algo none --output "$work/$name"

# Prove the file opens with the password and is intact before trusting it.
encrypt --decrypt "$work/$name" | tar -xf - -C "$work/check"
(cd "$work/check" && sha256sum --quiet -c SHA256SUMS)
gzip -dc "$work/check/database.sql.gz" | tail -n 1 | grep -q 'Dump completed'

mv -- "$work/$name" "$backup_dir/$name"
find "$backup_dir" -maxdepth 1 -name 'stock-gudang-*.tar.gpg' -mtime +"$keep_days" -delete
echo "Backup terverifikasi: $backup_dir/$name ($(du -h "$backup_dir/$name" | cut -f1))"

if [[ $mode == --local ]]; then
    exit 0
fi

if (( $(stat -c %s "$backup_dir/$name") > $(numfmt --from=iec "$part_size") )); then
    split --bytes="$part_size" --numeric-suffixes=1 -- "$backup_dir/$name" "$outbox/$name.part"
else
    cp -- "$backup_dir/$name" "$outbox/$name"
fi
# The web user holds the bot token. It only ever sees the encrypted copy.
chown -R "$web_user" "$outbox"

chat=$(cat "$chat_file" 2>/dev/null || true)
runuser -u "$web_user" -- php "$app_dir/artisan" telegram:send-backup "$outbox"/* ${chat:+--chat="$chat"}

# Only schedule once a backup has really arrived.
if [[ $mode == --setup ]] && systemctl cat stock-gudang-backup.timer >/dev/null 2>&1; then
    systemctl enable --quiet --now stock-gudang-backup.timer
    echo 'Jadwal backup harian aktif.'
fi
