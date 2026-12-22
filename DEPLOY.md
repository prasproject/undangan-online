# Deploy dengan Docker

Dua container: **app** (PHP 8.2 + Apache) dan **db** (MariaDB 11.4). Saat `app` start, ia menunggu database lalu
menjalankan `php migrasi/migrate.php` otomatis: buat tabel, tambah kolom baru, isi data awal (seeder). Migrasi aman
diulang: tidak menggandakan data dan tidak menimpa isian yang sudah diubah lewat admin.

## Pertama kali

```bash
git clone https://github.com/prasproject/undangan-online.git /opt/mostattached
cd /opt/mostattached
cp .env.example .env
# isi password acak (jangan disalin ke mana-mana):
sed -i "s/^DB_PASS=.*/DB_PASS=$(openssl rand -hex 16)/; s/^DB_ROOT_PASS=.*/DB_ROOT_PASS=$(openssl rand -hex 16)/; s/^ADMIN_PASSWORD=.*/ADMIN_PASSWORD=$(openssl rand -hex 12)/" .env
nano .env            # cek APP_PORT & URL_UNDANGAN; ADMIN_PASSWORD = password login /admin
# opsional: token Fonnte untuk seeder → upload migrasi/rahasia.json (tidak ada di GitHub)
docker compose up -d --build
docker compose logs -f app   # tunggu "Selesai." lalu Ctrl+C
```

Aplikasi ada di `http://127.0.0.1:8095` (hanya localhost). Pasang reverse proxy (Caddy) ke port itu.

## Update kode

```bash
cd /opt/mostattached
git pull
docker compose up -d --build
```

Database & upload ada di volume (`db_data`, `uploads_data`), jadi tidak tersentuh oleh rebuild.
Migrasi otomatis jalan lagi saat container start.

## Perintah berguna

| Perlu | Perintah |
|---|---|
| Status | `docker compose ps` |
| Log | `docker compose logs -f app` |
| Jalankan migrasi manual | `docker compose exec -u www-data app php migrasi/migrate.php` |
| Timpa isi undangan dgn seed | `docker compose exec -u www-data app php migrasi/migrate.php --timpa` |
| Backup database | `docker compose exec -T db sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" undangan' \| gzip > backup-$(date +%F).sql.gz` |
| Backup upload | `docker run --rm -v mostattached_uploads_data:/u -v "$PWD":/b alpine tar czf /b/uploads-$(date +%F).tgz -C /u .` |

## ⚠️ Jangan jalankan (menghapus semua data)

`docker compose down -v` · `docker volume rm …` · `docker volume prune` · `docker system prune --volumes`

`docker compose down` (tanpa `-v`) aman.
