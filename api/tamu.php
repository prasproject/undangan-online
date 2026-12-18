<?php
/** GET api/tamu.php?u=kode -> {ok, nama}: nama tamu untuk sampul undangan dari link pribadi */
declare(strict_types=1);
require __DIR__ . '/db.php';

$u = (string)($_GET['u'] ?? '');
if (!preg_match('/^[a-z0-9]{6,12}$/', $u)) json_out(['ok' => false], 404);
try {
    $s = db()->prepare('SELECT nama FROM tamu WHERE kode=? LIMIT 1');
    $s->execute([$u]);
    $n = $s->fetchColumn();
    header('Cache-Control: private, max-age=300');
    $n === false ? json_out(['ok' => false], 404) : json_out(['ok' => true, 'nama' => (string)$n]);
} catch (Throwable $e) {
    error_log('[tamu] ' . $e->getMessage());
    json_out(['ok' => false], 500);
}
