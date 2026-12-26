# CLAUDE.md

Panduan untuk Claude Code saat bekerja di repositori EPOS. Fitur dan cara pakai untuk pengguna ada di `README.md`; file ini fokus pada cara bekerja di kodenya.

## Proyek

EPOS adalah aplikasi POS dan inventaris berbentuk PWA (bisa dipasang dan jalan offline), tanpa framework dan tanpa build step. Data dibagikan antar perangkat lewat API PHP + MySQL (versi untuk Hostinger; versi Supabase ada di branch `main`). Remote GitHub: `WayanSumalya/POS`, branch `main`.

## File

| File | Isi |
|---|---|
| `index.html` | Kerangka halaman |
| `app.js` | Seluruh logika: penjualan, stok, pembelian, opname, pelanggan, sinkronisasi, cetak struk, scan barcode |
| `style.css` | Tampilan |
| `sw.js` | Service worker (cache offline) |
| `manifest.webmanifest`, `icon.svg` | Metadata PWA |
| `api.php` | API: login, kirim dan ambil data, aturan peran kasir |
| `db.php` | Koneksi dan skema MySQL, pembatas percobaan login |
| `setup.php` | Membuat tabel dan akun toko, reset kata sandi |
| `config.sample.php` | Contoh `config.php` (`config.php` tidak di-commit) |
| `.htaccess` | Paksa HTTPS, tutup file internal |
| `HOSTINGER.md` | Panduan pasang dan pindah data |
| `MAINTENANCE.md` | Hasil audit, batasan, perawatan, cara mengembangkan |
| `tests/e2e.js` | Uji ujung ke ujung (menghapus database uji; lihat `MAINTENANCE.md`) |

## Menjalankan

Tidak ada build. Perlu PHP 8.1+ dan MySQL/MariaDB. Salin `config.sample.php` ke `config.php`, isi, lalu:

```bash
php -S localhost:8000
```

Buka `setup.php` untuk membuat akun toko. Deploy: lihat `HOSTINGER.md`.

## Aturan penting

- Jangan pernah commit `config.php` (kredensial database).
- Peran admin/kasir ditegakkan di aplikasi **dan** di `api.php` (`cashierRule`, filter `creds` di `pull`).
- Stok disimpan sebagai pergerakan +/- (bukan angka tunggal), supaya dua perangkat yang bertransaksi bersamaan tidak saling menimpa. Pertahankan pola ini.
- Catatan sinkronisasi ada di bagian "SHOP SYNC" `app.js`: tabel `docs` punya dua kolom kunci dan satu kolom JSON. `rev` adalah kursor sinkronisasi; `push` mengunci baris `counter` agar urutan `rev` sama dengan urutan commit. Semua panggilan API memakai POST supaya tidak di-cache service worker.
- Setelah mengubah `app.js`, `style.css`, atau `index.html`, naikkan nama cache di `sw.js` (konstanta `C`, saat ini `'epos-v27'`) agar perangkat yang sudah memasang aplikasi mengambil versi baru. `sw.js` tidak men-cache permintaan lintas-origin maupun file `.php`.
- Jangan menyimpan password atau PIN apa pun di kode. Hash PBKDF2 disimpan di baris `creds` di database. Kata sandi akun toko disimpan dengan `password_hash`.

## Git

`.gitignore` sudah ada dan mengecualikan folder `.claude/`, jadi `launch.json` dan `settings.local.json` tidak ikut ke GitHub. `config.php` juga dikecualikan.
