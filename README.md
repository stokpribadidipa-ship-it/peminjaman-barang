# Sistem Informasi Inventaris dan Peminjaman Barang

Aplikasi dashboard Admin PHP Native untuk inventarisasi barang, peminjaman, pengembalian, barcode Code 128, dan laporan.

## Teknologi
- PHP 8.3 Native dan PDO
- MySQL/MariaDB
- Bootstrap 5 dan Bootstrap Icons
- Chart.js
- JsBarcode

## Menjalankan Laragon
1. Pastikan Laragon dan Apache/MySQL aktif.
2. Letakkan folder proyek sebagai `C:\laragon\www\peminjaman_barang`.
3. Buka `http://localhost/peminjaman_barang`.

## Database
Konfigurasi awal berada di `config/database.php`:
- Host: `127.0.0.1`
- Database: `db_peminjaman_barang`
- Username: `root`
- Password: kosong

Import `database/db_peminjaman_barang.sql` atau `db_peminjaman_barang.sql` melalui phpMyAdmin/HeidiSQL jika database belum tersedia.

## Migration barcode
Import atau jalankan `database/migration_barcode.sql` setelah database utama tersedia. Migration memeriksa kolom, index, dan trigger secara idempotent.

## Migration gambar barang
Jalankan `database/migration_gambar_barang.sql` setelah migration barcode. Migration menambahkan kolom gambar barang dan aman dijalankan berulang.

Gambar dapat diunggah saat menambah atau mengedit barang. Format yang diterima adalah JPG, PNG, dan WEBP dengan ukuran maksimal 2 MB; file disimpan di `assets/uploads/barang`.

## Login Admin
Gunakan akun dengan username dan role `admin` yang tersedia pada tabel `users`. Hash password pada data SQL bawaan tidak disertai password plaintext; organisasi harus menetapkan password melalui sistem pengelolaan yang aman sebelum produksi. Akun tidak aktif atau role selain admin tidak dapat masuk dashboard.

## Fitur Admin
- Dashboard statistik dan grafik
- CRUD barang dan kategori
- Upload gambar barang, thumbnail pada daftar, dan tampilan gambar pada detail
- Barcode Code 128 label 50 x 20 mm dan 30 x 10 mm; cetak menghasilkan satu label bernomor untuk setiap stok, contoh `BRG-00901`, `BRG-00902`
- Data pengguna
- Monitoring peminjaman dan pengembalian
- Laporan cetak
- Log aktivitas

## Cetak Barcode
1. Buka **Barcode**.
2. Cari dan pilih satu atau beberapa barang. Jumlah label yang dicetak mengikuti nilai stok saat ini untuk tiap barang.
3. Pilih label besar atau kecil.
4. Gunakan preview atau cetak.
5. Pada dialog browser pilih kertas sesuai label, margin nol atau minimum, dan skala 100%.
6. Untuk mencari label hasil cetak, scan di kolom **Scan Barcode**. Nomor seri label akan diarahkan ke data barang induknya.
