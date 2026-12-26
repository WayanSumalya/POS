<?php
// One page to create the tables and the shop accounts, and to reset a forgotten shop password.
// Protected by 'setup_key' from config.php.
declare(strict_types=1);
require __DIR__ . '/db.php';
header('Cache-Control: no-store');

$msg = ''; $ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $key = (string) (config()['setup_key'] ?? '');
        if (strlen($key) < 16 || str_starts_with($key, 'GANTI')) throw new DomainException('Isi setup_key di config.php dengan teks acak minimal 16 karakter.');
        install();
        $k = throttleKey('setup');
        if ($w = throttleWait($k)) throw new DomainException("Terlalu banyak percobaan. Coba lagi dalam $w detik.");
        if (!hash_equals($key, (string) ($_POST['key'] ?? ''))) { throttleFail($k); throw new DomainException('Setup key salah.'); }
        throttleClear($k);
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $pass = (string) ($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? '') === 'cashier' ? 'cashier' : 'admin';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) throw new DomainException('Email tidak valid.');
        if (strlen($pass) < 8) throw new DomainException('Kata sandi minimal 8 karakter.');
        q('INSERT INTO accounts (email, pass, role) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE pass = VALUES(pass), role = VALUES(role)',
          [$email, password_hash($pass, PASSWORD_DEFAULT), $role]);
        q('DELETE FROM tokens WHERE email = ?', [$email]);   // a new password signs every device of this account out
        $ok = true; $msg = "Akun $email ($role) tersimpan.";
    } catch (DomainException $e) {
        $msg = $e->getMessage();
    } catch (Throwable $e) {
        error_log('EPOS setup: ' . $e->getMessage());
        $msg = 'Tidak dapat terhubung ke database. Periksa config.php.';
    }
}
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Pengaturan server EPOS</title><link rel="stylesheet" href="style.css"></head>
<body><main style="max-width:420px;margin:0 auto;padding:24px">
<h1>Akun toko</h1>
<p>Buat akun toko, atau isi email yang sudah ada untuk mengganti kata sandinya.</p>
<p style="font-weight:600;color:<?= $ok ? 'green' : '#c00' ?>"><?= htmlspecialchars($msg) ?></p>
<form method="post" class="loginform">
  <label class="fld">Setup key (dari config.php)<input name="key" type="password" required autocomplete="off"></label>
  <label class="fld">Email toko<input name="email" type="email" required autocomplete="off"></label>
  <label class="fld">Kata sandi toko (8+ karakter)<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>
  <label class="fld">Jenis akun<select name="role"><option value="admin">Admin — perangkat pemilik</option><option value="cashier">Kasir — tablet kasir</option></select></label>
  <button class="btn pri big">Simpan</button>
</form>
<p><a href="./">Buka aplikasi</a></p>
</main></body></html>
