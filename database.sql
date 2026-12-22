-- Database undangan Tata & Amos (MySQL 5.7+ / MariaDB 10.3+)
-- Jalankan sekali: mysql -u USER -p NAMA_DB < database.sql

CREATE TABLE IF NOT EXISTS ucapan (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama        VARCHAR(40)  NOT NULL,
  ucapan      VARCHAR(400) NOT NULL,
  hadir       ENUM('Hadir','Tidak Hadir') NOT NULL DEFAULT 'Hadir',
  jml         TINYINT UNSIGNED NOT NULL DEFAULT 1,
  stiker      VARCHAR(16)  NOT NULL DEFAULT '💐',
  tampil      TINYINT(1)   NOT NULL DEFAULT 1,      -- 0 = disembunyikan admin
  edit_token  CHAR(64)     NULL,                    -- hash token agar tamu bisa mengubah ucapannya sendiri
  ip          VARBINARY(16) NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tampil_created (tampil, created_at),
  KEY idx_ip_created (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Isi undangan yang bisa diubah dari admin (rekening, mempelai, acara, kisah, dll). Disimpan sebagai JSON per bagian.
CREATE TABLE IF NOT EXISTS pengaturan (
  k           VARCHAR(40) NOT NULL,
  v           MEDIUMTEXT  NOT NULL,
  updated_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Foto galeri (file disimpan di folder uploads/)
CREATE TABLE IF NOT EXISTS galeri (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  file        VARCHAR(80)  NOT NULL,
  judul       VARCHAR(80)  NOT NULL DEFAULT '',
  urut        INT          NOT NULL DEFAULT 0,
  sampul      TINYINT(1)   NOT NULL DEFAULT 0,       -- tampil di halaman depan
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Daftar tamu untuk membuat link undangan bernama
CREATE TABLE IF NOT EXISTS tamu (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama        VARCHAR(120)  NOT NULL,
  wa          VARCHAR(20)  NOT NULL DEFAULT '',
  grup        VARCHAR(40)  NOT NULL DEFAULT '',
  dikirim     TINYINT(1)   NOT NULL DEFAULT 0,
  kirim_via   VARCHAR(10)  NOT NULL DEFAULT '',      -- fonnte / manual
  kirim_info  VARCHAR(160) NOT NULL DEFAULT '',      -- id pesan / alasan gagal dari Fonnte
  kirim_at    DATETIME     NULL,
  kode        VARCHAR(12)  NULL,                     -- kode link pribadi: ?u=kode
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_kode (kode),
  KEY idx_grup (grup)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catatan login admin gagal per IP (pembatas tebak password). Dibuat otomatis juga oleh admin.
CREATE TABLE IF NOT EXISTS admin_login (
  ip     VARBINARY(16) NOT NULL,
  waktu  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ip_waktu (ip, waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
