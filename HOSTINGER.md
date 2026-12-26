# Memasang EPOS di Hostinger (Business hosting, PHP + MySQL)

Satu subdomain = satu toko = satu database. Ulangi langkah 1–6 untuk tiap toko.

## 1. Subdomain
hPanel → Domains → **Subdomains** → buat misalnya `toko1.domainanda.com`.
Pastikan **SSL** aktif untuk subdomain itu, dan PHP versi **8.1 atau lebih baru** (hPanel → PHP Configuration).

## 2. Database
hPanel → Databases → **MySQL Databases** → buat database dan user baru. Catat nama database, nama user (biasanya berawalan `u123456_`) dan kata sandinya. Jangan pakai satu database untuk dua toko.

## 3. Unggah file
Lewat **File Manager**, unggah ke folder subdomain:

`index.html`, `app.js`, `style.css`, `sw.js`, `manifest.webmanifest`, `icon.svg`, `api.php`, `db.php`, `setup.php`, `config.sample.php`, `.htaccess`

`.htaccess` adalah file tersembunyi; pastikan ikut terunggah.

## 4. config.php
Salin `config.sample.php` menjadi `config.php`, lalu isi data database dari langkah 2.
`setup_key` diisi teks acak buatan Anda (minimal 16 karakter). Beda untuk tiap toko.

## 5. Buat akun toko
Buka `https://toko1.domainanda.com/setup.php`, isi setup key, email, kata sandi, pilih **Admin**.
Untuk tablet kasir, buat akun kedua dengan email lain dan pilih **Kasir**.

## 6. Buka aplikasi
Buka `https://toko1.domainanda.com`, masuk dengan akun toko, lalu buat administrator toko.

## Memindahkan data dari toko yang sekarang (Supabase)
1. Di perangkat **admin** aplikasi lama: pastikan sinkronisasi tidak ada yang menunggu, lalu Pengaturan → **Ekspor cadangan**.
2. Di alamat baru: masuk dengan akun toko (langkah 6), lalu pada layar pembuatan administrator ketuk **Pulihkan dari file cadangan**.
3. Masuk dengan akun admin yang lama. Tunggu status sinkronisasi "Tersambung" tanpa antrean.
4. Hubungkan perangkat lain ke alamat baru, dan berhenti memakai alamat lama (keduanya tidak saling tersinkron).

File cadangan tidak terenkripsi. Hapus setelah selesai.

## Perawatan
- **Lupa kata sandi toko:** buka `setup.php`, isi email yang sama dengan kata sandi baru. Semua perangkat akun itu harus masuk lagi.
- **Backup:** ekspor cadangan dari aplikasi secara rutin, atau ekspor database lewat phpMyAdmin.
- **Memperbarui aplikasi:** unggah ulang file yang berubah (jangan timpa `config.php`), lalu tutup dan buka aplikasi dua kali.
- **Sinkronisasi:** perangkat mengecek perubahan tiap 5 detik selama aplikasi terbuka.
