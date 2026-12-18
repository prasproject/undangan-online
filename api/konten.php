<?php
/** GET api/konten.php -> seluruh isi undangan (mempelai, acara, rekening, kisah, galeri, dll) untuk index.html */
declare(strict_types=1);
require __DIR__ . '/db.php';

try {
    $k = konten_all();
    unset($k['pesan']); // template pesan WA hanya untuk admin
    try { $rows = db()->query('SELECT file, judul, sampul FROM galeri ORDER BY urut, id')->fetchAll(); }
    catch (PDOException $e) { $rows = db()->query('SELECT file, judul, 0 AS sampul FROM galeri ORDER BY urut, id')->fetchAll(); }
    $k['galeri'] = array_map(fn($r) => ['src' => 'uploads/' . $r['file'], 'judul' => $r['judul'], 'sampul' => (bool)$r['sampul'],
        'thumb' => (is_file(UPLOAD_DIR . '/thumb/' . $r['file']) || buat_thumb($r['file'])) ? 'uploads/thumb/' . $r['file'] : 'uploads/' . $r['file']], $rows);
    header('Cache-Control: no-cache');
    json_out(['ok' => true, 'data' => $k]);
} catch (Throwable $e) {
    error_log('[konten] ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Server sedang bermasalah.'], 500);
}
