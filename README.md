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

Gambar dapat diunggah saat menambah atau mengedit barang. Format yang diterima adalah JPG, PNG, dan WEBP dengan ukuran maksimal 2 MB; file disimpan di `assets/uploads/barang`. Gambar ditampilkan proporsional tanpa dipotong; bila belum tersedia atau file hilang, aplikasi memakai placeholder lokal `assets/images/no-image.svg`. Gambar produk tidak dicetak pada label barcode.

## Migration VIEW
Jalankan `database/migration_view.sql` setelah database utama dan migration barcode tersedia. Migration membuat atau memperbarui VIEW laporan peminjaman dan inventaris barang tanpa mengubah tabel atau objek database lainnya.

## Migration Unit Barang
Jalankan `database/migration_unit_barang.sql` setelah database utama dan migration barcode. Migration gambar barang tidak menjadi prasyarat. Migration ini membuat tabel unit fisik dan relasi unit-peminjaman, lalu menyimpan kode tetap memakai pola label yang sebelumnya dibuat saat cetak (contoh `BRG-00901`). Kode unit selanjutnya tetap dipakai pada pilihan peminjaman, scan barcode, preview, dan cetak.

Unit yang sedang dipinjam saat migration dipetakan ke transaksi aktif tanpa mengganti riwayat/jumlah lama. Pengajuan menunggu dari sebelum pencatatan unit tidak memiliki kode unit; Petugas harus menolaknya dengan alasan untuk mengajukan ulang. Trigger database mencegah pengajuan tanpa alokasi unit disetujui. Perubahan stok lewat menu Admin menyinkronkan identitas unit. Kode unit yang sudah diterbitkan tetap stabil; perubahan kode model hanya dipakai untuk kode unit yang dibuat kemudian.

## Migration Profil, Struk, dan Denda
Jalankan `database/migration_receipt_profile.sql` setelah database utama, migration barcode, dan migration unit barang. Migration menambahkan email/foto profil Admin, kode bukti transaksi, waktu persetujuan/pengembalian, pengaturan tarif denda, status pembayaran, serta trigger dan stored procedure transaksi. Untuk menjaga data lama, transaksi historis tidak diberi kode atau waktu buatan; denda historis di atas nol ditandai `belum_lunas`.

Di phpMyAdmin pilih `db_peminjaman_barang`, buka **Import**, pilih file migration, lalu jalankan. Di HeidiSQL buka database yang sama, muat file SQL ke tab query dan jalankan seluruh script. Pastikan klien menerima perintah `DELIMITER` dan **jangan** menjalankan script ini pada database yang sedang dipakai tanpa backup terlebih dahulu. Tarif awal yang disetel adalah Rp2.000 per unit per hari; Admin dapat mengubah tarif melalui menu **Tarif Denda**. Tarif dan jumlah hari berlaku dicatat saat pengembalian, sehingga perubahan tarif hanya memengaruhi transaksi pengembalian berikutnya.

Tanggal jatuh tempo yang hanya menyimpan tanggal dianggap berlaku sampai pukul 23:59:59 WIB pada hari itu. Keterlambatan sebagian hari dibulatkan ke satu hari penuh; denda dihitung sebagai hari terlambat × tarif per hari per unit × jumlah unit. Petugas hanya menandai pembayaran sebagai lunas setelah pembayaran benar-benar diverifikasi.

### Nota transaksi
Nota peminjaman baru tersedia setelah peminjaman disetujui dan memiliki kode transaksi. Nota pengembalian tersedia setelah pengembalian diproses dan memiliki kode transaksi. Transaksi historis tanpa kode tidak mendapat nota baru secara otomatis.

- Admin dan Petugas memakai tombol **Lihat Nota** atau **Cetak Nota** dari daftar/detail transaksi. Cetak membuka nota yang sama dalam ukuran thermal 58 mm atau 80 mm; pilih ukuran kertas lalu gunakan tombol cetak browser.
- Peminjam hanya dapat membuka **Lihat Nota** untuk transaksi miliknya sendiri. Endpoint `transaksi/cetak.php` memeriksa role dan menolak Peminjam; nota Peminjam juga disembunyikan saat browser mencoba mencetak halaman lihat.
- Permintaan cetak memverifikasi ID, status transaksi, dan kode transaksi. Cetak ulang hanya membaca transaksi; tidak membuat transaksi baru atau mengubah denda/status pembayaran.
- Nota pengembalian menampilkan status pembayaran denda yang tersimpan saat nota dibuka.

Verifikasi setelah migration:

```sql
SHOW FULL TABLES WHERE Table_type = 'VIEW';
SHOW COLUMNS FROM users;
SHOW COLUMNS FROM peminjaman;
SHOW COLUMNS FROM pengembalian;
SELECT * FROM pengaturan_denda;
SHOW PROCEDURE STATUS WHERE Db = 'db_peminjaman_barang'
  AND Name IN ('sp_setujui_peminjaman', 'sp_proses_pengembalian');
SHOW TRIGGERS FROM db_peminjaman_barang
  WHERE `Trigger` = 'trg_peminjaman_receipt_bu';
```

## Backup & Restore Database
Menu **Backup & Restore** hanya tersedia untuk Admin. Backup mencakup database `db_peminjaman_barang`, data, routine, trigger, event, dan view melalui executable MySQL yang ditentukan di `config/backup.php`. Pada Laragon, path default mengarah ke MySQL 8.4.3; atur environment variable `MYSQL_BINARY` dan `MYSQLDUMP_BINARY` bila lokasi executable berbeda.

Arsip backup, backup pengaman, riwayat JSON, dan kunci integritas disimpan secara privat di folder `peminjaman_barang_backups` yang satu tingkat di atas document root. Lokasi dapat diubah menggunakan environment variable `PEMINJAMAN_BACKUP_DIR`, tetapi harus tetap di luar document root dan dapat ditulis oleh PHP. Pastikan PHP mengizinkan upload yang sesuai dengan batas 256 MB (termasuk `upload_max_filesize` dan `post_max_size`).

Restore menerima file SQL hasil backup bertanda tangan dari aplikasi yang sama. Tanda tangan HMAC mencegah file SQL yang diedit atau tidak tepercaya dieksekusi. Sebelum restore dijalankan, aplikasi memvalidasi integritas dan kelengkapan objek yang diharapkan lalu membuat backup pengaman terpisah. Bila restore gagal, aplikasi mencoba memulihkan backup pengaman dan melaporkan hasilnya.

## Login Multi-Role
Login mendukung akun aktif dengan role `admin`, `petugas`, dan `peminjam`. Admin tetap masuk ke dashboard Admin; role `petugas` dan `peminjam` diarahkan ke dashboard masing-masing dan tidak memperoleh akses ke halaman Admin.

Seeder akun uji bersifat CLI-only dan idempoten. Akun yang username-nya sudah ada akan dilewati tanpa mengubah password, role, atau status. Untuk membuat akun yang belum ada di Laragon PowerShell, atur password melalui environment sementara, lalu jalankan:

```powershell
$env:SEED_PEMINJAM_PASSWORD = '<password awal peminjam>'
$env:SEED_PETUGAS_PASSWORD = '<password awal petugas>'
$env:SEED_PEMINJAM_PHONE = '<nomor 10-13 digit>'
$env:SEED_PETUGAS_PHONE = '<nomor 10-13 digit>'
& 'C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe' 'C:\laragon\www\peminjaman_barang\database\seed_default_accounts.php'
Remove-Item Env:SEED_PEMINJAM_PASSWORD
Remove-Item Env:SEED_PETUGAS_PASSWORD
Remove-Item Env:SEED_PEMINJAM_PHONE
Remove-Item Env:SEED_PETUGAS_PHONE
```

Seeder menyimpan hasil `password_hash(..., PASSWORD_DEFAULT)` dan nomor telepon 10-13 digit. Username akun uji adalah `peminjam` (role `peminjam`) dan `petugas` (role `petugas`), keduanya berstatus aktif. Akun yang sudah tersedia tidak diubah. Password awal uji tidak disimpan dalam repository; ganti password setelah pengujian dan jangan gunakan kredensial uji di lingkungan produksi.

## Fitur Admin
- Dashboard statistik dan grafik
- CRUD barang dan kategori
- Upload gambar barang, thumbnail pada daftar, dan tampilan gambar pada detail
- Barcode Code 128 label 80 x 20 mm dan 30 x 10 mm tanpa gambar produk; cetak massal memakai kertas A4 landscape dengan grid 3 kolom dan memakai kode unit persisten, contoh `BRG-00901`, `BRG-00902`
- Data pengguna
- Monitoring peminjaman dan pengembalian
- Ringkasan denda berdasarkan hari, minggu, bulan, tahun, atau semua periode
- Laporan cetak
- Log aktivitas
- Profil Admin: nama, username, email, nomor telepon 10-13 digit, foto profil, dan penggantian password
- Pengaturan tarif denda keterlambatan

## Portal Petugas dan Peminjam
- Login diarahkan ke sidebar dan dashboard sesuai role; setiap halaman portal memeriksa role serta status akun aktif dari database.
- Petugas dapat melihat inventaris, meninjau pengajuan, menyetujui/menolak (alasan tersimpan pada `peminjaman.catatan`), memproses pengembalian melalui stored procedure, melihat data Peminjam, laporan, log milik akun sendiri, serta mengelola profil dan password.
- Peminjam dapat melihat katalog, mencari barang, mengajukan peminjaman, dan melihat pengajuan, pinjaman aktif, riwayat, serta denda yang dibatasi berdasarkan akun yang login. Setiap pengajuan baru memilih satu kode unit unik, lalu backend memeriksa status akun, kuota maksimal 3 unit, status unit, dan ketersediaan stok di dalam transaksi dengan row locking.
- Setiap pengajuan baru mewakili tepat satu kode unit unik, tidak ada input jumlah. Peminjam boleh memilih unit lain dari model barang yang sama, tetapi kode unit yang menunggu/disetujui tidak dapat dipakai Peminjam lain sebelum dikembalikan atau pengajuan ditolak.
- Notifikasi dibentuk dari pengajuan, tenggat pinjaman, keterlambatan, serta denda pada tabel transaksi; tidak ada tabel notifikasi tambahan.
- Database belum memiliki status pembatalan atau kolom waktu persetujuan terpisah, jadi menu tidak menawarkan pembatalan dan riwayat tidak mengarang waktu persetujuan. Kode unit yang sama hanya dapat terhubung ke satu transaksi menunggu/disetujui pada satu waktu; kode unit yang berbeda pada model yang sama tetap dapat dipinjam terpisah.
- Perubahan data transaksi menggunakan prosedur yang sudah ada dan form perubahan profil/proses dilindungi CSRF. Petugas hanya membaca data master barang dan tidak dapat mengubah akun Peminjam/Admin.
- Nomor telepon pada profil Admin, Petugas, dan Peminjam wajib 10-13 digit angka; akun lama dengan data kosong/tidak valid ditandai di Data Pengguna dan dapat diperbaiki pemiliknya di Profil.
- Dashboard Admin menghitung total denda, nilai belum lunas/lunas, dan jumlah transaksi terlambat dari data pengembalian. Filter periode menggunakan tanggal WIB: hari ini, minggu ini, bulan ini, tahun ini, atau semua periode.
- Kode transaksi dan struk disediakan untuk persetujuan peminjaman dan pengembalian baru; transaksi lama tetap dapat dibaca namun tidak memperoleh kode buatan secara retroaktif. Pembayaran denda dicatat dan diverifikasi oleh Petugas.

## Cetak Barcode
1. Buka **Barcode**.
2. Cari dan pilih satu atau beberapa barang. Jumlah label yang dicetak mengikuti nilai stok saat ini untuk tiap barang.
3. Pilih label besar atau kecil.
4. Gunakan preview atau cetak.
5. Pada dialog browser pilih kertas sesuai label, margin nol atau minimum, dan skala 100%.
6. Untuk mencari label hasil cetak, scan di kolom **Scan Barcode**. Nomor seri label akan diarahkan ke data barang induknya.
