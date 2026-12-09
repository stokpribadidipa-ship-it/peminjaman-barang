-- phpMyAdmin SQL Dump
-- version 6.0.0-dev+20261123.5add5a93ad
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 07, 2026 at 04:26 AM
-- Server version: 8.4.3
-- PHP Version: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_peminjaman_barang`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman` (IN `p_id_user` INT, IN `p_id_barang` INT, IN `p_jumlah` INT, IN `p_tgl_pinjam` DATE, IN `p_tgl_kembali` DATE)   BEGIN
    IF fn_pinjam_aktif(p_id_user) >= 3 THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Maksimal 3 peminjaman aktif!';
    END IF;
    
    INSERT INTO peminjaman (id_user, id_barang, jumlah, tgl_pinjam, tgl_kembali_rencana, status)
    VALUES (p_id_user, p_id_barang, p_jumlah, p_tgl_pinjam, p_tgl_kembali, 'menunggu');
    
    SELECT LAST_INSERT_ID() AS id_peminjaman_baru;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_pengembalian` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_tgl_kembali` DATE, IN `p_kondisi` VARCHAR(20))   BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_rencana DATE;
    DECLARE v_jumlah INT;
    DECLARE v_hari_terlambat INT;
    DECLARE v_denda DECIMAL(10,2);
    
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    
    START TRANSACTION;
    
    SELECT status, tgl_kembali_rencana, jumlah 
    INTO v_status, v_rencana, v_jumlah 
    FROM peminjaman 
    WHERE id_peminjaman = p_id_peminjaman 
    FOR UPDATE;
    
    IF v_status <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Peminjaman harus berstatus disetujui.';
    END IF;
    
    SET v_hari_terlambat = GREATEST(DATEDIFF(p_tgl_kembali, v_rencana), 0);
    SET v_denda = fn_hitung_denda(v_rencana, p_tgl_kembali, v_jumlah);
    
    INSERT INTO pengembalian (id_peminjaman, id_petugas, tgl_kembali, kondisi_kembali, hari_terlambat, denda)
    VALUES (p_id_peminjaman, p_id_petugas, p_tgl_kembali, p_kondisi, v_hari_terlambat, v_denda);
    
    COMMIT;
    
    SELECT v_hari_terlambat AS hari_terlambat, v_denda AS denda;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT)   BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_id_barang INT;
    DECLARE v_jumlah INT;
    DECLARE v_stok INT;
    
    -- Handler untuk otomatis melakukan rollback jika terjadi error
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    
    START TRANSACTION;
    
    -- Ambil data peminjaman dengan mengunci baris (FOR UPDATE)
    SELECT status, id_barang, jumlah 
    INTO v_status, v_id_barang, v_jumlah 
    FROM peminjaman 
    WHERE id_peminjaman = p_id_peminjaman 
    FOR UPDATE;
    
    -- Validasi status peminjaman
    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Data peminjaman tidak ditemukan.';
    END IF;
    
    IF v_status <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Peminjaman tidak dalam status menunggu.';
    END IF;
    
    -- Cek stok barang
    SELECT stok INTO v_stok 
    FROM barang 
    WHERE id_barang = v_id_barang 
    FOR UPDATE;
    
    IF v_stok < v_jumlah THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Stok barang tidak mencukupi.';
    END IF;
    
    -- Kurangi stok barang
    UPDATE barang 
    SET stok = stok - v_jumlah 
    WHERE id_barang = v_id_barang;
    
    -- Ubah status peminjaman menjadi disetujui
    UPDATE peminjaman 
    SET status = 'disetujui', id_petugas = p_id_petugas 
    WHERE id_peminjaman = p_id_peminjaman;
    
    COMMIT;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_catatan` TEXT)   BEGIN
    DECLARE v_status VARCHAR(20);
    
    SELECT status INTO v_status 
    FROM peminjaman 
    WHERE id_peminjaman = p_id_peminjaman;
    
    IF v_status <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Peminjaman tidak dalam status menunggu.';
    END IF;
    
    UPDATE peminjaman 
    SET status = 'ditolak', id_petugas = p_id_petugas, catatan = p_catatan 
    WHERE id_peminjaman = p_id_peminjaman;
END$$

--
-- Functions
--
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda` (`p_rencana` DATE, `p_kembali` DATE, `p_jumlah` INT) RETURNS DECIMAL(10,2) DETERMINISTIC BEGIN
    DECLARE v_hari INT DEFAULT 0;
    SET v_hari = GREATEST(DATEDIFF(p_kembali, p_rencana), 0);
    RETURN v_hari * p_jumlah * 2000;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif` (`p_id_user` INT) RETURNS INT READS SQL DATA BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM peminjaman
    WHERE id_user = p_id_user
      AND status IN ('menunggu', 'disetujui');
    RETURN v_total;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `barang`
--
CREATE TABLE `barang` (
  `id_barang` int NOT NULL,
  `id_kategori` int NOT NULL,
  `kode_barang` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `nama_barang` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `stok` int NOT NULL DEFAULT '0',
  `kondisi` enum('baik','rusak ringan','rusak berat') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'baik',
  `keterangan` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `barang`
--

INSERT INTO `barang` (`id_barang`, `id_kategori`, `kode_barang`, `nama_barang`, `stok`, `kondisi`, `keterangan`) VALUES
(1, 1, 'BRG-001', 'Laptop Praktik', 10, 'baik', NULL),
(2, 1, 'BRG-002', 'Mouse USB', 15, 'baik', NULL),
(3, 2, 'BRG-003', 'Router MikroTik', 5, 'baik', NULL),
(4, 2, 'BRG-004', 'Switch 8 Port', 6, 'baik', NULL),
(5, 3, 'BRG-005', 'Crimping Tool', 8, 'baik', NULL),
(6, 3, 'BRG-006', 'Multimeter Digital', 6, 'baik', NULL),
(7, 3, 'BRG-007', 'Solder Set', 5, 'rusak ringan', NULL),
(8, 4, 'BRG-008', 'Proyektor', 3, 'baik', NULL),
(9, 1, 'BRG-009', 'Keyboard Gaming', 5, 'baik', NULL);

--
-- Triggers `barang`
--
DELIMITER $$
CREATE TRIGGER `trg_alat_bu_cek_stok` BEFORE UPDATE ON `barang` FOR EACH ROW BEGIN
    IF NEW.stok < 0 THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Stok alat tidak boleh negatif';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `kategori`
--
CREATE TABLE `kategori` (
  `id_kategori` int NOT NULL,
  `nama_kategori` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `deskripsi` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kategori`
--

INSERT INTO `kategori` (`id_kategori`, `nama_kategori`, `deskripsi`) VALUES
(1, 'Komputer', 'Perangkat komputer dan laptop'),
(2, 'Jaringan', 'Perangkat jaringan komputer'),
(3, 'Elektronika', 'Peralatan ukur dan perkakas'),
(4, 'Presentasi', 'Proyektor dan alat pendukung');

-- --------------------------------------------------------

--
-- Table structure for table `log_aktivitas`
--
CREATE TABLE `log_aktivitas` (
  `id_log` int NOT NULL,
  `id_user` int DEFAULT NULL,
  `aktivitas` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `keterangan` text COLLATE utf8mb4_general_ci NOT NULL,
  `waktu` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `log_aktivitas`
--

INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES
(1, 3, 'PENGAJUAN PEMINJAMAN', 'Mengajukan peminjaman ID: 1 sebanyak 2 unit.', '2026-12-07 04:18:47'),
(2, 2, 'STATUS DISETUJUI', 'Perubahan status peminjaman ID 1 dari menunggu menjadi disetujui', '2026-12-07 04:18:47'),
(3, 2, 'STATUS DIKEMBALIKAN', 'Perubahan status peminjaman ID 1 dari disetujui menjadi dikembalikan', '2026-12-07 04:18:47'),
(4, 3, 'PENGAJUAN PEMINJAMAN', 'Mengajukan peminjaman ID: 2 sebanyak 5 unit.', '2026-12-07 04:18:47'),
(5, 3, 'PENGAJUAN PEMINJAMAN', 'Mengajukan peminjaman ID: 3 sebanyak 1 unit.', '2026-12-07 04:18:47');

-- --------------------------------------------------------

--
-- Table structure for table `peminjaman`
--
CREATE TABLE `peminjaman` (
  `id_peminjaman` int NOT NULL,
  `id_user` int NOT NULL,
  `id_barang` int NOT NULL,
  `id_petugas` int DEFAULT NULL,
  `jumlah` int NOT NULL DEFAULT '1',
  `tgl_pengajuan` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'menunggu',
  `catatan` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL
) ;

--
-- Dumping data for table `peminjaman`
--

INSERT INTO `peminjaman` (`id_peminjaman`, `id_user`, `id_barang`, `id_petugas`, `jumlah`, `tgl_pengajuan`, `tgl_pinjam`, `tgl_kembali_rencana`, `status`, `catatan`) VALUES
(1, 3, 3, 2, 2, '2026-12-07 11:18:47', '2026-03-10', '2026-03-12', 'dikembalikan', NULL),
(2, 3, 8, NULL, 5, '2026-12-07 11:18:47', '2026-03-10', '2026-03-15', 'menunggu', NULL),
(3, 3, 1, NULL, 1, '2026-12-07 11:18:47', '2026-03-10', '2026-03-12', 'menunggu', NULL);

--
-- Triggers `peminjaman`
--
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_ai_log` AFTER INSERT ON `peminjaman` FOR EACH ROW BEGIN
    INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
    VALUES (NEW.id_user, 'PENGAJUAN PEMINJAMAN', CONCAT('Mengajukan peminjaman ID: ', NEW.id_peminjaman, ' sebanyak ', NEW.jumlah, ' unit.'));
end
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_au_log` AFTER UPDATE ON `peminjaman` FOR EACH ROW BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
        VALUES (
            COALESCE(NEW.id_petugas, NEW.id_user),
            UPPER(CONCAT('STATUS ', NEW.status)),
            CONCAT('Perubahan status peminjaman ID ', NEW.id_peminjaman, ' dari ', OLD.status, ' menjadi ', NEW.status)
        );
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `pengembalian`
--
CREATE TABLE `pengembalian` (
  `id_pengembalian` int NOT NULL,
  `id_peminjaman` int NOT NULL,
  `id_petugas` int NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'baik',
  `hari_terlambat` int NOT NULL DEFAULT '0',
  `denda` decimal(10,2) NOT NULL DEFAULT '0.00',
  `catatan` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pengembalian`
--

INSERT INTO `pengembalian` (`id_pengembalian`, `id_peminjaman`, `id_petugas`, `tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`, `catatan`) VALUES
(1, 1, 2, '2026-03-16', 'baik', 4, 16000.00, NULL);

--
-- Triggers `pengembalian`
--
DELIMITER $$
CREATE TRIGGER `trg_pengembalian_ai` AFTER INSERT ON `pengembalian` FOR EACH ROW BEGIN
    DECLARE v_id_barang INT;
    DECLARE v_jumlah INT;
    
    SELECT id_barang, jumlah INTO v_id_barang, v_jumlah 
    FROM peminjaman 
    WHERE id_peminjaman = NEW.id_peminjaman;
    
    -- Kembalikan stok barang
    UPDATE barang 
    SET stok = stok + v_jumlah 
    WHERE id_barang = v_id_barang;
    
    -- Ubah status peminjaman jadi dikembalikan
    UPDATE peminjaman 
    SET status = 'dikembalikan' 
    WHERE id_peminjaman = NEW.id_peminjaman;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--
CREATE TABLE `users` (
  `id_user` int NOT NULL,
  `nama_lengkap` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `role` enum('admin','petugas','peminjam') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(15) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` enum('aktif','nonaktif') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id_user`, `nama_lengkap`, `username`, `password`, `role`, `no_telp`, `status`, `created_at`) VALUES
(1, 'Administrator', 'admin', '$2y$10$mx1fYvgqV.Sux/9YBovpXOE8NGeSb2Jnjlral0glvU33Bj/7JQ5Ve', 'admin', '081200000001', 'aktif', '2026-12-07 04:03:29'),
(2, 'Budi Petugas', 'petugas1', '$2y$10$mx1fYvgqV.Sux/9YBovpXOE8NGeSb2Jnjlral0glvU33Bj/7JQ5Ve', 'petugas', '081200000002', 'aktif', '2026-12-07 04:03:29'),
(3, 'Siti Aminah', 'siswa1', '$2y$10$mx1fYvgqV.Sux/9YBovpXOE8NGeSb2Jnjlral0glvU33Bj/7JQ5Ve', 'peminjam', '081200000003', 'aktif', '2026-12-07 04:03:29'),
(4, 'Andi Pratama', 'siswa2', '$2y$10$mx1fYvgqV.Sux/9YBovpXOE8NGeSb2Jnjlral0glvU33Bj/7JQ5Ve', 'peminjam', '081200000004', 'aktif', '2026-12-07 04:03:29');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `barang`
--
ALTER TABLE `barang`
  ADD PRIMARY KEY (`id_barang`),
  ADD UNIQUE KEY `kode_barang` (`kode_barang`),
  ADD KEY `fk_barang_kategori` (`id_kategori`),
  ADD KEY `idx_barang_nama` (`nama_barang`);

--
-- Indexes for table `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id_kategori`),
  ADD UNIQUE KEY `nama_kategori` (`nama_kategori`);

--
-- Indexes for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD PRIMARY KEY (`id_log`),
  ADD KEY `fk_log_user` (`id_user`),
  ADD KEY `idx_log_waktu` (`waktu`);

--
-- Indexes for table `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD PRIMARY KEY (`id_peminjaman`),
  ADD KEY `fk_peminjaman_user` (`id_user`),
  ADD KEY `fk_peminjaman_barang` (`id_barang`),
  ADD KEY `fk_peminjaman_petugas` (`id_petugas`),
  ADD KEY `idx_peminjaman_status` (`status`);

--
-- Indexes for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`id_pengembalian`),
  ADD UNIQUE KEY `id_peminjaman` (`id_peminjaman`),
  ADD KEY `fk_pengembalian_petugas` (`id_petugas`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `barang`
--
ALTER TABLE `barang`
  MODIFY `id_barang` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id_kategori` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  MODIFY `id_log` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `peminjaman`
--
ALTER TABLE `peminjaman`
  MODIFY `id_peminjaman` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengembalian`
--
ALTER TABLE `pengembalian`
  MODIFY `id_pengembalian` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `barang`
--
ALTER TABLE `barang`
  ADD CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD CONSTRAINT `fk_peminjaman_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_peminjaman_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_peminjaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD CONSTRAINT `fk_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE RESTRICT ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
