<?php
/** Admin · Migrasi: jalankan migrasi database, ekspor & impor data (untuk hosting tanpa terminal). */
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require_admin();
require __DIR__ . '/../migrasi/lib.php';
@ini_set('memory_limit', '768M'); @set_time_limit(300);

$log = $_SESSION['mg_log'] ?? null; unset($_SESSION['mg_log']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['act'] ?? '';
    if ($act === 'jalan') {
        try { $_SESSION['mg_log'] = mg_jalan(!empty($_POST['timpa'])); } catch (Throwable $e) { $_SESSION['mg_log'] = ['✗ ' . $e->getMessage()]; }
        redirect('migrasi.php');
    }
    if ($act === 'export') {
        $tamu = !empty($_POST['tamu']); $ucapan = !empty($_POST['ucapan']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . (($tamu || $ucapan) ? 'data-undangan-PRIBADI' : 'seed') . '-' . date('Ymd-His') . '.json"');
        echo json_encode(mg_export($tamu, $ucapan), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($act === 'import') {
        $f = $_FILES['data'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 20 * 1024 * 1024) { flash('Pilih file JSON hasil ekspor (maks 20 MB).'); redirect('migrasi.php'); }
        if (!is_array(json_decode((string)file_get_contents($f['tmp_name']), true))) { flash('File bukan JSON ekspor yang valid.'); redirect('migrasi.php'); }
        try { $_SESSION['mg_log'] = array_map(fn($l) => "✓ $l", mg_seed($f['tmp_name'], !empty($_POST['timpa']))); } catch (Throwable $e) { $_SESSION['mg_log'] = ['✗ ' . $e->getMessage()]; }
        redirect('migrasi.php');
    }
}

page_start('Migrasi Data', 'migrasi.php');
?>
<?php if ($log): ?>
<section class="panel"><h2>Hasil</h2><ul class="mg-log"><?php foreach ($log as $l): ?><li class="<?= str_starts_with($l, '✗') ? 'bad' : 'ok' ?>"><?= h($l) ?></li><?php endforeach; ?></ul></section>
<?php endif; ?>

<section class="panel">
  <h2>Jalankan migrasi</h2>
  <p class="hint">Membuat semua tabel, menambah kolom baru, mengisi isi undangan & galeri dari <code>migrasi/seed.json</code>, mendaftarkan foto di <code>uploads/</code> yang belum ada, dan membuat thumbnail. Aman diulang: data yang sudah ada tidak digandakan.</p>
  <form method="post" class="row"><input type="hidden" name="act" value="jalan"><?= csrf_field() ?>
    <label class="chk"><input type="checkbox" name="timpa" value="1"> Timpa isi undangan & data galeri dengan isi seed</label>
    <button class="primary">Jalankan migrasi</button></form>
</section>

<div class="cols">
<section class="panel">
  <h2>Ekspor data</h2>
  <p class="hint">Unduh isi undangan + data galeri sebagai file JSON, untuk dipindah ke server lain atau disimpan sebagai <code>migrasi/seed.json</code>.</p>
  <form method="post" class="stack"><input type="hidden" name="act" value="export"><?= csrf_field() ?>
    <label class="chk"><input type="checkbox" name="tamu" value="1"> Sertakan daftar tamu (nama & nomor WA)</label>
    <label class="chk"><input type="checkbox" name="ucapan" value="1"> Sertakan ucapan & RSVP</label>
    <p class="small">Tamu & ucapan berisi data pribadi: jangan dimasukkan ke GitHub.</p>
    <div><button class="ghost">Unduh JSON</button></div></form>
</section>
<section class="panel">
  <h2>Impor data</h2>
  <p class="hint">Isi database dari file JSON hasil ekspor. Data yang sudah ada dilewati (tamu dicocokkan dari nama + nomor).</p>
  <form method="post" enctype="multipart/form-data" class="stack"><input type="hidden" name="act" value="import"><?= csrf_field() ?>
    <input type="file" name="data" accept="application/json,.json" required>
    <label class="chk"><input type="checkbox" name="timpa" value="1"> Timpa isi undangan & data galeri yang sudah ada</label>
    <div><button class="primary">Impor</button></div></form>
</section>
</div>
<script src="admin.js?v=<?= aset_v('admin.js') ?>"></script>
<?php page_end();
