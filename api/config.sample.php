<?php
// Salin file ini menjadi config.php lalu isi sesuai hosting.
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'undangan',
    'db_user' => 'undangan',
    'db_pass' => '',

    // Password halaman admin (admin/). WAJIB diganti; login ditolak selama masih nilai bawaan.
    'admin_password' => 'GANTI-PASSWORD-INI',

    // Alamat undangan untuk link tamu, mis. 'https://domainmu.com/'.
    // Kosongkan agar dihitung otomatis dari alamat halaman admin.
    'url_undangan' => '',

    // Token device Fonnte (https://fonnte.com) untuk kirim undangan WhatsApp dari menu Daftar Tamu.
    // Kosongkan untuk menonaktifkan; tombol Kirim WA biasa (wa.me) tetap ada.
    'fonnte_token' => '',   // opsional/lama: sekarang token diisi di Admin → Daftar Tamu → WhatsApp (Fonnte)

    // Batas kirim ucapan per IP (anti-spam)
    'rate_limit'  => 5,    // maksimal kiriman
    'rate_window' => 600,  // dalam detik (10 menit)
];
