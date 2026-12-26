# Panduan Deployment Server VM (Debian 13 & Ubuntu 26)
## Sistem Informasi Inventaris Gudang ISP — PT Gayuh Media Informatika

Panduan ini ditujukan untuk deployment produksi (*production deployment*) pada Virtual Machine (VM) berbasis **Debian 13 (Trixie)** dan **Ubuntu 26 (26.04 LTS)** menggunakan arsitektur stack:
- **Web Server**: Nginx
- **PHP Process Manager**: PHP 8.4-FPM pada Debian 13 atau PHP 8.5-FPM pada Ubuntu 26.04
- **Database Engine**: MariaDB Server
- **Process & Scheduler**: Systemd & Linux Crontab
- **SSL / TLS**: Let's Encrypt Certbot (HTTPS)

---

## 1. Topologi & Rencana Direktori

| Komponen | Lokasi / Konfigurasi |
| :--- | :--- |
| **Direktori Proyek** | `/var/www/stock-gudang` |
| **Rilis aktif** | `/var/www/stock-gudang/current` menunjuk ke `releases/<commit>` |
| **Data bersama** | `/var/www/stock-gudang/shared/.env` dan `shared/storage` |
| **Web Root Nginx** | `/var/www/stock-gudang/current/public` |
| **User & Group Web** | `www-data:www-data` |
| **Socket PHP-FPM** | `/run/php/php8.4-fpm.sock` pada Debian 13 atau `/run/php/php8.5-fpm.sock` pada Ubuntu 26.04 |
| **Port Database** | `3306` (atau `3307` jika menggunakan multi-instance) |
| **Nama Database** | `stock_gudang` |

---

## 2. Persiapan Server & Update Sistem

Login ke VM via SSH sebagai user `root` atau user dengan hak akses `sudo`:
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y curl wget gnupg2 ca-certificates lsb-release apt-transport-https git unzip zip ufw software-properties-common
```

---

## 3. Instalasi PHP & Ekstensi yang Dibutuhkan

Dependensi terkunci membutuhkan PHP **8.4.1 atau lebih baru**. Gunakan versi paket bawaan distribusi yang masih menerima patch keamanan. Untuk contoh perintah di panduan ini, atur `php_release` sesuai distribusi.

```bash
php_release=8.4 # Debian 13. Ubuntu 26.04 menggunakan 8.5.
sudo apt install -y "php${php_release}-fpm" "php${php_release}-cli" "php${php_release}-mysql" \
    "php${php_release}-mbstring" "php${php_release}-xml" "php${php_release}-bcmath" \
    "php${php_release}-curl" "php${php_release}-zip" "php${php_release}-intl" "php${php_release}-gd"
php -v
sudo systemctl status "php${php_release}-fpm" --no-pager
```

---

## 4. Instalasi & Konfigurasi MariaDB Server

### Instalasi MariaDB
```bash
sudo apt install -y mariadb-server mariadb-client
sudo systemctl enable --now mariadb
```

### Amankan Instalasi MariaDB
Jalankan wizard pengamanan:
```bash
sudo mariadb-secure-installation
```
*(Ikuti instruksi: tetapkan root password, hapus anonymous user, larang remote root login, dan hapus test database).*

### Buat Database & User Aplikasi
Masuk ke prompt MariaDB:
```bash
sudo mariadb -u root -p
```

Eksekusi perintah SQL berikut untuk membuat database dan user aplikasi:
```sql
CREATE DATABASE IF NOT EXISTS stock_gudang CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'gudang_user'@'localhost' IDENTIFIED BY '<your_secure_password>';
-- Prinsip Least Privilege: berikan hak seperlunya (tanpa DROP / GRANT OPTION)
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES ON stock_gudang.* TO 'gudang_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

> [!NOTE]
> Jika server MariaDB Anda dikonfigurasi pada port non-standar (misalnya `3307`), pastikan baris `port = 3307` ada pada `/etc/mysql/mariadb.conf.d/50-server.cnf` dan restart dengan `sudo systemctl restart mariadb`. Jika menggunakan port standar Linux `3306`, sesuaikan nilai `DB_PORT=3306` pada file `.env`.

---

## 5. Instalasi Composer & Node.js

### Instalasi Composer
```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
composer --version
```

### Instalasi Node.js 22 LTS

Gunakan versi patch terbaru pada lini Node.js 22, dengan minimum 22.13 untuk dependensi build yang terkunci.

```bash
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs
node -v
npm -v
```

---

## 6. Instalasi Web Server Nginx

```bash
sudo apt install -y nginx
sudo systemctl enable --now nginx
```

---

## 7. Clone Repositori & Setup Aplikasi

### 1. Siapkan direktori rilis dan pilih commit

Jalankan langkah build sebagai akun deployment yang tergabung dalam grup `www-data`. Ganti `<commit-yang-lulus-staging>` dengan hash commit yang sudah diuji. Jika VM sudah memakai checkout langsung di direktori proyek, buat cadangan terlebih dahulu lalu salin `.env` dan isi `storage` lama ke `shared` saat aplikasi dihentikan.

```bash
base=/var/www/stock-gudang
sudo install -d -o "$(id -un)" -g www-data -m 2750 "$base" "$base/releases" "$base/shared"
sudo install -d -o www-data -g www-data -m 2770 "$base/shared/storage"
git clone https://github.com/garxpuji/stock-gudang.git "$base/source"
release=$(git -C "$base/source" rev-parse '<commit-yang-lulus-staging>^{commit}')
git -C "$base/source" worktree add --detach "$base/releases/$release" "$release"
cd "$base/releases/$release"
sudo cp -an storage/. "$base/shared/storage/"
sudo chown -R www-data:www-data "$base/shared/storage"
mv storage storage.dist
ln -s "$base/shared/storage" storage
```

### 2. Atur File Konfigurasi Environment (`.env`)
```bash
if [ ! -e "$base/shared/.env" ]; then
    sudo install -o root -g www-data -m 0640 .env.example "$base/shared/.env"
fi
sudo editor "$base/shared/.env"
ln -s "$base/shared/.env" .env
```
Sesuaikan parameter berikut pada file `.env`:
```env
APP_NAME="Stock Gudang GMI"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://gudang.gayuhmedia.id  # Ganti dengan IP VM atau domain Anda
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306                        # Sesuaikan port MariaDB Anda (3306 / 3307)
DB_DATABASE=stock_gudang
DB_USERNAME=gudang_user
DB_PASSWORD=<your_secure_password>

SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning
# TRUSTED_PROXIES=127.0.0.1         # Isi IP reverse proxy / Cloudflare bila digunakan
```

> [!CAUTION]
> Gunakan `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_ENCRYPT=true`, dan `SESSION_SECURE_COOKIE=true`. Di produksi, aplikasi mematikan debug, mengenkripsi sesi, dan mewajibkan atribut Secure serta HttpOnly untuk cookie sesi. Aktifkan HTTPS sebelum menguji login. Jika TLS berakhir di reverse proxy, isi `TRUSTED_PROXIES` hanya dengan alamat proxy yang dikelola. Pengguna dengan sesi lama yang belum terenkripsi perlu login kembali setelah pembaruan.

### 3. Install Dependensi PHP (Optimasi Produksi)
```bash
sudo chgrp www-data bootstrap/cache
sudo chmod 2775 bootstrap/cache
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
composer audit --locked --no-dev
```

### 4. Generate Application Key
```bash
sudo php artisan key:generate --force
```

Gunakan langkah ini pada instalasi baru. Simpan salinan konfigurasi dan `APP_KEY` secara terenkripsi di lokasi pemulihan rahasia.

### 5. Kompilasi Asset Frontend Lokal (Vite & Alpine.js)
```bash
npm ci
npm audit
npm run build
```

### 6. Jalankan Migrasi Database & Seeding Awal (Satu Kali)
```bash
sudo -u www-data php artisan migrate --force

# Instalasi pertama saja. Masukkan kata sandi pada prompt tersembunyi.
sudo -u www-data php artisan db:seed --class=UserSeeder --force
```

Seeder membuat satu Superadmin jika tabel pengguna kosong. Gunakan kata sandi unik dengan huruf dan angka, minimal 10 karakter dan maksimal 72 byte untuk bcrypt. Untuk instalasi otomatis, berikan `INITIAL_ADMIN_PASSWORD` lewat pengelola rahasia hanya selama proses seeding. Pada instalasi lama, periksa akun aktif dan ganti kata sandi awal atau kata sandi bersama lewat **Kelola Pengguna**.

### 7. Hubungkan penyimpanan publik lama jika digunakan

Foto bukti baru disimpan di `storage/app/private` dan dibuka melalui aplikasi. Instalasi yang masih memakai berkas publik lama dapat membuat symlink berikut.

```bash
php artisan storage:link
```

### 8. Optimasi Cache Konfigurasi & Rute Laravel
```bash
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
```

### 9. Aktifkan rilis pertama

Akun deployment memiliki kode rilis. Web server mendapat akses baca kode dan akses tulis ke penyimpanan bersama serta `bootstrap/cache`.

```bash
ln -s "$base/releases/$release" "$base/current"
```

---

## 8. Konfigurasi VirtualHost Nginx

Buat file konfigurasi server block Nginx:
```bash
sudo nano /etc/nginx/sites-available/stock-gudang.conf
```

Isikan konfigurasi berikut:
```nginx
server {
    listen 80;
    listen [::]:80;
    server_name gudang.gayuhmedia.id 192.168.1.100; # Ganti domain atau IP VM Anda
    root /var/www/stock-gudang/current/public;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    index index.php index.html;
    charset utf-8;

    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock; # Ubuntu 26.04 menggunakan php8.5-fpm.sock
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 300;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    location ~* \.(jpg|jpeg|png|gif|ico|css|js|woff|woff2|ttf|svg)$ {
        expires 30d;
        add_header Cache-Control "public, no-transform";
        add_header X-Content-Type-Options "nosniff" always;
    }
}
```

Aktifkan konfigurasi dan restart Nginx:
```bash
sudo ln -sf /etc/nginx/sites-available/stock-gudang.conf /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl restart nginx
```

---

## 9. Konfigurasi Cron Scheduler & Queue Worker

### 1. Cron Scheduler Laravel
Aktifkan scheduler jika rilis memiliki tugas terjadwal. Periksa daftar tugas dengan `php artisan schedule:list`.
```bash
sudo crontab -u www-data -e
```
Tambahkan baris berikut di akhir file:
```cron
* * * * * cd /var/www/stock-gudang/current && php artisan schedule:run
```

### 2. Backup database dan foto bukti

Pasang sistem berkas untuk backup di luar VM pada `/mnt/backup-stock-gudang`. Batasi akses direktori lokal dan lokasi cadangan itu ke akun backup. Buat `/etc/stock-gudang-backup.cnf` dengan mode `0600` jika koneksi MariaDB memerlukan pengaturan host, port, atau akun tersendiri. Gunakan grup `[client]` dalam berkas itu. Jika backup berjalan sebagai root dengan autentikasi socket bawaan MariaDB, argumen berkas tersebut opsional.

```bash
sudo install -d -m 0700 /var/backups/stock-gudang
sudo install -o root -g root -m 0755 /var/www/stock-gudang/current/scripts/backup-stock-gudang.sh /usr/local/sbin/stock-gudang-backup
sudo /usr/local/sbin/stock-gudang-backup \
    /var/www/stock-gudang/current /var/backups/stock-gudang stock_gudang /mnt/backup-stock-gudang /etc/stock-gudang-backup.cnf
sudo crontab -e
```

Contoh untuk backup harian pukul 02.00 waktu server. Kirim keluaran cron ke kanal alert operasional dan pantau keberadaan arsip yang baru. Terapkan retensi minimal 14 hari pada lokasi backup, termasuk salinan di luar VM.

```cron
0 2 * * * /usr/local/sbin/stock-gudang-backup /var/www/stock-gudang/current /var/backups/stock-gudang stock_gudang /mnt/backup-stock-gudang /etc/stock-gudang-backup.cnf
```

#### Uji pemulihan di staging

Pulihkan dari salinan di luar VM ke database kosong `stock_gudang_restore_test` dan direktori staging. Siapkan database kosong dan akun restore sebelum menjalankan contoh ini. Gunakan opsi koneksi staging yang sesuai.

```bash
set -o pipefail
archive=/mnt/backup-stock-gudang/<nama-arsip>.tar
restore_dir=$(mktemp -d)
tar -xf "$archive" -C "$restore_dir" --no-same-owner
(cd "$restore_dir" && sha256sum -c SHA256SUMS) || exit 1
gzip -dc "$restore_dir/database.sql.gz" | mariadb stock_gudang_restore_test || exit 1
tar -xzf "$restore_dir/storage-app.tar.gz" -C /var/www/stock-gudang-staging/shared/storage/app --no-same-owner
```

Di staging, atur konfigurasi pemulihan dari salinan rahasia dan cocokkan kepemilikan `storage`. Periksa login, katalog, kartu stok, dan akses foto bukti dari aplikasi. Jalankan `php artisan stock:check-serials`. Tindak lanjuti SKU yang muncul dengan stok opname berdasarkan nomor seri aktif dan karantina yang ditemukan secara fisik. Jalankan kembali pemeriksaan setelah rekonsiliasi. Simpan hasil uji dan waktu pemulihan sebagai bukti sebelum go-live.

#### Alternatif: backup terenkripsi ke Telegram

Gunakan cara ini jika tidak ada penyimpanan lain di luar VM. Skrip mengenkripsi database dan foto bukti dengan AES-256, menguji hasilnya, lalu mengirimnya lewat bot dari menu **Integrasi Telegram**. Salinan terenkripsi 14 hari terakhir juga disimpan di `/var/backups/stock-gudang/daily`.

Simpan password backup di luar VM. Tanpa password itu, file backup tidak bisa dibuka. Sesi login, `.env`, dan kunci Google Sheets tidak ikut dicadangkan.

```bash
sudo ln -sfn /var/www/stock-gudang/current/scripts/backup-stock-gudang-telegram.sh /usr/local/sbin/stock-gudang-backup-telegram
```

`/etc/systemd/system/stock-gudang-backup.service`:
```ini
[Unit]
Description=Stock Gudang encrypted backup to Telegram
Wants=network-online.target
After=network-online.target mariadb.service
OnFailure=stock-gudang-backup-failed.service

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/stock-gudang-backup-telegram
TimeoutStartSec=1h
Nice=10
```

`/etc/systemd/system/stock-gudang-backup-failed.service`:
```ini
[Unit]
Description=Stock Gudang backup failure alert

[Service]
Type=oneshot
User=www-data
ExecStart=/usr/bin/php /var/www/stock-gudang/current/artisan telegram:send-backup --failed
```

`/etc/systemd/system/stock-gudang-backup.timer`:
```ini
[Unit]
Description=Daily Stock Gudang backup

[Timer]
OnCalendar=*-*-* 02:00:00
Persistent=true

[Install]
WantedBy=timers.target
```

Buat password, pilih chat tujuan, dan kirim backup pertama. Jadwal harian aktif otomatis setelah backup pertama terkirim:
```bash
sudo systemctl daemon-reload
sudo stock-gudang-backup-telegram --setup
```

Untuk memulihkan, unduh file dari Telegram. Jika terbagi menjadi beberapa bagian, gabungkan dahulu dengan `cat <nama>.part* > <nama>`. Setelah itu lanjutkan dengan langkah uji pemulihan di atas, mulai dari `sha256sum`:
```bash
restore_dir=$(mktemp -d)
gpg --decrypt <nama>.tar.gpg | tar -xf - -C "$restore_dir" --no-same-owner
```

### 3. Systemd Service untuk Queue Worker

Untuk [notifikasi Telegram](PANDUAN_INSTALASI.md#notifikasi-grup-telegram), gunakan `QUEUE_CONNECTION=database` dan pastikan worker berjalan. Gunakan alamat HTTPS yang dapat dibuka tim sebagai `APP_URL`. Setelah rilis, pastikan worker memuat kode terbaru sebelum menguji pengiriman dari menu **Integrasi Telegram**.
Buat service file systemd agar proses antrean berjalan di background secara andal:
```bash
sudo nano /etc/systemd/system/stock-gudang-worker.service
```

Isikan:
```ini
[Unit]
Description=Stock Gudang Laravel Queue Worker
After=network.target

[Service]
User=www-data
Group=www-data
Restart=always
WorkingDirectory=/var/www/stock-gudang/current
ExecStart=/usr/bin/php /var/www/stock-gudang/current/artisan queue:work --sleep=3 --tries=3 --max-time=3600

[Install]
WantedBy=multi-user.target
```

Aktifkan service:
```bash
sudo systemctl daemon-reload
sudo systemctl enable --now stock-gudang-worker
sudo systemctl status stock-gudang-worker --no-pager
```

---

## 10. Konfigurasi Firewall (UFW)

Amankan akses VM Anda dengan firewall UFW:
```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw --force enable
sudo ufw status
```

---

## 11. Pengamanan SSL / HTTPS (Let's Encrypt Certbot)

Jika VM Anda memiliki IP publik dan nama domain yang sudah diarahkan (DNS Record A):
```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d gudang.gayuhmedia.id
```
Certbot akan otomatis memodifikasi konfigurasi Nginx untuk mengaktifkan enkripsi HTTPS dan auto-renewal sertifikat SSL.

---

## 12. Prosedur Update dan Rollback

Pilih commit yang sudah lulus staging. Simpan rilis aktif sebelum menyiapkan rilis berikutnya. Jalankan build di direktori baru saat rilis lama tetap melayani permintaan.

```bash
base=/var/www/stock-gudang
php_release=8.4 # Debian 13. Ubuntu 26.04 menggunakan 8.5.
previous=$(readlink -f "$base/current")
git -C "$base/source" fetch origin main
release=$(git -C "$base/source" rev-parse '<commit-yang-lulus-staging>^{commit}')
candidate="$base/releases/$release"
git -C "$base/source" worktree add --detach "$candidate" "$release"
cd "$candidate"
mv storage storage.dist
ln -s "$base/shared/storage" storage
ln -s "$base/shared/.env" .env
sudo chgrp www-data bootstrap/cache
sudo chmod 2775 bootstrap/cache
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
composer audit --locked --no-dev
npm ci
npm audit
npm run build
```

Jalankan perintah aktivasi berikut setelah build, audit, dan uji restore berhasil. Untuk rilis yang mengubah skema, verifikasi kompatibilitas migrasinya dengan versi sebelumnya di staging. Hentikan worker jika layanan itu diaktifkan dan tunggu transaksi berjalan selesai sebelum mengambil cadangan pra-migrasi.

```bash
set -e
sudo -u www-data php "$previous/artisan" down
sudo /usr/local/sbin/stock-gudang-backup "$previous" \
    /var/backups/stock-gudang stock_gudang /mnt/backup-stock-gudang /etc/stock-gudang-backup.cnf
cd "$candidate"
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
ln -s "$candidate" "$base/.current-$release"
mv -Tf "$base/.current-$release" "$base/current"
sudo systemctl reload "php${php_release}-fpm"
sudo -u www-data php artisan up
curl --fail --silent --show-error https://gudang.gayuhmedia.id/up
sudo -u www-data php artisan migrate:status
```

Periksa juga login, pencarian barang, satu laporan, dan akses foto bukti. Nyalakan kembali worker setelah pemeriksaan berhasil jika worker digunakan.

Jika rilis gagal, hentikan penulisan, pertahankan rilis dan cadangan sebelumnya, lalu kembalikan symlink saat skema database kompatibel. Jika skema atau data sudah berubah secara tidak kompatibel, ikuti prosedur pemulihan yang telah diuji. Pulihkan cadangan ke database dan direktori terpisah terlebih dahulu, cocokkan transaksi sejak cadangan dibuat, lalu aktifkan konfigurasi pemulihan yang sudah diverifikasi.

Rilis lama harus mendukung semua status yang sudah tersimpan. Periksa khususnya status nomor seri `MISSING` dan tindak lanjut karantina `RECONCILED` setelah opname pertama pada rilis baru.

```bash
set -e
sudo -u www-data php "$base/current/artisan" down
ln -s "$previous" "$base/.current-rollback"
mv -Tf "$base/.current-rollback" "$base/current"
sudo systemctl reload "php${php_release}-fpm"
sudo -u www-data php "$previous/artisan" up
curl --fail --silent --show-error https://gudang.gayuhmedia.id/up
```

Pada VM yang berpindah dari UTC ke `APP_TIMEZONE=Asia/Jakarta`, pastikan tanggal transaksi baru muncul dalam WIB. Periksa tanggal historis yang tersimpan sebelum mengubah interpretasi laporan lama.

---

## 13. Akun Pengguna Awal

Akun pengguna awal dikonfigurasi melalui seeder database internal aplikasi (`database/seeders/UserSeeder.php`). 

Silakan hubungi Administrator Sistem / Lead NOC internal Anda untuk memperoleh akses akun, atau Anda dapat mereset dan mengelola kredensial akun pengguna secara langsung melalui Artisan CLI tinker di server:

```bash
cd /var/www/stock-gudang/current
sudo php artisan tinker
```
