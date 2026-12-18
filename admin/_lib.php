<?php
/** Bagian bersama semua halaman admin: sesi, login, CSRF, menu & tampilan. */
declare(strict_types=1);
require __DIR__ . '/../api/db.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
// /admin tanpa garis miring akhir membuat admin.css & link relatif salah alamat: arahkan ke /admin/
$__p = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
if ($__p !== '' && !str_ends_with($__p, '/') && !str_ends_with($__p, '.php')) {
    $__q = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
    header('Location: ' . $__p . '/' . ($__q ? '?' . $__q : ''), true, 301); exit;
}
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
];

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function check_csrf(): void
{
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Token formulir kedaluwarsa, muat ulang halaman.'); }
}
function flash(string $m): void { $_SESSION['flash'] = $m; }
function redirect(string $to): void { header('Location: ' . $to); exit; }

/** Wajib login. Menangani form login & logout di halaman mana pun. */
function require_admin(): void
{
    try { $cfg = config(); } catch (Throwable $e) { exit(h($e->getMessage())); }
    $default = ($cfg['admin_password'] ?? '') === '' || $cfg['admin_password'] === 'GANTI-PASSWORD-INI';
    $act = $_POST['act'] ?? '';

    if ($act === 'login') {
        check_csrf();
        if (!$default && hash_equals((string)$cfg['admin_password'], (string)($_POST['pw'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
        } else { sleep(1); flash('Password salah.'); }
        redirect($_SERVER['REQUEST_URI']);
    }
    if ($act === 'logout') { check_csrf(); $_SESSION = []; session_destroy(); redirect('./'); }
    if (!empty($_SESSION['admin'])) return;

    $fl = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); ?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admin · Tata & Amos</title><link rel="stylesheet" href="admin.css"></head>
<body class="login"><form method="post" class="card">
  <h1>Admin Undangan</h1><p class="muted">Tata &amp; Amos</p>
  <?php if ($default): ?><p class="err">Login dinonaktifkan: ganti <code>admin_password</code> di <code>api/config.php</code> dulu.</p><?php endif; ?>
  <?php if ($fl): ?><p class="err"><?= h($fl) ?></p><?php endif; ?>
  <input type="hidden" name="act" value="login"><?= csrf_field() ?>
  <label>Password<input type="password" name="pw" required autofocus></label>
  <button>Masuk</button>
</form></body></html>
<?php exit;
}

function page_start(string $title, string $active): void
{
    $fl = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); ?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= h($title) ?> · Admin Tata & Amos</title><link rel="stylesheet" href="admin.css"></head>
<body>
<header><div><h1><?= h($title) ?></h1><span class="muted">Tata &amp; Amos · Admin undangan</span></div>
  <div class="row"><a class="btn ghost" href="../" target="_blank" rel="noopener">Lihat undangan ↗</a>
  <form method="post"><input type="hidden" name="act" value="logout"><?= csrf_field() ?><button class="ghost">Keluar</button></form></div></header>
<nav><?php foreach (MENU as $href => $label): ?><a href="<?= h($href) ?>" class="<?= $href === $active ? 'on' : '' ?>"><?= h($label) ?></a><?php endforeach; ?></nav>
<main>
<?php if ($fl): ?><p class="ok"><?= h($fl) ?></p><?php endif;
}

function page_end(): void { echo "</main></body></html>"; }

function db_fail(Throwable $e): void
{
    error_log('[admin] ' . $e->getMessage());
    exit('Gagal terhubung ke database. Periksa api/config.php dan pastikan database.sql sudah dijalankan.');
}
