<?php
/** Admin · Ucapan & RSVP (CRUD) */
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require_admin();

$act = $_POST['act'] ?? $_GET['act'] ?? '';
$back = './' . (isset($_GET['q']) ? '?q=' . urlencode((string)$_GET['q']) : '');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $id = (int)($_POST['id'] ?? 0);
        if ($act === 'save') {
            [$d, $err] = clean_ucapan($_POST);
            if ($err) { flash($err); redirect($back); }
            $tampil = isset($_POST['tampil']) ? 1 : 0;
            if ($id > 0) {
                db()->prepare('UPDATE ucapan SET nama=?, ucapan=?, hadir=?, jml=?, stiker=?, tampil=? WHERE id=?')
                    ->execute([$d['nama'], $d['ucapan'], $d['hadir'], $d['jml'], $d['stiker'], $tampil, $id]);
                flash('Ucapan #' . $id . ' diperbarui.');
            } else {
                db()->prepare('INSERT INTO ucapan (nama, ucapan, hadir, jml, stiker, tampil) VALUES (?,?,?,?,?,?)')
                    ->execute([$d['nama'], $d['ucapan'], $d['hadir'], $d['jml'], $d['stiker'], $tampil]);
                flash('Ucapan baru ditambahkan.');
            }
        }
        if ($act === 'toggle') { db()->prepare('UPDATE ucapan SET tampil = 1 - tampil WHERE id=?')->execute([$id]); flash('Status tampil diubah.'); }
        if ($act === 'delete') { db()->prepare('DELETE FROM ucapan WHERE id=?')->execute([$id]); flash('Ucapan #' . $id . ' dihapus.'); }
        redirect($back);
    }

    if ($act === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ucapan-rsvp-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
        fputcsv($out, ['ID', 'Nama', 'Ucapan', 'Kehadiran', 'Jumlah', 'Stiker', 'Tampil', 'Dikirim']);
        foreach (db()->query('SELECT id,nama,ucapan,hadir,jml,stiker,tampil,created_at FROM ucapan ORDER BY created_at DESC') as $r) {
            $r = array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r); // cegah formula injection
            fputcsv($out, array_values($r));
        }
        exit;
    }

    $q = trim((string)($_GET['q'] ?? ''));
    $where = ''; $args = [];
    if ($q !== '') { $where = 'WHERE nama LIKE ? OR ucapan LIKE ?'; $args = ["%$q%", "%$q%"]; }
    $st = db()->prepare("SELECT * FROM ucapan $where ORDER BY created_at DESC, id DESC LIMIT 500");
    $st->execute($args);
    $rows = $st->fetchAll();
    $sum = db()->query("SELECT COUNT(*) total, SUM(hadir='Hadir') hadir, SUM(hadir='Tidak Hadir') tidak,
                               COALESCE(SUM(CASE WHEN hadir='Hadir' THEN jml END),0) orang, SUM(tampil=0) sembunyi FROM ucapan")->fetch();
    $edit = null;
    if (isset($_GET['edit'])) { $s = db()->prepare('SELECT * FROM ucapan WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch() ?: null; }
} catch (Throwable $e) { db_fail($e); }

$e = $edit ?? ['id' => 0, 'nama' => '', 'ucapan' => '', 'hadir' => 'Hadir', 'jml' => 1, 'stiker' => '💐', 'tampil' => 1];
page_start('Ucapan & RSVP', 'index.php');
?>
<p class="summary">
  <span><b class="num"><?= (int)$sum['total'] ?></b> ucapan</span>
  <span><b class="num ok-t"><?= (int)$sum['hadir'] ?></b> akan hadir</span>
  <span><b class="num"><?= (int)$sum['orang'] ?></b> perkiraan orang</span>
  <span><b class="num"><?= (int)$sum['tidak'] ?></b> tidak hadir</span>
  <?php if ((int)$sum['sembunyi']): ?><span class="muted"><?= (int)$sum['sembunyi'] ?> disembunyikan</span><?php endif; ?>
</p>

<section class="panel" id="form">
  <h2><?= $e['id'] ? 'Ubah ucapan #' . (int)$e['id'] : 'Tambah ucapan' ?></h2>
  <form method="post" class="grid">
    <input type="hidden" name="act" value="save"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
    <label>Nama<input name="nama" maxlength="40" required value="<?= h($e['nama']) ?>"></label>
    <label>Kehadiran<select name="hadir"><?php foreach (HADIR as $o): ?><option <?= $o === $e['hadir'] ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></label>
    <label>Jumlah<select name="jml"><?php foreach ([1, 2] as $o): ?><option value="<?= $o ?>" <?= $o == $e['jml'] ? 'selected' : '' ?>><?= $o ?> orang</option><?php endforeach; ?></select></label>
    <label>Stiker<select name="stiker"><?php foreach (STIKER as $o): ?><option <?= $o === $e['stiker'] ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select></label>
    <label class="full">Ucapan<textarea name="ucapan" rows="3" maxlength="400" required><?= h($e['ucapan']) ?></textarea></label>
    <label class="chk"><input type="checkbox" name="tampil" <?= $e['tampil'] ? 'checked' : '' ?>> Tampilkan di undangan</label>
    <div class="row full"><button class="primary"><?= $e['id'] ? 'Simpan perubahan' : 'Tambah' ?></button><?php if ($e['id']): ?><a class="btn ghost" href="./">Batal</a><?php endif; ?></div>
  </form>
</section>

<section class="panel">
  <div class="row between">
    <form class="row grow" method="get"><input name="q" placeholder="Cari nama / isi ucapan" value="<?= h($q) ?>"><button class="ghost">Cari</button><?php if ($q !== ''): ?><a class="btn ghost" href="./">Reset</a><?php endif; ?></form>
    <a class="btn ghost" href="?act=csv">Ekspor CSV</a>
  </div>
  <div class="tbl"><table>
    <thead><tr><th>#</th><th>Nama</th><th>Ucapan</th><th>RSVP</th><th>Dikirim</th><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="6"><div class="empty"><b><?= $q !== '' ? 'Tidak ada ucapan yang cocok.' : 'Belum ada ucapan.' ?></b><span>Ucapan tamu dari halaman RSVP muncul di sini.</span></div></td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr class="<?= $r['tampil'] ? '' : 'hid' ?>">
        <td><?= (int)$r['id'] ?></td>
        <td><?= h($r['stiker']) ?> <b><?= h($r['nama']) ?></b><?= $r['tampil'] ? '' : ' <small class="tag">disembunyikan</small>' ?></td>
        <td class="msg"><?= nl2br(h($r['ucapan'])) ?></td>
        <td><?= h($r['hadir']) ?><?= $r['hadir'] === 'Hadir' ? ' · ' . (int)$r['jml'] . ' org' : '' ?></td>
        <td class="muted"><?= h(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
        <td class="act">
          <a class="btn ghost sm" href="?edit=<?= (int)$r['id'] ?>#form">Ubah</a>
          <form method="post"><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?= csrf_field() ?><button class="ghost sm"><?= $r['tampil'] ? 'Sembunyikan' : 'Tampilkan' ?></button></form>
          <form method="post" data-confirm="Hapus ucapan dari <?= h($r['nama']) ?>? Tidak bisa dibatalkan."><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?= csrf_field() ?><button class="danger sm">Hapus</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<script src="admin.js?v=<?= aset_v('admin.js') ?>"></script>
<?php page_end();
