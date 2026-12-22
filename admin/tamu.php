<?php
/** Admin · Daftar tamu: impor CSV/XLSX, link undangan bernama, kirim WhatsApp via Fonnte */
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require __DIR__ . '/../api/fonnte.php';
require_admin();

const MAX_BATCH = 100000; // tanpa batas: jeda pengiriman diatur di browser

function base_url(): string
{
    $u = trim((string)(config()['url_undangan'] ?? ''));
    if ($u !== '') return rtrim($u, '/') . '/';
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');
    return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $dir . '/';
}
function link_tamu(array $t): string { return base_url() . (($t['kode'] ?? '') !== '' ? '?u=' . $t['kode'] : '') . '#' . rawurlencode(str_replace(' ', '_', $t['nama'])); }
function pesan_tamu(array $t, string $tpl): string { return strtr($tpl, ['{nama}' => $t['nama'], '{link}' => link_tamu($t)]); }
function nama_clean(string $s): string { return s1(preg_replace('/[#<>"]/u', '', $s), 120); }

/** Tambah kolom status kirim pada database lama (sebelum fitur Fonnte). */
function migrasi_tamu(): void
{
    $cols = array_column(db()->query('SHOW COLUMNS FROM tamu')->fetchAll(), 'Field');
    $add = ['kirim_via' => "VARCHAR(10) NOT NULL DEFAULT ''", 'kirim_info' => "VARCHAR(160) NOT NULL DEFAULT ''", 'kirim_at' => 'DATETIME NULL'];
    foreach ($add as $c => $def) if (!in_array($c, $cols, true)) db()->exec("ALTER TABLE tamu ADD COLUMN $c $def");
    migrasi_db();
}
function tandai(int $id, bool $ok, string $via, string $info): void
{
    db()->prepare('UPDATE tamu SET dikirim=?, kirim_via=?, kirim_info=?, kirim_at=NOW() WHERE id=?')
        ->execute([$ok ? 1 : 0, $via, mb_substr($info, 0, 160), $id]);
}

$act = $_POST['act'] ?? $_GET['act'] ?? '';
$g = trim((string)($_GET['g'] ?? ''));
$f = (string)($_GET['f'] ?? '');
$cari = mb_substr(trim((string)($_GET['cari'] ?? '')), 0, 60);   // pencarian nama / nomor WA / grup               // filter status: '', belum, kirim, gagal
$qs = http_build_query(array_filter(['g' => $g, 'f' => $f, 'cari' => $cari]));
$back = 'tamu.php' . ($qs ? '?' . $qs : '');
$fonnteOn = fonnte_token() !== '';
/** Status device Fonnte, disimpan di sesi 2 menit supaya halaman tidak lambat. */
function wa_status(bool $paksa = false): array
{
    if (fonnte_token() === '') return ['on' => null];
    $c = $_SESSION['wa_status'] ?? null;
    if (!$paksa && $c && time() - $c['t'] < 120) return $c;
    $r = fonnte_cek(); $d = strtolower((string)($r['device_status'] ?? ''));
    $c = ['t' => time(), 'on' => !empty($r['status']) && $d === 'connect', 'dev' => $d, 'kuota' => (string)($r['quota'] ?? ''), 'why' => (string)($r['reason'] ?? '')];
    return $_SESSION['wa_status'] = $c;
}

try {
    migrasi_tamu();
    $tpl = (string)(konten_get('pesan')['wa'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('File terlalu besar untuk server.'); redirect($back); }
        check_csrf();
        $id = (int)($_POST['id'] ?? 0);
        $ins = db()->prepare('INSERT INTO tamu (nama, wa, grup) VALUES (?,?,?)');
        $ada = db()->prepare('SELECT 1 FROM tamu WHERE nama=? AND wa=? LIMIT 1');

        if ($act === 'add') {
            $grup = s1($_POST['grup'] ?? '', 40); $n = 0;
            foreach (preg_split('/\R/', (string)($_POST['daftar'] ?? '')) as $line) {
                $p = array_map('trim', explode(',', $line, 2));
                $nama = nama_clean($p[0] ?? '');
                if ($nama === '') continue;
                $ins->execute([$nama, wa_no($p[1] ?? ''), $grup]); $n++;
            }
            flash($n ? "$n tamu ditambahkan." : 'Tidak ada nama yang ditambahkan.');
        }

        if ($act === 'import') {
            $up = $_FILES['file'] ?? null;
            if (!$up || $up['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) { flash('Pilih file CSV atau XLSX dulu.'); redirect($back); }
            if ($up['size'] > 5 * 1024 * 1024) { flash('File lebih dari 5 MB.'); redirect($back); }
            try { $list = tabel_ke_tamu(baca_tabel($up['tmp_name'], (string)$up['name'])); }
            catch (Throwable $x) { flash('Gagal membaca file: ' . $x->getMessage()); redirect($back); }
            $grupDefault = s1($_POST['grup'] ?? '', 40);
            $n = $dup = $tanpaWa = 0;
            db()->beginTransaction();
            foreach (array_slice($list, 0, 3000) as [$nama, $wa, $grup]) {
                $ada->execute([$nama, $wa]);
                if ($ada->fetchColumn()) { $dup++; continue; }
                $ins->execute([$nama, $wa, $grup !== '' ? $grup : $grupDefault]); $n++;
                if ($wa === '') $tanpaWa++;
            }
            db()->commit();
            flash("Impor selesai: $n tamu ditambahkan" . ($dup ? ", $dup dilewati karena sudah ada" : '') . ($tanpaWa ? ", $tanpaWa tanpa nomor WA" : '') . '.');
        }

        if ($act === 'save' && $id) {
            $nama = nama_clean($_POST['nama'] ?? '');
            if ($nama !== '') {
                db()->prepare('UPDATE tamu SET nama=?, wa=?, grup=? WHERE id=?')->execute([$nama, wa_no($_POST['wa'] ?? ''), s1($_POST['grup'] ?? '', 40), $id]);
                flash('Data tamu diperbarui.');
            }
        }
        if ($act === 'sent') { // tandai manual (mis. sudah dikirim lewat wa.me)
            db()->prepare("UPDATE tamu SET dikirim = 1 - dikirim, kirim_via = IF(dikirim=1,'manual',''), kirim_info='', kirim_at = IF(dikirim=1,NOW(),NULL) WHERE id=?")->execute([$id]);
        }
        if ($act === 'delete') { db()->prepare('DELETE FROM tamu WHERE id=?')->execute([$id]); flash('Tamu dihapus.'); }
        if ($act === 'delete_all') {
            $st = db()->prepare('DELETE FROM tamu' . ($g !== '' ? ' WHERE grup=?' : '')); $st->execute($g !== '' ? [$g] : []);
            flash($st->rowCount() . ' tamu dihapus.');
        }
        if ($act === 'fonnte_simpan') {
            $tok = trim((string)($_POST['fonnte_token'] ?? ''));
            if (!preg_match('/^[\x21-\x7E]{8,120}$/', $tok)) { flash('Token tidak valid: 8–120 karakter tanpa spasi.'); redirect('tamu.php#wa'); }
            rahasia_set('fonnte_token', $tok); unset($_SESSION['wa_status']);
            flash('Token Fonnte tersimpan di database.'); redirect('tamu.php#wa');
        }
        if ($act === 'fonnte_hapus') { rahasia_set('fonnte_token', ''); unset($_SESSION['wa_status']); flash('Token Fonnte dihapus.'); redirect('tamu.php#wa'); }
        if ($act === 'fonnte_cek') {
            $w = wa_status(true);
            flash($w['on'] ? 'WhatsApp tersambung. Siap mengirim undangan.' : ($w['dev'] !== '' ? 'Token benar, tapi WhatsApp belum tersambung: buka fonnte.com → Device → Connect, lalu scan QR.' : 'Fonnte belum siap: ' . s1($w['why'] ?: 'tidak diketahui', 160)));
            redirect('tamu.php#wa');
        }
        if ($act === 'pesan') {
            $t = mb_substr(str_replace("\r\n", "\n", trim((string)($_POST['wa_tpl'] ?? ''))), 0, 1500);
            if (!str_contains($t, '{link}')) { flash('Template harus memuat {link}.'); redirect($back); }
            konten_set('pesan', ['wa' => $t]);
            flash('Template pesan disimpan.');
        }

        // ---- Fonnte ----
        if ($act === 'fonnte_one' && $id) {
            $ajax = !empty($_POST['ajax']);
            $s = db()->prepare('SELECT * FROM tamu WHERE id=?'); $s->execute([$id]); $t = $s->fetch();
            if (!$t || $t['wa'] === '') { if ($ajax) json_out(['ok' => false, 'info' => 'tidak punya nomor WhatsApp']); flash('Tamu ini belum punya nomor WhatsApp.'); redirect($back); }
            if ($ajax && $t['dikirim'] && empty($_POST['ulang'])) json_out(['ok' => true, 'info' => 'sudah terkirim sebelumnya', 'skip' => true]);
            // pengaman server: minimal 1 detik antar kiriman, walau halaman diakali
            $wait = 1.0 - (microtime(true) - (float)($_SESSION['last_send'] ?? 0));
            if ($wait > 0) usleep((int)($wait * 1e6));
            $_SESSION['last_send'] = microtime(true);
            $r = fonnte_send_one($t['wa'], pesan_tamu($t, $tpl));
            $info = $r['status'] ? 'antre #' . implode(',', (array)($r['id'] ?? [])) : (string)($r['reason'] ?? 'gagal');
            tandai($id, $r['status'], 'fonnte', $info);
            if ($ajax) json_out(['ok' => $r['status'], 'info' => $info, 'fatal' => !$r['status'] && (bool)preg_match('/terputus|token|kuota|terhubung/i', $info)]);
            flash($r['status'] ? "Undangan untuk {$t['nama']} masuk antrean Fonnte." : "Gagal kirim ke {$t['nama']}: $info");
        }
        redirect($back);
    }

    $where = []; $args = [];
    if ($g !== '') { $where[] = 'grup = ?'; $args[] = $g; }
    if ($f === 'belum') $where[] = "dikirim = 0 AND kirim_info = ''";
    if ($f === 'kirim') $where[] = 'dikirim = 1';
    if ($f === 'gagal') $where[] = "dikirim = 0 AND kirim_info <> ''";
    if ($cari !== '') {
        $like = '%' . addcslashes($cari, '%_\\') . '%';
        $dig = preg_replace('/\D/', '', $cari);
        if (str_starts_with($dig, '0')) $dig = '62' . substr($dig, 1);   // 0812… juga cocok dengan 62812…
        $where[] = '(nama LIKE ? OR grup LIKE ?' . (strlen($dig) >= 3 ? ' OR wa LIKE ?' : '') . ')';
        array_push($args, $like, $like); if (strlen($dig) >= 3) $args[] = '%' . $dig . '%';
    }
    if ($act === 'pending' && isset($_GET['ids'])) { // tamu yang dicentang (boleh yang sudah terkirim: kirim ulang)
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$_GET['ids']))))), 0, 5000);
        $data = [];
        foreach (array_chunk($ids, 500) as $c) {
            $s = db()->prepare("SELECT id, nama, wa, dikirim FROM tamu WHERE wa <> '' AND id IN (" . implode(',', array_fill(0, count($c), '?')) . ')');
            $s->execute($c);
            foreach ($s as $r) $data[(int)$r['id']] = ['id' => (int)$r['id'], 'nama' => $r['nama'], 'wa' => $r['wa'], 'dikirim' => (bool)$r['dikirim']];
        }
        $urut = array_filter(array_map(fn($i) => $data[$i] ?? null, $ids));
        json_out(['ok' => true, 'data' => array_values($urut)]);
    }
    if ($act === 'ids') { // semua tamu bernomor WA di filter aktif, untuk "pilih semua"
        $s = db()->prepare("SELECT id, nama, wa, dikirim FROM tamu WHERE wa <> ''" . ($where ? ' AND ' . implode(' AND ', $where) : '') . ' ORDER BY created_at DESC, id DESC');
        $s->execute($args);
        json_out(['ok' => true, 'data' => array_map(fn($r) => ['id' => (int)$r['id'], 'nama' => $r['nama'], 'wa' => $r['wa'], 'dikirim' => (bool)$r['dikirim']], $s->fetchAll())]);
    }
    if ($act === 'pending') { // daftar tamu bernomor WA yang belum dikirimi, untuk kirim bertahap dari browser
        $s = db()->prepare("SELECT id, nama, wa FROM tamu WHERE wa <> '' AND dikirim = 0" . ($g !== '' ? ' AND grup = ?' : '') . ' ORDER BY id');
        $s->execute($g !== '' ? [$g] : []);
        json_out(['ok' => true, 'data' => array_map(fn($r) => ['id' => (int)$r['id'], 'nama' => $r['nama'], 'wa' => $r['wa']], $s->fetchAll())]);
    }
    if ($act === 'contoh') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="contoh-daftar-tamu.csv"');
        echo "\xEF\xBB\xBFnama,wa,grup\nBudi Santoso,081234567890,Teman Kantor\nKeluarga Bpk. Heru,085712345678,Keluarga\nRina Wulandari,,Teman Van Lith\n";
        exit;
    }
    if ($act === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="daftar-tamu-' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['nama', 'wa', 'grup', 'status', 'dikirim lewat', 'keterangan', 'link undangan']);
        foreach (db()->query('SELECT * FROM tamu ORDER BY grup, nama') as $t) {
            fputcsv($out, [preg_match('/^[=+\-@]/', $t['nama']) ? "'" . $t['nama'] : $t['nama'], $t['wa'], $t['grup'], $t['dikirim'] ? 'terkirim' : ($t['kirim_info'] ? 'gagal' : 'belum'), $t['kirim_via'], $t['kirim_info'], link_tamu($t)]);
        }
        exit;
    }

    $wsql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $sc = db()->prepare('SELECT COUNT(*) FROM tamu' . $wsql); $sc->execute($args);
    $nRows = (int)$sc->fetchColumn();
    $per = in_array((int)($_GET['n'] ?? 0), [25, 50, 100], true) ? (int)$_GET['n'] : 25;
    $pages = max(1, (int)ceil($nRows / $per));
    $hal = min($pages, max(1, (int)($_GET['p'] ?? 1)));
    $st = db()->prepare('SELECT * FROM tamu' . $wsql . ' ORDER BY created_at DESC, id DESC LIMIT ' . $per . ' OFFSET ' . (($hal - 1) * $per));
    $st->execute($args);
    $rows = $st->fetchAll();
    $grups = db()->query("SELECT grup, COUNT(*) n FROM tamu WHERE grup <> '' GROUP BY grup ORDER BY grup")->fetchAll();
    $sum = db()->query("SELECT COUNT(*) total, COALESCE(SUM(dikirim),0) kirim, COALESCE(SUM(dikirim=0 AND kirim_info<>''),0) gagal, COALESCE(SUM(wa=''),0) tanpa_wa FROM tamu")->fetch();
    $sb = db()->prepare("SELECT COUNT(*) FROM tamu WHERE wa <> '' AND dikirim = 0" . ($g !== '' ? ' AND grup = ?' : ''));
    $sb->execute($g !== '' ? [$g] : []);
    $siapKirim = min(MAX_BATCH, (int)$sb->fetchColumn());
    $edit = null;
    if (isset($_GET['edit'])) { $s = db()->prepare('SELECT * FROM tamu WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch() ?: null; }
} catch (Throwable $e) { db_fail($e); }

$lokal = (bool)preg_match('~//(127\.|localhost|\[::1\])~', base_url());
page_start('Daftar Tamu', 'tamu.php');
?>
<p class="summary">
  <span><b class="num"><?= (int)$sum['total'] ?></b> tamu</span>
  <span><b class="num ok-t"><?= (int)$sum['kirim'] ?></b> sudah dikirim</span>
  <span><b class="num"><?= (int)$sum['total'] - (int)$sum['kirim'] ?></b> belum</span>
  <?php if ((int)$sum['gagal']): ?><span><b class="num bad-t"><?= (int)$sum['gagal'] ?></b> gagal</span><?php endif; ?>
  <?php if ((int)$sum['tanpa_wa']): ?><span class="muted"><?= (int)$sum['tanpa_wa'] ?> tanpa nomor WA</span><?php endif; ?>
</p>

<?php if ($edit): ?>
<section class="panel" id="form">
  <h2>Ubah tamu</h2>
  <form method="post" class="fields">
    <input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?= csrf_field() ?>
    <label>Nama<input name="nama" maxlength="120" required value="<?= h($edit['nama']) ?>"></label>
    <label>Nomor WhatsApp<input name="wa" value="<?= h($edit['wa']) ?>" inputmode="tel" placeholder="0812…"></label>
    <label>Grup<input name="grup" maxlength="40" value="<?= h($edit['grup']) ?>" list="grups"></label>
    <div class="actions"><button class="primary">Simpan</button><a class="btn" href="<?= h($back) ?>">Batal</a></div>
  </form>
</section>
<?php endif; ?>

<div class="cols">
<section class="panel">
  <h2>Impor dari file</h2>
  <p class="hint">CSV atau Excel (.xlsx), sheet pertama. Kolom dikenali dari judulnya: <code>nama</code>, <code>wa</code> / <code>no hp</code>, <code>grup</code>. Tanpa judul: kolom A nama, B nomor, C grup. Tamu dengan nama &amp; nomor sama dilewati.</p>
  <form method="post" enctype="multipart/form-data" class="fields">
    <input type="hidden" name="act" value="import"><?= csrf_field() ?>
    <label class="span">File<input type="file" name="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required></label>
    <label>Grup bila kolom grup kosong<input name="grup" maxlength="40" list="grups" placeholder="opsional"></label>
    <div class="actions"><button class="primary">Impor</button><a class="link" href="?act=contoh">Unduh contoh CSV</a></div>
  </form>
</section>

<section class="panel">
  <h2>Tambah manual</h2>
  <form method="post" class="fields">
    <input type="hidden" name="act" value="add"><?= csrf_field() ?>
    <label class="span">Satu tamu per baris, nomor WA setelah koma (opsional)
      <textarea name="daftar" rows="3" required placeholder="Budi Santoso, 081234567890&#10;Keluarga Bpk. Heru"></textarea></label>
    <label>Grup<input name="grup" maxlength="40" list="grups" placeholder="opsional"></label>
    <div class="actions"><button class="primary">Tambah</button></div>
  </form>
</section>
</div>
<datalist id="grups"><?php foreach ($grups as $r): ?><option value="<?= h($r['grup']) ?>"><?php endforeach; ?></datalist>

<section class="panel">
  <div class="bar">
    <h2>Tamu<?= $g !== '' ? ' · ' . h($g) : '' ?></h2>
    <div class="bar-actions">
      <?php if ($fonnteOn): ?>
        <button type="button" class="primary" data-bc-open <?= $siapKirim ? '' : 'disabled title="Semua tamu bernomor WA sudah dikirimi"' ?>>Kirim bertahap ke <?= $siapKirim ?> tamu</button>
      <?php endif; ?>
      <a class="btn" href="?act=csv">Ekspor CSV</a>
    </div>
  </div>
  <?php if ($fonnteOn): ?>
  <div class="bc" id="bc" hidden data-csrf="<?= h(csrf()) ?>" data-g="<?= h($g) ?>">
    <h3>Kirim bertahap<?= $g !== '' ? ' · grup ' . h($g) : '' ?></h3>
    <p class="hint">Browser mengirim satu pesan, menunggu jeda, lalu pesan berikutnya. Biarkan tab ini terbuka sampai selesai. Tamu yang sudah terkirim tidak dikirimi lagi.</p>
    <div class="fields">
      <label>Jeda antar pesan (detik)<input type="number" id="bcDelay" min="1" max="120" value="2"></label>
      <label>Tambahan acak 0 s/d (detik)<input type="number" id="bcJitter" min="0" max="120" value="3"></label>
      <label>Istirahat setiap (pesan, 0 = tidak)<input type="number" id="bcEvery" min="0" max="500" value="20"></label>
      <label>Lama istirahat (detik)<input type="number" id="bcRest" min="0" max="900" value="60"></label>
    </div>
    <p class="small" id="bcEst"></p>
    <div class="bc-prog"><i id="bcBar"></i></div>
    <div class="bc-stats">
      <div><b id="bcOk">0</b><span>Berhasil</span></div>
      <div><b id="bcBad">0</b><span>Gagal</span></div>
      <div><b id="bcSkip">0</b><span>Dilewati</span></div>
      <div><b id="bcLeft">0</b><span>Sisa</span></div>
      <div><b id="bcTime">0:00</b><span id="bcEta">Waktu berjalan</span></div>
    </div>
    <p class="bc-status" id="bcStatus" aria-live="polite">Siap.</p>
    <div class="actions">
      <button type="button" class="primary" id="bcStart">Mulai kirim</button>
      <button type="button" id="bcPause" hidden>Jeda</button>
      <button type="button" class="danger-t" id="bcStop" hidden>Berhenti</button>
      <button type="button" id="bcClose">Tutup</button>
    </div>
    <div class="bc-logh" id="bcLogH" hidden>
      <div class="bc-lf"><button type="button" class="seg on" data-lf="all">Semua</button><button type="button" class="seg" data-lf="ok">Berhasil</button><button type="button" class="seg" data-lf="bad">Gagal</button></div>
      <button type="button" class="link" id="bcCopy">Salin daftar gagal</button>
    </div>
    <ol class="bc-log" id="bcLog"></ol>
  </div>
  <?php endif; ?>
  <?php if (!$fonnteOn): ?><p class="note">Pengiriman otomatis nonaktif: isi token Fonnte di bagian <a href="#wa">WhatsApp (Fonnte)</a> di bawah. Tombol WA manual tetap bisa dipakai.</p><?php endif; ?>
  <?php if ($lokal): ?><p class="note warn">Link undangan masih memakai alamat komputer ini (<?= h(base_url()) ?>) dan tidak bisa dibuka tamu. Isi <code>url_undangan</code> di <code>api/config.php</code> sebelum mengirim.</p><?php endif; ?>

  <form class="cari" method="get" role="search">
    <?php if ($g !== ''): ?><input type="hidden" name="g" value="<?= h($g) ?>"><?php endif; ?>
    <?php if ($f !== ''): ?><input type="hidden" name="f" value="<?= h($f) ?>"><?php endif; ?>
    <input type="search" name="cari" value="<?= h($cari) ?>" placeholder="Cari nama, nomor WA, atau grup…" aria-label="Cari tamu" maxlength="60">
    <button class="primary sm">Cari</button>
    <?php if ($cari !== ''): ?><a class="btn sm" href="?<?= h(http_build_query(array_filter(['g' => $g, 'f' => $f]))) ?>">Hapus pencarian</a><span class="muted small"><?= $nRows ?> tamu cocok dengan “<?= h($cari) ?>”</span><?php endif; ?>
  </form>
  <div class="filters">
    <?php $fl = ['' => 'Semua', 'belum' => 'Belum', 'kirim' => 'Terkirim', 'gagal' => 'Gagal'];
    foreach ($fl as $k => $lab): ?><a class="seg <?= $f === $k ? 'on' : '' ?>" href="?<?= h(http_build_query(array_filter(['g' => $g, 'f' => $k, 'cari' => $cari]))) ?>"><?= $lab ?></a><?php endforeach; ?>
    <?php if ($grups): ?><span class="sep"></span>
      <a class="seg <?= $g === '' ? 'on' : '' ?>" href="?<?= h(http_build_query(array_filter(['f' => $f, 'cari' => $cari]))) ?>">Semua grup</a>
      <?php foreach ($grups as $r): ?><a class="seg <?= $g === $r['grup'] ? 'on' : '' ?>" href="?<?= h(http_build_query(array_filter(['g' => $r['grup'], 'f' => $f, 'cari' => $cari]))) ?>"><?= h($r['grup']) ?> <span class="muted"><?= (int)$r['n'] ?></span></a><?php endforeach; ?>
    <?php endif; ?>
  </div>

  <?php if (!$rows): ?>
    <div class="empty"><b><?= $cari !== '' ? 'Tidak ada tamu yang cocok dengan “' . h($cari) . '”.' : ($sum['total'] ? 'Tidak ada tamu di filter ini.' : 'Belum ada tamu.') ?></b><span><?= $sum['total'] ? 'Ganti filter di atas.' : 'Impor file CSV/XLSX atau tambahkan manual di atas.' ?></span></div>
  <?php else: ?>
  <?php if ($fonnteOn): ?>
  <div class="pilih-bar" id="pilihBar" hidden>
    <span><b id="pilihN">0</b> tamu dipilih</span>
    <button type="button" class="link" id="pilihSemua" data-total="<?= (int)$nRows ?>">Pilih semua tamu bernomor WA di filter ini</button>
    <span class="sp"></span>
    <button type="button" class="sm" id="pilihBatal">Batal pilih</button>
    <button type="button" class="sm primary" id="pilihKirim">Kirim ke yang dipilih</button>
  </div>
  <?php endif; ?>
  <div class="tbl"><table>
    <thead><tr><?php if ($fonnteOn): ?><th class="cek"><input type="checkbox" id="cekHal" aria-label="Pilih semua tamu di halaman ini"></th><?php endif; ?><th>Nama</th><th>WhatsApp</th><th>Status</th><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $t): $link = link_tamu($t); $gagal = !$t['dikirim'] && $t['kirim_info'] !== ''; ?>
      <tr data-id="<?= (int)$t['id'] ?>">
        <?php if ($fonnteOn): ?><td class="cek"><?php if ($t['wa'] !== ''): ?><input type="checkbox" class="cek-t" value="<?= (int)$t['id'] ?>" data-nama="<?= h($t['nama']) ?>" data-wa="<?= h($t['wa']) ?>" data-dikirim="<?= (int)$t['dikirim'] ?>" aria-label="Pilih <?= h($t['nama']) ?>"><?php else: ?><input type="checkbox" disabled title="Tidak ada nomor WA"><?php endif; ?></td><?php endif; ?>
        <td><b><?= h($t['nama']) ?></b><?php if ($t['grup'] !== ''): ?><div class="sub"><?= h($t['grup']) ?></div><?php endif; ?></td>
        <td class="num"><?= $t['wa'] !== '' ? '+' . h($t['wa']) : '<span class="muted">—</span>' ?></td>
        <td class="st">
          <?php if ($t['dikirim']): ?><span class="pill ok">Terkirim</span><div class="sub"><?= h($t['kirim_via'] === 'fonnte' ? 'Fonnte' : 'Manual') ?><?= $t['kirim_at'] ? ' · ' . h(date('d/m H:i', strtotime((string)$t['kirim_at']))) : '' ?></div>
          <?php elseif ($gagal): ?><span class="pill bad">Gagal</span><div class="sub" title="<?= h($t['kirim_info']) ?>"><?= h(mb_strimwidth($t['kirim_info'], 0, 40, '…')) ?></div>
          <?php else: ?><span class="pill">Belum</span><?php endif; ?>
        </td>
        <td class="act">
          <?php if ($fonnteOn && $t['wa'] !== ''): ?>
            <form method="post" data-confirm="Kirim undangan WhatsApp ke <?= h($t['nama']) ?> (+<?= h($t['wa']) ?>) lewat Fonnte?"><input type="hidden" name="act" value="fonnte_one"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><?= csrf_field() ?><button class="sm <?= $t['dikirim'] ? '' : 'primary' ?>"><?= $t['dikirim'] ? 'Kirim ulang' : ($gagal ? 'Coba lagi' : 'Kirim') ?></button></form>
          <?php endif; ?>
          <?php if ($t['wa'] !== ''): ?>
            <a class="btn sm" href="https://wa.me/<?= h($t['wa']) ?>?text=<?= h(rawurlencode(pesan_tamu($t, $tpl))) ?>" target="_blank" rel="noopener">Buka WA</a>
          <?php endif; ?>
          <details class="more"><summary class="btn sm" aria-label="Aksi lain untuk <?= h($t['nama']) ?>">⋯</summary><div class="menu">
            <button type="button" data-copy="<?= h($link) ?>">Salin link undangan</button>
            <button type="button" data-copy="<?= h(pesan_tamu($t, $tpl)) ?>">Salin pesan</button>
            <form method="post"><input type="hidden" name="act" value="sent"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><?= csrf_field() ?><button><?= $t['dikirim'] ? 'Tandai belum dikirim' : 'Tandai sudah dikirim' ?></button></form>
            <a href="?<?= h(http_build_query(array_filter(['g' => $g, 'f' => $f, 'cari' => $cari, 'edit' => $t['id']]))) ?>#form">Ubah data</a>
            <form method="post" data-confirm="Hapus <?= h($t['nama']) ?> dari daftar tamu?"><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><?= csrf_field() ?><button class="danger-t">Hapus</button></form>
          </div></details>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php $q = fn(array $x) => '?' . h(http_build_query(array_filter(['g' => $g, 'f' => $f, 'cari' => $cari, 'n' => $per === 25 ? null : $per] + $x))); ?>
  <div class="pager" role="navigation" aria-label="Halaman daftar tamu">
    <span class="muted">Menampilkan <?= ($hal - 1) * $per + 1 ?>–<?= min($nRows, $hal * $per) ?> dari <?= $nRows ?> tamu</span>
    <?php if ($pages > 1): ?><span class="pg">
      <?php if ($hal > 1): ?><a class="btn sm" href="<?= $q(['p' => $hal - 1]) ?>">‹ Sebelumnya</a><?php endif; ?>
      <?php for ($i = 1; $i <= $pages; $i++): if ($i === 1 || $i === $pages || abs($i - $hal) <= 2): ?>
        <a class="btn sm <?= $i === $hal ? 'primary' : '' ?>" href="<?= $q(['p' => $i]) ?>"<?= $i === $hal ? ' aria-current="page"' : '' ?>><?= $i ?></a>
      <?php elseif (abs($i - $hal) === 3): ?><span class="muted">…</span><?php endif; endfor; ?>
      <?php if ($hal < $pages): ?><a class="btn sm" href="<?= $q(['p' => $hal + 1]) ?>">Berikutnya ›</a><?php endif; ?>
    </span><?php endif; ?>
    <span class="pg"><?php foreach ([25, 50, 100] as $n): ?><a class="seg <?= $per === $n ? 'on' : '' ?>" href="?<?= h(http_build_query(array_filter(['g' => $g, 'f' => $f, 'cari' => $cari, 'n' => $n === 25 ? null : $n]))) ?>"><?= $n ?>/hal</a><?php endforeach; ?></span>
  </div>
  <form method="post" class="foot" data-confirm="Hapus <?= $g !== '' ? 'semua tamu di grup ' . h($g) : 'SEMUA tamu' ?>? Tidak bisa dibatalkan.">
    <input type="hidden" name="act" value="delete_all"><?= csrf_field() ?><button class="danger-t sm">Hapus <?= $g !== '' ? 'semua di grup ini' : 'semua tamu' ?></button>
  </form>
  <?php endif; ?>
</section>

<section class="panel" id="wa">
  <div class="row between"><h2 style="margin:0">WhatsApp (Fonnte)</h2>
    <?php $ws = wa_status(); if ($ws['on'] === null): ?><span class="pill">Belum ada token</span>
    <?php elseif ($ws['on']): ?><span class="pill ok">● Tersambung<?= $ws['kuota'] !== '' ? ' · kuota ' . h($ws['kuota']) : '' ?></span>
    <?php elseif ($ws['dev'] !== ''): ?><span class="pill bad">● WhatsApp terputus</span>
    <?php else: ?><span class="pill bad">● Token bermasalah</span><?php endif; ?></div>
  <?php if ($fonnteOn): ?><p class="small" style="margin:6px 0 0">Token: ••••••••<?= h(substr(fonnte_token(), -4)) ?><?php if ($ws['on'] === false && $ws['dev'] !== ''): ?> · <b>Scan QR dulu:</b> buka fonnte.com → Device → Connect, scan dengan WhatsApp yang dipakai mengirim, lalu klik <b>Cek koneksi</b>.<?php endif; ?></p><?php endif; ?>
  <p class="hint">Token device dari fonnte.com → Device → token. Disimpan di database dan tidak pernah ditampilkan utuh atau dikirim ke halaman undangan.</p>
  <form method="post" class="row" autocomplete="off">
    <input type="hidden" name="act" value="fonnte_simpan"><?= csrf_field() ?>
    <input type="password" name="fonnte_token" placeholder="<?= $fonnteOn ? 'Tempel token baru untuk mengganti' : 'Tempel token device Fonnte' ?>" autocomplete="new-password" spellcheck="false" maxlength="120" required style="flex:1;min-width:220px">
    <button class="primary"><?= $fonnteOn ? 'Ganti token' : 'Simpan token' ?></button>
  </form>
  <?php if ($fonnteOn): ?><div class="row" style="margin-top:10px">
    <form method="post"><input type="hidden" name="act" value="fonnte_cek"><?= csrf_field() ?><button class="ghost">Cek koneksi</button></form>
    <form method="post" data-confirm="Hapus token Fonnte? Kirim otomatis akan nonaktif."><input type="hidden" name="act" value="fonnte_hapus"><?= csrf_field() ?><button class="danger-t">Hapus token</button></form>
  </div><?php endif; ?>
</section>

<section class="panel">
  <h2>Template pesan WhatsApp</h2>
  <form method="post" class="fields">
    <input type="hidden" name="act" value="pesan"><?= csrf_field() ?>
    <label class="span"><span><code>{nama}</code> diganti nama tamu, <code>{link}</code> diganti link undangannya.</span>
      <textarea name="wa_tpl" rows="9" maxlength="1500"><?= h($tpl) ?></textarea></label>
    <div class="actions"><button class="primary">Simpan template</button></div>
  </form>
</section>
<script src="admin.js?v=<?= aset_v('admin.js') ?>"></script>
<script src="broadcast.js?v=<?= aset_v('broadcast.js') ?>"></script>
<?php page_end();
