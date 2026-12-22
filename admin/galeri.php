<?php
/** Admin · Galeri foto: unggah, beri judul, atur urutan, hapus */
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require_admin();



try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // unggahan melebihi post_max_size membuat $_POST kosong
        if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('Total ukuran foto terlalu besar untuk server. Unggah lebih sedikit sekaligus.'); redirect('galeri.php'); }
        check_csrf();
        $act = $_POST['act'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($act === 'upload') {
            $f = $_FILES['foto'] ?? null; $ok = 0; $err = [];
            $urut = (int)db()->query('SELECT COALESCE(MAX(urut),0) FROM galeri')->fetchColumn();
            $judul = s1($_POST['judul'] ?? '', 80);
            foreach ((array)($f['tmp_name'] ?? []) as $i => $tmp) {
                $nm = $f['name'][$i] ?? 'foto';
                try {
                    if (($f['error'][$i] ?? 1) !== UPLOAD_ERR_OK) throw new RuntimeException('gagal diunggah');
                    if ($f['size'][$i] > MAX_BYTES) throw new RuntimeException('lebih dari 30 MB');
                    if (!is_uploaded_file($tmp)) throw new RuntimeException('file tidak valid');
                    $file = simpan_foto($tmp);
                    buat_thumb($file);
                    db()->prepare('INSERT INTO galeri (file, judul, urut) VALUES (?,?,?)')->execute([$file, $judul, ++$urut]);
                    $ok++;
                } catch (Throwable $x) { $err[] = s1($nm, 40) . ': ' . $x->getMessage(); }
            }
            flash(($ok ? "$ok foto diunggah. " : '') . ($err ? 'Gagal — ' . implode('; ', $err) : ''));
        }
        if ($act === 'save' && $id) {
            db()->prepare('UPDATE galeri SET judul=?, urut=? WHERE id=?')->execute([s1($_POST['judul'] ?? '', 80), (int)($_POST['urut'] ?? 0), $id]);
            flash('Foto diperbarui.');
        }
        if ($act === 'sampul' && $id) {
            db()->prepare('UPDATE galeri SET sampul=1-sampul WHERE id=?')->execute([$id]);
            flash('Foto sampul diperbarui.');
        }
        if ($act === 'delete' && $id) {
            $s = db()->prepare('SELECT file FROM galeri WHERE id=?'); $s->execute([$id]);
            $file = basename((string)$s->fetchColumn());
            db()->prepare('DELETE FROM galeri WHERE id=?')->execute([$id]);
            if ($file !== '' && is_file(UPLOAD_DIR . '/' . $file)) unlink(UPLOAD_DIR . '/' . $file);
            if ($file !== '' && is_file(UPLOAD_DIR . '/thumb/' . $file)) unlink(UPLOAD_DIR . '/thumb/' . $file);
            flash('Foto dihapus.');
        }
        redirect('galeri.php');
    }
    migrasi_db();
    $rows = db()->query('SELECT * FROM galeri ORDER BY urut, id')->fetchAll();
} catch (Throwable $e) { db_fail($e); }

page_start('Galeri', 'galeri.php');
?>
<section class="panel">
  <h2>Unggah foto</h2>
  <form method="post" enctype="multipart/form-data" class="grid">
    <input type="hidden" name="act" value="upload"><?= csrf_field() ?>
    <label class="full">Foto (JPG, PNG, WEBP · maks 30 MB per foto · boleh pilih banyak)<input type="file" name="foto[]" accept="image/jpeg,image/png,image/webp" multiple required></label>
    <label>Judul (opsional, untuk semua foto ini)<input name="judul" maxlength="80"></label>
    <div class="row"><button class="primary">Unggah</button></div>
  </form>
  <p class="muted small">Selama galeri kosong, undangan menampilkan contoh galeri. Foto disimpan apa adanya tanpa kompresi.</p>
</section>

<section class="panel">
  <h2>Foto (<?= count($rows) ?>)</h2>
  <?php if (!$rows): ?><div class="empty"><b>Belum ada foto.</b><span>Unggah foto di atas; selama kosong undangan menampilkan contoh galeri.</span></div><?php endif; ?>
  <div class="gal">
  <?php foreach ($rows as $r): ?>
    <figure>
      <img src="../uploads/<?= h(rawurlencode($r['file'])) ?>" alt="<?= h($r['judul']) ?>" loading="lazy">
      <form method="post" class="stack">
        <input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?= csrf_field() ?>
        <input name="judul" maxlength="80" placeholder="Judul" value="<?= h($r['judul']) ?>">
        <div class="row"><label class="inline">Urutan <input type="number" name="urut" value="<?= (int)$r['urut'] ?>" style="width:80px"></label><button class="ghost sm">Simpan</button></div>
      </form>
      <form method="post"><input type="hidden" name="act" value="sampul"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?= csrf_field() ?><button class="<?= $r['sampul'] ? 'primary' : 'ghost' ?> sm" title="Foto sampul tampil di halaman depan undangan"><?= $r['sampul'] ? '★ Foto sampul' : '☆ Jadikan sampul' ?></button></form>
      <form method="post" data-confirm="Hapus foto ini? Tidak bisa dibatalkan."><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?= csrf_field() ?><button class="danger-t sm">Hapus</button></form>
    </figure>
  <?php endforeach; ?>
  </div>
</section>
<script src="admin.js?v=<?= aset_v('admin.js') ?>"></script>
<?php page_end();
