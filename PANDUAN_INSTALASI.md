# Panduan Instalasi & Pengoperasian Sistem Inventaris Gudang ISP
## PT Gayuh Media Informatika (GMI)

Dokumen ini merupakan panduan lengkap langkah demi langkah (*step-by-step*) untuk menginstalasi, mengonfigurasi, dan menjalankan aplikasi **Sistem Informasi Inventaris & Logistik Gudang ISP** di lingkungan lokal maupun server produksi.

> [!TIP]
> Untuk panduan khusus deployment produksi pada Virtual Machine (VM) **Debian 13 (Trixie)** dan **Ubuntu 26 (26.04 LTS)** menggunakan Nginx, PHP 8.4-FPM, MariaDB, Systemd Queue Worker, Cron, dan SSL Certbot, silakan buka: 👉 **[DEPLOYMENT_LINUX.md](DEPLOYMENT_LINUX.md)**.

---

## 1. Prasyarat Sistem (Prerequisites)

Pastikan lingkungan server / perangkat Anda telah memenuhi spesifikasi berikut:

| Komponen | Versi Minimal | Keterangan |
| :--- | :--- | :--- |
| **PHP** | 8.4.1 atau lebih baru | Ekstensi wajib: `pdo_mysql`, `mbstring`, `bcmath`, `fileinfo`, `zip`, `openssl`, `curl`, `gd`, dan `xml` |
| **Composer** | 2.5 atau lebih baru | Package manager PHP |
| **Node.js & npm** | Node 22.13+ dan npm bawaan | Diperlukan untuk kompilasi asset Tailwind & Alpine.js |
| **Database Engine** | MariaDB 10.6+ / 12+ atau MySQL 8.0+ | Port default proyek: `3307` (atau sesuaikan dengan database lokal Anda) |
| **Git** | Versi terbaru | Version control system |

Verifikasi kesiapan perangkat dengan perintah:
```bash
php -v
composer -V
node -v
npm -v
git --version
```

---

## 2. Langkah Instalasi Step-by-Step

### Langkah 1: Clone Repositori
Clone repositori ke direktori kerja Anda:
```bash
git clone https://github.com/garxpuji/stock-gudang.git
cd stock-gudang
```

### Langkah 2: Salin File Konfigurasi Environment (`.env`)
Salin template `.env.example` menjadi `.env`:

**Linux / macOS:**
```bash
cp .env.example .env
```

**Windows (PowerShell / Command Prompt):**
```powershell
copy .env.example .env
```

### Langkah 3: Konfigurasi Database di `.env`
Buka file `.env` dan sesuaikan koneksi database MariaDB / MySQL Anda:
```env
APP_NAME="Stock Gudang GMI"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8001

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=stock_gudang
DB_USERNAME=root
DB_PASSWORD=
```
> [!TIP]
> - Untuk pengembangan lokal di komputer sendiri, Anda dapat menyetel `APP_DEBUG=true`. Namun saat deploy ke server produksi, **wajib** gunakan `APP_ENV=production` dan `APP_DEBUG=false` agar detail error dan variabel lingkungan tidak bocor.
> - Jika instalasi MariaDB / MySQL Anda menggunakan port default `3306`, ubah `DB_PORT=3306`.
> - Pastikan database `stock_gudang` telah dibuat di server MariaDB/MySQL Anda:
>   ```sql
>   CREATE DATABASE IF NOT EXISTS stock_gudang CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
>   ```

### Langkah 4: Install Dependensi PHP via Composer
Jalankan instalasi dependensi backend:
```bash
composer install --no-interaction --prefer-dist --optimize-autoloader
```

### Langkah 5: Generate Application Key
Generate kunci enkripsi aplikasi Laravel:
```bash
php artisan key:generate
```

### Langkah 6: Install & Kompilasi Asset Frontend
Install dependensi JavaScript (Alpine.js, Tailwind CSS) dan lakukan bundling:
```bash
npm install
npm run build
```
> [!NOTE]
> Proyek ini menggunakan Alpine.js yang dibundel secara lokal mandiri (`resources/js/app.js`), sehingga aplikasi dapat berjalan sempurna di lingkungan intranet/offline tanpa ketergantungan CDN eksternal.

### Langkah 7: Jalankan Migrasi & Database Seeder
Jalankan migrasi skema tabel dan seeder kredensial akun pengguna:
```bash
php artisan migrate --seed
```
> [!IMPORTANT]
> Saat tabel pengguna kosong, masukkan kata sandi Superadmin pada prompt tersembunyi. Gunakan minimal 10 karakter dengan huruf dan angka, maksimal 72 byte untuk bcrypt. Jika terminal tidak mendukung input tersembunyi, berikan `INITIAL_ADMIN_PASSWORD` melalui variabel lingkungan sementara untuk proses seeding. Jangan menyimpan nilainya di repositori atau riwayat perintah.

### Langkah 8: Buat Symbolic Link Storage
Pastikan direktori publik terhubung ke storage untuk upload bukti foto barang rusak:
```bash
php artisan storage:link
```

---

## 3. Menjalankan Server Aplikasi

Jalankan server aplikasi Laravel:
```bash
php artisan serve --port=8001
```
> [!NOTE]
> Kami menggunakan port `8001` (`http://127.0.0.1:8001`) untuk menghindari konflik dengan port `8000` yang sering digunakan oleh web server lain.

Buka browser dan akses:
👉 **[http://127.0.0.1:8001](http://127.0.0.1:8001)**

---

## 4. Kredensial Akun Pengguna

Pada instalasi baru, masuk dengan alamat Superadmin dari `database/seeders/UserSeeder.php` dan kata sandi yang ditentukan saat instalasi. Buat akun petugas melalui **Kelola Pengguna**. Hanya lingkungan pengujian otomatis yang memakai akun contoh.

Untuk instalasi lama, seeder tidak mengubah akun yang sudah ada. Ganti kata sandi awal yang masih digunakan atau dipakai bersama dan nonaktifkan akun yang tidak diperlukan. Login cepat sudah dihapus.

Superadmin harus mengonfirmasi kata sandinya saat membuat atau menghapus pengguna, mengubah email, peran, status atau kata sandi, serta menyimpan pengaturan Telegram. Perubahan akun dan konfigurasi Telegram memiliki batas gabungan 10 permintaan per menit per Superadmin, termasuk permintaan yang gagal.

---

## 5. Alur Penggunaan Pertama Kali (Quick Start Guide)

Sebelum pengeluaran pertama, superadmin membuka **Kelola Pengguna** dan menyiapkan akun **Staf Gudang** serta **Admin Gudang** yang berbeda. Pemohon cukup menghubungi staf melalui saluran yang biasa digunakan.

Setelah login untuk pertama kali, ikuti urutan operasional berikut:

```mermaid
flowchart LR
    A["1. Input Data Master<br>(Satuan, Kategori, Rak, Supplier)"] --> B["2. Buat Katalog Produk<br>(ONT, Dropcore, Patchcord)"]
    B --> C["3. Transaksi Barang Masuk<br>(Inbound / Pengadaan)"]
    C --> R["Staf mencatat permintaan"]
    R --> A{"Persetujuan admin"}
    A -->|Disetujui| D["4. Konfirmasi serah terima"]
    A -->|Ditolak| T["Alasan tercatat tanpa mutasi"]
    D --> E["5. Retur & QC<br>(Restock Baik / Karantina Rusak)"]
    E --> F["6. Resolusi Karantina<br>(RMA Vendor / Pemusnahan)"]
    F --> G["7. Stok Opname & Audit<br>(Penyesuaian Fisik)"]
```

1. **Input Data Master** (Menu *Master Data*):
   - Tambah **Satuan** (Pcs, Meter, Roll, Unit, dll) di `/units`.
   - Tambah **Kategori** (ONT, Router, Kabel Dropcore, Pasif FO, dll) di `/categories`.
   - Tambah **Lokasi Rak** (RAK-A1, AREA-KABEL, LEMARI-TOOL, dll) di `/locations`.
   - Tambah **Supplier Vendor** (Fiberhome, ZTE, dll) di `/suppliers`.
   - Admin mendaftarkan **Tim Teknisi** di `/technician-teams`. Isi koordinator dan nama anggota, lalu aktifkan tim. Pisahkan nama anggota dengan koma, titik koma, atau baris baru.
2. **Katalog Produk & Material** (Menu *Produk*):
   - Daftarkan SKU barang, centang *Lacak Serial Number* jika berupa perangkat aktif (ONT, Router, AP).
3. **Barang Masuk / Inbound** (Menu *Barang Masuk*):
   - Catat penerimaan barang dari vendor.
   - Input Serial Number secara fleksibel (dipisahkan koma atau baris baru). Sistem otomatis membuat entri `ProductSerial` berstatus `AVAILABLE`.
4. **Permintaan Barang dan Barang Keluar**
   - Untuk **Teknisi Lapangan**, staf wajib memilih koordinator atau anggota tim aktif di **Nama pengambil**. Ketik nama, kode tim, atau nama tim untuk mencari. Tim dan telepon terisi otomatis. Jika nama belum ada, minta admin memperbarui **Tim Teknisi**. Keanggotaan diperiksa kembali saat pengajuan, persetujuan, dan serah terima.
   - Untuk **Karyawan Internal**, staf mengisi nama dan divisi secara manual.
   - Buka dropdown lalu ketik untuk menyaring pilihan, termasuk barang berdasarkan nama atau SKU. Gunakan tombol panah dan Enter untuk memilih, atau Esc untuk menutup.
   - Staf mencatat tujuan, SPK bila ada, serta jumlah per barang. Simpan draft atau pilih **Kirim ke admin**. Hanya pembuat yang dapat mengubah dan mengirim draft.
   - Admin membuka **Menunggu persetujuan**. Pilih **Setujui permintaan** untuk mencadangkan seluruh barang atau **Tolak permintaan** dan tuliskan alasannya. Superadmin dapat membantu kedua peran, tetapi tidak boleh menyetujui pengajuan sendiri.
   - Staf membuka **Siap diserahkan**, memilih nomor seri bila diperlukan, mencocokkan pemohon, lalu memilih **Konfirmasi serah terima** ketika barang diberikan. Saat itulah stok berkurang dan surat jalan tersedia di **Barang Keluar**.
   - Untuk mengganti barang atau jumlah setelah dikirim, batalkan permintaan dan buat pengajuan baru. Pembatalan sebelum serah terima melepaskan cadangan. Setelah serah terima, gunakan proses retur.
5. **Retur & QC** (Menu *Retur Barang*):
   - Terima pengembalian material dari teknisi.
   - Tetapkan hasil QC: unit **Baik** otomatis kembali ke stok aktif, unit **Rusak** otomatis masuk ke **Area Karantina**.
6. **Area Karantina & RMA** (Menu *Barang Rusak*):
   - Pantau barang rusak dan eksekusi tindakan: **Klaim Garansi (RMA) Vendor**, **Pemusnahan (Scrapped)** dengan kalkulasi nilai kerugian aset, atau **Perbaikan Internal**.
7. **Stok Opname & Kartu Stok** (Menu *Stok Opname* & *Mutasi Stok*):
   - Lakukan audit fisik periodik dan tinjau buku besar pergerakan barang secara terpadu.
8. **Kelola Pengguna** (Menu *Kelola User*):
   - Tambah akun staf gudang baru, perbarui password, dan kelola role.

---

### Notifikasi grup Telegram

1. Buat bot melalui [BotFather](https://t.me/BotFather) dengan perintah `/newbot`. Tambahkan bot ke grup internal gudang dan beri izin mengirim pesan. Siapkan ID numerik grup yang diawali tanda minus.
2. Gunakan `QUEUE_CONNECTION=database` di `.env`. Isi `APP_URL` dengan alamat aplikasi yang bisa dibuka dari ponsel tim, misalnya `https://gudang.example.com`. Alamat lokal seperti `127.0.0.1` membuat bot mengirim pesan tanpa tombol **Buka Permintaan**. Tombol tersebut membuka halaman detail yang memerlukan login.
3. Untuk instalasi yang sudah ada, jalankan `php artisan migrate` dan `npm run build`. Jika konfigurasi dicache, perbarui dengan `php artisan config:cache`. Jalankan `php artisan queue:work` di terminal terpisah atau aktifkan layanan worker pada [panduan Linux](DEPLOYMENT_LINUX.md). Muat ulang worker yang sudah berjalan setiap kali kode atau konfigurasi berubah.
4. Login sebagai Superadmin, buka **Integrasi Telegram** di `/settings/telegram`, isi token bot dan ID grup, centang **Aktifkan notifikasi grup**, masukkan kata sandi Superadmin Anda lalu pilih **Simpan pengaturan**. Token disimpan terenkripsi dengan kunci aplikasi. Jangan mengirimkannya ke grup atau memasukkannya ke repositori.
5. Pilih **Kirim pesan uji ke grup**, lalu **Muat ulang** untuk melihat hasil. Jika status tetap **Dalam antrean**, periksa worker. Jika gagal, periksa ID grup, token, izin bot dan koneksi HTTPS server ke Telegram. Worker mencoba hingga empat kali dengan jeda 15, 60, dan 180 detik. Setelah gagal, superadmin dapat memilih **Kirim ulang** untuk grup yang sama.

Bot mengirim notifikasi setelah pengajuan, persetujuan, penolakan, pembatalan permintaan yang sudah dikirim, dan serah terima. Draft tidak dikirim. Pesan berisi nama, tim, tujuan, SPK, barang, petugas, dan alasan bila ada. Gunakan grup internal yang sesuai dan hindari mencantumkan data sensitif dalam tujuan maupun alasan. Nomor telepon dan nomor seri tidak disertakan. Riwayat yang dilewati saat bot nonaktif tidak dikirim otomatis ketika bot diaktifkan.

## 6. Menjalankan Pengujian Otomatis (Testing Suite)

Untuk memvalidasi integritas seluruh fitur, modul, dan alur operasional:
```bash
php vendor/bin/phpunit
```
Gunakan database uji terpisah karena pengujian membuat ulang tabel. Cakupan pengujian antara lain
- `StockRequestTest.php` (hak akses, persetujuan, stok cadangan, pencegahan pengeluaran ganda, dan Telegram dengan HTTP simulasi)
- `UserControllerTest.php` (CRUD pengguna & validasi)
- `MasterDataTest.php` (CRUD Kategori, Satuan, Lokasi, Supplier)
- `EndToEndWorkflowTest.php` (Siklus penuh gudang ISP dari database kosong hingga cetak laporan)
- `HttpControllersTest.php` & `ActionsTest.php` (Unit controller & action transactions)

---

## 7. Pemecahan Masalah (Troubleshooting)

### Q: Port 8000 sudah digunakan aplikasi lain
**Solusi**: Jalankan aplikasi pada port lain (misal port 8001):
```bash
php artisan serve --port=8001
```

### Q: Tombol atau modal tidak merespon saat diklik
**Solusi**: Pastikan tidak ada residual file `public/hot` dan compile ulang asset:
```bash
if (Test-Path public\hot) { Remove-Item public\hot }
npm run build
```

### Q: Error Database Connection `SQLSTATE[HY000] [2002]`
**Solusi**: Pastikan service MariaDB / MySQL berjalan di komputer Anda, dan verifikasi nomor port pada file `.env` (`DB_PORT=3307` atau `3306`).

---

**Tim Pengembang & Logistik PT Gayuh Media Informatika**  
Sistem Informasi Gudang Terpadu & Infrastruktur Jaringan Optik
