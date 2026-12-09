#!/usr/bin/env bash
#
# Pemasang Portal PLTU Indramayu untuk Ubuntu Server (Nginx + PHP-FPM + MySQL).
#
# Tujuan: satu perintah, langsung bisa dipakai login — tanpa mengedit file
# satu per satu.
#
#   sudo bash deploy/install.sh --domain=portal.domain.go.id
#
# Yang dikerjakan (idempoten, aman dijalankan ulang):
#   1. pasang paket yang belum ada (nginx, MySQL, PHP + ekstensi, composer,
#      certbot) — lewati dengan --skip-apt;
#   2. siapkan database + user MySQL (database TIDAK pernah dihapus);
#   3. buat .env dari deploy/env.production.example, isi APP_KEY, APP_URL,
#      DB_*, ADMIN_EMAIL, dan ADMIN_PASSWORD (dibuat acak bila tidak diisi);
#   4. composer install --no-dev, izin storage/bootstrap, migrasi, dan seed
#      AKUN ADMIN saja (akun contoh tidak dibuat di produksi);
#   5. public/storage, optimasi gambar, cache produksi;
#   6. vhost Nginx + php.ini dengan versi PHP yang terdeteksi;
#   7. preflight — deploy dianggap berhasil hanya bila preflight lolos.
#
# Opsi:
#   --domain=HOST            wajib, mis. portal.pltu-indramayu.co.id
#   --admin-email=EMAIL      default admin@HOST
#   --admin-password=PASS    default dibuat acak 16 karakter (dicetak sekali)
#   --db-name=NAMA           default pln_up_imy
#   --db-user=USER           default portal
#   --db-password=PASS       default dibuat acak (dipakai bila user DB baru)
#   --php=8.5                paksa versi PHP (default: yang terpasang)
#   --app-dir=PATH           default: folder induk skrip ini
#   --tls                    terbitkan sertifikat Let's Encrypt (DNS harus siap)
#   --no-tls                 (default) tetap http; APP_URL = http://HOST
#   --skip-apt               jangan pasang paket sistem
#   --skip-assets            lewati assets:optimize
#   --no-preflight           lewati preflight (tidak disarankan)
#   --yes                    jawab ya otomatis untuk apt
#
# Aman: tidak menghapus database, tidak menimpa .env lama (hanya mengisi nilai
# kosong), dan menyimpan cadangan .env sebelum diubah.

set -euo pipefail

trap 'printf "\nGAGAL di baris %s. Perbaiki pesan di atas lalu jalankan ulang skrip ini.\n" "$LINENO" >&2' ERR

DOMAIN=""
ADMIN_EMAIL=""
ADMIN_PASSWORD=""
DB_NAME=""
DB_USER=""
DB_PASSWORD=""
PHP_REQUEST=""
APP_DIR=""
USE_TLS=0
SKIP_APT=0
SKIP_ASSETS=0
RUN_PREFLIGHT=1
ASSUME_YES=0

usage() { sed -n '2,40p' "$0"; exit 0; }
die()   { printf 'GAGAL: %s\n' "$*" >&2; exit 1; }
log()   { printf '\n==> %s\n' "$*"; }
warn()  { printf 'PERINGATAN: %s\n' "$*" >&2; }

for arg in "$@"; do
    case "$arg" in
        --domain=*)         DOMAIN="${arg#*=}" ;;
        --admin-email=*)    ADMIN_EMAIL_ARG="${arg#*=}" ;;
        --admin-password=*) ADMIN_PASSWORD="${arg#*=}" ;;
        --db-name=*)        DB_NAME_ARG="${arg#*=}" ;;
        --db-user=*)        DB_USER_ARG="${arg#*=}" ;;
        --db-password=*)    DB_PASSWORD="${arg#*=}" ;;
        --php=*)            PHP_REQUEST="${arg#*=}" ;;
        --app-dir=*)        APP_DIR="${arg#*=}" ;;
        --tls)              USE_TLS=1 ;;
        --no-tls)           USE_TLS=0 ;;
        --skip-apt)         SKIP_APT=1 ;;
        --skip-assets)      SKIP_ASSETS=1 ;;
        --no-preflight)     RUN_PREFLIGHT=0 ;;
        --yes|-y)           ASSUME_YES=1 ;;
        -h|--help)          usage ;;
        *)                  die "argumen tidak dikenal: $arg (pakai --help)" ;;
    esac
done

[ "$(id -u)" = "0" ] || die "jalankan sebagai root: sudo bash deploy/install.sh --domain=..."

[ -n "$DOMAIN" ] || die "--domain wajib diisi, mis. --domain=portal.domain.go.id (pakai --help untuk opsi lain)"
case "$DOMAIN" in
    *://*|*/*) die "--domain hanya hostname, tanpa http:// atau garis miring: $DOMAIN" ;;
esac

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
APP_DIR="${APP_DIR:-$(cd "$SCRIPT_DIR/.." && pwd)}"
[ -f "$APP_DIR/artisan" ] || die "folder aplikasi tidak valid: $APP_DIR (set --app-dir=...)"
cd "$APP_DIR"

APP_USER="www-data"
ADMIN_EMAIL_ARG="${ADMIN_EMAIL_ARG:-}"
DB_NAME_ARG="${DB_NAME_ARG:-}"
DB_USER_ARG="${DB_USER_ARG:-}"
DB_PASSWORD="${DB_PASSWORD:-}"
ADMIN_PASSWORD="${ADMIN_PASSWORD:-}"

# Nilai rahasia ditulis apa adanya ke .env dan SQL: tolak karakter yang
# merusak keduanya (kutip, backslash, spasi, #, $).
require_safe_secret() {
    local label="$1" value="$2"
    [ -z "$value" ] && return 0
    [[ "$value" =~ ^[A-Za-z0-9._-]+$ ]] \
        || die "$label hanya boleh huruf, angka, titik, garis bawah, dan tanda minus"
}

require_safe_secret db-password "$DB_PASSWORD"
require_safe_secret admin-password "$ADMIN_PASSWORD"

random_secret() {
    # Alfanumerik saja: aman untuk .env, kutip shell, dan URL.
    "$PHP_BIN" -r 'echo substr(str_replace(["/", "+", "="], "", base64_encode(random_bytes(32))), 0, (int) $argv[1]);' "${1:-20}"
}

env_get() {
    [ -f .env ] || return 0
    grep -E "^$1=" .env 2>/dev/null | tail -n 1 | cut -d= -f2- \
        | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" || true
}

env_set() {
    local key="$1" value="$2"

    if grep -qE "^${key}=" .env 2>/dev/null; then
        awk -v k="$key" -v v="$value" 'BEGIN { FS = OFS = "=" } $1 == k { $0 = k "=" v } { print }' \
            .env > .env.tmp
        mv .env.tmp .env
    else
        printf '%s=%s\n' "$key" "$value" >> .env
    fi
}

# ------------------------------------------------------------ 1. paket sistem
log "Memeriksa paket sistem"

apt_install() {
    [ "$SKIP_APT" = "1" ] && { warn "melewati apt install: $*"; return 0; }
    DEBIAN_FRONTEND=noninteractive apt-get install -y \
        -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold "$@"
}

if [ "$SKIP_APT" != "1" ]; then
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -y
    apt_install ca-certificates curl unzip git nginx mysql-server mysql-client \
        composer certbot python3-certbot-nginx software-properties-common
fi

# ------------------------------------------------------------ 2. versi PHP
log "Menentukan versi PHP"

if [ -n "$PHP_REQUEST" ]; then
    PHP_SHORT="$PHP_REQUEST"
    PHP_BIN="php${PHP_SHORT}"
else
    PHP_BIN="$(command -v php 2>/dev/null || true)"
    if [ -n "$PHP_BIN" ]; then
        PHP_SHORT="$("$PHP_BIN" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)"
    fi

    if [ -z "${PHP_SHORT:-}" ]; then
        found=""
        for candidate in 8.5 8.4 8.3 8.2; do
            if command -v "php${candidate}" >/dev/null 2>&1; then
                PHP_SHORT="$candidate"
                PHP_BIN="php${candidate}"
                found=1
                break
            fi
        done
        [ -n "$found" ] || PHP_SHORT=""
    fi
fi

# Ubuntu 22.04 hanya punya PHP 8.1 di repo resmi: tambahkan PPA ondrej dan
# pasang 8.5 supaya "tinggal pasang" tetap berlaku.
if { [ -z "${PHP_SHORT:-}" ] || [ "${PHP_SHORT%%.*}" -lt 8 ] || { [ "${PHP_SHORT%%.*}" = "8" ] && [ "${PHP_SHORT#*.}" -lt 2 ]; }; } && [ "$SKIP_APT" != "1" ]; then
    log "PHP >= 8.2 belum ada — menambahkan PPA ondrej/php"
    add-apt-repository -y ppa:ondrej/php
    apt-get update -y
    PHP_SHORT=8.5
    PHP_BIN=php8.5
fi

[ -n "${PHP_SHORT:-}" ] || die "PHP 8.2+ tidak ditemukan. Jalankan tanpa --skip-apt atau pasang php8.5-fpm dulu."

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
    [ "$SKIP_APT" = "1" ] && die "binary PHP '$PHP_BIN' tidak ditemukan"
    apt_install "php${PHP_SHORT}-fpm" "php${PHP_SHORT}-cli"
fi

command -v "$PHP_BIN" >/dev/null 2>&1 || die "binary PHP '$PHP_BIN' tidak ditemukan"
"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' \
    || die "PHP $PHP_SHORT terlalu lama; aplikasi butuh PHP >= 8.2"

PHP_EXT_PACKAGES=()
if [ "$SKIP_APT" != "1" ]; then
    # Pastikan PHP-FPM + seluruh ekstensi yang dipakai aplikasi tersedia.
    for ext in fpm cli mysql mbstring xml curl zip gd intl bcmath opcache; do
        PHP_EXT_PACKAGES+=("php${PHP_SHORT}-${ext}")
    done
    apt_install "${PHP_EXT_PACKAGES[@]}"
fi

command -v "$PHP_BIN" >/dev/null 2>&1 || die "PHP ${PHP_SHORT} belum terpasang"
"$PHP_BIN" -m 2>/dev/null | grep -qix pdo_mysql \
    || die "ekstensi pdo_mysql belum ada untuk PHP $PHP_SHORT (sudo apt install php${PHP_SHORT}-mysql)"

if systemctl is-active --quiet apache2 2>/dev/null; then
    die "Apache2 masih aktif dan memakai port 80. Hentikan dulu:\n       sudo systemctl disable --now apache2\n       lalu jalankan ulang installer ini."
fi

systemctl enable --now "php${PHP_SHORT}-fpm" >/dev/null 2>&1 || warn "php${PHP_SHORT}-fpm tidak bisa diaktifkan"
systemctl enable --now mysql >/dev/null 2>&1 || warn "service mysql tidak bisa diaktifkan"
systemctl enable --now nginx >/dev/null 2>&1 || warn "service nginx tidak bisa diaktifkan"

# ------------------------------------------------------------ 3. .env
log "Menyiapkan .env"

if [ ! -f .env ]; then
    [ -f deploy/env.production.example ] || die "template deploy/env.production.example tidak ditemukan"
    cp deploy/env.production.example .env
    chown "$APP_USER:$APP_USER" .env
    chmod 640 .env
else
    backup=".env.backup.$(date +%Y%m%d%H%M%S)"
    cp .env "$backup"
    chown "$APP_USER:$APP_USER" .env 2>/dev/null || true
    chmod 640 .env
    log "    .env sudah ada — cadangan disimpan di $backup"
fi

# File hasil salin dari Windows bisa ber-CRLF; nilai .env yang mengandung \r
# membuat koneksi DB & password gagal tanpa pesan yang jelas.
sed -i 's/\r$//' .env

# Database & email admin: argumen CLI > nilai .env yang sudah ada > default.
# Dengan urutan ini, menjalankan ulang installer tidak mengubah kredensial
# atau database yang sudah dipakai.
DB_NAME="${DB_NAME_ARG:-$(env_get DB_DATABASE)}"; DB_NAME="${DB_NAME:-pln_up_imy}"
DB_USER="${DB_USER_ARG:-$(env_get DB_USERNAME)}"; DB_USER="${DB_USER:-portal}"
ADMIN_EMAIL="${ADMIN_EMAIL_ARG:-$(env_get ADMIN_EMAIL)}"; ADMIN_EMAIL="${ADMIN_EMAIL:-admin@$DOMAIN}"
case "$ADMIN_EMAIL" in admin@example.go.id|admin@example.com) ADMIN_EMAIL="admin@$DOMAIN" ;; esac

case "$DB_NAME" in *[!A-Za-z0-9_]*) die "--db-name hanya huruf, angka, dan garis bawah" ;; esac
case "$DB_USER" in *[!A-Za-z0-9_]*) die "--db-user hanya huruf, angka, dan garis bawah" ;; esac

DB_PASSWORD_FROM_ENV="$(env_get DB_PASSWORD)"
DB_PASSWORD="${DB_PASSWORD:-$DB_PASSWORD_FROM_ENV}"
if [ -z "$DB_PASSWORD" ]; then
    DB_PASSWORD="$(random_secret 24)"
    log "    password database dibuat acak (disimpan di .env DB_PASSWORD)"
fi

ADMIN_PASSWORD_FROM_ENV="$(env_get ADMIN_PASSWORD)"
ADMIN_PASSWORD="${ADMIN_PASSWORD:-$ADMIN_PASSWORD_FROM_ENV}"
if [ -z "$ADMIN_PASSWORD" ]; then
    ADMIN_PASSWORD="$(random_secret 16)"
    log "    password admin dibuat acak (dicetak di akhir, juga tersimpan di .env)"
fi

# Nilai final (termasuk yang berasal dari .env lama) harus aman untuk SQL/.env.
require_safe_secret "db-password di .env" "$DB_PASSWORD"
require_safe_secret "admin-password di .env" "$ADMIN_PASSWORD"

# Jangan menurunkan situs yang sudah https saat installer dijalankan ulang
# tanpa --tls: pertahankan APP_URL bila host-nya sama dengan --domain.
CURRENT_URL="$(env_get APP_URL)"
CURRENT_URL_HOST="$("$PHP_BIN" -r 'echo parse_url($argv[1], PHP_URL_HOST) ?: "";' "$CURRENT_URL" 2>/dev/null || true)"
if [ "$CURRENT_URL_HOST" = "$DOMAIN" ] && [ "$CURRENT_URL" != "http://portal.example.go.id" ]; then
    TARGET_URL="$CURRENT_URL"
else
    TARGET_URL="http://$DOMAIN"
fi

env_set APP_ENV production
env_set APP_DEBUG false
env_set APP_URL "$TARGET_URL"
env_set DB_CONNECTION mysql
env_set DB_HOST 127.0.0.1
env_set DB_PORT 3306
env_set DB_DATABASE "$DB_NAME"
env_set DB_USERNAME "$DB_USER"
env_set DB_PASSWORD "$DB_PASSWORD"
env_set SESSION_DRIVER database
env_set CACHE_STORE database
env_set QUEUE_CONNECTION sync
env_set ADMIN_EMAIL "$ADMIN_EMAIL"
env_set ADMIN_PASSWORD "$ADMIN_PASSWORD"

chown "$APP_USER:$APP_USER" .env
chmod 640 .env

# ------------------------------------------------------------ 4. database
log "Menyiapkan database MySQL"

mysql -e 'SELECT 1' >/dev/null 2>&1 \
    || die "tidak bisa masuk MySQL sebagai root. Pastikan service mysql jalan dan Anda memakai sudo."

DB_EXISTED="$(mysql -N -B -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '$DB_NAME'")"

mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
CREATE USER IF NOT EXISTS '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

# Database yang sudah ada bisa memakai user DB dengan password lama: jangan
# diam-diam mengganti password user yang mungkin dipakai proses lain.
if ! MYSQL_PWD="$DB_PASSWORD" mysql -h 127.0.0.1 -u "$DB_USER" -e 'SELECT 1' >/dev/null 2>&1; then
    if [ "$DB_EXISTED" = "0" ]; then
        mysql <<SQL
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
FLUSH PRIVILEGES;
SQL
        MYSQL_PWD="$DB_PASSWORD" mysql -h 127.0.0.1 -u "$DB_USER" -e 'SELECT 1' >/dev/null 2>&1 \
            || die "user MySQL '$DB_USER' tetap tidak bisa terhubung setelah dibuat."
    else
        die "database '$DB_NAME' sudah ada dan password user '$DB_USER' tidak cocok.
       Isi password lama dengan --db-password=... (database tidak diubah)."
    fi
fi

# ------------------------------------------------------------ 5. composer
log "Memasang dependensi PHP"

if ! command -v composer >/dev/null 2>&1; then
    [ "$SKIP_APT" = "1" ] && die "composer tidak ditemukan (tanpa --skip-apt skrip akan memasangnya)"
    die "composer belum terpasang — jalankan ulang tanpa --skip-apt"
fi

COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1 \
    "$PHP_BIN" "$(command -v composer)" install \
    --no-dev --optimize-autoloader --no-interaction --no-progress

# APP_KEY baru bisa dibuat setelah vendor/ ada (fresh deploy tidak membawa
# vendor/). chown tetap www-data agar .env bisa ditulis ulang.
if [ -z "$(env_get APP_KEY)" ]; then
    sudo -u "$APP_USER" "$PHP_BIN" artisan key:generate --force --no-interaction >/dev/null
fi

# ------------------------------------------------------------ 6. izin
log "Menyiapkan izin folder"

mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

chown -R "$APP_USER:$APP_USER" storage bootstrap/cache
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \;

# ------------------------------------------------------------ 7. migrasi & akun
log "Menjalankan migrasi & membuat akun admin"

sudo -u "$APP_USER" "$PHP_BIN" artisan migrate --force --no-interaction

# HANYA akun admin + master menu/bidang. DatabaseSeeder penuh sengaja tidak
# dipakai agar akun contoh (test@example.com, karyawan demo) tidak dibuat di
# server produksi.
sudo -u "$APP_USER" "$PHP_BIN" artisan db:seed --class=AdminUserSeeder --force --no-interaction
sudo -u "$APP_USER" "$PHP_BIN" artisan db:seed --class=MasterMenuSeeder --force --no-interaction
sudo -u "$APP_USER" "$PHP_BIN" artisan db:seed --class=MasterBidangJabatanSeeder --force --no-interaction

# ------------------------------------------------------------ 8. media & aset
log "Menyiapkan symlink media"

if [ -L public/storage ]; then
    rm -f public/storage
elif [ -d public/storage ]; then
    if [ -n "$(find public/storage -mindepth 1 -maxdepth 1 2>/dev/null | head -n 1)" ]; then
        die "public/storage adalah folder biasa dan berisi berkas. Pindahkan isinya ke storage/app/public lalu jalankan ulang."
    fi
    rmdir public/storage
fi
ln -sfn ../storage/app/public public/storage

# Aset gambar ditulis oleh www-data (sama seperti proses deploy berikutnya).
chown -R "$APP_USER:$APP_USER" public

if [ "$SKIP_ASSETS" != "1" ]; then
    log "Mengoptimasi aset gambar (WebP)"
    if ! sudo -u "$APP_USER" "$PHP_BIN" artisan assets:optimize --no-interaction; then
        warn "assets:optimize gagal (biasanya GD tanpa WebP). Aplikasi tetap jalan; pasang php${PHP_SHORT}-gd lalu ulangi."
    fi
fi

chown -R "$APP_USER:$APP_USER" storage bootstrap/cache

# ------------------------------------------------------------ 9. nginx & php
log "Memasang konfigurasi Nginx & PHP"

install -d /etc/php/"$PHP_SHORT"/fpm/conf.d /etc/php/"$PHP_SHORT"/cli/conf.d
sed "s/php8\.5/php${PHP_SHORT}/g" deploy/php/99-portal.ini > /etc/php/"$PHP_SHORT"/fpm/conf.d/99-portal.ini
sed "s/php8\.5/php${PHP_SHORT}/g" deploy/php/99-portal.ini > /etc/php/"$PHP_SHORT"/cli/conf.d/99-portal.ini
systemctl restart "php${PHP_SHORT}-fpm"

VHOST=/etc/nginx/sites-available/portal-pltu
if [ -f "$VHOST" ]; then
    cp "$VHOST" "$VHOST.backup.$(date +%Y%m%d%H%M%S)"
fi
sed -e "s/portal\.example\.go\.id/${DOMAIN}/g" -e "s/php8\.5/php${PHP_SHORT}/g" \
    deploy/nginx/portal-pltu.conf > "$VHOST"

ln -sfn "$VHOST" /etc/nginx/sites-enabled/portal-pltu
[ -e /etc/nginx/sites-enabled/default ] && rm -f /etc/nginx/sites-enabled/default

nginx -t
systemctl reload nginx

# ------------------------------------------------------------ 10. HTTPS
if [ "$USE_TLS" = "1" ]; then
    log "Menerbitkan sertifikat HTTPS untuk $DOMAIN"

    if [ "$SKIP_APT" != "1" ] && ! command -v certbot >/dev/null 2>&1; then
        apt_install certbot python3-certbot-nginx
    fi

    if certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos \
        -m "$ADMIN_EMAIL" --redirect; then
        env_set APP_URL "https://$DOMAIN"
        chown "$APP_USER:$APP_USER" .env
        chmod 640 .env
    else
        warn "certbot gagal (biasanya DNS belum mengarah ke server). Situs tetap http."
    fi
fi

# ------------------------------------------------------------ 11. cache
log "Menyimpan cache produksi"

sudo -u "$APP_USER" "$PHP_BIN" artisan optimize:clear --no-interaction >/dev/null
sudo -u "$APP_USER" "$PHP_BIN" artisan optimize --no-interaction

# ------------------------------------------------------------ 12. preflight
FINAL_URL="$(env_get APP_URL)"

if [ "$RUN_PREFLIGHT" = "1" ]; then
    log "Menjalankan preflight"

    ALLOW_HTTP=0
    case "$FINAL_URL" in https://*) ;; *) ALLOW_HTTP=1 ;; esac

    # Dijalankan sebagai www-data agar pemeriksaan izin folder benar-benar
    # menguji user PHP-FPM, bukan root.
    if ! sudo -u "$APP_USER" env APP_DIR="$APP_DIR" PHP_BIN="$PHP_BIN" \
        BASE_URL="$FINAL_URL" FPM_SERVICE="php${PHP_SHORT}-fpm" \
        ALLOW_HTTP="$ALLOW_HTTP" bash deploy/preflight.sh; then
        printf '\nPreflight gagal — perbaiki item berlabel GAGAL di atas lalu jalankan:\n'
        printf '  APP_DIR=%s BASE_URL=%s bash deploy/preflight.sh\n' "$APP_DIR" "$FINAL_URL"
        exit 1
    fi
fi

# ------------------------------------------------------------ ringkasan
cat <<EOF

============================================================
Pemasangan selesai.
  Alamat        : $FINAL_URL
  Login admin   : $FINAL_URL/admin/login
  Email admin   : $ADMIN_EMAIL
  Password admin: $ADMIN_PASSWORD
  Database      : $DB_NAME (user $DB_USER)

Password admin juga tersimpan di $APP_DIR/.env (ADMIN_PASSWORD).
Bila akun admin SUDAH ADA sebelumnya, password lamanya tidak diubah oleh
seeder — gunakan password lama, atau reset lewat bagian 13 runbook.
Segera ganti password setelah login pertama.

Langkah manual yang tersisa (bila belum):
  - DNS $DOMAIN -> IP server, lalu: sudo certbot --nginx -d $DOMAIN
    (atau jalankan ulang installer dengan --tls)
  - Buka firewall: sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full'
  - Atur SMTP di .env bila fitur lupa password (OTP email) dipakai.
============================================================
EOF
