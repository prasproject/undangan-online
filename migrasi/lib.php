<?php
/**
 * Migrasi database undangan: buat tabel, tambah kolom baru, isi data awal (seed), daftarkan foto, buat thumbnail.
 * Aman dijalankan berulang kali (idempoten): data yang sudah ada tidak digandakan / ditimpa.
 * Dipakai oleh migrasi/migrate.php (terminal) dan admin/migrasi.php (tombol di admin).
 */
declare(strict_types=1);
require_once __DIR__ . '/../api/db.php';
require_once __DIR__ . '/../api/fonnte.php';

const MG_SEED = __DIR__ . '/seed.json';

/** 1. Buat semua tabel dari database.sql (CREATE TABLE IF NOT EXISTS). */
function mg_tabel(): array
{
    $sql = (string)file_get_contents(__DIR__ . '/../database.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $log = [];
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) {
        db()->exec($q);
        if (preg_match('/CREATE TABLE IF NOT EXISTS\s+`?(\w+)/i', $q, $m)) $log[] = "tabel {$m[1]} siap";
    }
    return $log;
}

/** 2. Tambah kolom yang belum ada di database versi lama. */
function mg_kolom(): array
{
    $tambah = [
        'tamu'   => ['kirim_via' => "VARCHAR(10) NOT NULL DEFAULT ''", 'kirim_info' => "VARCHAR(160) NOT NULL DEFAULT ''", 'kirim_at' => 'DATETIME NULL', 'kode' => 'VARCHAR(12) NULL'],
        'galeri' => ['sampul' => 'TINYINT(1) NOT NULL DEFAULT 0'],
    ];
    $log = [];
    foreach ($tambah as $t => $cols) {
        $ada = array_column(db()->query("SHOW COLUMNS FROM `$t`")->fetchAll(), 'Field');
        foreach ($cols as $c => $def) if (!in_array($c, $ada, true)) { db()->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def"); $log[] = "kolom $t.$c ditambahkan"; }
    }
    $idx = array_column(db()->query('SHOW INDEX FROM tamu')->fetchAll(), 'Key_name');
    if (!in_array('uk_kode', $idx, true)) { db()->exec('ALTER TABLE tamu ADD UNIQUE KEY uk_kode (kode)'); $log[] = 'indeks tamu.kode ditambahkan'; }
    $len = (int)db()->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tamu' AND COLUMN_NAME = 'nama'")->fetchColumn();
    if ($len && $len < 120) { db()->exec('ALTER TABLE tamu MODIFY nama VARCHAR(120) NOT NULL'); $log[] = 'kolom tamu.nama diperlebar ke 120 huruf'; }
    isi_kode_tamu();
    return $log ?: ['struktur kolom sudah terbaru'];
}

/** 3. Isi data dari file seed JSON. $timpa = true menimpa isi undangan yang sudah ada. */
function mg_seed(string $file = MG_SEED, bool $timpa = false): array
{
    if (!is_file($file)) return ['seed dilewati: file ' . basename($file) . ' tidak ada'];
    $d = json_decode((string)file_get_contents($file), true);
    if (!is_array($d)) return ['seed gagal: isi JSON tidak valid'];
    $log = [];
    // isi undangan (tabel pengaturan) — hanya kunci konten, rahasia tidak pernah lewat seed
    $n = 0;
    foreach ((array)($d['pengaturan'] ?? []) as $k => $v) {
        if (!in_array($k, KONTEN_KEYS, true)) continue;
        $s = db()->prepare('SELECT 1 FROM pengaturan WHERE k = ?'); $s->execute([$k]);
        if ($s->fetchColumn() && !$timpa) continue;
        konten_set($k, $v); $n++;
    }
    if (isset($d['pengaturan'])) $log[] = "isi undangan: $n bagian diisi" . ($timpa ? ' (menimpa)' : '');
    // galeri — hanya foto yang filenya ada di uploads/ dan belum terdaftar
    $n = 0; $hilang = 0;
    $cek = db()->prepare('SELECT id FROM galeri WHERE file = ?');
    $ins = db()->prepare('INSERT INTO galeri (file, judul, urut, sampul) VALUES (?,?,?,?)');
    $upd = db()->prepare('UPDATE galeri SET judul = ?, urut = ?, sampul = ? WHERE id = ?');
    foreach ((array)($d['galeri'] ?? []) as $g) {
        $f = basename((string)($g['file'] ?? ''));
        if ($f === '' || !is_file(UPLOAD_DIR . '/' . $f)) { $hilang++; continue; }
        $cek->execute([$f]); $id = $cek->fetchColumn();
        $row = [s1($g['judul'] ?? '', 80), (int)($g['urut'] ?? 0), !empty($g['sampul']) ? 1 : 0];
        if ($id === false) { $ins->execute([$f, ...$row]); $n++; }
        elseif ($timpa) $upd->execute([...$row, $id]);
    }
    if (isset($d['galeri'])) $log[] = "galeri: $n foto didaftarkan" . ($hilang ? ", $hilang dilewati (file tidak ada di uploads/)" : '');
    // rahasia (mis. token Fonnte) — hanya dari migrasi/rahasia.json yang tidak ikut GitHub; tidak menimpa yang sudah diisi di admin kecuali --timpa
    foreach ((array)($d['rahasia'] ?? []) as $k => $v) {
        if (!in_array($k, RAHASIA_KEYS, true) || !is_string($v) || $v === '') continue;
        if (rahasia_get($k) !== '' && !$timpa) { $log[] = "rahasia $k: sudah ada, dilewati"; continue; }
        rahasia_set($k, $v); $log[] = "rahasia $k: diisi";
    }
    // tamu (opsional, hanya bila ada di file) — duplikat nama+nomor dilewati
    if (!empty($d['tamu'])) {
        $n = 0;
        $cek = db()->prepare('SELECT 1 FROM tamu WHERE nama = ? AND wa = ?');
        $ins = db()->prepare('INSERT INTO tamu (nama, wa, grup, dikirim, kirim_via, kirim_info, kirim_at, kode) VALUES (?,?,?,?,?,?,?,?)');
        foreach ($d['tamu'] as $t) {
            $nama = s1(preg_replace('/[#<>"]/u', '', (string)($t['nama'] ?? '')), 120); $wa = wa_no((string)($t['wa'] ?? ''));
            if ($nama === '') continue;
            $cek->execute([$nama, $wa]); if ($cek->fetchColumn()) continue;
            $kode = preg_match('/^[a-z0-9]{6,12}$/', (string)($t['kode'] ?? '')) ? $t['kode'] : null;
            try { $ins->execute([$nama, $wa, s1($t['grup'] ?? '', 40), !empty($t['dikirim']) ? 1 : 0, s1($t['kirim_via'] ?? '', 10), s1($t['kirim_info'] ?? '', 160), $t['kirim_at'] ?? null, $kode]); }
            catch (PDOException $e) { $ins->execute([$nama, $wa, s1($t['grup'] ?? '', 40), !empty($t['dikirim']) ? 1 : 0, '', '', null, null]); }
            $n++;
        }
        isi_kode_tamu();
        $log[] = "tamu: $n ditambahkan";
    }
    // ucapan (opsional)
    if (!empty($d['ucapan'])) {
        $n = 0;
        $cek = db()->prepare('SELECT 1 FROM ucapan WHERE nama = ? AND ucapan = ?');
        $ins = db()->prepare('INSERT INTO ucapan (nama, ucapan, hadir, jml, stiker, tampil, created_at) VALUES (?,?,?,?,?,?,?)');
        foreach ($d['ucapan'] as $u) {
            $cek->execute([$u['nama'] ?? '', $u['ucapan'] ?? '']); if ($cek->fetchColumn()) continue;
            $ins->execute([s1($u['nama'] ?? '', 40), mb_substr((string)($u['ucapan'] ?? ''), 0, 400), in_array($u['hadir'] ?? '', HADIR, true) ? $u['hadir'] : 'Hadir',
                max(1, min(9, (int)($u['jml'] ?? 1))), s1($u['stiker'] ?? '💐', 16), !empty($u['tampil']) ? 1 : 0, $u['created_at'] ?? date('Y-m-d H:i:s')]);
            $n++;
        }
        $log[] = "ucapan: $n ditambahkan";
    }
    return $log;
}

/** 4. Foto di uploads/ yang belum ada di tabel galeri ikut didaftarkan (judul kosong, urutan paling belakang). */
function mg_scan_uploads(): array
{
    $ada = array_flip(db()->query('SELECT file FROM galeri')->fetchAll(PDO::FETCH_COLUMN));
    $urut = (int)db()->query('SELECT COALESCE(MAX(urut),0) FROM galeri')->fetchColumn();
    $ins = db()->prepare('INSERT INTO galeri (file, judul, urut) VALUES (?,?,?)');
    $n = 0;
    foreach (glob(UPLOAD_DIR . '/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}', GLOB_BRACE) ?: [] as $p) {
        $f = basename($p);
        if (isset($ada[$f]) || !@getimagesize($p)) continue;
        $ins->execute([$f, '', ++$urut]); $n++;
    }
    return ["foto baru di uploads/: $n didaftarkan"];
}

/** 5. Buat thumbnail yang belum ada. */
function mg_thumb(): array
{
    $n = 0; $gagal = 0;
    foreach (db()->query('SELECT file FROM galeri')->fetchAll(PDO::FETCH_COLUMN) as $f) {
        if (is_file(UPLOAD_DIR . '/thumb/' . $f)) continue;
        buat_thumb($f) ? $n++ : $gagal++;
    }
    return ["thumbnail: $n dibuat" . ($gagal ? ", $gagal gagal (cek ekstensi GD)" : '')];
}

/** Jalankan semua langkah. */
/** Seeder tamu: berisi nomor WA, tidak ikut ke GitHub (lihat .gitignore). */
const MG_RAHASIA = __DIR__ . '/rahasia.json';
const MG_TAMU = __DIR__ . '/tamu-pribadi.json';

function mg_jalan(bool $timpa = false, string $seed = MG_SEED): array
{
    try { db()->query('SELECT 1'); }
    catch (Throwable $e) { throw new RuntimeException('Tidak bisa terhubung ke database — cek db_host/db_name/db_user/db_pass di api/config.php (' . $e->getMessage() . ')'); }
    $log = [];
    foreach ([['Tabel', fn() => mg_tabel()], ['Kolom', fn() => mg_kolom()], ['Seed', fn() => mg_seed($seed, $timpa)], ['Seed rahasia', fn() => is_file(MG_RAHASIA) ? mg_seed(MG_RAHASIA, $timpa) : ['seed rahasia: migrasi/rahasia.json tidak ada, dilewati']], ['Seed tamu', fn() => is_file(MG_TAMU) ? mg_seed(MG_TAMU, false) : ['seed tamu: migrasi/tamu-pribadi.json tidak ada, dilewati']], ['Uploads', fn() => mg_scan_uploads()], ['Thumbnail', fn() => mg_thumb()]] as [$nama, $f]) {
        try { foreach ($f() as $l) $log[] = "✓ $l"; }
        catch (Throwable $e) { $log[] = "✗ $nama: " . $e->getMessage(); }
    }
    return $log;
}

/** Ekspor data saat ini menjadi seed (isi undangan + galeri; tamu & ucapan opsional karena berisi data pribadi). */
function mg_export(bool $tamu = false, bool $ucapan = false): array
{
    $d = ['dibuat' => date('c'), 'pengaturan' => [], 'galeri' => []];
    foreach (db()->query('SELECT k, v FROM pengaturan') as $r) if (in_array($r['k'], KONTEN_KEYS, true)) $d['pengaturan'][$r['k']] = json_decode($r['v'], true);
    $d['galeri'] = db()->query('SELECT file, judul, urut, sampul FROM galeri ORDER BY urut, id')->fetchAll();
    foreach ($d['galeri'] as &$g) { $g['urut'] = (int)$g['urut']; $g['sampul'] = (bool)$g['sampul']; } unset($g);
    if ($tamu) $d['tamu'] = db()->query('SELECT nama, wa, grup, dikirim, kirim_via, kirim_info, kirim_at, kode FROM tamu ORDER BY id')->fetchAll();
    if ($ucapan) $d['ucapan'] = db()->query('SELECT nama, ucapan, hadir, jml, stiker, tampil, created_at FROM ucapan ORDER BY id')->fetchAll();
    return $d;
}
