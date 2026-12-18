# Undangan Online · Tata & Amos

Undangan pernikahan digital berbentuk peta keraton yang bisa dijelajahi, dengan backend PHP + MySQL dan halaman admin.

- `index.html` — undangan (sampul animasi, peta, mini game, popup tiap tempat)
- `api/` — API PHP (ucapan & RSVP, konten, nama tamu, Fonnte WhatsApp)
- `admin/` — halaman admin (ucapan, daftar tamu & kirim WA, konten, galeri, foto)
- `uploads/` — foto galeri
- `database.sql` — struktur database

Cara pasang: lihat [PANDUAN-PHP.md](PANDUAN-PHP.md). Salin `api/config.sample.php` menjadi `api/config.php` lalu isi data database, password admin, `url_undangan`, dan token Fonnte. **Jangan commit `api/config.php`.**
