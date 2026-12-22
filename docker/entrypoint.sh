#!/bin/sh
# Saat container start: tunggu database siap → jalankan migrasi (buat tabel, tambah kolom, isi data awal) → jalankan Apache.
# Migrasi idempotent: aman di setiap restart / update, tidak menggandakan data dan tidak menimpa isian admin.
set -e
cd /var/www/html

# volume uploads baru dibuat kosong oleh Docker → pastikan folder & izin benar
mkdir -p uploads/thumb uploads/video
chown -R www-data:www-data uploads 2>/dev/null || true

if [ "${SKIP_MIGRATE:-0}" != "1" ]; then
  echo "[undangan] menunggu database ${DB_HOST}:${DB_PORT:-3306}…"
  i=0
  until php -r 'try{new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306).";dbname=".getenv("DB_NAME"),getenv("DB_USER"),getenv("DB_PASS"));}catch(Throwable $e){exit(1);}' 2>/dev/null; do
    i=$((i+1)); [ "$i" -ge 60 ] && { echo "[undangan] database tidak bisa dihubungi setelah 120 detik"; exit 1; }
    sleep 2
  done
  echo "[undangan] menjalankan migrasi…"
  su -s /bin/sh www-data -c "php migrasi/migrate.php" || { echo "[undangan] MIGRASI GAGAL, lihat log di atas"; exit 1; }
fi

exec docker-php-entrypoint "$@"
