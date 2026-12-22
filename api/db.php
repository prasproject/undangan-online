<?php
declare(strict_types=1);

const STIKER = ['💐', '💍', '🥂', '🙏', '❤️', '🎉', '🌸', '✨'];
const HADIR  = ['Hadir', 'Tidak Hadir'];

function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/config.php';
        $cfg = is_file($file) ? require $file : require __DIR__ . '/config.sample.php';
        // Docker / server: variabel environment menimpa config.php (tanpa env, perilaku lama tidak berubah)
        foreach (['db_host' => 'DB_HOST', 'db_port' => 'DB_PORT', 'db_name' => 'DB_NAME', 'db_user' => 'DB_USER', 'db_pass' => 'DB_PASS',
                  'admin_password' => 'ADMIN_PASSWORD', 'url_undangan' => 'URL_UNDANGAN'] as $k => $env) {
            $v = getenv($env);
            if ($v !== false && $v !== '') $cfg[$k] = $k === 'db_port' ? (int)$v : $v;
        }
        if (!is_file($file) && getenv('DB_HOST') === false) {
            throw new RuntimeException('config.php belum dibuat. Salin api/config.sample.php menjadi api/config.php.');
        }
    }
    return $cfg;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], $c['db_port'], $c['db_name']);
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function client_ip(): ?string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $bin = @inet_pton($ip);
    return $bin === false ? null : $bin;
}

/** Bersihkan & validasi input ucapan. Mengembalikan [data, error]. */
function clean_ucapan(array $in): array
{
    $nama   = trim(preg_replace('/\s+/u', ' ', (string)($in['nama'] ?? '')));
    $ucapan = trim((string)($in['ucapan'] ?? ''));
    $hadir  = (string)($in['hadir'] ?? 'Hadir');
    $jml    = (int)preg_replace('/\D/', '', (string)($in['jml'] ?? '1'));
    $stk    = (string)($in['stk'] ?? $in['stiker'] ?? '💐');

    if ($nama === '' || $ucapan === '') return [null, 'Nama dan ucapan wajib diisi.'];
    $nama   = mb_substr($nama, 0, 40);
    $ucapan = mb_substr($ucapan, 0, 400);
    if (!in_array($hadir, HADIR, true)) $hadir = 'Hadir';
    $jml = max(1, min(2, $jml ?: 1));
    if (!in_array($stk, STIKER, true)) $stk = '💐';

    return [['nama' => $nama, 'ucapan' => $ucapan, 'hadir' => $hadir, 'jml' => $jml, 'stiker' => $stk], null];
}

// ---------------- isi undangan (tabel pengaturan) ----------------
const KONTEN_KEYS = ['mempelai', 'ayat', 'acara', 'rekening', 'hadiah', 'sosmed', 'kisah', 'pesan', 'foto', 'video'];

function konten_default(): array
{
    static $d = null;
    return $d ??= require __DIR__ . '/konten_default.php';
}

/** Semua isi undangan: nilai tersimpan di DB, jatuh ke bawaan bila belum ada. */
function konten_all(): array
{
    $out = konten_default();
    foreach (db()->query('SELECT k, v FROM pengaturan') as $r) {
        $v = json_decode($r['v'], true);
        if (!in_array($r['k'], KONTEN_KEYS, true) || $v === null) continue;
        $d = $out[$r['k']] ?? null;
        // isian baru yang belum pernah disimpan tetap memakai nilai bawaan
        $out[$r['k']] = (is_array($v) && is_array($d) && !array_is_list($v) && !array_is_list($d)) ? array_replace_recursive($d, $v) : $v;
    }
    return $out;
}

function konten_get(string $k)
{
    return konten_all()[$k] ?? null;
}

function konten_set(string $k, $v): void
{
    if (!in_array($k, KONTEN_KEYS, true)) throw new InvalidArgumentException('Kunci tidak dikenal');
    db()->prepare('INSERT INTO pengaturan (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')
        ->execute([$k, json_encode($v, JSON_UNESCAPED_UNICODE)]);
}

/** Pengaturan rahasia (mis. token Fonnte) di tabel pengaturan. Kuncinya di luar KONTEN_KEYS, jadi tidak pernah ikut api/konten.php. */
const RAHASIA_KEYS = ['fonnte_token'];
function rahasia_get(string $k): string
{
    if (!in_array($k, RAHASIA_KEYS, true)) throw new InvalidArgumentException('Kunci tidak dikenal');
    $s = db()->prepare('SELECT v FROM pengaturan WHERE k = ?'); $s->execute([$k]);
    $v = $s->fetchColumn();
    return $v === false ? '' : (string)json_decode((string)$v, true);
}
function rahasia_set(string $k, string $v): void
{
    if (!in_array($k, RAHASIA_KEYS, true)) throw new InvalidArgumentException('Kunci tidak dikenal');
    if ($v === '') { db()->prepare('DELETE FROM pengaturan WHERE k = ?')->execute([$k]); return; }
    db()->prepare('INSERT INTO pengaturan (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, json_encode($v)]);
}

/** Potong & rapikan teks satu baris. */
function s1($v, int $max = 120): string
{
    return rtrim(mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v)), 0, $max));
}

const UPLOAD_DIR = __DIR__ . '/../uploads';
const MAX_BYTES = 30 * 1024 * 1024;
const TIPE = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

/** Simpan satu foto apa adanya (tanpa kompres / ubah ukuran): hanya periksa bahwa isinya benar gambar, lalu beri nama acak. */
function simpan_foto(string $tmp): string
{
    $info = @getimagesize($tmp);
    if (!$info || !isset(TIPE[$info[2]])) throw new RuntimeException('Format harus JPG, PNG, atau WEBP.');
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    $name = bin2hex(random_bytes(12)) . '.' . TIPE[$info[2]];
    if (!move_uploaded_file($tmp, UPLOAD_DIR . '/' . $name)) throw new RuntimeException('Gagal menyimpan foto.');
    return $name;
}

const VIDEO_MAX = 100 * 1024 * 1024;
/** Simpan video unggahan (MP4/WEBM, dicek dari isi file, bukan nama) di uploads/video/; hasil: path relatif dari root situs. */
function simpan_video(string $tmp): string
{
    $h = (string)file_get_contents($tmp, false, null, 0, 16);
    if (substr($h, 4, 4) === 'ftyp') $ext = 'mp4';
    elseif (substr($h, 0, 4) === "\x1A\x45\xDF\xA3") $ext = 'webm';
    else throw new RuntimeException('Format video harus MP4 atau WEBM.');
    $dir = UPLOAD_DIR . '/video';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($tmp, "$dir/$name")) throw new RuntimeException('Gagal menyimpan video.');
    return "uploads/video/$name";
}

/** Salinan kecil (sisi terpanjang 1000px) di uploads/thumb/ untuk tampilan cepat; foto asli tidak diubah. */
function buat_thumb(string $file, int $max = 1000): bool
{
    $src = UPLOAD_DIR . '/' . basename($file); $dst = UPLOAD_DIR . '/thumb/' . basename($file);
    if (is_file($dst)) return true;
    if (!function_exists('imagecreatetruecolor') || !is_file($src)) return false;
    @ini_set('memory_limit', '768M');
    $info = @getimagesize($src); if (!$info) return false;
    $im = match ($info[2]) { IMAGETYPE_JPEG => @imagecreatefromjpeg($src), IMAGETYPE_PNG => @imagecreatefrompng($src), IMAGETYPE_WEBP => @imagecreatefromwebp($src), default => false };
    if (!$im) return false;
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int)(@exif_read_data($src)['Orientation'] ?? 1);
        if ($o === 3) $im = imagerotate($im, 180, 0); elseif ($o === 6) $im = imagerotate($im, -90, 0); elseif ($o === 8) $im = imagerotate($im, 90, 0);
    }
    $w = imagesx($im); $h = imagesy($im); $k = min(1, $max / max($w, $h));
    $t = imagecreatetruecolor((int)round($w * $k), (int)round($h * $k));
    imagecopyresampled($t, $im, 0, 0, 0, 0, imagesx($t), imagesy($t), $w, $h);
    if (!is_dir(dirname($dst))) mkdir(dirname($dst), 0755, true);
    $ok = match ($info[2]) { IMAGETYPE_PNG => imagepng($t, $dst), IMAGETYPE_WEBP => imagewebp($t, $dst, 82), default => imagejpeg($t, $dst, 82) };
    imagedestroy($im); imagedestroy($t);
    return $ok;
}

/** Migrasi kecil untuk database lama: kode link tamu & penanda foto sampul. Aman dipanggil berulang. */
function migrasi_db(): void
{
    $kol = fn(string $t) => array_column(db()->query("SHOW COLUMNS FROM $t")->fetchAll(), 'Field');
    if (!in_array('kode', $kol('tamu'), true)) db()->exec("ALTER TABLE tamu ADD COLUMN kode VARCHAR(12) NULL, ADD UNIQUE KEY uk_kode (kode)");
    if (!in_array('sampul', $kol('galeri'), true)) db()->exec("ALTER TABLE galeri ADD COLUMN sampul TINYINT(1) NOT NULL DEFAULT 0");
    $len = (int)db()->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tamu' AND COLUMN_NAME = 'nama'")->fetchColumn();
    if ($len && $len < 120) db()->exec('ALTER TABLE tamu MODIFY nama VARCHAR(120) NOT NULL'); // nama pasangan + gelar bisa panjang
    isi_kode_tamu();
}
/** Beri kode acak (8 huruf/angka) untuk tamu yang belum punya: dipakai di link ?u=kode */
function isi_kode_tamu(): void
{
    $ids = db()->query("SELECT id FROM tamu WHERE kode IS NULL OR kode=''")->fetchAll(PDO::FETCH_COLUMN);
    $up = db()->prepare('UPDATE tamu SET kode=? WHERE id=?');
    foreach ($ids as $id) {
        for ($i = 0; $i < 5; $i++) {
            try { $up->execute([kode_acak(), $id]); break; } catch (PDOException $e) { /* bentrok, coba lagi */ }
        }
    }
}
function kode_acak(): string
{
    $abc = 'abcdefghjkmnpqrstuvwxyz23456789'; $s = '';
    for ($i = 0; $i < 8; $i++) $s .= $abc[random_int(0, strlen($abc) - 1)];
    return $s;
}
