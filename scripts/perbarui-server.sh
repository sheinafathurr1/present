#!/usr/bin/env bash
#
# Perbarui aplikasi di server (mis. Hostinger lewat SSH) setelah ada perubahan di GitHub:
# ambil kode terbaru, pasang dependensi, perbarui database, lalu simpan cache.
#
#   bash scripts/perbarui-server.sh
#
# Bila perintah `php` di SSH bukan PHP 8.3+, tentukan sendiri, mis.:
#   PHP_BIN=/opt/alt/php83/usr/bin/php bash scripts/perbarui-server.sh
#
set -euo pipefail

cd "$(dirname "$0")/.."

PHP="${PHP_BIN:-php}"
COMPOSER="${COMPOSER_BIN:-$(command -v composer || command -v composer2 || true)}"

php_ok() { "$1" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' >/dev/null 2>&1; }

# Hosting sering memasang beberapa versi PHP dan perintah `php` di SSH bisa versi lama
# (alias di terminal juga tidak terbaca skrip). Cari PHP 8.3+ yang tersedia.
if [ -z "${PHP_BIN:-}" ] && ! php_ok "$PHP"; then
    for candidate in /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /usr/bin/php8.4 /usr/bin/php8.3; do
        if [ -x "$candidate" ] && php_ok "$candidate"; then
            PHP="$candidate"
            echo "→ Memakai $PHP"
            break
        fi
    done
fi

if [ -z "$COMPOSER" ]; then
    echo "Composer tidak ditemukan. Tentukan lewat COMPOSER_BIN=/jalur/ke/composer" >&2
    exit 1
fi

php_ok "$PHP" || {
    echo "PHP $("$PHP" -r 'echo PHP_VERSION;') terlalu lama; butuh 8.3 atau lebih baru. Lihat PANDUAN-HOSTINGER.md." >&2
    exit 1
}

echo "→ Mode perawatan sebentar (halaman menampilkan pesan pemeliharaan)"
"$PHP" artisan down --retry=30 || true
# Apa pun yang terjadi, aplikasi dinyalakan lagi di akhir.
trap '"$PHP" artisan up >/dev/null 2>&1 || true' EXIT

echo "→ Mengambil kode terbaru"
git pull --ff-only

echo "→ Memasang dependensi"
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress

echo "→ Memperbarui database"
"$PHP" artisan migrate --force

echo "→ Menyimpan cache konfigurasi, rute, dan tampilan"
"$PHP" artisan optimize

echo "Selesai. Aplikasi sudah memakai versi terbaru."
