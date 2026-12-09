USE `db_peminjaman_barang`;

-- Add account profile fields and immutable transaction receipt snapshots.
DROP PROCEDURE IF EXISTS `migration_receipt_profile_v1`;
DELIMITER $$
CREATE PROCEDURE `migration_receipt_profile_v1`()
BEGIN
    DECLARE v_exists INT DEFAULT 0;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email';
    IF v_exists = 0 THEN
        ALTER TABLE `users` ADD COLUMN `email` VARCHAR(254) NULL AFTER `username`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'foto_profil';
    IF v_exists = 0 THEN
        ALTER TABLE `users` ADD COLUMN `foto_profil` VARCHAR(100) NULL AFTER `email`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'peminjaman' AND COLUMN_NAME = 'kode_transaksi';
    IF v_exists = 0 THEN
        ALTER TABLE `peminjaman` ADD COLUMN `kode_transaksi` VARCHAR(20) NULL AFTER `id_peminjaman`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'peminjaman' AND COLUMN_NAME = 'tgl_disetujui';
    IF v_exists = 0 THEN
        ALTER TABLE `peminjaman` ADD COLUMN `tgl_disetujui` DATETIME NULL AFTER `tgl_pengajuan`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'peminjaman' AND COLUMN_NAME = 'batas_kembali_at';
    IF v_exists = 0 THEN
        ALTER TABLE `peminjaman` ADD COLUMN `batas_kembali_at` DATETIME NULL AFTER `tgl_kembali_rencana`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengembalian' AND COLUMN_NAME = 'kode_transaksi';
    IF v_exists = 0 THEN
        ALTER TABLE `pengembalian` ADD COLUMN `kode_transaksi` VARCHAR(20) NULL AFTER `id_pengembalian`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengembalian' AND COLUMN_NAME = 'tgl_kembali_at';
    IF v_exists = 0 THEN
        ALTER TABLE `pengembalian` ADD COLUMN `tgl_kembali_at` DATETIME NULL AFTER `tgl_kembali`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengembalian' AND COLUMN_NAME = 'tarif_denda_per_hari';
    IF v_exists = 0 THEN
        ALTER TABLE `pengembalian` ADD COLUMN `tarif_denda_per_hari` DECIMAL(10,2) NULL AFTER `denda`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengembalian' AND COLUMN_NAME = 'status_pembayaran';
    IF v_exists = 0 THEN
        ALTER TABLE `pengembalian`
            ADD COLUMN `status_pembayaran` ENUM('tidak_ada_denda','belum_lunas','lunas')
            NOT NULL DEFAULT 'tidak_ada_denda' AFTER `tarif_denda_per_hari`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengembalian' AND COLUMN_NAME = 'dibayar_pada';
    IF v_exists = 0 THEN
        ALTER TABLE `pengembalian` ADD COLUMN `dibayar_pada` DATETIME NULL AFTER `status_pembayaran`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengembalian' AND COLUMN_NAME = 'id_petugas_verifikasi';
    IF v_exists = 0 THEN
        ALTER TABLE `pengembalian` ADD COLUMN `id_petugas_verifikasi` INT NULL AFTER `dibayar_pada`;
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'peminjaman'
      AND INDEX_NAME = 'uq_peminjaman_kode_transaksi';
    IF v_exists = 0 THEN
        ALTER TABLE `peminjaman`
            ADD UNIQUE KEY `uq_peminjaman_kode_transaksi` (`kode_transaksi`);
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengembalian'
      AND INDEX_NAME = 'uq_pengembalian_kode_transaksi';
    IF v_exists = 0 THEN
        ALTER TABLE `pengembalian`
            ADD UNIQUE KEY `uq_pengembalian_kode_transaksi` (`kode_transaksi`);
    END IF;

    SELECT COUNT(*) INTO v_exists
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pengembalian'
      AND CONSTRAINT_NAME = 'fk_pengembalian_petugas_verifikasi'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY';
    IF v_exists = 0 THEN
        ALTER TABLE `pengembalian`
            ADD CONSTRAINT `fk_pengembalian_petugas_verifikasi`
            FOREIGN KEY (`id_petugas_verifikasi`) REFERENCES `users` (`id_user`)
            ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END$$
DELIMITER ;

CALL `migration_receipt_profile_v1`();
DROP PROCEDURE `migration_receipt_profile_v1`;

CREATE TABLE IF NOT EXISTS `pengaturan_denda` (
    `id_pengaturan` TINYINT UNSIGNED NOT NULL,
    `tarif_per_hari` DECIMAL(10,2) NOT NULL,
    `diubah_pada` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `diubah_oleh` INT NULL,
    PRIMARY KEY (`id_pengaturan`),
    CONSTRAINT `fk_pengaturan_denda_admin`
        FOREIGN KEY (`diubah_oleh`) REFERENCES `users` (`id_user`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Initial rate is explicitly Rp2,000 per day and can be changed in Admin settings.
INSERT INTO `pengaturan_denda` (`id_pengaturan`, `tarif_per_hari`)
VALUES (1, 2000.00)
ON DUPLICATE KEY UPDATE `id_pengaturan` = 1;

-- Existing fines are not considered paid; historical transaction codes/times stay NULL.
UPDATE `pengembalian`
SET `status_pembayaran` = 'belum_lunas'
WHERE `denda` > 0 AND `status_pembayaran` = 'tidak_ada_denda';

-- New approvals require a permanent code; date-only deadlines expire at WIB midnight's end.
DROP TRIGGER IF EXISTS `trg_peminjaman_receipt_bu`;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_receipt_bu`
BEFORE UPDATE ON `peminjaman`
FOR EACH ROW
BEGIN
    IF OLD.`status` <> 'disetujui' AND NEW.`status` = 'disetujui' THEN
        IF NEW.`kode_transaksi` IS NULL
           OR NEW.`kode_transaksi` NOT REGEXP '^PJM-[A-Z0-9]{8}$' THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Kode bukti peminjaman wajib dibuat sebelum persetujuan.';
        END IF;

        SET NEW.`tgl_disetujui` = COALESCE(NEW.`tgl_disetujui`, NOW());
        SET NEW.`batas_kembali_at` = COALESCE(
            NEW.`batas_kembali_at`,
            TIMESTAMP(NEW.`tgl_kembali_rencana`, '23:59:59')
        );
    END IF;
END$$
DELIMITER ;

-- Pass a secure PHP-generated code so approval, stock, and receipt data commit together.
DROP PROCEDURE IF EXISTS `sp_setujui_peminjaman`;
DELIMITER $$
CREATE PROCEDURE `sp_setujui_peminjaman`(
    IN p_id_peminjaman INT,
    IN p_id_petugas INT,
    IN p_kode_transaksi VARCHAR(20)
)
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_id_barang INT;
    DECLARE v_jumlah INT;
    DECLARE v_stok INT;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT `status`, `id_barang`, `jumlah`
      INTO v_status, v_id_barang, v_jumlah
      FROM `peminjaman`
     WHERE `id_peminjaman` = p_id_peminjaman
     FOR UPDATE;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Data peminjaman tidak ditemukan.';
    END IF;
    IF v_status <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Peminjaman tidak dalam status menunggu.';
    END IF;
    IF p_kode_transaksi IS NULL OR p_kode_transaksi NOT REGEXP '^PJM-[A-Z0-9]{8}$' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Kode transaksi peminjaman tidak valid.';
    END IF;

    SELECT `stok` INTO v_stok
      FROM `barang`
     WHERE `id_barang` = v_id_barang
     FOR UPDATE;
    IF v_stok < v_jumlah THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Stok barang tidak mencukupi.';
    END IF;

    UPDATE `barang`
       SET `stok` = `stok` - v_jumlah
     WHERE `id_barang` = v_id_barang;

    UPDATE `peminjaman`
       SET `status` = 'disetujui',
           `id_petugas` = p_id_petugas,
           `kode_transaksi` = p_kode_transaksi,
           `tgl_disetujui` = NOW(),
           `batas_kembali_at` = TIMESTAMP(`tgl_kembali_rencana`, '23:59:59')
     WHERE `id_peminjaman` = p_id_peminjaman;

    COMMIT;
END$$

-- Return, fine snapshot, unique code, and unit release are one database transaction.
DROP PROCEDURE IF EXISTS `sp_proses_pengembalian`$$
CREATE PROCEDURE `sp_proses_pengembalian`(
    IN p_id_peminjaman INT,
    IN p_id_petugas INT,
    IN p_kondisi VARCHAR(20),
    IN p_kode_transaksi VARCHAR(20),
    IN p_tgl_kembali_at DATETIME
)
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_rencana DATE;
    DECLARE v_batas_kembali_at DATETIME;
    DECLARE v_jumlah INT;
    DECLARE v_actual_at DATETIME;
    DECLARE v_hari_terlambat INT;
    DECLARE v_tarif DECIMAL(10,2);
    DECLARE v_denda DECIMAL(10,2);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT `status`, `tgl_kembali_rencana`, `batas_kembali_at`, `jumlah`
      INTO v_status, v_rencana, v_batas_kembali_at, v_jumlah
      FROM `peminjaman`
     WHERE `id_peminjaman` = p_id_peminjaman
     FOR UPDATE;

    IF v_status IS NULL OR v_status <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Peminjaman harus berstatus disetujui.';
    END IF;
    IF p_kode_transaksi IS NULL OR p_kode_transaksi NOT REGEXP '^KMB-[A-Z0-9]{8}$' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Kode transaksi pengembalian tidak valid.';
    END IF;
    IF p_kondisi NOT IN ('baik', 'rusak ringan', 'rusak berat') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Kondisi barang saat kembali tidak valid.';
    END IF;

    SELECT `tarif_per_hari` INTO v_tarif
      FROM `pengaturan_denda`
     WHERE `id_pengaturan` = 1
     FOR UPDATE;
    IF v_tarif IS NULL OR v_tarif < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Tarif denda belum dikonfigurasi.';
    END IF;

    SET v_actual_at = COALESCE(p_tgl_kembali_at, NOW());
    SET v_batas_kembali_at = COALESCE(
        v_batas_kembali_at,
        TIMESTAMP(v_rencana, '23:59:59')
    );
    SET v_hari_terlambat = GREATEST(
        CEIL(TIMESTAMPDIFF(SECOND, v_batas_kembali_at, v_actual_at) / 86400),
        0
    );
    SET v_denda = v_hari_terlambat * v_tarif * v_jumlah;

    INSERT INTO `pengembalian` (
        `kode_transaksi`,
        `id_peminjaman`,
        `id_petugas`,
        `tgl_kembali`,
        `tgl_kembali_at`,
        `kondisi_kembali`,
        `hari_terlambat`,
        `denda`,
        `tarif_denda_per_hari`,
        `status_pembayaran`
    ) VALUES (
        p_kode_transaksi,
        p_id_peminjaman,
        p_id_petugas,
        DATE(v_actual_at),
        v_actual_at,
        p_kondisi,
        v_hari_terlambat,
        v_denda,
        v_tarif,
        IF(v_denda > 0, 'belum_lunas', 'tidak_ada_denda')
    );

    COMMIT;

    SELECT v_hari_terlambat AS hari_terlambat,
           v_tarif AS tarif_denda_per_hari,
           v_denda AS denda,
           p_kode_transaksi AS kode_transaksi_pengembalian,
           v_actual_at AS tgl_kembali_at;
END$$
DELIMITER ;
