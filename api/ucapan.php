<?php
/**
 * API ucapan & RSVP (dipanggil dari index.html)
 *   GET  api/ucapan.php                      -> daftar ucapan yang tampil (terbaru dulu)
 *   POST api/ucapan.php {nama,ucapan,hadir,jml,stk}            -> tambah, balas {id, token}
 *   POST api/ucapan.php {id,token,nama,ucapan,hadir,jml,stk}   -> ubah ucapan milik sendiri
 *   POST api/ucapan.php {action:"delete",id,token}             -> hapus ucapan milik sendiri
 */
declare(strict_types=1);
require __DIR__ . '/db.php';

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $rows = db()->query(
            "SELECT id, nama, ucapan, hadir, jml, stiker AS stk, UNIX_TIMESTAMP(created_at)*1000 AS ts
               FROM ucapan WHERE tampil = 1 ORDER BY created_at DESC, id DESC LIMIT 200"
        )->fetchAll();
        foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['jml'] = $r['jml'] . ' orang'; $r['ts'] = (int)$r['ts']; }
        json_out(['ok' => true, 'data' => $rows]);
    }

    if ($method !== 'POST') json_out(['ok' => false, 'error' => 'Metode tidak didukung.'], 405);

    $raw = file_get_contents('php://input') ?: '';
    $in  = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? (json_decode($raw, true) ?: []) : $_POST;

    // honeypot: bot biasanya mengisi semua kolom
    if (!empty($in['web'])) json_out(['ok' => true, 'id' => 0, 'token' => '']);

    $id    = (int)($in['id'] ?? 0);
    $token = (string)($in['token'] ?? '');
    $own   = function () use ($id, $token): bool {
        if ($id <= 0 || strlen($token) !== 48) return false;
        $st = db()->prepare('SELECT edit_token FROM ucapan WHERE id = ?');
        $st->execute([$id]);
        $h = $st->fetchColumn();
        return is_string($h) && hash_equals($h, hash('sha256', $token));
    };

    if (($in['action'] ?? '') === 'delete') {
        if (!$own()) json_out(['ok' => false, 'error' => 'Tidak diizinkan.'], 403);
        db()->prepare('DELETE FROM ucapan WHERE id = ?')->execute([$id]);
        json_out(['ok' => true]);
    }

    [$data, $err] = clean_ucapan($in);
    if ($err) json_out(['ok' => false, 'error' => $err], 422);

    if ($id > 0) {
        if (!$own()) json_out(['ok' => false, 'error' => 'Tidak diizinkan.'], 403);
        db()->prepare('UPDATE ucapan SET nama=?, ucapan=?, hadir=?, jml=?, stiker=? WHERE id=?')
            ->execute([$data['nama'], $data['ucapan'], $data['hadir'], $data['jml'], $data['stiker'], $id]);
        json_out(['ok' => true, 'id' => $id, 'token' => $token]);
    }

    // batas kiriman per IP
    $c  = config();
    $ip = client_ip();
    $st = db()->prepare('SELECT COUNT(*) FROM ucapan WHERE ip = ? AND created_at > (NOW() - INTERVAL ? SECOND)');
    $st->execute([$ip, (int)$c['rate_window']]);
    if ((int)$st->fetchColumn() >= (int)$c['rate_limit']) {
        json_out(['ok' => false, 'error' => 'Terlalu banyak kiriman. Coba lagi beberapa menit lagi.'], 429);
    }

    $token = bin2hex(random_bytes(24));
    db()->prepare('INSERT INTO ucapan (nama, ucapan, hadir, jml, stiker, edit_token, ip) VALUES (?,?,?,?,?,?,?)')
        ->execute([$data['nama'], $data['ucapan'], $data['hadir'], $data['jml'], $data['stiker'], hash('sha256', $token), $ip]);
    json_out(['ok' => true, 'id' => (int)db()->lastInsertId(), 'token' => $token], 201);
} catch (Throwable $e) {
    error_log('[ucapan] ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Server sedang bermasalah.'], 500);
}
