<?php
/**
 * Migrasi lewat terminal.
 *   php migrasi/migrate.php                    buat tabel + kolom + isi seed.json + daftarkan foto + thumbnail
 *   php migrasi/migrate.php --timpa            sama, tapi isi undangan & data galeri di seed menimpa yang ada
 *   php migrasi/migrate.php import data.json   isi dari file lain (mis. hasil export berisi tamu)
 *   php migrasi/migrate.php export > seed.json             ekspor isi undangan + galeri
 *   php migrasi/migrate.php export --tamu --ucapan > data.json   ikut tamu & ucapan (DATA PRIBADI, jangan di-commit)
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan lewat terminal.'); }
require __DIR__ . '/lib.php';
@ini_set('memory_limit', '768M');

$arg = array_slice($argv, 1);
$opsi = array_filter($arg, fn($a) => str_starts_with($a, '--'));
$pos = array_values(array_diff($arg, $opsi));
$cmd = $pos[0] ?? 'jalan';

try {
    if ($cmd === 'export') {
        echo json_encode(mg_export(in_array('--tamu', $opsi, true), in_array('--ucapan', $opsi, true)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
        exit(0);
    }
    $seed = $cmd === 'import' ? ($pos[1] ?? '') : MG_SEED;
    if ($cmd === 'import' && !is_file($seed)) { fwrite(STDERR, "File tidak ditemukan: $seed\n"); exit(1); }
    echo "Migrasi database " . (config()['db_name'] ?? '') . "\n";
    $log = mg_jalan(in_array('--timpa', $opsi, true), $seed);
    foreach ($log as $l) echo "  $l\n";
    $gagal = count(array_filter($log, fn($l) => str_starts_with($l, '✗')));
    echo $gagal ? "Selesai dengan $gagal kesalahan.\n" : "Selesai.\n";
    exit($gagal ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Gagal: ' . $e->getMessage() . "\n"); exit(1);
}
