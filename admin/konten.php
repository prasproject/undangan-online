<?php
/** Admin · ubah isi undangan: rekening & hadiah, mempelai, acara, kisah, sosial media */
declare(strict_types=1);
require __DIR__ . '/_lib.php';
require_admin();

/*
 * Skema tiap halaman. Satu halaman bisa berisi beberapa bagian (kunci di tabel pengaturan).
 * Jenis kolom: text, textarea, datetime, rows (daftar baris berkolom), lines (daftar satu kolom), foto (unggah gambar).
 */
const SKEMA = [
    'rekening' => ['Rekening & Hadiah', [
        ['rekening', 'Rekening amplop digital', [
            ['', 'Rekening', 'rows', 'cols' => [['bank', 'Bank / e-wallet', 30], ['no', 'Nomor rekening', 30], ['an', 'Atas nama', 60]], 'min' => 3],
        ]],
        ['hadiah', 'Teks & alamat kirim hadiah', [
            ['pengantar', 'Kalimat pengantar', 'textarea', 400],
            ['alamat', 'Alamat kirim hadiah (kosongkan bila tidak ditampilkan)', 'textarea', 300],
        ]],
    ]],
    'mempelai' => ['Mempelai', [
        ['mempelai', 'Data mempelai', [
            ['wanita', 'Mempelai wanita · Nama lengkap & gelar', 'text', 80, 'full' => 1], ['wanitaP', 'Mempelai wanita · Nama panggilan', 'text', 30, 'full' => 1],
            ['ortuWanita.0', 'Mempelai wanita · Nama ayah', 'text', 80], ['ortuWanita.1', 'Mempelai wanita · Nama ibu', 'text', 80],
            ['pria', 'Mempelai pria · Nama lengkap & gelar', 'text', 80, 'full' => 1], ['priaP', 'Mempelai pria · Nama panggilan', 'text', 30, 'full' => 1],
            ['ortuPria.0', 'Mempelai pria · Nama ayah', 'text', 80], ['ortuPria.1', 'Mempelai pria · Nama ibu', 'text', 80],
        ]],
        ['ayat', 'Ayat / kutipan', [
            ['t', 'Isi ayat', 'textarea', 300], ['r', 'Sumber (mis. Pengkhotbah 3:11)', 'text', 60, 'full' => 1],
        ]],
    ]],
    'acara' => ['Acara', [
        ['acara', 'Jadwal acara', [
            ['countdown', 'Hitung mundur · Tanggal & jam acara (WIB) — dipakai untuk hitung mundur di sampul & halaman Acara', 'datetime', 16, 'full' => 1],
            ['pemberkatan.tgl', 'Pemberkatan · Hari & tanggal', 'text', 60], ['pemberkatan.jam', 'Pemberkatan · Jam', 'text', 40],
            ['pemberkatan.tempat', 'Pemberkatan · Tempat', 'text', 120, 'full' => 1], ['pemberkatan.q', 'Pemberkatan · Kata kunci Google Maps', 'text', 160, 'full' => 1],
            ['resepsi.tgl', 'Resepsi · Hari & tanggal', 'text', 60], ['resepsi.jam', 'Resepsi · Jam', 'text', 40],
            ['resepsi.tempat', 'Resepsi · Tempat', 'text', 120, 'full' => 1], ['resepsi.q', 'Resepsi · Kata kunci Google Maps', 'text', 160, 'full' => 1],
        ]],
    ]],
    'kisah' => ['Kisah', [
        ['kisah', 'Kisah pasangan', [
            ['judul', 'Judul', 'text', 80, 'full' => 1],
            ['isi', 'Isi cerita (setiap baris baru = paragraf baru)', 'textarea', 8000, 'rows' => 18],
        ]],
    ]],
    'sosmed' => ['Sosial Media', [
        ['sosmed', 'Instagram mempelai (tampil dengan foto profil)', [
            ['akun.0.user', 'Mempelai wanita · Username Instagram (tanpa @)', 'text', 30], ['akun.0.nama', 'Mempelai wanita · Nama tampil', 'text', 80],
            ['akun.0.peran', 'Mempelai wanita · Keterangan (mis. Tata, Artist)', 'text', 60], ['akun.0.foto', 'Mempelai wanita · Foto profil', 'foto'],
            ['akun.1.user', 'Mempelai pria · Username Instagram (tanpa @)', 'text', 30], ['akun.1.nama', 'Mempelai pria · Nama tampil', 'text', 80],
            ['akun.1.peran', 'Mempelai pria · Keterangan (mis. Amos, Entrepreneur)', 'text', 60], ['akun.1.foto', 'Mempelai pria · Foto profil', 'foto'],
            ['ig', 'Akun lain (opsional, satu per baris, tanpa @)', 'lines', 30],
        ]],
    ]],
    'foto' => ['Foto Tampilan', [
        ['foto', 'Foto mempelai & banner tiap tempat', [
            ['wajahWanita', 'Foto mempelai & kisah · Mempelai wanita (halaman Pasangan)', 'foto'], ['wajahPria', 'Foto mempelai & kisah · Mempelai pria (halaman Pasangan)', 'foto'],
            ['kisah', 'Foto mempelai & kisah · Foto penutup Kisah', 'foto'],
            ['hero.pasangan', 'Banner atas tiap tempat · Pasangan', 'foto'], ['hero.acara', 'Banner atas tiap tempat · Acara', 'foto'],
            ['hero.rsvp', 'Banner atas tiap tempat · Ucapan & RSVP', 'foto'], ['hero.hadiah', 'Banner atas tiap tempat · Hadiah', 'foto'],
            ['hero.kisah', 'Banner atas tiap tempat · Kisah', 'foto'], ['hero.sosmed', 'Banner atas tiap tempat · Social Media', 'foto'],
            ['hero.gallery', 'Banner atas tiap tempat · Gallery', 'foto'],
        ]],
    ]],
];

function aget(array $a, string $path) { foreach (explode('.', $path) as $p) { if (!is_array($a) || !array_key_exists($p, $a)) return null; $a = $a[$p]; } return $a; }
function aset(array &$a, string $path, $v): void { $r = &$a; foreach (explode('.', $path) as $p) { if (!is_array($r)) $r = []; if (!array_key_exists($p, $r)) $r[$p] = null; $r = &$r[$p]; } $r = $v; }
function fname(string $key, string $path): string { $n = 'f[' . $key . ']'; if ($path !== '') foreach (explode('.', $path) as $p) $n .= '[' . $p . ']'; return $n; }
function ig_clean(string $s): string { $s = preg_replace('~^(https?://)?(www\.)?instagram\.com/~i', '', trim($s)); return substr(preg_replace('/[^A-Za-z0-9._]/', '', ltrim($s, '@')), 0, 30); }

$bag = (string)($_GET['bag'] ?? 'rekening');
if (!isset(SKEMA[$bag])) $bag = 'rekening';
[$judul, $bagian] = SKEMA[$bag];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('Foto terlalu besar untuk server.'); redirect('konten.php?bag=' . $bag); }
        check_csrf();
        $in = $_POST['f'] ?? [];
        if (($_POST['act'] ?? '') === 'reset') {
            foreach ($bagian as [$key]) db()->prepare('DELETE FROM pengaturan WHERE k=?')->execute([$key]);
            flash('Isi "' . $judul . '" dikembalikan ke bawaan.');
            redirect('konten.php?bag=' . $bag);
        }
        foreach ($bagian as [$key, , $fields]) {
            $old = konten_get($key);
            $val = is_array($old) ? $old : [];
            foreach ($fields as $f) {
                [$path, , $type] = $f;
                $raw = $path === '' ? ($in[$key] ?? []) : aget((array)($in[$key] ?? []), $path);
                if ($type === 'rows') {
                    $rows = [];
                    foreach ((array)$raw as $r) {
                        $row = [];
                        foreach ($f['cols'] as [$c, , $max]) $row[$c] = s1($r[$c] ?? '', $max);
                        if ($key === 'rekening') $row['no'] = preg_replace('/[^0-9A-Za-z\-]/', '', $row['no']);
                        if (implode('', $row) !== '') $rows[] = $row;
                    }
                    $v = $rows;
                } elseif ($type === 'lines') {
                    $v = array_values(array_unique(array_filter(array_map('ig_clean', preg_split('/\R/', (string)$raw)))));
                } elseif ($type === 'textarea') {
                    $v = mb_substr(trim(str_replace("\r\n", "\n", (string)$raw)), 0, $f[3]);
                    $v = preg_replace("/\n{2,}/", "\n", $v);
                } elseif ($type === 'foto') {
                    $v = (string)aget($val, $path);
                    $up = $_FILES['up'] ?? null; $fk = $key . '|' . $path;
                    if ($up && ($up['error'][$fk] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                        if ($up['size'][$fk] > MAX_BYTES) throw new RuntimeException('Foto lebih dari 30 MB.');
                        $v = 'uploads/' . simpan_foto($up['tmp_name'][$fk]);
                    }
                } elseif ($type === 'datetime') {
                    $v = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string)$raw) ? (string)$raw : (string)aget($val, $path);
                } else {
                    $v = s1($raw, $f[3]);
                    if (str_ends_with($path, '.user')) $v = ig_clean($v);
                }
                if ($path === '') $val = $v; else aset($val, $path, $v);
            }
            konten_set($key, $val);
        }
        flash('Isi "' . $judul . '" tersimpan dan langsung tampil di undangan.');
        redirect('konten.php?bag=' . $bag);
    }
    $isi = konten_all();
} catch (Throwable $e) { db_fail($e); }

page_start($judul, 'konten.php?bag=' . $bag);
?>
<form method="post" class="stack" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <?php foreach ($bagian as [$key, $label, $fields]): $val = $isi[$key] ?? []; ?>
  <section class="panel">
    <h2><?= h($label) ?></h2>
    <?php $grpNow = null; ?>
    <div class="grid2">
    <?php foreach ($fields as $f): [$path, $lab, $type] = $f; $cur = $path === '' ? $val : aget((array)$val, $path); $name = fname($key, $path);
      // label "Grup · Isian" dikelompokkan dalam satu kotak
      [$grp, $lab] = str_contains($lab, ' · ') ? explode(' · ', $lab, 2) : [null, $lab];
      if ($grp !== $grpNow) { if ($grpNow !== null) echo '</div></fieldset>'; if ($grp !== null) echo '<fieldset class="grp full"><legend>' . h($grp) . '</legend><div class="grid2">'; $grpNow = $grp; } ?>
      <?php if ($type === 'rows'): $rows = array_values((array)$cur); $n = max(count($rows) + 1, $f['min'] ?? 1); ?>
        <div class="full rows" data-rows>
          <?php for ($i = 0; $i < $n; $i++): $r = $rows[$i] ?? []; ?>
          <div class="rowline">
            <?php foreach ($f['cols'] as [$c, $cl, $max]): ?>
              <label><?= h($cl) ?><input name="<?= h($name . '[' . $i . '][' . $c . ']') ?>" maxlength="<?= (int)$max ?>" value="<?= h($r[$c] ?? '') ?>"></label>
            <?php endforeach; ?>
            <button type="button" class="danger-t sm" data-clear>Kosongkan</button>
          </div>
          <?php endfor; ?>
          <p class="muted small">Baris yang dikosongkan akan dihapus saat disimpan. Perlu lebih banyak baris? Simpan dulu, baris kosong baru akan muncul.</p>
        </div>
      <?php elseif ($type === 'lines'): ?>
        <label class="full"><?= h($lab) ?><textarea name="<?= h($name) ?>" rows="4"><?= h(implode("\n", (array)$cur)) ?></textarea></label>
      <?php elseif ($type === 'textarea'): ?>
        <label class="full"><?= h($lab) ?><textarea name="<?= h($name) ?>" rows="<?= (int)($f['rows'] ?? 3) ?>" maxlength="<?= (int)$f[3] ?>"><?= h($cur) ?></textarea></label>
      <?php elseif ($type === 'foto'): ?>
        <div class="foto-f<?= str_starts_with($path, 'akun.') ? ' bulat full' : ' kartu' ?>"><span class="lbl"><?= h($lab) ?></span>
          <div class="foto-row"><?php if ($cur): ?><img src="../<?= h($cur) ?>" alt="" loading="lazy"><?php endif; ?><div class="foto-in">
          <input type="file" name="up[<?= h($key . '|' . $path) ?>]" accept="image/jpeg,image/png,image/webp"><small class="muted">JPG/PNG/WEBP. Kosongkan bila tidak diganti.</small></div></div></div>
      <?php elseif ($type === 'datetime'): ?>
        <label class="<?= !empty($f['full']) ? 'full' : '' ?>"><?= h($lab) ?><input type="datetime-local" name="<?= h($name) ?>" value="<?= h($cur) ?>"></label>
      <?php else: ?>
        <label class="<?= !empty($f['full']) ? 'full' : '' ?>"><?= h($lab) ?><input name="<?= h($name) ?>" maxlength="<?= (int)$f[3] ?>" value="<?= h($cur) ?>"></label>
      <?php endif; ?>
    <?php endforeach; if ($grpNow !== null) echo '</div></fieldset>'; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <div class="row"><button class="primary">Simpan</button>
    <button class="ghost" name="act" value="reset" formnovalidate data-confirm-btn="Kembalikan isi &quot;<?= h($judul) ?>&quot; ke bawaan? Perubahan yang tersimpan akan hilang.">Kembalikan ke bawaan</button></div>
</form>
<script src="admin.js?v=<?= aset_v('admin.js') ?>"></script>
<?php page_end();
