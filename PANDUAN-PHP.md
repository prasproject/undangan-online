# Undangan Tata & Amos — backend PHP + MySQL

Ucapan & RSVP tamu disimpan ke MySQL lewat `api/ucapan.php`, dikelola di `admin/`.
Kalau dibuka tanpa PHP (misalnya hosting statis), undangan tetap jalan dan ucapan hanya tersimpan di perangkat tamu.

## Pasang di hosting (cPanel / VPS)
1. Upload isi folder `website-undangan/` (`index.html`, `assets/`, `api/`, `admin/`, `uploads/`, `database.sql`) ke root domain. Folder `foto-asli/` tidak perlu diupload (hanya arsip foto asli dari fotografer; isinya sudah ada di `uploads/`).
2. Buat database + user MySQL, lalu impor `database.sql` (phpMyAdmin → Import, atau `mysql -u USER -p NAMA_DB < database.sql`).
3. Salin `api/config.sample.php` menjadi `api/config.php`, isi data database, **ganti `admin_password`** (login admin ditolak selama masih `GANTI-PASSWORD-INI`), dan isi `url_undangan` dengan alamat undangan agar link tamu benar.
4. Buka `https://domainmu/admin/` untuk login admin.
5. Setelah selesai impor, `database.sql` boleh dihapus dari server.

Butuh PHP 8.0+ dengan ekstensi `pdo_mysql`, dan MySQL 5.7+ / MariaDB 10.3+. Pakai HTTPS agar login admin aman.

## Menu admin
| Menu | Isinya |
|---|---|
| Ucapan & RSVP | statistik kehadiran, tambah/ubah/hapus/sembunyikan ucapan, cari, ekspor CSV |
| Daftar Tamu | **impor CSV/XLSX**, kirim WhatsApp otomatis via **Fonnte** (satu-satu atau **kirim bertahap** dari browser: jeda per pesan + acak, istirahat berkala, Jeda/Lanjut/Berhenti), status Terkirim/Gagal, tambah banyak tamu sekaligus (satu nama per baris, boleh `, nomor WA`), grup, link undangan bernama, tombol **Kirim WA** / salin pesan, tandai sudah dikirim, ekspor CSV, template pesan WA |
| Rekening & Hadiah | daftar rekening/e-wallet (tambah, ubah, hapus baris), kalimat pengantar, alamat kirim hadiah |
| Mempelai | nama lengkap, panggilan, orang tua, ayat/kutipan |
| Acara | waktu hitung mundur, tanggal/jam/tempat pemberkatan & resepsi, kata kunci Google Maps |
| Kisah | judul & isi cerita |
| Sosial Media | username Instagram |
| Galeri | unggah banyak foto sekaligus, judul, urutan, hapus |

Setiap perubahan langsung tampil di undangan. Tombol **Kembalikan ke bawaan** mengembalikan isi awal.
Selama galeri kosong, undangan menampilkan contoh galeri.

## Fitur untuk tamu
- Kirim ucapan + konfirmasi hadir + jumlah orang + stiker; dari perangkat yang sama bisa memperbarui atau menghapus ucapannya sendiri.
- Link dari menu Daftar Tamu otomatis menampilkan nama tamu di sampul undangan.

## Keamanan
Query aman (prepared statement), proteksi CSRF, batas 5 kiriman / 10 menit per IP, jebakan bot, file config & skrip internal tidak bisa dibuka dari browser,
foto diperiksa isinya lalu ditulis ulang (metadata/lokasi dibuang), folder `uploads/` tidak bisa menjalankan skrip.
Folder `uploads/` harus bisa ditulis oleh PHP (chmod 755/775).

## Coba di komputer sendiri
```
cd agatha/agatha
php -S 127.0.0.1:8000
```
Lalu buka http://127.0.0.1:8000/ dan http://127.0.0.1:8000/admin/ (jalankan `php -S 127.0.0.1:8000` dari dalam folder `website-undangan`)

## WhatsApp via Fonnte
1. Daftar di fonnte.com, tambah device, lalu **Connect → scan QR** dengan WhatsApp yang dipakai mengirim.
2. Salin token device, lalu tempel di **Admin → Daftar Tamu → WhatsApp (Fonnte)** → Simpan token. Token disimpan di database (tabel `pengaturan`), tidak pernah ditampilkan utuh, dan tidak ikut ke halaman undangan. Tombol **Cek koneksi** untuk memastikan device tersambung.
3. Di menu Daftar Tamu: tombol **Kirim** per tamu, atau **Kirim bertahap ke N tamu** (bisa per grup). Atur jeda (bawaan 2 dtk + acak 0–3 dtk) dan istirahat (tiap 20 pesan, 60 dtk). Biarkan tab admin tetap terbuka selama proses; berhenti otomatis kalau WA terputus/token/kuota bermasalah atau 3 kali gagal berturut-turut. Tamu yang sudah terkirim dilewati, jadi aman diulang.
Tips: kirim bertahap per grup supaya nomor tidak diblokir WhatsApp; pastikan `url_undangan` sudah domain asli sebelum mengirim.

### Format file impor
Kolom dikenali dari judulnya: `nama`, `wa`/`whatsapp`/`no hp`, `grup`. Tanpa judul: A = nama, B = nomor, C = grup.
Nomor boleh `0812…`, `+62 812…`, atau angka Excel yang kehilangan nol di depan. Contoh file bisa diunduh di halaman Daftar Tamu.

## Halaman depan (sampul)

- Urutan animasi: gapura kayu tertutup (langsung menampilkan foto, nama mempelai, tanggal, dan nama tamu) → gapura terbuka → joglo → kartu lengkung dengan foto, hitung mundur, dan tombol **Buka Undangan**. Ketuk gapura untuk mempercepat.
- **Foto sampul**: di Admin → Galeri, klik **☆ Jadikan sampul** pada foto yang mau tampil. Kalau lebih dari satu, fotonya bergantian pelan. Kalau belum ada yang dipilih, dipakai 3 foto pertama.
- **Nama tamu dari database**: setiap tamu punya kode unik, dan link-nya jadi `domainmu.com/?u=kode#Nama_Tamu`. Nama diambil dari database, jadi kalau nama tamu diedit di admin, link lama ikut menampilkan nama baru.

## Apa saja yang tersimpan di database

| Data | Diubah di admin |
|---|---|
| Ucapan & RSVP tamu (nama, ucapan, hadir, jumlah, stiker) | Ucapan & RSVP (sembunyikan/hapus/ekspor CSV) |
| Nama tamu di sampul (link `?u=kode`) | Daftar Tamu |
| Mempelai, orang tua, ayat | Mempelai |
| Jadwal acara & hitung mundur | Acara |
| Kisah | Kisah |
| Rekening & teks hadiah | Rekening & Hadiah |
| Instagram mempelai (username, nama, keterangan, foto profil) + akun lain | Sosial Media |
| Foto wajah mempelai, banner tiap tempat, foto penutup kisah | Foto Tampilan |
| Foto galeri & foto sampul depan | Galeri |
| Template pesan WhatsApp | Daftar Tamu |

Yang tetap di file (bagian desain, bukan isi): animasi sampul, peta & mini game, lagu latar.

## Keamanan login admin

- Login tidak memakai query SQL: password dicocokkan dengan `admin_password` di `api/config.php` (perbandingan aman waktu-konstan). Semua query lain memakai *prepared statement*.
- Salah password 5x dalam 15 menit dari IP yang sama → login dikunci 15 menit.
- Sesi admin habis setelah 2 jam tidak aktif, cookie `HttpOnly` + `SameSite=Strict` (+ `Secure` bila HTTPS), token CSRF di semua form, halaman admin tidak bisa dimuat dalam iframe.
- **Disarankan**: simpan password sebagai hash, bukan teks biasa. Buat hash-nya:
  ```
  php -r 'echo password_hash("password-kamu", PASSWORD_DEFAULT), "\n";'
  ```
  lalu tempel hasilnya (diawali `$2y$...`) ke `admin_password` di `api/config.php`.

## Migrasi database (tanpa insert satu per satu)

**Lewat terminal (SSH):**
```
php migrasi/migrate.php            # buat tabel + kolom baru + isi dari migrasi/seed.json (aman diulang)
php migrasi/migrate.php --timpa    # sama, tapi isi undangan & galeri ditimpa dengan seed
php migrasi/migrate.php export > migrasi/seed.json                     # simpan isi + galeri jadi seed
php migrasi/migrate.php export --tamu --ucapan > data-undangan-PRIBADI.json   # + data tamu (JANGAN di-commit)
php migrasi/migrate.php import data-undangan-PRIBADI.json
```

**Tanpa SSH:** buka Admin → **Migrasi Data**: tombol *Jalankan migrasi*, *Unduh JSON* (ekspor), dan *Impor*.

Foto galeri: upload dulu folder `uploads/` ke hosting, lalu jalankan migrasi — foto yang ada di folder tapi belum di database otomatis didaftarkan + dibuat thumbnail-nya.
Folder `migrasi/` diblokir dari web lewat `.htaccess`.

**Seeder tamu:** tulis daftar tamu di `migrasi/tamu-pribadi.json` (format `{"tamu":[{"nama":"…","wa":"62…","grup":"…"}]}`), lalu jalankan migrasi. Tamu yang sudah ada (nama + nomor sama) dilewati. File ini sengaja tidak ikut ke GitHub karena berisi nomor WA, jadi upload manual ke hosting.

## Video (popup Misi selesai)

Admin → **Video**: tambah video (MP4/WEBM, maks 100 MB, tetap dibatasi `upload_max_filesize` hosting), poster opsional, ubah judul tombol, tampil/sembunyi, urutan ↑↓, hapus. Video bawaan `video/video-viral.mp4` ikut seeder (`migrasi/seed.json`). File unggahan disimpan di `uploads/video/`.
