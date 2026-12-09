# Sistem Informasi Inventaris dan Peminjaman Barang

Dokumentasi resmi aplikasi web untuk pengelolaan aset/barang, kategori, satuan unit fisik, peminjaman, persetujuan, pengembalian, denda, barcode, laporan, profil pengguna, dan backup database.

## Daftar Isi

1. [Gambaran Umum](#gambaran-umum)
2. [Teknologi](#teknologi)
3. [Responsivitas UI](#responsivitas-ui)
4. [Struktur Project](#struktur-project)
5. [Arsitektur Sistem](#arsitektur-sistem)
6. [Role dan Hak Akses](#role-dan-hak-akses)
7. [Alur Sistem](#alur-sistem)
8. [Dokumentasi Database](#dokumentasi-database)
9. [Struktur Folder dan File Penting](#struktur-folder-dan-file-penting)
10. [Instalasi dan Konfigurasi Laragon](#instalasi-dan-konfigurasi-laragon)
11. [Keamanan](#keamanan)
12. [Pengujian Manual](#pengujian-manual)
13. [Fitur dan Batasan](#fitur-dan-batasan)
14. [Kontribusi dan Pengembangan](#kontribusi-dan-pengembangan)

---

## Gambaran Umum

**Nama proyek:** Sistem Informasi Inventaris dan Peminjaman Barang

Aplikasi ini berbasis PHP Native dan MySQL untuk mengelola inventaris barang, kategori, unit fisik, pengajuan peminjaman, persetujuan oleh Petugas, pengembalian, perhitungan denda keterlambatan, barcode/unit, laporan, profil, log aktivitas, serta backup dan restore database.

Permasalahan yang dibantu oleh sistem ini:

- pencatatan master barang dan kategori;
- identifikasi barang berdasarkan kode model dan kode unit fisik;
- pembatasan kuota serta ketersediaan unit pada saat peminjaman;
- pencatatan persetujuan, penolakan, dan pengembalian;
- perhitungan denda berdasarkan waktu jatuh tempo;
- pemisahan akses Admin, Petugas, dan Peminjam;
- pencatatan audit aktivitas dan penyediaan nota transaksi;
- pembuatan arsip database yang dapat dipulihkan.

Manfaat utamanya adalah mengurangi pencatatan manual, meminimalkan penggunaan unit yang belum tersedia, menjaga jejak transaksi, dan menyediakan informasi laporan yang terpusat.

---

## Teknologi

| Teknologi | Versi/Varian yang Terlihat | Fungsi Aktual |
|---|---|---|
| PHP Native | 8.3.37 pada dump SQL awal | Backend, session, validasi, upload, dan PDF-free pencetakan browser |
| PDO | PHP Data Objects | Koneksi dan prepared statement MySQL |
| MySQL | 8.4.3 pada Laragon/dump SQL | Penyimpanan data, transaksi, trigger, function, procedure, dan view |
| HTML5 | Browser modern | Struktur halaman |
| CSS3 | CSS native proyek | Layout dashboard, responsivitas, barcode, dan nota |
| Bootstrap | 5.3.3 | Komponen UI dan responsivitas |
| Bootstrap Icons | 1.11.3 | Ikon navigasi dan aksi |
| JavaScript | Vanilla JS | Interaksi UI, pencarian, preview, dan cetak |
| Chart.js | 4.4.7 | Grafik dashboard Admin |
| JsBarcode | 3.11.6 | Generate barcode Code128 |
| Apache | Melalui Laragon | Web server |
| Laragon | Lingkungan Windows | Menjalankan PHP, Apache, dan MySQL |

Tidak ada framework PHP, ORM, Composer, atau paket build frontend yang dicatat sebagai dependensi proyek.

---

## Responsivitas UI

Layout memakai stylesheet bersama `assets/css/style.css` yang dimuat oleh halaman login dan shell Admin, Petugas, serta Peminjam. Layout dasar menggunakan pola mobile-first:

- Lebar di bawah 992 px memakai sidebar drawer dengan overlay, tombol buka/tutup, tombol Escape, dan penutupan setelah menu dipilih.
- Mulai 992 px sidebar kembali menjadi navigasi tetap; konten dan navbar mengalokasikan ruang sesuai lebar sidebar.
- Kartu statistik dan katalog mengikuti grid Bootstrap, sedangkan tabel lebar digulir di dalam area tabel agar halaman tidak melebar.
- Form, tombol, alert, pagination, dropdown, dan modal diberi aturan layar kecil; modal restore memakai dialog scrollable.
- Preview barcode menyesuaikan layar melalui aturan `@media screen` di `assets/css/barcode.css`. Aturan `@media print` tetap menetapkan label 80 × 20 mm, 30 × 10 mm, dan grid A4 tiga kolom.
- Nota memakai stylesheet mandiri dengan pilihan thermal 58 mm / 80 mm dan aturan cetak tersendiri; perubahan layout aplikasi tidak mengubah ukuran kertas cetak.

Pemeriksaan browser lokal dilakukan pada login, 12 rute utama Admin, 9 rute Petugas, dan 8 rute Peminjam di ukuran 320 × 568, 375 × 667, 390 × 844, 430 × 932, 768 × 1024, 1024 × 768, 1366 × 768, dan 1920 × 1080. Semua rute yang diperiksa merender konten utama tanpa horizontal overflow dokumen; tabel lebar tetap dapat digulir di area tabel. Drawer diuji buka/tutup untuk role Petugas dan Peminjam. Nota peminjaman serta pengembalian Peminjam diperiksa pada ukuran thermal 58 mm dan 80 mm di semua ukuran layar; tidak muncul kontrol cetak untuk Peminjam dan halaman tidak melebar. Preview/cetak barcode ukuran besar, kecil, dan massal juga diperiksa di delapan ukuran layar tanpa overflow. Gaya cetak mempertahankan ukuran label 80 × 20 mm dan 30 × 10 mm serta grid A4 tiga kolom; grid massal menyesuaikan menjadi dua kolom di tablet dan satu kolom di layar kecil.

Pemeriksaan memakai sesi Admin yang sudah tersedia serta login/logout akun uji Petugas dan Peminjam; autentikasi tercatat sebagai aktivitas login/logout biasa. Setelah autentikasi, pengujian hanya membuka halaman GET dan tidak menjalankan proses peminjaman, persetujuan, pengembalian, unggah, backup, atau restore. Rute detail/form yang tidak termasuk daftar utama dan alur aksi tetap perlu diverifikasi manual menggunakan checklist Pengujian Manual.

---

## Struktur Project

```text
peminjaman_barang/
├── admin/
│   ├── backup_restore/
│   ├── barang/
│   ├── barcode/
│   ├── denda/
│   ├── kategori/
│   ├── laporan/
│   ├── log/
│   ├── peminjaman/
│   ├── pengembalian/
│   ├── pengguna/
│   ├── profil/
│   └── dashboard.php
├── petugas/
│   ├── barang/
│   ├── laporan/
│   ├── log/
│   ├── peminjam/
│   ├── pengajuan/
│   ├── pengembalian/
│   ├── pinjaman/
│   ├── dashboard.php
│   └── profil.php
├── peminjam/
│   ├── denda/
│   ├── katalog/
│   ├── pengajuan/
│   ├── pinjaman/
│   ├── riwayat/
│   ├── ajukan.php
│   ├── dashboard.php
│   └── profil.php
├── assets/
│   ├── css/
│   ├── js/
│   ├── images/
│   └── uploads/
│       ├── barang/
│       └── profil/
├── config/
│   ├── backup.php
│   └── database.php
├── database/
│   ├── db_peminjaman_barang.sql
│   ├── migration_barcode.sql
│   ├── migration_gambar_barang.sql
│   ├── migration_view.sql
│   ├── migration_unit_barang.sql
│   ├── migration_receipt_profile.sql
│   └── seed_default_accounts.php
├── includes/
│   ├── auth.php
│   ├── footer.php
│   ├── functions.php
│   ├── header.php
│   ├── navbar.php
│   ├── role_auth.php
│   ├── role_helpers.php
│   ├── role_navbar.php
│   ├── role_sidebar.php
│   └── sidebar.php
├── transaksi/
│   ├── cetak.php
│   └── struk.php
├── index.php
├── login.php
├── logout.php
└── README.md
```

| Folder/File | Fungsi |
|---|---|
| `admin/` | Modul Dashboard dan manajemen Admin |
| `petugas/` | Modul operasional Petugas |
| `peminjam/` | Modul katalog dan layanan Peminjam |
| `assets/` | CSS, JavaScript, placeholder, gambar barang, dan foto profil |
| `config/` | Konfigurasi PDO dan lokasi executable/storage backup |
| `database/` | SQL utama, migration idempotent, dan seeder CLI |
| `includes/` | Fungsi umum, session, autentikasi, RBAC, dan layout |
| `transaksi/` | Nota termal, pemeriksaan cetak, dan layout browser |

---

## Arsitektur Sistem

```mermaid
flowchart TD
    A[Pengguna Browser] --> B[Login PHP]
    B --> C[Autentikasi Session dan RBAC]
    C --> D[Admin]
    C --> E[Petugas]
    C --> F[Peminjam]
    D --> G[Modul PHP Native]
    E --> G
    F --> G
    G --> H[Validasi Input dan CSRF]
    G --> I[Stored Procedure dan Trigger]
    H --> J[PDO Prepared Statement]
    I --> J
    J --> K[(MySQL db_peminjaman_barang)]
    G --> L[Upload Gambar dan Foto]
    G --> M[File Backup Privat]
```

Pendekatan backend bersifat modular berbasis PHP Native: setiap role memiliki folder dan halaman, session menyimpan identitas yang login, dan proses database dilakukan melalui PDO. Form mutasi yang relevan menggunakan CSRF. Beberapa transaksi kritis memanfaatkan stored procedure, trigger, row locking, dan transaksi PHP.

---

## Role dan Hak Akses

| Fitur | Admin | Petugas | Peminjam |
|---|---|---|---|
| Dashboard ringkasan | Ya | Ya | Ya |
| Kelola barang dan kategori | Ya | Tidak dapat mengubah master | Tidak |
| Melihat detail barang | Ya | Ya | Ya |
| Barcode dan cetak label | Ya | Tidak ada menu terkait pada sidebar saat ini | Tidak |
| Data pengguna | Ya | Melihat daftar Peminjam | Tidak |
| Persetujuan/penolakan peminjaman | Monitoring | Ya | Tidak |
| Pengajuan peminjaman | Tidak | Tidak | Ya |
| Memproses pengembalian | Monitoring | Ya | Tidak |
| Informasi denda | Ya, termasuk pengaturan dan ringkasan | Meninjau status dan data operasional | Milik sendiri |
| Laporan | Ya | Ya | Tidak |
| Log aktivitas | Ya | Log milik akun sendiri sesuai implementasi halaman | Tidak ada menu |
| Profil akun | Ya | Ya | Ya |
| Backup dan restore | Ya | Tidak | Tidak |
| Nota peminjaman | Melihat dan mencetak setelah disetujui | Melihat dan mencetak setelah disetujui | Melihat milik sendiri, tanpa cetak |
| Nota pengembalian | Melihat dan mencetak setelah diproses | Melihat dan mencetak setelah diproses | Melihat milik sendiri, tanpa cetak |

### Admin

- dashboard statistik, grafik peminjaman, ringkasan kondisi dan denda;
- CRUD kategori dan barang;
- upload gambar barang;
- barcode satuan/massal Code128;
- data pengguna;
- monitoring peminjaman dan pengembalian;
- pengaturan tarif denda;
- laporan;
- log aktivitas;
- profil Admin;
- backup dan restore database.

### Petugas

- dashboard operasional;
- melihat katalog dan detail barang;
- meninjau pengajuan Peminjam;
- menyetujui atau menolak pengajuan beserta alasan penolakan;
- memproses pengembalian;
- memverifikasi pembayaran denda;
- melihat daftar/detail Peminjam;
- laporan dan log milik akun;
- mengelola profil dan password.

### Peminjam

- dashboard pinjaman aktif dan kuota;
- katalog barang, pencarian, dan filter kategori;
- memilih satu kode unit fisik;
- mengajukan satu unit dengan tanggal pinjam dan batas kembali;
- melihat pengajuan miliknya;
- melihat pinjaman aktif;
- melihat riwayat dan denda miliknya;
- melihat profil dan mengubah password.

---

## Alur Sistem

### 1. Login

1. Pengguna membuka `login.php` dan mengirim CSRF, username, dan password.
2. Sistem mencari akun melalui prepared statement.
3. Password PHP modern diverifikasi menggunakan `password_verify()`. Kode login juga mempertahankan fallback untuk hash lama/plaintext agar akun lama tetap dapat masuk.
4. Sistem memeriksa role dan status `aktif`.
5. Session diatur untuk Admin pada `$_SESSION['admin']`, sedangkan Petugas dan Peminjam pada `$_SESSION['user']`.
6. Pengguna diarahkan ke dashboard sesuai role.

### 2. Inventaris dan Unit Barang

1. Admin memilih kategori.
2. Admin menambah atau mengubah barang beserta stok, kondisi, deskripsi, dan gambar.
3. `migration_barcode.sql` memastikan kolom barcode model/barang, memakai `kode_barang` sebagai nilai awal, dan membuat barcode unik.
4. `migration_unit_barang.sql` menyimpan satu row pada `barang_unit` untuk tiap unit fisik.
5. `kode_barang` adalah identitas model barang; `kode_unit` adalah identitas fisik unik, contoh `BRG-00901`.
6. Perubahan stok/master melalui aplikasi disinkronkan dengan unit melalui mekanisme migration dan trigger unit.
7. Gambar disimpan sebagai file acak di `assets/uploads/barang/`; halaman memakai placeholder lokal jika file tidak tersedia.

### 3. Barcode

- format kode: JsBarcode `CODE128`;
- label besar: `8 × 2 cm`;
- label kecil: `3 × 1 cm`;
- preview satuan dan massal menampilkan nama barang, barcode, dan kode unit tanpa gambar produk;
- cetak massal A4 memakai grid 3 kolom;
- scan barcode mengarah ke barang/unit yang sesuai berdasarkan implementasi endpoint barcode.

### 4. Pengajuan Peminjaman

1. Peminjam memilih satu `barang_unit` berstatus `tersedia`.
2. Peminjam memasukkan tanggal pinjam dan batas pengembalian.
3. Backend memeriksa session, status akun aktif, stok, status unit, kuota aktif, dan duplikasi unit.
4. Maksimal keseluruhan adalah 3 unit aktif atau menunggu pada aplikasi/PDO saat ini.
5. Sistem membuat transaksi `menunggu` berjumlah 1 untuk unit baru.
6. Row `peminjaman_unit` mengaitkan transaksi dengan unit.
7. Petugas menyetujui atau menolak pengajuan.

Peminjaman dua unit dengan nama/kategori sama diperbolehkan bila kedua unit fisiknya memiliki kode unit berbeda dan tersedia. Pembatasan yang diterapkan adalah pada kode unit, bukan nama barang atau kategori.

### 5. Persetujuan dan Pengembalian

Persetujuan melalui `sp_setujui_peminjaman`:

- memeriksa status `menunggu`;
- memeriksa stok;
- mengurangi stok;
- membuat kode transaksi `PJM-XXXXXXXX`;
- menyimpan waktu persetujuan dan batas pengembalian.

Pengembalian melalui `sp_proses_pengembalian`:

- memeriksa status `disetujui`;
- memvalidasi kondisi dan kode pengembalian `KMB-XXXXXXXX`;
- membaca tarif denda saat transaksi pengembalian;
- menghitung keterlambatan;
- menyimpan snapshot denda, tarif, status pembayaran, waktu, dan petugas;
- menyelesaikan transaksi dalam satu transaksi database.

Trigger unit mengembalikan unit ke status `tersedia` pada penolakan/pengembalian dan mengubah status menjadi `dipinjam` setelah persetujuan.

Saat pengajuan ditolak karena kuota sudah mencapai 3, halaman Peminjam menampilkan alert khusus berisi jumlah pinjaman dan tautan ke daftar pinjaman aktif. Setelah Petugas memproses pengembalian, alert berhasil menampilkan jumlah hari terlambat, nominal denda, tarif harian per unit, status pembayaran awal, dan kode nota pengembalian. Nilai alert diambil dari hasil stored procedure, bukan dihitung ulang di tampilan.

### 6. Perhitungan Denda

Deadline utama adalah `batas_kembali_at` atau fallback `tgl_kembali_rencana` sampai pukul `23:59:59` WIB.

```text
detik_terlambat = max(waktu_pengembalian - batas_kembali_at, 0)
hari_terlambat = ceil(detik_terlambat / 86400)
denda = hari_terlambat × tarif_per_hari × jumlah unit
```

Implementasi stored procedure menggunakan `CEIL(TIMESTAMPDIFF(SECOND, batas_kembali_at, waktu_aktual) / 86400)` lalu dibatasi minimal 0. Tarif awal adalah Rp2.000 per hari per unit. Tarif saat pengembalian disimpan pada `pengembalian.tarif_denda_per_hari` dan perubahan tarif berikutnya tidak mengubah transaksi lama.

Contoh pengujian **hanya pada database uji terisolasi**: batas pengembalian `2026-12-06` berarti deadline `2026-12-06 23:59:59` WIB. Jika pengembalian dicatat `2026-12-09 13:12:54` WIB, jaraknya lebih dari 2 hari dan kurang dari 3 hari penuh, lalu dibulatkan ke atas menjadi **3 hari terlambat**. Untuk 1 unit dengan tarif contoh Rp2.000/hari, denda yang diharapkan adalah **3 × Rp2.000 × 1 = Rp6.000**. Tarif nyata mengikuti `pengaturan_denda`; jangan menjalankan pengujian transaksi pada database produksi.

Status denda:

- `tidak_ada_denda`;
- `belum_lunas`;
- `lunas`.

Petugas dapat memverifikasi status lunas melalui proses pembayaran denda.

### 7. Nota

- nota peminjaman tersedia hanya ketika status `disetujui`/`dikembalikan` dan `kode_transaksi` tersedia;
- nota pengembalian tersedia setelah row pengembalian memiliki `kode_transaksi`;
- Admin dan Petugas dapat melihat serta mencetak;
- Peminjam hanya dapat melihat nota miliknya;
- endpoint cetak menolak Peminjam;
- kode transaksi unik tidak membuat transaksi baru saat dicetak ulang;
- cetak ulang tidak mengubah denda atau status pembayaran;
- ukuran pilihan thermal adalah 58 mm dan 80 mm.

### 8. Backup dan Restore

- backup dan restore hanya tersedia untuk Admin;
- executable `mysqldump` dan `mysql` dikonfigurasi di `config/backup.php`;
- default Windows: folder MySQL Laragon dan folder privat satu tingkat di atas document root;
- backup disimpan di folder privat `peminjaman_barang_backups`, bukan di dalam document root;
- backup SQL ditandatangani HMAC;
- restore memvalidasi tanda tangan/integritas, membuat backup pengaman, lalu menjalankan restore;
- kegagalan restore berusaha dipulihkan menggunakan backup pengaman.

---

## Dokumentasi Database

**Database:** `db_peminjaman_barang`

**Engine:** InnoDB, karakter `utf8mb4_general_ci` pada SQL utama.

### Tabel

| Nama Objek | Jenis | Fungsi |
|---|---|---|
| `users` | Tabel | Akun, password, role, status, nomor telepon, email, dan foto profil |
| `kategori` | Tabel | Kategori barang |
| `barang` | Tabel | Barang/model, stok, kondisi, deskripsi, barcode, dan gambar |
| `barang_unit` | Tabel | Unit fisik, nomor unit, kode unit unik, dan status unit |
| `peminjaman` | Tabel | Pengajuan dan transaksi peminjaman |
| `peminjaman_unit` | Tabel | Relasi transaksi peminjaman ke unit fisik |
| `pengembalian` | Tabel | Catatan pengembalian, denda, tarif, dan status pembayaran |
| `log_aktivitas` | Tabel | Jejak login dan perubahan aktivitas |
| `pengaturan_denda` | Tabel | Tarif denda aktif dan pengguna yang mengubahnya |

### Kolom Tambahan dari Migration

| Tabel | Kolom |
|---|---|
| `users` | `email`, `foto_profil` |
| `barang` | `barcode`, `gambar` |
| `peminjaman` | `kode_transaksi`, `tgl_disetujui`, `batas_kembali_at` |
| `pengembalian` | `kode_transaksi`, `tgl_kembali_at`, `tarif_denda_per_hari`, `status_pembayaran`, `dibayar_pada`, `id_petugas_verifikasi` |

### Relasi Utama

- `barang.id_kategori` → `kategori.id_kategori`;
- `peminjaman.id_user` → `users.id_user`;
- `peminjaman.id_barang` → `barang.id_barang`;
- `peminjaman.id_petugas` → `users.id_user`;
- `pengembalian.id_peminjaman` → `peminjaman.id_peminjaman`;
- `pengembalian.id_petugas` → `users.id_user`;
- `pengembalian.id_petugas_verifikasi` → `users.id_user`;
- `barang_unit.id_barang` → `barang.id_barang`;
- `peminjaman_unit.id_peminjaman` → `peminjaman.id_peminjaman`;
- `peminjaman_unit.id_unit` → `barang_unit.id_unit`;
- `pengaturan_denda.diubah_oleh` → `users.id_user`;
- `log_aktivitas.id_user` → `users.id_user`, dengan `ON DELETE SET NULL`.

### Stored Procedure

| Nama | Fungsi |
|---|---|
| `sp_ajukan_peminjaman` | Membuat transaksi menunggu dan mengecek kuota fungsi lama |
| `sp_setujui_peminjaman` | Validasi, pengurangan stok, persetujuan, dan kode peminjaman |
| `sp_tolak_peminjaman` | Menolak pengajuan dan menyimpan catatan |
| `sp_proses_pengembalian` | Menghitung denda, menyimpan pengembalian, kode pengembalian, dan status pembayaran |
| `migration_seed_barang_unit_v1` | Prosedur sementara migration unit; dibuat dan dihapus saat migration dijalankan |
| `migration_receipt_profile_v1` | Prosedur sementara migration profil/nota; dibuat dan dihapus saat migration dijalankan |

### Function

| Nama | Fungsi |
|---|---|
| `fn_hitung_denda` | Perhitungan lama/dasar berdasarkan hari × jumlah × Rp2.000 |
| `fn_pinjam_aktif` | Menghitung jumlah transaksi `menunggu`/`disetujui` milik Peminjam |

Function lama tetap ada pada SQL utama; perhitungan pengembalian baru snapshot tarif mengikuti `pengaturan_denda` pada stored procedure migration.

### Trigger

| Nama | Jenis/Fungsi |
|---|---|
| `trg_barang_bi_barcode` | Mengisi barcode dari `kode_barang` saat INSERT |
| `trg_alat_bu_cek_stok` | Mencegah stok barang negatif |
| `trg_peminjaman_ai_log` | Membuat log setelah pengajuan |
| `trg_peminjaman_au_log` | Membuat log saat status peminjaman berubah |
| `trg_pengembalian_ai` | Mengembalikan stok dan mengubah status peminjaman saat pengembalian dicatat |
| `trg_peminjaman_receipt_bu` | Wajibkan kode PJM dan isi waktu/batas saat persetujuan |
| `trg_peminjaman_unit_bi` | Validasi alokasi unit pada INSERT |
| `trg_peminjaman_unit_ai` | Reservasi unit saat alokasi dibuat |
| `trg_peminjaman_unit_bu` | Validasi jumlah unit saat persetujuan |
| `trg_peminjaman_unit_au` | Mengubah status unit saat status peminjaman berubah |

### View

| Nama | Fungsi |
|---|---|
| `v_laporan_peminjaman` | Gabungan peminjaman, Peminjam, barang, kategori, dan pengembalian; denda tanpa pengembalian bernilai 0 |
| `v_inventaris_barang` | Informasi aset beserta stok tersedia, jumlah sedang dipinjam, dan total aset |

### ERD

```mermaid
erDiagram
    users ||--o{ peminjaman : mengajukan
    users ||--o{ peminjaman : memproses
    users ||--o{ pengembalian : menerima
    users ||--o{ pengembalian : memverifikasi
    users ||--o{ log_aktivitas : menghasilkan
    users ||--o{ pengaturan_denda : mengubah
    kategori ||--o{ barang : mengelompokkan
    barang ||--o{ barang_unit : memiliki
    barang ||--o{ peminjaman : diajukan
    peminjaman ||--o| pengembalian : menghasilkan
    peminjaman ||--o{ peminjaman_unit : dialokasikan
    barang_unit ||--o{ peminjaman_unit : digunakan

    users {
        int id_user PK
        string nama_lengkap
        string username UK
        string password
        string email
        string foto_profil
        enum role
        string no_telp
        enum status
    }
    kategori {
        int id_kategori PK
        string nama_kategori UK
    }
    barang {
        int id_barang PK
        int id_kategori FK
        string kode_barang UK
        string barcode UK
        string gambar
        string nama_barang
        int stok
        enum kondisi
    }
    barang_unit {
        int id_unit PK
        int id_barang FK
        int nomor_unit
        string kode_unit UK
        enum status
    }
    peminjaman {
        int id_peminjaman PK
        string kode_transaksi UK
        int id_user FK
        int id_barang FK
        int id_petugas FK
        int jumlah
        enum status
        date tgl_kembali_rencana
        datetime batas_kembali_at
    }
    peminjaman_unit {
        int id_peminjaman PK_FK
        int id_unit PK_FK
    }
    pengembalian {
        int id_pengembalian PK
        string kode_transaksi UK
        int id_peminjaman FK
        int id_petugas FK
        int id_petugas_verifikasi FK
        decimal denda
        decimal tarif_denda_per_hari
        enum status_pembayaran
        datetime dibayar_pada
    }
    pengaturan_denda {
        tinyint id_pengaturan PK
        decimal tarif_per_hari
        int diubah_oleh FK
    }
    log_aktivitas {
        int id_log PK
        int id_user FK
        string aktivitas
        text keterangan
        timestamp waktu
    }
```

---

## Struktur Folder dan File Penting

| File Utama | Fungsi Aktual |
|---|---|
| `config/database.php` | Koneksi PDO ke `db_peminjaman_barang`, charset UTF-8, exception mode, prepared statement tidak emulated |
| `config/backup.php` | Lokasi executable MySQL/mysqldump dan penyimpanan backup privat |
| `includes/auth.php` | Membatasi halaman Admin |
| `includes/role_auth.php` | Memvalidasi session dan status role Petugas/Peminjam |
| `includes/role_helpers.php` | Helper constraint unik, pemanggilan procedure, dan validasi tanggal |
| `includes/functions.php` | Escaping, CSRF, redirect, flash, log, format rupiah, validasi telepon, upload gambar/foto, dan fallback gambar |
| `login.php` | Autentikasi, CSRF, session, dan pemetaan dashboard berdasarkan role |
| `logout.php` | Penghapusan session login |
| `index.php` | Pengalihan pengguna ke dashboard/login |
| `transaksi/struk.php` | Query kepemilikan, validasi transaksi/kode, dan layout nota 58/80 mm |
| `transaksi/cetak.php` | Mencegah Peminjam dan role lain mengakses fungsi cetak |
| `database/seed_default_accounts.php` | Seeder CLI akun uji Peminjam/Petugas tanpa mengganti akun yang sudah ada |

---

## Instalasi dan Konfigurasi Laragon

1. Instal Laragon dan PHP versi yang mendukung aplikasi.
2. Aktifkan Apache dan MySQL 8.4.
3. Letakkan project di:

```text
C:\laragon\www\peminjaman_barang
```

4. Buat database `db_peminjaman_barang`.
5. Import SQL utama:

```text
database/db_peminjaman_barang.sql
```

6. Jalankan migration dalam urutan berikut:

```text
database/migration_barcode.sql
database/migration_gambar_barang.sql
database/migration_view.sql
database/migration_unit_barang.sql
database/migration_receipt_profile.sql
```

Urutan `migration_unit_barang.sql` sebaiknya sebelum `migration_receipt_profile.sql` karena migration nota menyempurnakan alur transaksi, sedangkan migration unit menyediakan alokasi satu unit fisik. Migration view dapat dijalankan setelah tabel utama tersedia.

7. Periksa `config/database.php`:

```php
$dbHost = '127.0.0.1';
$dbName = 'db_peminjaman_barang';
$dbUser = 'root';
$dbPass = '';
$dbCharset = 'utf8mb4';
```

Sesuaikan konfigurasi tersebut dengan akun MySQL lokal yang digunakan. Jangan menyimpan password produksi pada repository.

8. Periksa executable backup di `config/backup.php`; untuk Laragon Windows dapat menggunakan variabel:

```powershell
$env:MYSQL_BINARY = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe'
$env:MYSQLDUMP_BINARY = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe'
$env:PEMINJAMAN_BACKUP_DIR = 'C:\laragon\peminjaman_barang_backups'
```

Folder backup harus absolut dan berada di luar document root.

9. Jalankan aplikasi:

```text
http://localhost/peminjaman_barang
```

### Seeder Akun Uji

Seeder hanya berjalan melalui CLI. Nomor telepon dan password disediakan melalui environment variable dan tidak ditulis ke repository.

```powershell
$env:SEED_PEMINJAM_PASSWORD = '<password peminjam uji>'
$env:SEED_PETUGAS_PASSWORD = '<password petugas uji>'
$env:SEED_PEMINJAM_PHONE = '<nomor 10-13 digit>'
$env:SEED_PETUGAS_PHONE = '<nomor 10-13 digit>'

& 'C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe' `
  'C:\laragon\www\peminjaman_barang\database\seed_default_accounts.php'

Remove-Item Env:SEED_PEMINJAM_PASSWORD
Remove-Item Env:SEED_PETUGAS_PASSWORD
Remove-Item Env:SEED_PEMINJAM_PHONE
Remove-Item Env:SEED_PETUGAS_PHONE
```

Seeder melewati username yang sudah ada dan tidak mengubah password, role, status, atau nomor akun lama.

---

## Keamanan

Kontrol yang benar-benar ditemukan pada implementasi:

- password baru disimpan dengan `password_hash(..., PASSWORD_DEFAULT)`;
- login modern memverifikasi dengan `password_verify()`;
- session dan session regeneration digunakan pada login;
- halaman Admin menggunakan pemeriksaan session Admin;
- halaman Petugas/Peminjam menggunakan pemeriksaan role dan status aktif dari database;
- query mutasi terproteksi CSRF pada form yang relevan;
- PDO menggunakan prepared statement pada proses autentikasi dan query parameter;
- akses Peminjam dibatasi dengan ID session pada query miliknya;
- endpoint cetak menolak Peminjam;
- nomor telepon profil divalidasi 10–13 digit angka;
- upload barang dan profil menggunakan ekstensi, MIME, ukuran, `getimagesize`, dan nama acak;
- nama file barang dibatasi pola hash/ekstensi saat ditampilkan/dihapus;
- folder backup berada di luar document root, memakai lock, dan tanda tangan HMAC;
- transaksi persetujuan/pengembalian menggunakan stored procedure dan lock database.

Catatan kompatibilitas:

- login masih memiliki fallback untuk hash/password lama plaintext demi kompatibilitas akun lama. Akun baru sebaiknya hanya menggunakan hash `password_hash()` dan password lama perlu dipindahkan secara bertahap;
- file upload memiliki `.htaccess` pada folder gambar/profil untuk membatasi eksekusi;
- CSRF perlu tetap disertakan pada setiap form mutasi baru;
- sebaiknya password default uji diganti setelah pengujian dan tidak dipakai pada lingkungan produksi;
- transaksi lama tidak memperoleh kode nota retroaktif.

---

## Pengujian Manual

Status awal seluruh pengujian adalah belum diuji dan tidak boleh ditandai lulus sebelum diuji pada lingkungan yang sesuai.

| No. | Item Uji | Status | Catatan |
|---|---|---|---|
| 1 | Login Admin, Petugas, dan Peminjam serta redirect role | [ ] Lulus [ ] Gagal | |
| 2 | Penolakan akses halaman lintas role | [ ] Lulus [ ] Gagal | |
| 3 | Insert barang tanpa barcode dan trigger otomatis | [ ] Lulus [ ] Gagal | |
| 4 | Preview/cetak barcode satuan dan massal Code128 | [ ] Lulus [ ] Gagal | |
| 5 | Pemilihan satu kode unit fisik pada pengajuan | [ ] Lulus [ ] Gagal | |
| 6 | Pengajuan ke-4 ditolak karena batas 3 pinjaman aktif | [ ] Lulus [ ] Gagal | |
| 7 | Alert kuota menampilkan jumlah aktif dan tautan pinjaman | [ ] Lulus [ ] Gagal | |
| 8 | Peminjam A tidak dapat mengambil unit yang sedang aktif dipakai Peminjam lain | [ ] Lulus [ ] Gagal | |
| 9 | Persetujuan dengan stok kurang menghasilkan rollback | [ ] Lulus [ ] Gagal | |
| 10 | Pengembalian terlambat tepat 3 hari menampilkan nominal sesuai tarif × unit | [ ] Lulus [ ] Gagal | |
| 11 | Alert sukses pengembalian menunjukkan hari terlambat, denda, tarif, dan kode nota | [ ] Lulus [ ] Gagal | |
| 12 | Pengembalian tepat waktu menghasilkan denda nol | [ ] Lulus [ ] Gagal | |
| 13 | Status denda belum lunas/lunas dan pembayaran diverifikasi | [ ] Lulus [ ] Gagal | |
| 14 | Nota peminjaman Admin/Petugas tersedia setelah disetujui | [ ] Lulus [ ] Gagal | |
| 15 | Nota pengembalian Admin/Petugas tersedia setelah diproses | [ ] Lulus [ ] Gagal | |
| 16 | Peminjam melihat nota miliknya tanpa kontrol cetak | [ ] Lulus [ ] Gagal | |
| 17 | Peminjam ditolak dari endpoint cetak dan transaksi orang lain | [ ] Lulus [ ] Gagal | |
| 18 | Cetak ulang nota tidak mengubah transaksi/denda | [ ] Lulus [ ] Gagal | |
| 19 | Upload gambar/foto dengan format dan batas 2 MB | [ ] Lulus [ ] Gagal | |
| 20 | Nomor telepon 10–13 digit ditolak/diterima sesuai aturan | [ ] Lulus [ ] Gagal | |
| 21 | Laporan dan export cetak | [ ] Lulus [ ] Gagal | |
| 22 | Backup SQL dan restore, termasuk backup pengaman | [ ] Lulus [ ] Gagal | |
| 23 | Responsif 8 ukuran layar untuk halaman Admin, Petugas, dan Peminjam | [ ] Lulus [ ] Gagal | Login dan komponen shell bersama sudah diperiksa; verifikasi manual setiap rute berautentikasi masih diperlukan. |

---

## Fitur dan Batasan

Fitur yang ditemukan pada source code:

- tiga role dengan dashboard terpisah;
- inventaris, kategori, gambar, barcode, unit fisik;
- pengajuan satu unit, persetujuan, penolakan, pengembalian;
- kuota maksimal 3 pinjaman aktif/menunggu pada alur Peminjam;
- satu kode unit aktif tidak dapat dialokasikan bersamaan;
- denda dan pembayaran denda;
- laporan, log, profil, backup, dan restore;
- nota thermal 58/80 mm.

Batasan dan ketentuan:

- `jumlah` pada SQL lama dapat mewakili beberapa unit; alur baru Peminjam membuat satu unit per pengajuan;
- pengajuan lama yang belum memiliki alokasi unit perlu ditolak dan diajukan ulang untuk persetujuan;
- transaksi lama tidak menerima kode transaksi atau waktu jatuh tempo buatan retroaktif;
- kode unit permanen dipertahankan dan statusnya dikelola oleh migration/trigger;
- Peminjam hanya dapat melihat data miliknya sendiri;
- Petugas tidak memiliki izin mengubah master barang pada modul yang ada;
- status pembatalan pengajuan tidak tersedia pada enum/status database saat ini;
- cetak nota menggunakan kemampuan browser dan dialog printer, bukan library PDF server;
- backup/restore harus diuji pada database dan executable MySQL yang benar.

---

## Kontribusi dan Pengembangan

Untuk pengembangan lokal:

1. Jalankan Laragon dan pastikan database sudah di-migrate.
2. Gunakan PDO dan prepared statement untuk query baru.
3. Tambahkan pemeriksaan role pada backend, bukan hanya melalui menu/sidebar.
4. Gunakan CSRF untuk setiap form perubahan data.
5. Buat migration idempotent dan catat urutan dependency.
6. Jangan mengubah transaksi historis atau mengubah object database aktif tanpa backup.
7. Uji prosedur dengan transaksi rollback pada database pengujian sebelum database produksi.
8. Dokumentasikan nama tabel, trigger, procedure, view, dan migration yang benar-benar ditambahkan.

Backup database disarankan sebelum menjalankan migration, restore, atau perubahan prosedur/trigger.
