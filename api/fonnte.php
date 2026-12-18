<?php
/** Integrasi Fonnte (WhatsApp) + pembaca file daftar tamu (CSV / XLSX). Dipakai admin, tidak diakses langsung. */
declare(strict_types=1);

/** Token device Fonnte: disimpan di database (Admin → Daftar Tamu → WhatsApp). config.php hanya cadangan lama. */
function fonnte_token(): string
{
    static $t = null; if ($t !== null) return $t;
    try { $t = trim(rahasia_get('fonnte_token')); } catch (Throwable $e) { $t = ''; }
    if ($t === '') $t = trim((string)(config()['fonnte_token'] ?? ''));
    return $t;
}
/** Cek status device yang terhubung ke token. */
function fonnte_cek(): array { return fonnte_call('device', []); }

/** Panggil API Fonnte. Mengembalikan array JSON; status false bila gagal. */
function fonnte_call(string $path, array $fields): array
{
    $tok = fonnte_token();
    if ($tok === '') return ['status' => false, 'reason' => 'token Fonnte belum diisi (Admin → Daftar Tamu → WhatsApp Fonnte)'];
    $ch = curl_init('https://api.fonnte.com/' . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_HTTPHEADER => ['Authorization: ' . $tok],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) return ['status' => false, 'reason' => 'tidak bisa terhubung ke Fonnte (' . $err . ')'];
    $j = json_decode((string)$body, true);
    if (!is_array($j)) return ['status' => false, 'reason' => 'jawaban Fonnte tidak dikenali'];
    $j['status'] = (bool)($j['status'] ?? $j['Status'] ?? false); // dokumentasi kadang memakai "Status"
    $why = strtolower((string)($j['reason'] ?? ''));
    $saran = [
        'disconnected' => 'WhatsApp di Fonnte terputus: buka fonnte.com → Device → Connect, lalu scan QR',
        'token invalid' => 'token Fonnte salah: periksa di Admin → Daftar Tamu → WhatsApp (Fonnte)',
        'insufficient quota' => 'kuota Fonnte habis',
        'target invalid' => 'nomor tujuan tidak valid',
    ];
    foreach ($saran as $k => $v) if ($why !== '' && str_contains($why, $k)) { $j['reason'] = $v; break; }
    return $j;
}

/**
 * Kirim pesan personal ke banyak tamu dalam satu permintaan (parameter `data`).
 * $items: [['wa' => '62…', 'message' => '…'], …]. Jeda acak antar pesan agar nomor aman dari blokir.
 */
function fonnte_send_many(array $items, string $delay = '8-20'): array
{
    $data = array_map(fn($i) => ['target' => $i['wa'], 'message' => $i['message'], 'delay' => $delay], $items);
    return fonnte_call('send', ['data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'countryCode' => '0']);
}

function fonnte_send_one(string $wa, string $message): array
{
    return fonnte_call('send', ['target' => $wa, 'message' => $message, 'countryCode' => '0']);
}

/** Normalisasi nomor WA Indonesia ke format 62…; '' bila tidak valid. */
function wa_no(string $s): string
{
    $s = trim($s);
    if (preg_match('/^[\d.]+e\+?\d+$/i', $s)) $s = sprintf('%.0f', (float)$s); // angka ilmiah dari Excel
    $d = preg_replace('/\D/', '', $s);
    if ($d === '') return '';
    if (str_starts_with($d, '0')) $d = '62' . substr($d, 1);
    elseif (str_starts_with($d, '8')) $d = '62' . $d; // nol di depan hilang karena Excel
    return (strlen($d) >= 10 && strlen($d) <= 15) ? $d : '';
}

/* ---------------- pembaca file daftar tamu ---------------- */

/** Baca CSV/XLSX menjadi array baris (array of string). */
function baca_tabel(string $path, string $namaAsli): array
{
    $ext = strtolower(pathinfo($namaAsli, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') return baca_xlsx($path);
    if ($ext === 'csv' || $ext === 'txt') return baca_csv($path);
    throw new RuntimeException('Format file harus .csv atau .xlsx');
}

function baca_csv(string $path): array
{
    $raw = (string)file_get_contents($path);
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    $first = strtok($raw, "\n") ?: '';
    $sep = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
    $rows = [];
    $fh = fopen('php://memory', 'r+'); fwrite($fh, $raw); rewind($fh);
    while (($r = fgetcsv($fh, 0, $sep)) !== false) $rows[] = array_map(fn($v) => trim((string)$v), $r);
    fclose($fh);
    return $rows;
}

/** Pembaca XLSX sederhana (sheet pertama) tanpa library: zip + XML. */
function baca_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi PHP zip belum aktif; simpan file sebagai CSV.');
    $z = new ZipArchive();
    if ($z->open($path) !== true) throw new RuntimeException('File XLSX tidak bisa dibuka.');
    $xml = function (string $name) use ($z) {
        $s = $z->getFromName($name);
        if ($s === false) return null;
        $x = @simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET); // tanpa akses jaringan / entitas luar
        return $x ?: null;
    };
    // sheet pertama sesuai workbook
    $sheet = 'xl/worksheets/sheet1.xml';
    $wb = $xml('xl/workbook.xml'); $rels = $xml('xl/_rels/workbook.xml.rels');
    if ($wb && $rels && isset($wb->sheets->sheet[0])) {
        $rid = (string)$wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        foreach ($rels->Relationship as $r) if ((string)$r['Id'] === $rid) { $t = ltrim((string)$r['Target'], '/'); $sheet = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t; }
    }
    $shared = [];
    if ($ss = $xml('xl/sharedStrings.xml')) {
        foreach ($ss->si as $si) { $t = ''; if (isset($si->t)) $t = (string)$si->t; else foreach ($si->r as $run) $t .= (string)$run->t; $shared[] = $t; }
    }
    $ws = $xml($sheet);
    $z->close();
    if (!$ws) throw new RuntimeException('Sheet pertama tidak ditemukan.');
    $rows = [];
    foreach ($ws->sheetData->row as $row) {
        $out = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r']; $col = 0;
            foreach (str_split(preg_replace('/\d/', '', $ref)) as $ch) $col = $col * 26 + (ord($ch) - 64);
            $t = (string)$c['t'];
            $v = $t === 's' ? ($shared[(int)$c->v] ?? '') : ($t === 'inlineStr' ? (string)$c->is->t : (string)$c->v);
            if ($t === '' && is_numeric($v) && stripos($v, 'e') !== false) $v = sprintf('%.0f', (float)$v);
            $out[max(0, $col - 1)] = trim($v);
        }
        if ($out) { $max = max(array_keys($out)); $rows[] = array_map(fn($i) => $out[$i] ?? '', range(0, $max)); }
        if (count($rows) > 5000) break;
    }
    return $rows;
}

/** Ubah baris tabel jadi daftar tamu [nama, wa, grup]; kenali judul kolom bila ada. */
function tabel_ke_tamu(array $rows): array
{
    if (!$rows) return [];
    $idx = ['nama' => 0, 'wa' => 1, 'grup' => 2];
    $head = array_map(fn($h) => strtolower(preg_replace('/[^a-z]/i', '', (string)$h)), $rows[0]);
    $cocok = ['nama' => ['nama', 'name', 'namatamu', 'tamu'], 'wa' => ['wa', 'whatsapp', 'nowa', 'nomorwa', 'nohp', 'hp', 'telepon', 'telp', 'phone', 'nomor', 'no'], 'grup' => ['grup', 'group', 'kategori', 'kelompok']];
    $found = false;
    foreach ($cocok as $k => $alias) foreach ($head as $i => $h) if (in_array($h, $alias, true)) { $idx[$k] = $i; $found = true; break; }
    if ($found) array_shift($rows);
    $out = [];
    foreach ($rows as $r) {
        $nama = s1(preg_replace('/[#<>"]/u', '', (string)($r[$idx['nama']] ?? '')), 40);
        if ($nama === '') continue;
        $out[] = [$nama, wa_no((string)($r[$idx['wa']] ?? '')), s1($r[$idx['grup']] ?? '', 40)];
    }
    return $out;
}
