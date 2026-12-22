<?php
/** Bagian bersama semua halaman admin: sesi, login, CSRF, menu & tampilan. */
declare(strict_types=1);
require __DIR__ . '/../api/db.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
// /admin tanpa garis miring akhir membuat admin.css & link relatif salah alamat: arahkan ke /admin/
$__p = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
if (preg_match('~^(/[A-Za-z0-9._-]+)*/admin$~', $__p)) { header('Location: ' . $__p . '/', true, 301); exit; }
session_start();
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');

const MENU = [
    'index.php'    => 'Ucapan & RSVP',
    'tamu.php'     => 'Daftar Tamu',
    'konten.php?bag=rekening' => 'Rekening & Hadiah',
    'konten.php?bag=mempelai' => 'Mempelai',
    'konten.php?bag=acara'    => 'Acara',
    'konten.php?bag=kisah'    => 'Kisah',
    'konten.php?bag=sosmed'   => 'Sosial Media',
    'konten.php?bag=foto'     => 'Foto Tampilan',
    'galeri.php'   => 'Galeri',
    'video.php'    => 'Video',
    'migrasi.php'  => 'Migrasi Data',
];

/** Data hiasan admin: nama panggilan, foto wajah, foto sampul, tanggal (gagal DB -> bawaan). */
function brand(): array
{
    static $b = null; if ($b !== null) return $b;
    $b = ['w' => 'Tata', 'p' => 'Amos', 'fw' => 'assets/foto/wajah-tata.jpg', 'fp' => 'assets/foto/wajah-amos.jpg', 'cover' => 'assets/foto/hero-pasangan.jpg', 'tgl' => '2027-01-24T10:00'];
    try {
        $k = konten_all();
        $b['w'] = $k['mempelai']['wanitaP'] ?? $b['w']; $b['p'] = $k['mempelai']['priaP'] ?? $b['p'];
        $b['fw'] = $k['foto']['wajahWanita'] ?? $b['fw']; $b['fp'] = $k['foto']['wajahPria'] ?? $b['fp'];
        $b['tgl'] = $k['acara']['countdown'] ?? $b['tgl'];
        $f = db()->query('SELECT file FROM galeri WHERE sampul = 1 ORDER BY urut, id LIMIT 1')->fetchColumn();
        if ($f && is_file(UPLOAD_DIR . '/thumb/' . $f)) $b['cover'] = 'uploads/thumb/' . $f;
    } catch (Throwable $e) { /* tetap pakai bawaan */ }
    return $b;
}
function brand_tgl(): array
{
    $t = strtotime(brand()['tgl']); if (!$t) return ['', ''];
    $bln = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $hari = (int)ceil(($t - time()) / 86400);
    return [date('j', $t) . ' ' . $bln[(int)date('n', $t)] . ' ' . date('Y', $t), $hari > 0 ? "$hari hari lagi" : ($hari === 0 ? 'Hari ini!' : 'Sudah berlangsung')];
}
const FONT_HIAS = '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Cormorant+SC:wght@600&display=swap">';

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function check_csrf(): void
{
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Token formulir kedaluwarsa, muat ulang halaman.'); }
}
function flash(string $m): void { $_SESSION['flash'] = $m; }
function redirect(string $to): void { header('Location: ' . $to); exit; }

const LOGIN_MAX = 5;          // salah password maksimal 5x ...
const LOGIN_WINDOW = 900;    // ... dalam 15 menit per alamat IP, lalu dikunci 15 menit
const SESI_IDLE = 7200;      // sesi admin habis setelah 2 jam tidak aktif

/** Catatan percobaan login gagal per IP (tabel dibuat otomatis). */
function login_tabel(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS admin_login (ip VARBINARY(16) NOT NULL, waktu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_ip_waktu (ip, waktu)) ENGINE=InnoDB');
}
function login_gagal_n(): int
{
    $s = db()->prepare('SELECT COUNT(*) FROM admin_login WHERE ip = ? AND waktu > (NOW() - INTERVAL ? SECOND)');
    $s->execute([client_ip() ?? '', LOGIN_WINDOW]);
    return (int)$s->fetchColumn();
}
/** Password di config boleh teks biasa atau hash (password_hash) — hash lebih aman. */
function cek_password(array $cfg, string $pw): bool
{
    $p = (string)($cfg['admin_password'] ?? '');
    if ($p === '' || $p === 'GANTI-PASSWORD-INI' || $pw === '' || strlen($pw) > 200) return false;
    return preg_match('/^\$(2y|argon2i|argon2id)\$/', $p) ? password_verify($pw, $p) : hash_equals($p, $pw);
}

/** Versi file (waktu ubah) untuk link CSS/JS, supaya browser tidak memakai versi lama dari cache. */
function aset_v(string $f): string { return (string)@filemtime(__DIR__ . '/' . $f); }

/** Wajib login. Menangani form login & logout di halaman mana pun. */
function require_admin(): void
{
    try { $cfg = config(); } catch (Throwable $e) { exit(h($e->getMessage())); }
    $default = ($cfg['admin_password'] ?? '') === '' || $cfg['admin_password'] === 'GANTI-PASSWORD-INI';
    $act = $_POST['act'] ?? '';

    if ($act === 'login') {
        check_csrf();
        try {
            login_tabel();
            if (login_gagal_n() >= LOGIN_MAX) {
                flash('Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
            } elseif (!$default && cek_password($cfg, (string)($_POST['pw'] ?? ''))) {
                session_regenerate_id(true);
                $_SESSION['admin'] = true; $_SESSION['aktif'] = time();
                $_SESSION['ua'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
                db()->prepare('DELETE FROM admin_login WHERE ip = ?')->execute([client_ip() ?? '']);
                db()->exec('DELETE FROM admin_login WHERE waktu < (NOW() - INTERVAL 1 DAY)');
            } else {
                db()->prepare('INSERT INTO admin_login (ip) VALUES (?)')->execute([client_ip() ?? '']);
                usleep(random_int(400000, 900000));
                $sisa = LOGIN_MAX - login_gagal_n();
                flash($sisa > 0 ? "Password salah. Sisa percobaan: $sisa." : 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
            }
        } catch (Throwable $e) { error_log('[login] ' . $e->getMessage()); flash('Login sedang bermasalah, coba lagi.'); }
        redirect(strtok((string)$_SERVER['REQUEST_URI'], '#') ?: './');
    }
    // sesi kedaluwarsa bila lama tidak aktif atau dipakai dari browser lain
    if (!empty($_SESSION['admin'])) {
        $uaOk = hash_equals((string)($_SESSION['ua'] ?? ''), hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')));
        if (!$uaOk || time() - (int)($_SESSION['aktif'] ?? 0) > SESI_IDLE) { $_SESSION = []; session_regenerate_id(true); flash('Sesi berakhir, silakan masuk lagi.'); }
        else $_SESSION['aktif'] = time();
    }
    if ($act === 'logout') { check_csrf(); $_SESSION = []; session_destroy(); redirect('./'); }
    if (!empty($_SESSION['admin'])) return;

    $fl = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); ?>
<?php $b = brand(); [$tgl, $sisa] = brand_tgl(); ?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admin · <?= h($b['w'] . ' & ' . $b['p']) ?></title><link rel="icon" type="image/png" sizes="32x32" href="../assets/icon-32.png"><link rel="apple-touch-icon" href="../assets/icon-180.png"><meta name="theme-color" content="#1d3461"><?= FONT_HIAS ?><link rel="stylesheet" href="admin.css?v=<?= aset_v('admin.css') ?>"></head>
<body class="login">
<aside class="lg-foto" style="background-image:url('../<?= h($b['cover']) ?>')">
  <div class="lg-cap"><span class="lg-k">The Wedding of</span><b class="lg-n"><?= h($b['w']) ?> &amp; <?= h($b['p']) ?></b><span class="lg-d"><?= h($tgl) ?></span></div>
</aside>
<form method="post" class="card">
  <div class="mono" aria-hidden="true"><?= h(mb_substr($b['w'], 0, 1)) ?><i>&amp;</i><?= h(mb_substr($b['p'], 0, 1)) ?></div>
  <div class="lg-h"><h1>Admin Undangan</h1><p class="muted"><?= h($b['w'] . ' & ' . $b['p']) ?> · <?= h($sisa) ?></p></div>
  <?php if ($default): ?><p class="err">Login dinonaktifkan: ganti <code>admin_password</code> di <code>api/config.php</code> dulu.</p><?php endif; ?>
  <?php if ($fl): ?><p class="err"><?= h($fl) ?></p><?php endif; ?>
  <input type="hidden" name="act" value="login"><?= csrf_field() ?>
  <label>Password<input type="password" name="pw" required autofocus autocomplete="current-password" maxlength="200"></label>
  <button>Masuk</button>
</form></body></html>
<?php exit;
}

function page_start(string $title, string $active): void
{
    $fl = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); ?>
<?php $b = brand(); [$tgl, $sisa] = brand_tgl(); ?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= h($title) ?> · Admin <?= h($b['w'] . ' & ' . $b['p']) ?></title><link rel="icon" type="image/png" sizes="32x32" href="../assets/icon-32.png"><link rel="apple-touch-icon" href="../assets/icon-180.png"><meta name="theme-color" content="#1d3461"><?= FONT_HIAS ?><link rel="stylesheet" href="admin.css?v=<?= aset_v('admin.css') ?>"></head>
<body>
<header><div class="hd-l"><span class="mono sm" aria-hidden="true"><?= h(mb_substr($b['w'], 0, 1)) ?><i>&amp;</i><?= h(mb_substr($b['p'], 0, 1)) ?></span><div><h1><?= h($title) ?></h1><span class="muted"><?= h($b['w'] . ' & ' . $b['p']) ?> · Admin undangan</span></div></div>
  <div class="row"><a class="btn ghost" href="../" target="_blank" rel="noopener">Lihat undangan ↗</a>
  <form method="post"><input type="hidden" name="act" value="logout"><?= csrf_field() ?><button class="ghost">Keluar</button></form></div></header>
<nav><div class="pasangan"><div class="pp"><img src="../<?= h($b['fw']) ?>" alt=""><img src="../<?= h($b['fp']) ?>" alt=""></div>
  <b><?= h($b['w']) ?> &amp; <?= h($b['p']) ?></b><span><?= h($tgl) ?></span><em><?= h($sisa) ?></em></div><?php foreach (MENU as $href => $label): ?><a href="<?= h($href) ?>" class="<?= $href === $active ? 'on' : '' ?>"><?= h($label) ?></a><?php endforeach; ?></nav>
<main>
<?php if ($fl): ?><p class="ok"><?= h($fl) ?></p><?php endif;
}

function page_end(): void { echo "</main></body></html>"; }

function db_fail(Throwable $e): void
{
    error_log('[admin] ' . $e->getMessage());
    exit('Gagal terhubung ke database. Periksa api/config.php dan pastikan database.sql sudah dijalankan.');
}
