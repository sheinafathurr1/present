# Memasang aplikasi presensi di Hostinger (Web Hosting + subdomain)

Panduan ini untuk paket **Web Hosting Premium/Business** atau **Cloud Hosting** yang dikelola lewat
**hPanel**, dengan aplikasi dibuka di **subdomain**, misalnya `https://presensi.sdncontoh01.sch.id`.

Contoh nama yang dipakai di bawah, **ganti dengan milik Anda**:

| Contoh | Artinya |
|---|---|
| `sdncontoh01.sch.id` | domain sekolah yang sudah terpasang di Hostinger |
| `presensi` | nama subdomain untuk aplikasi |
| `u123456789` | username akun hosting (terlihat di hPanel dan saat SSH) |

Susunan yang dituju: kode aplikasi disimpan di `~/presensi-app`, **di luar** folder web (jadi file
`.env` berisi kata sandi database tidak bisa dibuka dari internet). Folder subdomain hanya
"menunjuk" ke `~/presensi-app/public`.

Waktu yang dibutuhkan sekitar 30–45 menit.

---

## 1. Siapkan di hPanel

1. **Subdomain** — *Domain → Subdomain*: buat subdomain `presensi`. Catat **folder** subdomain yang
   ditampilkan, biasanya `public_html/presensi` di dalam folder domain
   (jalur lengkapnya `/home/u123456789/domains/sdncontoh01.sch.id/public_html/presensi`).
2. **PHP 8.3** — buka pengelolaan situs → *Advanced → PHP Configuration*:
   - Versi PHP: **8.3** (atau 8.4).
   - Tab *PHP Extensions*: pastikan `zip`, `xmlreader`, `intl`, `gd`, `fileinfo`, `pdo_mysql`, dan
     `mbstring` dicentang (biasanya sudah).
3. **Database** — *Databases → MySQL Databases*: buat database dan user baru. Catat nama database,
   nama user (keduanya berawalan `u123456789_`), dan kata sandinya.
4. **SSL** — *Security → SSL*: pastikan subdomain `presensi` sudah memakai SSL (gratis), lalu
   nyalakan **Force HTTPS**. Tanpa `https://` HP tidak mau membagikan lokasi, jadi tombol presensi
   tidak akan pernah aktif.
5. **SSH** — *Advanced → SSH Access*: aktifkan, lalu catat IP, port (biasanya `65002`), dan username.
   Atur kata sandi SSH bila belum.

---

## 2. Masuk lewat SSH dan cek PHP

Dari komputer (Terminal di Mac/Linux, PowerShell di Windows):

```bash
ssh -p 65002 u123456789@IP-SERVER
```

Cek versi PHP dan Composer:

```bash
php -v
```

```bash
composer -V
```

`php -v` harus **8.3** atau lebih baru. Bila masih versi lama, cari PHP 8.3 yang tersedia:

```bash
ls -d /opt/alt/php8*/usr/bin 2>/dev/null
```

Lalu pakai yang 8.3 untuk sesi SSH seterusnya (contoh untuk `/opt/alt/php83/usr/bin`). Baris
`alias` menimpa alias versi lain yang mungkin dipasang Hostinger, dan `PATH` membuat Composer serta
skrip ikut memakai 8.3:

```bash
printf '\n# PHP 8.3 untuk aplikasi presensi\nalias php=/opt/alt/php83/usr/bin/php\nexport PATH=/opt/alt/php83/usr/bin:$PATH\n' >> ~/.bashrc && source ~/.bashrc && php -v
```

Bila di sesi SSH berikutnya `php -v` kembali ke versi lama, jalankan `source ~/.bashrc`. Bisa juga
samakan versi PHP domain utama di hPanel menjadi 8.3, karena PHP di SSH biasanya mengikuti domain utama.

Bila tidak ada, minta ke live chat Hostinger: "PHP CLI 8.3 untuk SSH".

---

## 3. Ambil kode dan pasang

```bash
cd ~ && git clone https://github.com/sheinafathurr1/present.git presensi-app
```

```bash
cd ~/presensi-app && composer install --no-dev --optimize-autoloader
```

```bash
cp .env.example .env && nano .env
```

Ubah baris-baris berikut di `.env` (sisanya biarkan):

```dotenv
APP_NAME="SD Negeri Contoh 01"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://presensi.sdncontoh01.sch.id
APP_TIMEZONE=Asia/Jakarta          # WITA: Asia/Makassar, WIT: Asia/Jayapura
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost                  # harus localhost, bukan 127.0.0.1
DB_PORT=3306
DB_DATABASE=u123456789_presensi
DB_USERNAME=u123456789_presensi
DB_PASSWORD='kata-sandi-database'  # pakai tanda petik tunggal bila ada #, $, spasi, dll.

SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=sync

ADMIN_USERNAME=admin
ADMIN_PASSWORD=                    # kosongkan: dibuatkan acak dan ditampilkan sekali
```

Simpan di `nano` dengan **Ctrl+O**, **Enter**, lalu keluar dengan **Ctrl+X**.

> Setelah langkah berikut, **jangan menyalin ulang** `.env.example` ke `.env`: kunci aplikasi
> (`APP_KEY`) dan isian lain akan hilang. Ubah `.env` dengan `nano .env` saja.

Buat kunci aplikasi, tabel database, libur nasional, dan akun admin:

```bash
php artisan key:generate --force
```

```bash
php artisan migrate --force --seed
```

**Catat username dan kata sandi admin** yang tampil di layar. Kata sandi ini tidak ditampilkan lagi.

Bila muncul **`Access denied for user ...`**:

1. Pastikan `DB_HOST=localhost`. User database Hostinger hanya boleh masuk dari `localhost`, jadi
   `127.0.0.1` ditolak walaupun kata sandinya benar.
2. Coba kata sandinya langsung (ketik kata sandi saat diminta):

   ```bash
   mysql -h localhost -u u123456789_presensi -p u123456789_presensi -e "select 1"
   ```

   Bila ini juga ditolak, kata sandinya salah: atur ulang di hPanel (*Databases → MySQL Databases*,
   menu di samping user) lalu tulis yang baru di `.env`.
3. Kata sandi yang berisi `#`, `$`, spasi, atau tanda petik harus diberi **petik tunggal** di `.env`,
   mis. `DB_PASSWORD='Ab#12$cd'`. Tanpa petik, `#` dianggap awal komentar sehingga kata sandinya terpotong.
4. Bersihkan pengaturan lama, lalu ulangi:

   ```bash
   php artisan config:clear && php artisan migrate --force --seed
   ```

---

## 4. Arahkan subdomain ke folder `public`

Simpan jalur folder subdomain dari langkah 1 (sesuaikan):

```bash
FOLDER=~/domains/sdncontoh01.sch.id/public_html/presensi
```

Lihat isinya dulu. Folder subdomain baru biasanya hanya berisi `default.php` atau kosong:

```bash
ls -la "$FOLDER"
```

Bila isinya memang hanya file bawaan Hostinger, ganti folder itu dengan tautan ke `public` aplikasi:

```bash
rm -rf "$FOLDER" && ln -s ~/presensi-app/public "$FOLDER" && ls -la "$FOLDER"
```

Hasil `ls` terakhir harus menunjukkan `presensi -> /home/u123456789/presensi-app/public`.

Simpan cache agar aplikasi cepat:

```bash
php artisan optimize
```

---

## 5. Pasang penjadwal (cron)

Penjadwal dibutuhkan untuk menandai **Tidak hadir tanpa keterangan** mulai pukul 16.00 (diulang tiap
15 menit sampai tengah malam, jadi tetap menyusul bila cron sempat terlambat) dan memperbarui
libur nasional tiap minggu.

Dari folder aplikasi, cetak perintah cron yang siap ditempel (jalur PHP 8.3 dan folder aplikasi
diisi otomatis, walaupun `php` di SSH berupa alias):

```bash
cd ~/presensi-app && php -r 'echo PHP_BINARY." ".getcwd()."/artisan schedule:run\n";'
```

Hasilnya kira-kira:

```text
/opt/alt/php83/usr/bin/php /home/u123456789/presensi-app/artisan schedule:run
```

Di hPanel → *Advanced → Cron Jobs* → *Custom*, buat cron **setiap menit** (`* * * * *`) dan tempel
perintah tersebut.

Periksa jadwalnya:

```bash
php artisan schedule:list
```

---

## 6. Coba

1. Buka `https://presensi.sdncontoh01.sch.id`: harus tampil **daftar hadir** (halaman publik).
2. Buka `https://presensi.sdncontoh01.sch.id/login` dan masuk sebagai admin.
3. Ikuti *Langkah pertama setelah login sebagai admin* di [README](README.md): atur **lokasi
   sekolah** dari HP, **Profil Sekolah** (logo), lalu **Impor Excel** data guru & staf.
4. Ganti kata sandi admin di menu *Akun*.

---

## Memperbarui aplikasi nanti

Setelah ada perubahan di GitHub (cabang `main`):

```bash
cd ~/presensi-app && bash scripts/perbarui-server.sh
```

Skrip ini menyalakan mode perawatan sebentar, mengambil kode terbaru, memasang dependensi,
memperbarui database, menyimpan cache, lalu menyalakan aplikasi lagi. Bila `php` di SSH bukan 8.3,
jalankan dengan `PHP_BIN=/opt/alt/php83/usr/bin/php bash scripts/perbarui-server.sh`.

---

## Bila ada masalah

| Gejala | Yang dicek |
|---|---|
| `No application encryption key has been specified` | `APP_KEY` di `.env` kosong (biasanya `.env` tertimpa ulang dari `.env.example`). Jalankan `php artisan key:generate --force`, periksa lagi `APP_ENV=production` dan `APP_DEBUG=false`, lalu `php artisan config:clear && php artisan optimize`. |
| Halaman galat panjang berisi *Stack Trace* tampil ke pengunjung | `APP_DEBUG` masih `true`. Ubah ke `false`, lalu `php artisan optimize`. |
| Folder aplikasi berada di dalam `public_html` (mis. `public_html/sd`) | Pastikan file rahasia tidak bisa dibuka dari web: `https://domain-utama/sd/.env` dan `https://domain-utama/sd/storage/logs/laravel.log` harus menampilkan **Forbidden**. Folder `storage` sudah ditutup lewat `storage/.htaccess`. Lebih rapi lagi bila aplikasi dipindah ke luar `public_html` seperti langkah 3–4. |
| `Access denied for user` saat migrate | `DB_HOST=localhost` (bukan `127.0.0.1`), kata sandi benar & diberi petik tunggal bila ada simbol; lihat langkah 3. |
| **500 Server Error** | Baca galatnya: `tail -n 40 ~/presensi-app/storage/logs/laravel.log`. Paling sering isian database di `.env` salah. |
| Sudah mengubah `.env` tapi tidak berpengaruh | Jalankan `php artisan optimize` lagi (pengaturan ikut tersimpan di cache). |
| Tampilan berantakan / tanpa warna | `APP_URL` harus sama persis dengan alamat yang dibuka, termasuk `https://`. Lalu `php artisan optimize`. |
| Muncul halaman bawaan Hostinger / *403 Forbidden* | Tautan folder subdomain belum benar; ulangi langkah 4. |
| Tombol presensi di HP tidak pernah aktif | Pastikan dibuka lewat `https://` dan SSL subdomain aktif. |
| Impor Excel gagal membaca file | Aktifkan ekstensi `zip` dan `xmlreader` di *PHP Configuration*. |
| Jam di aplikasi selisih 1–2 jam | Sesuaikan `APP_TIMEZONE`, lalu `php artisan optimize`. |
| Dashboard admin menampilkan *Penjadwal otomatis (cron) belum pernah berjalan / berhenti berjalan* | Cron di hPanel tidak jalan atau memakai PHP lama. Perintahnya harus diawali jalur PHP 8.3 (mis. `/opt/alt/php83/usr/bin/php`), **bukan** `/usr/bin/php` atau `php` saja (bisa 8.2 dan gagal). Coba perintah cron persis di SSH; bila muncul `Your Composer dependencies require a PHP version ">= 8.3.0"`, jalur PHP-nya yang salah. |
| Setelah pukul 16.00 rekap/dashboard belum mencatat *Tidak hadir* | Halaman publik langsung menampilkannya, tetapi yang menyimpan ke database adalah penjadwal (tiap 15 menit). Bila cron sudah benar, tunggu hingga 15 menit. Untuk hari itu bisa juga dijalankan manual **setelah jam sekolah**: `php artisan presensi:tandai-alpa`. Bila sekolah sedang libur, tambahkan dulu di menu *Hari Libur* agar tidak ada yang ditandai Alpa. Untuk libur semester yang hanya untuk guru, pilih **Berlaku untuk: Guru saja** (tendik tetap masuk). |

**Cadangan:** selain cadangan otomatis Hostinger (*Files → Backups*), sesekali unduh ekspor database
dari *phpMyAdmin* dan folder `~/presensi-app/storage/app/private` (lampiran izin & logo sekolah).
