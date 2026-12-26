<?php
// Salin file ini menjadi config.php, lalu isi. Setiap toko (subdomain) punya config.php sendiri.
// Jangan commit config.php ke GitHub.
return [
    'db_host'   => 'localhost',
    'db_name'   => 'GANTI_nama_database',
    'db_user'   => 'GANTI_user_database',
    'db_pass'   => 'GANTI_kata_sandi_database',
    // teks acak minimal 16 karakter; diminta oleh setup.php
    'setup_key' => 'GANTI_dengan_teks_acak',
];
