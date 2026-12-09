USE `db_peminjaman_barang`;

-- Laporan peminjaman dengan informasi peminjam, barang, kategori, dan pengembalian.
CREATE OR REPLACE VIEW `v_laporan_peminjaman` AS
SELECT
    p.`id_peminjaman` AS `id_peminjaman`,
    u.`nama_lengkap` AS `peminjam`,
    b.`nama_barang` AS `nama_barang`,
    k.`nama_kategori` AS `nama_kategori`,
    p.`jumlah` AS `jumlah`,
    p.`tgl_pinjam` AS `tgl_pinjam`,
    p.`tgl_kembali_rencana` AS `tgl_kembali_rencana`,
    pg.`tgl_kembali` AS `tgl_kembali`,
    COALESCE(pg.`denda`, 0) AS `denda`,
    p.`status` AS `status`
FROM `peminjaman` AS p
INNER JOIN `users` AS u
    ON u.`id_user` = p.`id_user`
INNER JOIN `barang` AS b
    ON b.`id_barang` = p.`id_barang`
INNER JOIN `kategori` AS k
    ON k.`id_kategori` = b.`id_kategori`
LEFT JOIN `pengembalian` AS pg
    ON pg.`id_peminjaman` = p.`id_peminjaman`;

-- Inventaris barang dengan jumlah barang yang sedang dipinjam dan total aset.
CREATE OR REPLACE VIEW `v_inventaris_barang` AS
SELECT
    b.`id_barang` AS `id_barang`,
    b.`kode_barang` AS `kode_barang`,
    b.`barcode` AS `barcode`,
    b.`nama_barang` AS `nama_barang`,
    k.`nama_kategori` AS `nama_kategori`,
    b.`kondisi` AS `kondisi`,
    b.`stok` AS `stok_tersedia`,
    COALESCE(pj.`sedang_dipinjam`, 0) AS `sedang_dipinjam`,
    b.`stok` + COALESCE(pj.`sedang_dipinjam`, 0) AS `total_aset`
FROM `barang` AS b
INNER JOIN `kategori` AS k
    ON k.`id_kategori` = b.`id_kategori`
LEFT JOIN (
    SELECT
        `id_barang`,
        SUM(`jumlah`) AS `sedang_dipinjam`
    FROM `peminjaman`
    WHERE `status` = 'disetujui'
    GROUP BY `id_barang`
) AS pj
    ON pj.`id_barang` = b.`id_barang`;

-- Query pengujian kedua view.
SHOW FULL TABLES WHERE `Table_type` = 'VIEW';

SELECT * FROM `v_laporan_peminjaman`;

SELECT * FROM `v_inventaris_barang`;

SELECT
    `id_barang`,
    `nama_barang`,
    `stok_tersedia`,
    `sedang_dipinjam`,
    `total_aset`
FROM `v_inventaris_barang`
ORDER BY `nama_barang`;
