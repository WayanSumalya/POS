# EPOS (PHP + MySQL): catatan audit, perawatan, dan pengembangan

## 1. Status audit (26 Des 2026, versi 2026.12.26-2)

Diuji otomatis di Apache 2.4 + PHP 8.3 + MariaDB 10.11 lokal dengan `tests/e2e.js`: semua pemeriksaan lolos.
**Belum diuji:** di Hostinger (LiteSpeed/MySQL), printer Bluetooth, kamera barcode, pasang PWA di HP asli, pemakaian berhari-hari, dan data toko asli berukuran besar.

| Area | Hasil |
|---|---|
| Sinkron dua perangkat, jualan offline lalu online | lolos |
| Penjualan lewat akun dan PIN kasir | lolos |
| Aturan kasir di server (barang, penjualan, stok, pengaturan, kata sandi admin) | lolos |
| 8 penulis serentak, 200 baris, tidak ada yang terlewat | lolos |
| Data besar terbagi beberapa halaman | lolos |
| Pulihkan cadangan ke database kosong | lolos |
| Token salah ditolak, percobaan login dibatasi | lolos |
| File rahasia tidak bisa diunduh | lolos (aturan `.htaccess`) |

Diperbaiki saat audit:
1. Akun kasir pada toko kosong bisa membuat "administrator" yang tidak pernah tersimpan di server.
2. Server menerima data JSON rusak, yang bisa menghentikan sinkronisasi semua perangkat.
3. File cadangan, zip, `config.php.bak`, dan folder `tests` bisa diunduh siapa saja.

## 2. Batasan yang perlu diketahui
- **Pulihkan cadangan tidak memutar mundur server.** Data yang lebih baru di database tetap menang. Untuk benar-benar kembali ke masa lalu, pulihkan database lewat phpMyAdmin.
- **Setelah database dipulihkan dari backup**, perangkat bisa melewatkan perubahan. Di tiap perangkat: Pengaturan → Putuskan perangkat ini, lalu hapus data situs di browser dan hubungkan lagi. Kirim dulu semua antrean sebelum menghapus.
- **Jam perangkat** menentukan perubahan mana yang menang. Pakai waktu otomatis.
- **Stok bisa minus** jika dua perangkat offline menjual barang terakhir.
- **Akun kasir** tetap bisa membaca semua data penjualan dan barang (termasuk harga modal), serta menambah penjualan dan mengubah pelanggan.
- **Data tidak terenkripsi** di perangkat maupun database. Tablet hilang: ganti kata sandi akunnya di `setup.php`; data yang sudah ada di tablet tetap tersimpan di sana.
- Belum ada audit keamanan menyeluruh (misalnya XSS di seluruh tampilan) oleh pihak lain.

## 3. Arsitektur singkat
```
HP/tablet (IndexedDB) ──POST JSON──> api.php ──> MySQL
   app.js, sw.js          X-Epos-Token   db.php
```
- Semua data ada di tabel `docs` (`store`, `id`, `data`, `upd`, `del`, `rev`). `upd` = waktu perangkat (yang terbaru menang), `rev` = urutan di server (kursor sinkronisasi).
- Tabel lain: `accounts`, `tokens` (berlaku sampai 180 hari tidak dipakai), `fails`, `counter`.
- Aksi API: `login`, `logout`, `push`, `pull`. Perangkat mengecek tiap 5 detik (`POLL_MS`).
- Stok = jumlah semua pergerakan di `moves`.

## 4. Perawatan rutin
| Kapan | Tugas |
|---|---|
| Tiap minggu | Ekspor cadangan dari aplikasi, simpan di luar Hostinger |
| Tiap bulan | Ekspor database lewat phpMyAdmin; cek ukuran database dan log error PHP |
| Tiap update | Uji di subdomain percobaan dulu |
| Karyawan keluar / tablet hilang | Ganti kata sandi akun toko di `setup.php`, hapus penggunanya di aplikasi |

Setelah semua akun dibuat, `setup.php` boleh dihapus dari server, lalu diunggah lagi saat diperlukan.

## 5. Memperbarui aplikasi
1. Ubah kode. Jika `app.js`, `style.css`, atau `index.html` berubah: naikkan `C` di `sw.js` dan `APP_VERSION` di `app.js`.
2. Jalankan uji (bagian 7).
3. Backup database, lalu unggah file yang berubah ke **setiap** subdomain. Jangan timpa `config.php`.
4. Di perangkat: Pengaturan → Cek pembaruan.

## 6. Menambah fitur
| Kebutuhan | Yang diubah |
|---|---|
| Jenis data baru | `DOCS` dan versi IndexedDB di `app.js`; `STORES` di `api.php`; aturan di `cashierRule` bila kasir boleh menulis |
| Kolom baru di data lama | Cukup di `app.js` (data berupa JSON) |
| Ubah struktur tabel MySQL | `install()` di `db.php`, ditambah perintah `ALTER TABLE` untuk database yang sudah ada |
| Aksi API baru | `switch` di `api.php`; panggil `account()` dan periksa `role` |

Aturan: semua panggilan API memakai POST; jangan ubah stok sebagai satu angka; jangan commit `config.php`; escape teks pengguna dengan `esc()`.

## 7. Menguji
**Hanya pada instalasi percobaan: uji ini menghapus isi database.**
Perlu Apache + PHP, MariaDB, Node.js, dan Playwright. `config.php` percobaan memakai `setup_key` yang sama dengan `EPOS_SETUP_KEY`.

```bash
EPOS_URL=http://localhost:8088/ EPOS_TEST_DB=epos EPOS_SETUP_KEY=test-setup-key-123456 node tests/e2e.js
```

Uji juga memeriksa `.htaccess`, jadi server PHP bawaan (`php -S`) tidak cukup.

## 8. Saran pengembangan (belum dikerjakan)
1. Backup database otomatis lewat cron Hostinger.
2. Halaman daftar akun dan cabut akses per perangkat.
3. Pembersihan berkala tabel `tokens` dan `fails`.
4. Skrip deploy ke banyak subdomain sekaligus.
