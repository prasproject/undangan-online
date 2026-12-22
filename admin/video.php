<?php
/** Admin · Video: video yang bisa diputar tamu setelah misi selesai (tambah, ubah, aktif/nonaktif, urutan, hapus). */
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require_admin();

/** Hapus file hanya bila milik folder uploads (aset bawaan di video/ & assets/ tidak pernah dihapus). */
function hapus_unggahan(string $rel): void
{
    if (!preg_match('~^uploads/(video/)?[a-f0-9]{24}\.(mp4|webm|jpg|png|webp)$~', $rel)) return;
    $f = __DIR__ . '/../' . $rel;
    if (is_file($f)) unlink($f);
    $t = UPLOAD_DIR . '/thumb/' . basename($rel);
    if (is_file($t)) unlink($t);
}
function poster_baru(): ?string
{
    $p = $_FILES['poster'] ?? null;
    if (!$p || $p['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($p['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($p['tmp_name'])) throw new RuntimeException('Poster gagal diunggah.');
    if ($p['size'] > MAX_BYTES) throw new RuntimeException('Poster lebih dari 30 MB.');
    // poster disimpan di uploads/video/ supaya tidak ikut terdaftar sebagai foto galeri saat migrasi
    $f = simpan_foto($p['tmp_name']);
    if (!is_dir(UPLOAD_DIR . '/video')) mkdir(UPLOAD_DIR . '/video', 0755, true);
    rename(UPLOAD_DIR . '/' . $f, UPLOAD_DIR . '/video/' . $f);
    return 'uploads/video/' . $f;
}

try {
    $list = array_values(array_filter((array)(konten_get('video') ?? []), 'is_array'));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('Video terlalu besar untuk batas upload server (upload_max_filesize / post_max_size). Kecilkan videonya atau naikkan batas di hosting.'); redirect('video.php'); }
        check_csrf();
        $act = $_POST['act'] ?? '';
        $i = (int)($_POST['i'] ?? -1);
        $ada = isset($list[$i]);
        try {
            if ($act === 'tambah') {
                $v = $_FILES['video'] ?? null;
                if (!$v || $v['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($v['tmp_name'])) throw new RuntimeException('Pilih file video dulu' . ($v && in_array($v['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (file melebihi batas upload server)' : '') . '.');
                if ($v['size'] > VIDEO_MAX) throw new RuntimeException('Video lebih dari 100 MB.');
                $src = simpan_video($v['tmp_name']);
                $list[] = ['judul' => s1($_POST['judul'] ?? '', 60) ?: 'Video kami', 'src' => $src, 'poster' => poster_baru() ?? '', 'aktif' => true];
                konten_set('video', $list); flash('Video ditambahkan.');
            }
            if ($act === 'simpan' && $ada) {
                $list[$i]['judul'] = s1($_POST['judul'] ?? '', 60) ?: 'Video kami';
                if ($pb = poster_baru()) { hapus_unggahan((string)($list[$i]['poster'] ?? '')); $list[$i]['poster'] = $pb; }
                konten_set('video', $list); flash('Video diperbarui.');
            }
            if ($act === 'aktif' && $ada) { $list[$i]['aktif'] = empty($list[$i]['aktif']); konten_set('video', $list); flash($list[$i]['aktif'] ? 'Video ditampilkan.' : 'Video disembunyikan.'); }
            if (($act === 'naik' || $act === 'turun') && $ada) {
                $j = $act === 'naik' ? $i - 1 : $i + 1;
                if (isset($list[$j])) { [$list[$i], $list[$j]] = [$list[$j], $list[$i]]; konten_set('video', $list); }
            }
            if ($act === 'hapus' && $ada) {
                hapus_unggahan((string)$list[$i]['src']); hapus_unggahan((string)($list[$i]['poster'] ?? ''));
                array_splice($list, $i, 1); konten_set('video', $list); flash('Video dihapus.');
            }
        } catch (Throwable $x) { flash('Gagal: ' . $x->getMessage()); }
        redirect('video.php');
    }
} catch (Throwable $e) { db_fail($e); }

$batas = ini_get('upload_max_filesize');
page_start('Video', 'video.php');
?>
<section class="panel">
  <h2>Tambah video</h2>
  <p class="hint">Video muncul di popup <b>Misi selesai · Sigaraning Nyawa</b>. Tamu menekan tombol putar, lalu video tampil layar penuh dan musik latar dijeda sampai video selesai.</p>
  <form method="post" enctype="multipart/form-data" class="grid">
    <input type="hidden" name="act" value="tambah"><?= csrf_field() ?>
    <label>Judul tombol<input name="judul" maxlength="60" placeholder="Putar video kami"></label>
    <label>File video (MP4/WEBM · batas upload server <?= h((string)$batas) ?>)<input type="file" name="video" accept="video/mp4,video/webm" required></label>
    <label>Poster / gambar sampul (opsional)<input type="file" name="poster" accept="image/jpeg,image/png,image/webp"></label>
    <div class="row"><button class="primary">Tambah video</button></div>
  </form>
  <p class="small">Tips: kompres ke MP4 720p (H.264) supaya ringan dibuka di HP. Tanpa poster, tombol tampil gelap dengan ikon ▶.</p>
</section>

<section class="panel">
  <h2>Daftar video (<?= count($list) ?>)</h2>
  <?php if (!$list): ?><div class="empty"><b>Belum ada video.</b><span>Popup misi selesai tampil tanpa tombol video.</span></div><?php endif; ?>
  <div class="vid-list">
  <?php foreach ($list as $i => $v): $poster = (string)($v['poster'] ?? ''); ?>
    <div class="vid <?= empty($v['aktif']) ? 'off' : '' ?>">
      <video src="../<?= h((string)$v['src']) ?>"<?= $poster ? ' poster="../' . h($poster) . '"' : '' ?> controls preload="metadata" playsinline></video>
      <div class="vid-b">
        <form method="post" enctype="multipart/form-data" class="stack">
          <input type="hidden" name="act" value="simpan"><input type="hidden" name="i" value="<?= $i ?>"><?= csrf_field() ?>
          <label>Judul tombol<input name="judul" maxlength="60" value="<?= h((string)($v['judul'] ?? '')) ?>"></label>
          <label>Ganti poster<input type="file" name="poster" accept="image/jpeg,image/png,image/webp"></label>
          <div><button class="ghost sm">Simpan</button></div>
        </form>
        <div class="row">
          <form method="post"><input type="hidden" name="act" value="aktif"><input type="hidden" name="i" value="<?= $i ?>"><?= csrf_field() ?><button class="sm <?= empty($v['aktif']) ? '' : 'primary' ?>"><?= empty($v['aktif']) ? '○ Disembunyikan' : '● Tampil' ?></button></form>
          <?php if ($i > 0): ?><form method="post"><input type="hidden" name="act" value="naik"><input type="hidden" name="i" value="<?= $i ?>"><?= csrf_field() ?><button class="sm" aria-label="Naikkan">↑</button></form><?php endif; ?>
          <?php if ($i < count($list) - 1): ?><form method="post"><input type="hidden" name="act" value="turun"><input type="hidden" name="i" value="<?= $i ?>"><?= csrf_field() ?><button class="sm" aria-label="Turunkan">↓</button></form><?php endif; ?>
          <form method="post" data-confirm="Hapus video “<?= h((string)($v['judul'] ?? '')) ?>”?"><input type="hidden" name="act" value="hapus"><input type="hidden" name="i" value="<?= $i ?>"><?= csrf_field() ?><button class="danger-t sm">Hapus</button></form>
        </div>
        <p class="small muted"><?= h((string)$v['src']) ?></p>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</section>
<script src="admin.js?v=<?= aset_v('admin.js') ?>"></script>
<?php page_end();
